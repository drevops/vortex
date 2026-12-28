<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Response to an HTTP request or an FTP transfer.
 */
class HttpResponse {

  /**
   * Constructs a response.
   *
   * @param int $status
   *   The status code, or 0 if there was no response.
   * @param string $body
   *   The body.
   * @param string $error
   *   Why the request failed. Empty if a response arrived.
   * @param \DateTimeImmutable|null $time
   *   When the file was changed. NULL if the server did not say, or if it was
   *   not asked.
   * @param string $etag
   *   The identifier that the server gave to uploaded data. Empty without one.
   */
  public function __construct(
    public readonly int $status,
    public readonly string $body = '',
    public readonly string $error = '',
    public readonly ?\DateTimeImmutable $time = NULL,
    public readonly string $etag = '',
  ) {}

  /**
   * Checks whether the request succeeded.
   *
   * @return bool
   *   TRUE if a response arrived and its status is 2xx.
   */
  public function isOk(): bool {
    return $this->error === '' && intdiv($this->status, 100) === 2;
  }

  /**
   * Decodes the body of a successful response.
   *
   * @return array<mixed>
   *   The data, or an empty array if the request failed or the body holds no
   *   JSON object or list.
   */
  public function decode(): array {
    $data = $this->isOk() ? json_decode($this->body, TRUE) : NULL;

    return is_array($data) ? $data : [];
  }

  /**
   * Describes the result for an error message.
   *
   * @return string
   *   The status code, and the error if there is one.
   */
  public function describe(): string {
    return $this->error === '' ? (string) $this->status : sprintf('%d (%s)', $this->status, $this->error);
  }

}
