<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Sends HTTP requests.
 */
class HttpClient {

  /**
   * Seconds to wait for a response.
   */
  const TIMEOUT = 10;

  /**
   * Seconds to wait for a file.
   */
  const FETCH_TIMEOUT = 300;

  /**
   * Seconds to wait for a public download to finish.
   */
  const DOWNLOAD_TIMEOUT = 600;

  /**
   * Sends a request.
   *
   * A redirect is returned as the response, because curl repeats custom
   * headers, such as an API key, on the host it is redirected to.
   *
   * @param string $method
   *   The method, such as 'GET'.
   * @param string $url
   *   The URL.
   * @param list<string> $headers
   *   The headers, each as 'Name: value'.
   * @param string|null $body
   *   The body, or NULL to send none.
   * @param int $timeout
   *   Seconds to wait for the response.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the request failed.
   */
  public function request(string $method, string $url, array $headers = [], ?string $body = NULL, int $timeout = self::TIMEOUT): HttpResponse {
    $options = [
      CURLOPT_CUSTOMREQUEST => strtoupper($method) ?: NULL,
      CURLOPT_FOLLOWLOCATION => FALSE,
      CURLOPT_HTTPHEADER => $headers,
      CURLOPT_TIMEOUT => $timeout,
    ];

    if ($body !== NULL) {
      $options[CURLOPT_POSTFIELDS] = $body;
    }

    return Curl::run($url, $options);
  }

  /**
   * Fetches a public file.
   *
   * Redirects are followed, but only to HTTPS. No headers can be given, so a
   * redirect cannot disclose any.
   *
   * @param string $url
   *   The URL.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the request failed.
   */
  public function fetch(string $url): HttpResponse {
    return Curl::run($url, [
      CURLOPT_FOLLOWLOCATION => TRUE,
      CURLOPT_MAXREDIRS => 5,
      CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
      CURLOPT_TIMEOUT => self::FETCH_TIMEOUT,
      // GitHub's API refuses a request without a user agent.
      CURLOPT_USERAGENT => 'vortex',
    ]);
  }

  /**
   * Downloads a file, for as long as data keeps arriving.
   *
   * A redirect is returned as the response, as in request().
   *
   * @param string $url
   *   The URL.
   * @param string $path
   *   Path to save the file to. It is also written when the download fails.
   * @param list<string> $headers
   *   The headers, each as 'Name: value'.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response. It has a body only when the download failed.
   */
  public function download(string $url, string $path, array $headers = []): HttpResponse {
    return Curl::run($url, [CURLOPT_FOLLOWLOCATION => FALSE, CURLOPT_HTTPHEADER => $headers] + Curl::LONG_TRANSFER, $path);
  }

  /**
   * Downloads a private file from a URL that holds its own login.
   *
   * Redirects are followed, but nothing is sent without encryption. No
   * headers can be given, so a redirect cannot disclose any.
   *
   * @param string $url
   *   The URL. It is a secret, so no error message has it.
   * @param string $path
   *   Path to save the file to. It is also written when the download fails.
   * @param int $timeout
   *   Seconds that the download can take, or 0 for as long as data arrives.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response. It has a body only when the download failed.
   */
  public function downloadSigned(string $url, string $path, int $timeout = 0): HttpResponse {
    return Curl::run($url, [
      CURLOPT_FOLLOWLOCATION => TRUE,
      CURLOPT_MAXREDIRS => 5,
      CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
      CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
      CURLOPT_TIMEOUT => max(0, $timeout),
    ] + Curl::LONG_TRANSFER, $path);
  }

  /**
   * Asks about a file without downloading it.
   *
   * Redirects are followed only without headers, so a redirect cannot disclose
   * any.
   *
   * @param string $url
   *   The URL.
   * @param list<string> $headers
   *   The headers, each as 'Name: value'.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, with the time when the file was changed.
   */
  public function head(string $url, array $headers = []): HttpResponse {
    return Curl::run($url, [
      CURLOPT_FILETIME => TRUE,
      CURLOPT_HTTPHEADER => $headers,
      CURLOPT_NOBODY => TRUE,
      CURLOPT_TIMEOUT => self::TIMEOUT,
    ] + ($headers === [] ? $this->getRedirectOptions($url) : [CURLOPT_FOLLOWLOCATION => FALSE]));
  }

  /**
   * Downloads a file of any size, and follows redirects.
   *
   * No headers can be given, so a redirect cannot disclose any.
   *
   * @param string $url
   *   The URL. It can hold a login, so no error message has it.
   * @param string $path
   *   Path to save the file to. It is also written when the download fails.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response. It has a body only when the download failed.
   */
  public function downloadFile(string $url, string $path): HttpResponse {
    return Curl::run($url, $this->getRedirectOptions($url) + Curl::LONG_TRANSFER, $path);
  }

