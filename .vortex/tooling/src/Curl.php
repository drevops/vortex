<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Runs transfers with curl.
 */
class Curl {

  /**
   * Options of a transfer that can take any time, unless it stalls.
   */
  const LONG_TRANSFER = [
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_LOW_SPEED_LIMIT => 1,
    CURLOPT_LOW_SPEED_TIME => 60,
  ];

  /**
   * Bytes of a saved error response to keep for the error message.
   */
  const ERROR_LENGTH = 4096;

  /**
   * Runs a transfer.
   *
   * @param string $url
   *   The URL.
   * @param array<int, mixed> $options
   *   The curl options.
   * @param string|null $path
   *   File to save the body to, or NULL to return it. The file is also written
   *   when the transfer fails.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the transfer failed. The body of a saved
   *   response is empty, unless the transfer failed.
   */
  public static function run(string $url, array $options, ?string $path = NULL): HttpResponse {
    $handle = curl_init($url);

    // @codeCoverageIgnoreStart
    if ($handle === FALSE) {
      return new HttpResponse(0, error: 'The request could not be created');
    }
    // @codeCoverageIgnoreEnd

    $file = $path === NULL ? NULL : @fopen($path, 'w');

    if ($file === FALSE) {
      throw new \RuntimeException(sprintf('Unable to write to %s.', $path));
    }

    curl_setopt_array($handle, $options + ($file === NULL ? [CURLOPT_RETURNTRANSFER => TRUE] : [CURLOPT_FILE => $file]));

    $result = curl_exec($handle);
    $error = curl_errno($handle) !== 0 ? curl_error($handle) : '';
    $status = curl_getinfo($handle)['http_code'] ?? 0;

    if ($file === NULL) {
      // The time is -1 without CURLOPT_FILETIME, and when it is not known.
      $time = curl_getinfo($handle, CURLINFO_FILETIME);

      return new HttpResponse($status, is_string($result) ? $result : '', $error, $time > 0 ? new \DateTimeImmutable('@' . $time) : NULL);
    }

    fclose($file);

    $response = new HttpResponse($status, error: $error);

    return $response->isOk() ? $response : new HttpResponse($status, (string) file_get_contents((string) $path, length: self::ERROR_LENGTH), $error);
  }

  /**
   * Uploads a file.
   *
   * @param string $url
   *   The URL.
   * @param array<int, mixed> $options
   *   The curl options.
   * @param string $path
   *   Path of the file.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the upload failed.
   */
  public static function upload(string $url, array $options, string $path): HttpResponse {
    $file = @fopen($path, 'rb');

    if ($file === FALSE) {
      throw new \RuntimeException(sprintf('Unable to read %s.', $path));
    }

    try {
      $upload = [CURLOPT_UPLOAD => TRUE, CURLOPT_INFILE => $file, CURLOPT_INFILESIZE => (int) filesize($path)];

      return self::run($url, $upload + $options);
    }
    finally {
      fclose($file);
    }
  }

  /**
   * Uploads data while it arrives.
   *
   * @param string $url
   *   The URL.
   * @param array<int, mixed> $options
   *   The curl options.
   * @param \Generator<int, string> $parts
   *   The data. An exception it throws ends the upload, and is thrown again
   *   when the server has finished with the file, which is then not complete.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the upload failed.
   */
  public static function uploadParts(string $url, array $options, \Generator $parts): HttpResponse {
    $buffer = '';
    $failure = NULL;

    $response = self::run($url, [
      CURLOPT_UPLOAD => TRUE,
      // The trace of an exception can hold the handle, and an open connection
      // would then block the next one on some servers.
      CURLOPT_FORBID_REUSE => TRUE,
      CURLOPT_READFUNCTION => static function (mixed $handle, mixed $file, int $length) use ($parts, &$buffer, &$failure): string {
        try {
          // An empty string ends the upload.
          while ($buffer === '' && $parts->valid()) {
            $buffer = $parts->current();
            $parts->next();
          }
        }
        catch (\Throwable $throwable) {
          // A server can still be writing the file after a lost connection, so
          // the caller could not remove it.
          $failure = $throwable;
          $buffer = '';
        }

        $data = substr($buffer, 0, $length);
        $buffer = substr($buffer, $length);

        return $data;
      },
    ] + $options);

    return $failure instanceof \Throwable ? throw $failure : $response;
  }

}
