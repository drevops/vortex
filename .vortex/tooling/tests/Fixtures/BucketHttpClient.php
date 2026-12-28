<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures;

use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Unit\S3ClientTest;

/**
 * Keeps uploaded objects in memory, as S3 does, and records the requests.
 */
class BucketHttpClient extends RecordingHttpClient {

  /**
   * The objects, keyed by URL.
   *
   * @var array<string, string>
   */
  public array $objects = [];

  /**
   * The parts of the uploads that are not complete, keyed by ID and number.
   *
   * @var array<string, array<int, string>>
   */
  public array $uploads = [];

  /**
   * Called before each request, if it is set.
   */
  public ?\Closure $onRequest = NULL;

  /**
   * The error code for each method that is refused, keyed by method.
   *
   * @var array<string, string>
   */
  public array $refused = [];

  /**
   * Names of the buckets that the key can only read.
   *
   * @var list<string>
   */
  public array $readOnly = [];

  /**
   * {@inheritdoc}
   */
  public function request(string $method, string $url, array $headers = [], ?string $body = NULL, int $timeout = self::TIMEOUT): HttpResponse {
    $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body, 'timeout' => $timeout];

    if ($this->onRequest instanceof \Closure) {
      ($this->onRequest)($method, $url);
    }

    if ($method !== 'GET' && in_array(explode('.', (string) parse_url($url, PHP_URL_HOST))[0], $this->readOnly, TRUE)) {
      return new HttpResponse(403, '<Error><Code>AccessDenied</Code></Error>');
    }

    if (isset($this->refused[$method])) {
      return new HttpResponse(403, sprintf('<Error><Code>%s</Code></Error>', $this->refused[$method]));
    }

    if ($method !== 'GET' && str_contains($url, '?')) {
      return $this->requestUpload($method, $url, (string) $body);
    }

    if ($method === 'PUT') {
      $this->objects[$url] = (string) $body;

      return new HttpResponse(200);
    }

    if ($method === 'DELETE') {
      unset($this->objects[$url]);

      return new HttpResponse(204);
    }

    if (!str_contains($url, '?')) {
      return isset($this->objects[$url]) ? new HttpResponse(200, $this->objects[$url]) : new HttpResponse(404, '<Error><Code>NoSuchKey</Code></Error>');
    }

    [$root, $query] = explode('?', $url, 2);
    parse_str($query, $parameters);
    $prefix = is_string($parameters['prefix'] ?? NULL) ? $parameters['prefix'] : '';
    $keys = array_map(static fn(string $object): string => rawurldecode(substr($object, strlen($root))), array_filter(array_keys($this->objects), static fn(string $object): bool => str_starts_with($object, $root)));

    return new HttpResponse(200, S3ClientTest::createList(array_values(array_filter($keys, static fn(string $key): bool => str_starts_with($key, $prefix)))));
  }

  /**
   * Answers a request about an upload in parts.
   *
   * @param string $method
   *   The method.
   * @param string $url
   *   The URL.
   * @param string $body
   *   The body.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response.
   */
  protected function requestUpload(string $method, string $url, string $body): HttpResponse {
    [$object, $query] = explode('?', $url, 2);
    parse_str($query, $parameters);

    if (isset($parameters['uploads'])) {
      $id = 'id/' . count($this->uploads);
      $this->uploads[$id] = [];

      return new HttpResponse(200, sprintf('<InitiateMultipartUploadResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/"><UploadId>%s</UploadId></InitiateMultipartUploadResult>', $id));
    }

    $id = is_string($parameters['uploadId'] ?? NULL) ? $parameters['uploadId'] : '';

    if (!isset($this->uploads[$id])) {
      return new HttpResponse(404, '<Error><Code>NoSuchUpload</Code></Error>');
    }

    if ($method === 'PUT') {
      $this->uploads[$id][(int) (is_string($parameters['partNumber'] ?? NULL) ? $parameters['partNumber'] : 0)] = $body;

      return new HttpResponse(200, etag: sprintf('"%s"', md5($body)));
    }

    if ($method === 'POST') {
      $expected = implode('', array_map(static fn(int $number, string $data): string => sprintf('<Part><PartNumber>%d</PartNumber><ETag>&quot;%s&quot;</ETag></Part>', $number, md5($data)), array_keys($this->uploads[$id]), $this->uploads[$id]));

      if (!str_contains($body, '>' . $expected . '<')) {
        return new HttpResponse(400, '<Error><Code>InvalidPart</Code></Error>');
      }

      $this->objects[$object] = implode('', $this->uploads[$id]);
    }

    unset($this->uploads[$id]);

    return new HttpResponse(200, $method === 'POST' ? '<CompleteMultipartUploadResult/>' : '');
  }

}
