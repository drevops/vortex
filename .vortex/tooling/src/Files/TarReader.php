<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Files;

use DrevOps\VortexTooling\GzipDecoder;

/**
 * Reads the files in a tar archive, compressed with gzip or not.
 *
 * Supports the formats that GNU tar, BSD tar and 'sanitizer' write.
 */
class TarReader extends FileSource {

  /**
   * Bytes of a block, which every header and file is padded to.
   */
  const BLOCK = 512;

  /**
   * The error for a file whose empty parts are not in the archive.
   */
  const SPARSE = 'The archive has sparse files, which cannot be read. Create it without them.';

  /**
   * Bytes of the largest header with a long name.
   */
  const HEADER_LIMIT = 1048576;

  /**
   * The open archive.
   *
   * @var resource
   */
  protected mixed $file;

  /**
   * Unpacks the archive, or NULL if it is not compressed.
   */
  protected ?GzipDecoder $decoder = NULL;

  /**
   * Unpacked data that was read from the file.
   */
  protected string $buffer = '';

  /**
   * Position in the buffer of the first byte that was not used yet.
   */
  protected int $position = 0;

  /**
   * Constructs the reader.
   *
   * @param string $path
   *   Path of the archive.
   * @param bool $isWholeFile
   *   Whether the archive is the whole file. Otherwise, everything after the
   *   end of its compressed data is ignored.
   */
  public function __construct(protected string $path, protected bool $isWholeFile = TRUE) {}

  /**
   * {@inheritdoc}
   */
  public function walk(\Closure $visitor): void {
    $this->open();
    $this->buffer = '';
    $this->position = 0;
    $this->links = 0;

    try {
      $this->readEntries($visitor);
    }
    finally {
      $this->close();
      $this->buffer = '';
    }
  }

  /**
   * Opens the archive.
   */
  protected function open(): void {
    $this->file = GzipDecoder::open($this->path, 'rb');
    $this->decoder = fread($this->file, 2) === "\x1f\x8b" ? new GzipDecoder(function (string $data): void {
      $this->buffer .= $data;
    }, $this->isWholeFile) : NULL;
    rewind($this->file);
  }

  /**
   * Closes the archive.
   */
  protected function close(): void {
    fclose($this->file);
  }

  /**
   * Reads the next part of the archive, as it is stored.
   *
   * @return string
   *   The part, which is empty at the end.
   */
  protected function readPart(): string {
    return feof($this->file) ? '' : GzipDecoder::read($this->file, $this->path);
  }

  /**
   * Reads every entry up to the end of the archive.
   *
   * @param \Closure $visitor
   *   The visitor of walk().
   */
  protected function readEntries(\Closure $visitor): void {
    // Values for the next entry that do not fit into its own header.
    $extended = [];

    while (($block = $this->read(self::BLOCK)) !== str_repeat("\0", self::BLOCK)) {
      $header = $this->parseHeader($block);

      if (in_array($header['type'], ['L', 'K', 'x', 'g'], TRUE)) {
        $extended = $this->readExtended($header['type'], $header['size']) + $extended;

        continue;
      }

      if ($header['type'] === 'S') {
        throw new \RuntimeException(self::SPARSE);
      }

      $this->readEntry($visitor, $header['type'], $extended['path'] ?? $header['path'], (int) ($extended['size'] ?? $header['size']), (int) ($extended['mtime'] ?? $header['mtime']));
      $extended = [];
    }

    // The checksum of the compressed data comes after the last block.
    do {
      $this->buffer = '';
    } while ($this->fill());
  }

  /**
   * Reads 1 entry, and gives a file to the visitor.
   *
   * @param \Closure $visitor
   *   The visitor of walk().
   * @param string $type
   *   The type of the entry.
   * @param string $path
   *   The path.
   * @param int $size
   *   Bytes of the content.
   * @param int $time
   *   The time of the last change.
   */
  protected function readEntry(\Closure $visitor, string $type, string $path, int $size, int $time): void {
    if ($size < 0) {
      throw new \RuntimeException('The archive is damaged: an entry has a wrong size.');
    }

    $content = $this->readContent($size);
    $this->links += (int) ($type === '1' || $type === '2');
    $clean_path = self::cleanPath($path);

    // Old archives mark a directory only with a slash at the end.
    if (in_array($type, ['0', "\0", '7'], TRUE) && $clean_path !== '' && !str_ends_with($path, '/')) {
      $visitor($clean_path, $time, $content);
    }

    // Skip what the visitor did not read.
    while ($content->valid()) {
      $content->next();
    }

    $this->read((self::BLOCK - $size % self::BLOCK) % self::BLOCK);
  }

