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
   * Bytes of each part of an upload whose size is not known. S3 needs 5 MB.
   */
  const PART_SIZE = 16 * 1024 ** 2;

  /**
   * The most parts that S3 accepts in 1 upload.
   */
  const MAX_PARTS = 10000;

  /**
   * How many times to send a part.
   */
  const ATTEMPTS = 3;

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
    $headers = $this->getObjectHeaders($storage_class);
    $response = $this->http->upload(sprintf('https://%s%s', $this->getHost(), $uri), $path, $this->sign($this->getHost(), $uri, '', new \DateTimeImmutable(), 'PUT', $hash, $headers));

    if (!$response->isOk()) {
      throw $this->createUploadException($key, $response);
    }
  }

  /**
   * Uploads data while it arrives.
   *
   * Only 1 part is in memory. S3 shows the object when the upload is complete.
   *
   * @param \Generator<int, string> $parts
   *   The data. An exception it throws stops the upload, and is thrown again.
   * @param string $key
   *   The key. An object that has it already is replaced.
   * @param string $storage_class
   *   The storage class, such as 'STANDARD'. Empty for the bucket's default.
   */
  public function uploadParts(\Generator $parts, string $key, string $storage_class = ''): void {
    $data = $this->readPart($parts);
    $headers = $this->getObjectHeaders($storage_class);

    if (!$parts->valid()) {
      $this->put($key, '', $data, $headers);

      return;
    }

    $id = $this->startUpload($key, $headers);

    try {
      $etags = [];

      for ($number = 1; $data !== ''; $number++) {
        if ($number > static::MAX_PARTS) {
          throw new \RuntimeException(sprintf('Unable to upload %s to the bucket %s: it has more than %d bytes.', $key, $this->bucket, static::MAX_PARTS * static::PART_SIZE));
        }

        $etags[$number] = $this->put($key, $this->buildQuery(['partNumber' => (string) $number, 'uploadId' => $id]), $data)->etag;
        $data = $this->readPart($parts);
      }

      $this->completeUpload($key, $id, $etags);
    }
    catch (\Throwable $throwable) {
      if ($this->abortUpload($key, $id)) {
        throw $throwable;
      }

      throw new \RuntimeException(sprintf('%s The bucket %s still has the parts of %s, and charges for them. Abort the upload with the ID %s.', $throwable->getMessage(), $this->bucket, $key, $id), 0, $throwable);
    }
  }

  /**
   * Removes the parts of an upload that is not complete.
   *
   * @param string $key
   *   The key.
   * @param string $id
   *   The ID of the upload.
   *
   * @return bool
   *   TRUE if the bucket has no parts of it.
   */
  protected function abortUpload(string $key, string $id): bool {
    $response = $this->retry(fn(): HttpResponse => $this->send('DELETE', $key, $this->buildQuery(['uploadId' => $id])));

    return $response->isOk() || $response->status === 404;
  }

  /**
   * Reads enough data for a part of an upload.
   *
   * @param \Generator<int, string> $parts
   *   The data.
   *
   * @return string
   *   The part. It is smaller than the size of a part only at the end.
   */
  protected function readPart(\Generator $parts): string {
    $data = '';

    while (strlen($data) < static::PART_SIZE && $parts->valid()) {
      $data .= $parts->current();
      $parts->next();
    }

    return $data;
  }

  /**
   * Starts an upload in parts.
   *
   * @param string $key
   *   The key.
   * @param array<string, string> $headers
   *   The headers of the object.
   *
   * @return string
   *   The ID of the upload.
   */
  protected function startUpload(string $key, array $headers): string {
    $response = $this->send('POST', $key, 'uploads=', '', $headers);
    $xml = $response->isOk() ? @simplexml_load_string($response->body) : FALSE;
    $id = $xml instanceof \SimpleXMLElement ? (string) $xml->UploadId : '';

    if ($id === '') {
      throw $this->createUploadException($key, $response);
    }

    return $id;
  }

  /**
   * Completes an upload in parts.
   *
   * @param string $key
   *   The key.
   * @param string $id
   *   The ID of the upload.
   * @param array<int, string> $etags
   *   The ETag of each part, keyed by number.
   */
  protected function completeUpload(string $key, string $id, array $etags): void {
    $parts = array_map(static fn(int $number, string $etag): string => sprintf('<Part><PartNumber>%d</PartNumber><ETag>%s</ETag></Part>', $number, htmlspecialchars($etag, ENT_XML1 | ENT_COMPAT)), array_keys($etags), $etags);
    $body = sprintf('<CompleteMultipartUpload xmlns="http://s3.amazonaws.com/doc/2006-03-01/">%s</CompleteMultipartUpload>', implode('', $parts));
    $response = $this->send('POST', $key, $this->buildQuery(['uploadId' => $id]), $body);

    // S3 can start a response with status 200 before it finds an error.
    if (!$response->isOk() || !str_contains($response->body, '<CompleteMultipartUploadResult')) {
      throw $this->createUploadException($key, $response);
    }
  }

  /**
   * Uploads data in 1 request, and tries again when S3 fails.
   *
   * @param string $key
   *   The key.
   * @param string $query
   *   The encoded query, sorted by name.
   * @param string $data
   *   The data.
   * @param array<string, string> $headers
   *   More headers to sign and send.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response.
   */
  protected function put(string $key, string $query, string $data, array $headers = []): HttpResponse {
    $uri = $this->getUri($key);
    $hash = hash('sha256', $data);
    $headers += ['content-type' => 'application/octet-stream'];
    $response = $this->retry(fn(): HttpResponse => $this->http->put($this->buildUrl($uri, $query), $data, $this->sign($this->getHost(), $uri, $query, new \DateTimeImmutable(), 'PUT', $hash, $headers)));

    return $response->isOk() ? $response : throw $this->createUploadException($key, $response);
  }

  /**
   * Sends a request again when there is no response or S3 fails.
   *
   * @param \Closure $send
   *   Sends the request and returns the response.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The last response.
   */
  protected function retry(\Closure $send): HttpResponse {
    for ($attempt = 1; $attempt < self::ATTEMPTS; $attempt++) {
      $response = $send();

      if ($response->isOk() || ($response->error === '' && $response->status < 500)) {
        return $response;
      }

      sleep($attempt);
    }

    return $send();
  }

  /**
   * Sends a request about an upload in parts.
   *
   * @param string $method
   *   The method.
   * @param string $key
   *   The key.
   * @param string $query
   *   The encoded query, sorted by name.
   * @param string $body
   *   The body.
   * @param array<string, string> $headers
   *   More headers to sign and send.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the request failed.
   */
  protected function send(string $method, string $key, string $query, string $body = '', array $headers = []): HttpResponse {
    $uri = $this->getUri($key);
    // Without a type, curl sends the one of a form, which S3 refuses or keeps.
    $headers += ['content-type' => $body === '' ? 'application/octet-stream' : 'application/xml'];

    // S3 needs minutes to join the parts of a large object.
    return $this->http->request($method, $this->buildUrl($uri, $query), $this->sign($this->getHost(), $uri, $query, new \DateTimeImmutable(), $method, hash('sha256', $body), $headers), $body, HttpClient::DOWNLOAD_TIMEOUT);
  }

  /**
   * Creates the exception for an upload that failed.
   *
   * @param string $key
   *   The key.
   * @param \DrevOps\VortexTooling\HttpResponse $response
   *   The response.
   *
   * @return \RuntimeException
   *   The exception.
   */
  protected function createUploadException(string $key, HttpResponse $response): \RuntimeException {
    return new \RuntimeException(sprintf('Unable to upload %s to the bucket %s: %s.', $key, $this->bucket, $this->describeFailure($response)));
  }

  /**
   * Gets the headers that every new object needs.
   *
   * @param string $storage_class
   *   The storage class, or an empty string for the bucket's default.
   *
   * @return array<string, string>
   *   The headers, keyed by name in lowercase.
   */
  protected function getObjectHeaders(string $storage_class): array {
    return ['x-amz-server-side-encryption' => 'AES256'] + ($storage_class === '' ? [] : ['x-amz-storage-class' => $storage_class]);
  }

  /**
   * Encodes a query in the form that a signature needs.
   *
   * @param array<string, string> $parameters
   *   The parameters, sorted by name.
   *
   * @return string
   *   The query.
   */
  protected function buildQuery(array $parameters): string {
    return http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
  }

  /**
   * Builds the URL of an object.
   *
   * @param string $uri
   *   The encoded path, starting with a slash.
   * @param string $query
   *   The encoded query, or an empty string without one.
   *
   * @return string
   *   The URL.
   */
  protected function buildUrl(string $uri, string $query): string {
    return sprintf('https://%s%s%s', $this->getHost(), $uri, $query === '' ? '' : '?' . $query);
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
