<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures;

use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\HttpResponse;

/**
 * Records the requests and gives prepared responses.
 */
class RecordingHttpClient extends HttpClient {

  /**
   * The requests, in order.
   *
   * @var list<array{method: string, url: string, headers: list<string>, body: string|null, timeout: int}>
   */
  public array $requests = [];

  /**
   * The responses that were not used yet.
   *
   * @var list<\DrevOps\VortexTooling\HttpResponse>
   */
  public array $responses = [];

  /**
   * {@inheritdoc}
   */
  public function request(string $method, string $url, array $headers = [], ?string $body = NULL, int $timeout = self::TIMEOUT): HttpResponse {
    $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body, 'timeout' => $timeout];

    return array_shift($this->responses) ?? throw new \LogicException(sprintf('Unexpected request: %s %s', $method, $url));
  }

  /**
   * {@inheritdoc}
   *
   * The method is recorded as 'FETCH', to tell it from request().
   */
  public function fetch(string $url): HttpResponse {
    return $this->request('FETCH', $url);
  }

  /**
   * {@inheritdoc}
   */
  public function download(string $url, string $path, array $headers = []): HttpResponse {
    $response = $this->request('GET', $url, $headers);
    file_put_contents($path, $response->body);

    return $response;
  }

  /**
   * {@inheritdoc}
   */
  public function downloadSigned(string $url, string $path, int $timeout = 0): HttpResponse {
    return $this->download($url, $path);
  }

  /**
   * {@inheritdoc}
   */
  public function head(string $url, array $headers = []): HttpResponse {
    return $this->request('HEAD', $url, $headers);
  }

  /**
   * {@inheritdoc}
   */
  public function downloadFile(string $url, string $path): HttpResponse {
    return $this->download($url, $path);
  }

  /**
   * {@inheritdoc}
   */
  public function upload(string $url, string $path, array $headers = []): HttpResponse {
    return $this->request('PUT', $url, $headers, (string) file_get_contents($path));
  }

  /**
   * {@inheritdoc}
   */
  public function put(string $url, string $data, array $headers = []): HttpResponse {
    return $this->request('PUT', $url, $headers, $data);
  }

  /**
   * {@inheritdoc}
   */
  public function downloadPublic(string $url, string $path, int $max_bytes): HttpResponse {
    $response = $this->request('GET', $url);

    if ($response->isOk()) {
      file_put_contents($path, $response->body);
    }

    return $response;
  }

}