  /**
   * Reads the content of an entry in parts.
   *
   * @param int $size
   *   Bytes of the content.
   *
   * @return \Generator<int, string>
   *   The parts.
   */
  protected function readContent(int $size): \Generator {
    while ($size > 0) {
      $part = $this->read(min($size, GzipDecoder::CHUNK));
      $size -= strlen($part);

      yield $part;
    }
  }

  /**
   * Reads the values that an entry has for the next one.
   *
   * @param string $type
   *   The type of the entry.
   * @param int $size
   *   Bytes of its content.
   *
   * @return array<string, string>
   *   The values, keyed by their names in the pax format.
   */
  protected function readExtended(string $type, int $size): array {
    if ($size < 0 || $size > self::HEADER_LIMIT) {
      throw new \RuntimeException('The archive is damaged: a header is too large.');
    }

    $data = $this->read($size);
    $this->read((self::BLOCK - $size % self::BLOCK) % self::BLOCK);

    if ($type === 'L') {
      return ['path' => rtrim($data, "\0")];
    }

    $values = [];

    // Names of links, and values for the whole archive, are not needed.
    while ($type === 'x' && $data !== '') {
      $length = (int) $data;
      $record = explode('=', substr($data, 0, $length), 2);

      if ($length <= 0 || count($record) !== 2 || !str_ends_with($record[1], "\n")) {
        throw new \RuntimeException('The archive is damaged: a header cannot be read.');
      }

      $key = substr($record[0], (int) strpos($record[0], ' ') + 1);

      if (str_starts_with($key, 'GNU.sparse.')) {
        throw new \RuntimeException(self::SPARSE);
      }

      // An archive can have any number of other keys, so they are not kept.
      if (in_array($key, ['path', 'size', 'mtime'], TRUE)) {
        $values[$key] = substr($record[1], 0, -1);
      }

      $data = substr($data, $length);
    }

    return $values;
  }

  /**
   * Reads the fields of a header.
   *
   * @param string $block
   *   The block.
   *
   * @return array{path: string, size: int, mtime: int, type: string}
   *   The fields.
   */
  protected function parseHeader(string $block): array {
    $sum = array_sum(unpack('C*', substr_replace($block, str_repeat(' ', 8), 148, 8)) ?: []);

    if ($sum !== $this->parseNumber(substr($block, 148, 8))) {
      throw new \RuntimeException('The file is not a tar archive, or it is damaged.');
    }

    $path = explode("\0", substr($block, 0, 100))[0];
    // GNU tar keeps other values in the place of the prefix.
    $prefix = substr($block, 257, 6) === "ustar\0" ? explode("\0", substr($block, 345, 155))[0] : '';

    return [
      'path' => $prefix === '' ? $path : $prefix . '/' . $path,
      'size' => $this->parseNumber(substr($block, 124, 12)),
      'mtime' => $this->parseNumber(substr($block, 136, 12)),
      'type' => $block[156],
    ];
  }

  /**
   * Reads a number of a header.
   *
   * @param string $field
   *   The field: octal digits, or a binary number when the first bit is set.
   *
   * @return int
   *   The number.
   */
  protected function parseNumber(string $field): int {
    if ((ord($field[0]) & 0x80) === 0) {
      return (int) octdec((string) preg_replace('/[^0-7]/', '', $field));
    }

    return (int) (unpack('J', substr($field, -8))[1] ?? 0);
  }

  /**
   * Reads a number of bytes.
   *
   * @param int $length
   *   The number.
   *
   * @return string
   *   Exactly that many bytes.
   */
  protected function read(int $length): string {
    while (strlen($this->buffer) - $this->position < $length) {
      $this->buffer = substr($this->buffer, $this->position);
      $this->position = 0;

      if (!$this->fill()) {
        throw new \RuntimeException('The archive is not complete.');
      }
    }

    $data = substr($this->buffer, $this->position, $length);
    $this->position += $length;

    return $data;
  }

  /**
   * Reads the next part of the archive into the buffer.
   *
   * @return bool
   *   FALSE at the end of the archive.
   */
  protected function fill(): bool {
    $data = $this->readPart();

    if ($data === '') {
      $this->decoder?->finish();

      return FALSE;
    }

    $this->decoder instanceof GzipDecoder ? $this->decoder->add($data) : $this->buffer .= $data;

    return TRUE;
  }

}
