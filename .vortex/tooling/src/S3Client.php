<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Reads and changes the objects in an S3 bucket, without the AWS CLI.
 */
class S3Client {

  /**
   * The most bytes that S3 accepts in 1 request.
   */
  const MAX_UPLOAD = 5 * 1024 ** 3;

  /**
   * Constructs the client.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   * @param string $bucket
   *   The bucket.
   * @param string $region
   *   The region of the bucket.
   * @param string $key
   *   The access key.
   * @param string $secret
   *   The secret key.
   */
  public function __construct(
    protected HttpClient $http,
    protected string $bucket,
    protected string $region,
    protected string $key,
    #[\SensitiveParameter]
    protected string $secret,
  ) {}

  /**
   * Lists the keys that start with a prefix.
   *
   * @param string $prefix
   *   The prefix. Keys with a slash after it are left out.
   *
   * @return list<string>
   *   The complete keys.
   */
  public function listKeys(string $prefix): array {
    $keys = [];
    $token = '';

    do {
      $query = ['delimiter' => '/', 'list-type' => '2', 'prefix' => $prefix] + ($token === '' ? [] : ['continuation-token' => $token]);
      ksort($query);
      $query = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

      $response = $this->http->request('GET', sprintf('https://%s%s?%s', $this->getHost(), $this->getRoot(), $query), $this->sign($this->getHost(), $this->getRoot(), $query, new \DateTimeImmutable()));

      if (!$response->isOk()) {
        throw new \RuntimeException(sprintf('Unable to list the bucket %s: %s.', $this->bucket, $this->describeFailure($response)));
      }

      $list = @simplexml_load_string($response->body);

      if (!$list instanceof \SimpleXMLElement || $list->getName() !== 'ListBucketResult') {
        throw new \RuntimeException(sprintf('Unable to list the bucket %s: the response is not a list.', $this->bucket));
      }

      foreach ($list->Contents as $object) {
        $keys[] = (string) $object->Key;
      }

      $is_complete = (string) $list->IsTruncated !== 'true';
      $previous = $token;
      $token = (string) $list->NextContinuationToken;

      if (!$is_complete && ($token === '' || $token === $previous)) {
        throw new \RuntimeException(sprintf('Unable to list the bucket %s: the list is not complete.', $this->bucket));
      }
    } while (!$is_complete);

    return $keys;
  }