  /**
   * Gets the options that follow redirects, but never from HTTPS to HTTP.
   *
   * @param string $url
   *   The URL.
   *
   * @return array<int, mixed>
   *   The curl options.
   */
  protected function getRedirectOptions(string $url): array {
    return [
      CURLOPT_FOLLOWLOCATION => TRUE,
      CURLOPT_MAXREDIRS => 5,
      CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
      CURLOPT_REDIR_PROTOCOLS => str_starts_with(strtolower($url), 'https:') ? CURLPROTO_HTTPS : CURLPROTO_HTTP | CURLPROTO_HTTPS,
      // Some servers refuse a request without a user agent.
      CURLOPT_USERAGENT => 'vortex',
    ];
  }

  /**
   * Uploads a file with a PUT request, for as long as data keeps moving.
   *
   * A redirect is returned as the response, as in request().
   *
   * @param string $url
   *   The URL.
   * @param string $path
   *   Path of the file.
   * @param list<string> $headers
   *   The headers, each as 'Name: value'.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the upload failed.
   */
  public function upload(string $url, string $path, array $headers = []): HttpResponse {
    return Curl::upload($url, [CURLOPT_FOLLOWLOCATION => FALSE, CURLOPT_HTTPHEADER => $headers] + Curl::LONG_TRANSFER, $path);
  }

  /**
   * Uploads data with a PUT request, for as long as data keeps moving.
   *
   * A redirect is returned as the response, as in request().
   *
   * @param string $url
   *   The URL.
   * @param string $data
   *   The data.
   * @param list<string> $headers
   *   The headers, each as 'Name: value'.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response with its ETag, also when the upload failed.
   */
  public function put(string $url, string $data, array $headers = []): HttpResponse {
    $etag = '';

    $response = Curl::run($url, [
      CURLOPT_CUSTOMREQUEST => 'PUT',
      CURLOPT_FOLLOWLOCATION => FALSE,
      CURLOPT_HEADERFUNCTION => static function (mixed $handle, string $line) use (&$etag): int {
        if (preg_match('/^etag:\s*(.*?)\s*$/i', $line, $matches) === 1) {
          $etag = $matches[1];
        }

        return strlen($line);
      },
      CURLOPT_HTTPHEADER => $headers,
      CURLOPT_POSTFIELDS => $data,
    ] + Curl::LONG_TRANSFER);

    return new HttpResponse($response->status, $response->body, $response->error, etag: $etag);
  }

  /**
   * Downloads a public file, and follows redirects.
   *
   * No headers can be given, so a redirect cannot disclose any.
   *
   * @param string $url
   *   The URL.
   * @param string $path
   *   Path to save the file to. The file is removed if the download fails.
   * @param int $max_bytes
   *   The largest size to accept.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response. It has a body only when the download failed.
   */
  public function downloadPublic(string $url, string $path, int $max_bytes): HttpResponse {
    $is_too_large = FALSE;

    $response = Curl::run($url, [
      CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
      CURLOPT_FOLLOWLOCATION => TRUE,
      CURLOPT_MAXREDIRS => 5,
      CURLOPT_NOPROGRESS => FALSE,
      CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
      CURLOPT_REDIR_PROTOCOLS => str_starts_with(strtolower($url), 'https:') ? CURLPROTO_HTTPS : CURLPROTO_HTTP | CURLPROTO_HTTPS,
      CURLOPT_TIMEOUT => self::DOWNLOAD_TIMEOUT,
      // A result other than 0 stops the transfer.
      CURLOPT_XFERINFOFUNCTION => static function (mixed $handle, int $expected, int $received) use ($max_bytes, &$is_too_large): int {
        $is_too_large = max($expected, $received) > $max_bytes;

        return (int) $is_too_large;
      },
    ], $path);

    if ($is_too_large) {
      $response = new HttpResponse($response->status, error: sprintf('The file is larger than %d bytes', $max_bytes));
    }

    if (!$response->isOk()) {
      unlink($path);
    }

    return $response;
  }

  /**
   * Sends a request with a JSON body.
   *
   * @param string $method
   *   The method, such as 'POST'.
   * @param string $url
   *   The URL.
   * @param list<string> $headers
   *   The headers, each as 'Name: value', without the content type.
   * @param array<string, mixed> $data
   *   The data to encode.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the request failed.
   */
  public function sendJson(string $method, string $url, array $headers, array $data): HttpResponse {
    return $this->request($method, $url, [...$headers, 'Content-Type: application/json'], self::encode($data));
  }

  /**
   * Encodes a value as JSON.
   *
   * @param mixed $value
   *   The value. Bytes that are not valid UTF-8 are replaced.
   *
   * @return string
   *   The JSON.
   */
  public static function encode(mixed $value): string {
    return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
  }

}
