<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Files;

use DrevOps\VortexTooling\GzipDecoder;

/**
 * Reads the files in a zip archive.
 */
class ZipReader extends FileSource {

  /**
   * Bits of a Unix file mode that hold the type, and their value for a link.
   */
  const TYPE_MASK = 0170000;

  const TYPE_LINK = 0120000;

  /**
   * Constructs the reader.
   *
   * @param string $path
   *   Path of the archive.
   * @param string $password
   *   The password, or an empty string for none.
   */
  public function __construct(protected string $path, #[\SensitiveParameter] protected string $password = '') {}

  /**
   * Checks whether a file is a zip archive.
   *
   * @param string $path
   *   Path of the file.
   *
   * @return bool
   *   TRUE if it is.
   */
  public static function isZip(string $path): bool {
    return file_get_contents($path, length: 4) === "PK\x03\x04";
  }

  /**
   * {@inheritdoc}
   */
  public function walk(\Closure $visitor): void {
    // @codeCoverageIgnoreStart
    if (!class_exists(\ZipArchive::class)) {
      throw new \RuntimeException('Reading a zip archive needs the "zip" extension of PHP.');
    }
    // @codeCoverageIgnoreEnd

    $archive = new \ZipArchive();

    if ($archive->open($this->path, \ZipArchive::RDONLY) !== TRUE) {
      throw new \RuntimeException('The zip archive is damaged or not complete.');
    }

    $this->links = 0;

    if ($this->password !== '') {
      $archive->setPassword($this->password);
    }

    try {
      for ($i = 0; $i < $archive->numFiles; $i++) {
        $entry = $archive->statIndex($i) ?: throw new \RuntimeException('The zip archive is damaged or not complete.');
        $path = self::cleanPath($entry['name']);

        if ($path === '' || str_ends_with($entry['name'], '/')) {
          continue;
        }

        if ($this->isLink($archive, $i)) {
          $this->links++;

          continue;
        }

        $visitor($path, $entry['mtime'], $this->readContent($archive, $i, $entry['size'], $path));
      }
    }
    finally {
      $archive->close();
    }
  }

  /**
   * Checks whether an entry is a symbolic link.
   *
   * @param \ZipArchive $archive
   *   The archive.
   * @param int $index
   *   Position of the entry.
   *
   * @return bool
   *   TRUE if it is.
   */
  protected function isLink(\ZipArchive $archive, int $index): bool {
    $system = 0;
    $attributes = 0;
    $archive->getExternalAttributesIndex($index, $system, $attributes);

    return $system === \ZipArchive::OPSYS_UNIX && (($attributes >> 16) & self::TYPE_MASK) === self::TYPE_LINK;
  }

  /**
   * Reads the content of an entry in parts.
   *
   * @param \ZipArchive $archive
   *   The archive.
   * @param int $index
   *   Position of the entry.
   * @param int $size
   *   Bytes of the content.
   * @param string $path
   *   The path, for the error message.
   *
   * @return \Generator<int, string>
   *   The parts.
   */
  protected function readContent(\ZipArchive $archive, int $index, int $size, string $path): \Generator {
    $stream = @$archive->getStreamIndex($index);

    if ($stream === FALSE) {
      throw new \RuntimeException(sprintf('Unable to read %s from the zip archive. The password can be wrong.', $path));
    }

    try {
      while (!feof($stream)) {
        $part = GzipDecoder::read($stream, $path);
        $size -= strlen($part);

        yield $part;
      }
    }
    finally {
      fclose($stream);
    }

    if ($size !== 0) {
      throw new \RuntimeException('The zip archive is damaged or not complete.');
    }
  }

}