  /**
   * Downloads an object.
   *
   * @param string $key
   *   The key.
   * @param string $path
   *   Path to save it to.
   */
  public function download(string $key, string $path): void {
    $uri = $this->getUri($key);
    $response = $this->http->download(sprintf('https://%s%s', $this->getHost(), $uri), $path, $this->sign($this->getHost(), $uri, '', new \DateTimeImmutable()));

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to download %s from the bucket %s: %s.', $key, $this->bucket, $this->describeFailure($response)));
    }
  }

  /**
   * Finds out when an object was changed.
   *
   * @param string $key
   *   The key.
   *
   * @return \DateTimeImmutable|null
   *   The time, or NULL if S3 does not say.
   */
  public function findTime(string $key): ?\DateTimeImmutable {
    $uri = $this->getUri($key);
    $response = $this->http->head(sprintf('https://%s%s', $this->getHost(), $uri), $this->sign($this->getHost(), $uri, '', new \DateTimeImmutable(), 'HEAD'));

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to find %s in the bucket %s: %s.', $key, $this->bucket, $this->describeFailure($response)));
    }

    return $response->time;
  }

  /**
   * Uploads an object.
   *
   * S3 compares the data with the signed checksum, and keeps an object only
   * when the whole file has arrived.
   *
   * @param string $path
   *   Path of the file.
   * @param string $key
   *   The key. An object that has it already is replaced.
   * @param string $storage_class
   *   The storage class, such as 'STANDARD'. Empty for the bucket's default.
   */
  public function upload(string $path, string $key, string $storage_class = ''): void {
    $size = (int) @filesize($path);

    if ($size > self::MAX_UPLOAD) {
      throw new \RuntimeException(sprintf('Unable to upload %s to the bucket %s: it has %d bytes, and S3 accepts up to %d in 1 upload.', $key, $this->bucket, $size, self::MAX_UPLOAD));
    }

    $hash = @hash_file('sha256', $path);

    if ($hash === FALSE) {
      throw new \RuntimeException(sprintf('Unable to read %s.', $path));
    }

    $uri = $this->getUri($key);
    $headers = ['x-amz-server-side-encryption' => 'AES256'] + ($storage_class === '' ? [] : ['x-amz-storage-class' => $storage_class]);
    $response = $this->http->upload(sprintf('https://%s%s', $this->getHost(), $uri), $path, $this->sign($this->getHost(), $uri, '', new \DateTimeImmutable(), 'PUT', $hash, $headers));

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to upload %s to the bucket %s: %s.', $key, $this->bucket, $this->describeFailure($response)));
    }
  }

  /**
   * Removes an object.
   *
   * @param string $key
   *   The key.
   */
  public function remove(string $key): void {
    $uri = $this->getUri($key);
    $response = $this->http->request('DELETE', sprintf('https://%s%s', $this->getHost(), $uri), $this->sign($this->getHost(), $uri, '', new \DateTimeImmutable(), 'DELETE'));

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to remove %s from the bucket %s: %s.', $key, $this->bucket, $this->describeFailure($response)));
    }
  }

  /**
   * Signs a request with AWS Signature Version 4.
   *
   * @param string $host
   *   The host.
   * @param string $uri
   *   The encoded path, starting with a slash.
   * @param string $query
   *   The encoded query, sorted by name.
   * @param \DateTimeImmutable $time
   *   The time of the request.
   * @param string $method
   *   The method, such as 'PUT'.
   * @param string|null $payload_hash
   *   The SHA-256 checksum of the body, or NULL without a body.
   * @param array<string, string> $headers
   *   More headers to sign and send, keyed by name in lowercase.
   *
   * @return list<string>
   *   The headers to send, each as 'Name: value'.
   *
   * @see https://docs.aws.amazon.com/AmazonS3/latest/API/sig-v4-header-based-auth.html
   */
  public function sign(string $host, string $uri, string $query, \DateTimeImmutable $time, string $method = 'GET', ?string $payload_hash = NULL, array $headers = []): array {
    $time = $time->setTimezone(new \DateTimeZone('UTC'));
    $date = $time->format('Ymd');
    $timestamp = $time->format('Ymd\THis\Z');
    $payload_hash ??= hash('sha256', '');

    $headers += ['host' => $host, 'x-amz-content-sha256' => $payload_hash, 'x-amz-date' => $timestamp];
    ksort($headers, SORT_STRING);
    $signed_names = implode(';', array_keys($headers));
    $scope = sprintf('%s/%s/s3/aws4_request', $date, $this->region);

    $request = implode("\n", [
      $method,
      $uri,
      $query,
      ...array_map(static fn(string $name, string $value): string => $name . ':' . $value, array_keys($headers), $headers),
      '',
      $signed_names,
      $payload_hash,
    ]);
    $text = implode("\n", ['AWS4-HMAC-SHA256', $timestamp, $scope, hash('sha256', $request)]);
    $signing_key = array_reduce([$date, $this->region, 's3', 'aws4_request'], static fn(string $key, string $part): string => hash_hmac('sha256', $part, $key, TRUE), 'AWS4' . $this->secret);

    // The HTTP client sends the host itself.
    unset($headers['host']);

    return [
      ...array_map(static fn(string $name, string $value): string => $name . ': ' . $value, array_keys($headers), $headers),
      sprintf('Authorization: AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s', $this->key, $scope, $signed_names, hash_hmac('sha256', $text, $signing_key)),
    ];
  }

  /**
   * Gets the host of the bucket.
   *
   * The certificate of S3 does not cover a bucket with a dot in a host name, so
   * the path has the name of such a bucket.
   *
   * @return string
   *   The host.
   */
  protected function getHost(): string {
    return sprintf('%ss3.%s.amazonaws.com', str_contains($this->bucket, '.') ? '' : $this->bucket . '.', $this->region);
  }

  /**
   * Gets the path that every key starts from.
   *
   * @return string
   *   The path, with a slash at the end.
   */
  protected function getRoot(): string {
    return str_contains($this->bucket, '.') ? '/' . rawurlencode($this->bucket) . '/' : '/';
  }

  /**
   * Gets the encoded path of an object.
   *
   * @param string $key
   *   The key.
   *
   * @return string
   *   The path, starting with a slash.
   */
  protected function getUri(string $key): string {
    return $this->getRoot() . implode('/', array_map(rawurlencode(...), explode('/', $key)));
  }

  /**
   * Describes a failed response.
   *
   * @param \DrevOps\VortexTooling\HttpResponse $response
   *   The response.
   *
   * @return string
   *   The status, and the error code of S3 if there is one.
   */
  protected function describeFailure(HttpResponse $response): string {
    return 'HTTP status ' . $response->describe() . (preg_match('/<Code>(\w+)<\/Code>/', $response->body, $matches) === 1 ? ' ' . $matches[1] : '');
  }

}
