<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Unpacks gzip data that arrives in parts.
 */
class GzipDecoder {

  /**
   * Bytes to read from a file at a time.
   */
  const CHUNK = 65536;

  /**
   * The state of the current gzip member.
   */
  protected \InflateContext $context;

  /**
   * Whether the last member is complete.
   */
  protected bool $isComplete = FALSE;

  /**
   * Constructs the decoder.
   *
   * @param \Closure $write
   *   Receives each part of the unpacked data.
   * @param bool $hasMembers
   *   Whether more members can follow the first one, as in a file. Otherwise,
   *   everything after it is ignored.
   */
  public function __construct(protected \Closure $write, protected bool $hasMembers = FALSE) {
    $this->context = $this->createContext();
  }

  /**
   * Unpacks a file.
   *
   * @param string $source
   *   Path of the gzip file.
   * @param string $target
   *   Path to write to.
   */
  public static function decodeFile(string $source, string $target): void {
    $input = self::open($source, 'rb');
    $output = self::open($target, 'wb');

    try {
      $decoder = new self(self::createWriter($output, $target), TRUE);

      while (!feof($input)) {
        $decoder->add(self::read($input, $source));
      }

      $decoder->finish();
    }
    finally {
      fclose($input);
      fclose($output);
    }
  }

  /**
   * Creates a function that writes everything it receives to a file.
   *
   * @param resource $file
   *   The open file.
   * @param string $path
   *   Its path, for the error message.
   *
   * @return \Closure
   *   The function.
   */
  public static function createWriter(mixed $file, string $path): \Closure {
    return static function (string $data) use ($file, $path): void {
      if (@fwrite($file, $data) !== strlen($data)) {
        throw new \RuntimeException(sprintf('Unable to write to %s.', $path));
      }
    };
  }

  /**
   * Opens a file.
   *
   * @param string $path
   *   The path.
   * @param string $mode
   *   The mode of fopen().
   *
   * @return resource
   *   The file.
   */
  public static function open(string $path, string $mode): mixed {
    $file = @fopen($path, $mode);

    return $file === FALSE ? throw new \RuntimeException(sprintf('Unable to open %s.', $path)) : $file;
  }

  /**
   * Reads the next part of a file.
   *
   * @param resource $file
   *   The open file.
   * @param string $path
   *   Its path, for the error message.
   *
   * @return string
   *   The part, which is empty at the end.
   */
  public static function read(mixed $file, string $path): string {
    $data = @fread($file, self::CHUNK);

    return $data === FALSE ? throw new \RuntimeException(sprintf('Unable to read %s.', $path)) : $data;
  }

  /**
   * Unpacks the next part.
   *
   * @param string $data
   *   The part. It can end anywhere.
   */
  public function add(string $data): void {
    while ($data !== '') {
      if ($this->isComplete) {
        if (!$this->hasMembers) {
          return;
        }

        $this->context = $this->createContext();
        $this->isComplete = FALSE;
      }

      $position = inflate_get_read_len($this->context);
      $unpacked = @inflate_add($this->context, $data);

      if ($unpacked === FALSE) {
        throw new \RuntimeException('The data is not valid gzip data.');
      }

      ($this->write)($unpacked);

      if (inflate_get_status($this->context) !== ZLIB_STREAM_END) {
        return;
      }

      $this->isComplete = TRUE;
      $data = substr($data, inflate_get_read_len($this->context) - $position);
    }
  }

  /**
   * Checks that the data did not stop too early.
   */
  public function finish(): void {
    if (!$this->isComplete) {
      throw new \RuntimeException('The gzip data is not complete.');
    }
  }

  /**
   * Creates the state of a new member.
   *
   * @return \InflateContext
   *   The state.
   */
  protected function createContext(): \InflateContext {
    $context = inflate_init(ZLIB_ENCODING_GZIP);

    // @codeCoverageIgnoreStart
    if ($context === FALSE) {
      throw new \RuntimeException('Unable to unpack gzip data.');
    }
    // @codeCoverageIgnoreEnd

    return $context;
  }

}
