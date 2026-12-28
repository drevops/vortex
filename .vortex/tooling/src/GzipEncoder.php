<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Compresses data that arrives in parts.
 */
class GzipEncoder {

  /**
   * The state of the compression.
   */
  protected \DeflateContext $context;

  /**
   * Constructs the encoder.
   *
   * @param \Closure $write
   *   Receives each part of the compressed data.
   */
  public function __construct(protected \Closure $write) {
    $context = deflate_init(ZLIB_ENCODING_GZIP);

    // @codeCoverageIgnoreStart
    if ($context === FALSE) {
      throw new \RuntimeException('Unable to compress the data.');
    }
    // @codeCoverageIgnoreEnd

    $this->context = $context;
  }

  /**
   * Compresses the next part.
   *
   * @param string $data
   *   The part.
   */
  public function add(string $data): void {
    $this->encode($data, ZLIB_NO_FLUSH);
  }

  /**
   * Writes the end of the compressed data.
   */
  public function finish(): void {
    $this->encode('', ZLIB_FINISH);
  }

  /**
   * Compresses data and hands over what is ready.
   *
   * @param string $data
   *   The data.
   * @param int $mode
   *   The flush mode of zlib.
   */
  protected function encode(string $data, int $mode): void {
    $encoded = deflate_add($this->context, $data, $mode);

    // @codeCoverageIgnoreStart
    if ($encoded === FALSE) {
      throw new \RuntimeException('Unable to compress the data.');
    }
    // @codeCoverageIgnoreEnd

    if ($encoded !== '') {
      ($this->write)($encoded);
    }
  }

}
