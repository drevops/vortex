<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Files;

/**
 * Writes files as a tar archive, without keeping it in memory.
 */
class TarWriter {

  /**
   * The first size that does not fit into the 11 octal digits of a header.
   */
  const SIZE_LIMIT = 8 ** 11;

  /**
   * Constructs the writer.
   *
   * @param \Closure $write
   *   Receives each part of the archive.
   */
  public function __construct(protected \Closure $write) {}

  /**
   * Adds every file of a source.
   *
   * @param \DrevOps\VortexTooling\Files\FileTree $tree
   *   The files.
   */
  public function addTree(FileTree $tree): void {
    foreach ($tree->find() as $path => $file) {
      $this->addFile((string) $path, $file);
    }
  }

  /**
   * Adds a file.
   *
   * @param string $path
   *   Path in the archive.
   * @param string $file
   *   Path of the file.
   */
  public function addFile(string $path, string $file): void {
    $stream = @fopen($file, 'rb');

    if ($stream === FALSE) {
      // A site that is in use can remove a file after it was listed.
      clearstatcache();

      if (!file_exists($file)) {
        return;
      }

      throw new \RuntimeException(sprintf('Unable to read %s.', $path));
    }

    $stat = fstat($stream) ?: ['size' => 0, 'mtime' => 0];
    $size = $stat['size'];
    $extended = (strlen($path) > 100 ? $this->createRecord('path', $path) : '') . ($size >= self::SIZE_LIMIT ? $this->createRecord('size', (string) $size) : '');

    if ($extended !== '') {
      $this->write($this->createHeader('pax', 'x', strlen($extended), $stat['mtime']));
      $this->write($this->pad($extended));
    }

    $this->write($this->createHeader(substr($path, 0, 100), '0', $size >= self::SIZE_LIMIT ? 0 : $size, $stat['mtime']));
    $left = $size;

    while ($left > 0 && !feof($stream)) {
      $data = (string) fread($stream, min($left, 65536));
      $left -= strlen($data);
      $this->write($data);
    }

    fclose($stream);

    // The header already has the size, so a file that got shorter is an error.
    if ($left > 0) {
      throw new \RuntimeException(sprintf('%s changed while it was read. Run the command again.', $path));
    }

    $this->write(str_repeat("\0", (TarReader::BLOCK - $size % TarReader::BLOCK) % TarReader::BLOCK));
  }

  /**
   * Writes the end of the archive.
   */
  public function finish(): void {
    $this->write(str_repeat("\0", 2 * TarReader::BLOCK));
  }

  /**
   * Hands over a part of the archive.
   *
   * @param string $data
   *   The part.
   */
  protected function write(string $data): void {
    if ($data !== '') {
      ($this->write)($data);
    }
  }

  /**
   * Fills the last block with zeros.
   *
   * @param string $data
   *   The data.
   *
   * @return string
   *   The data with whole blocks.
   */
  protected function pad(string $data): string {
    return $data . str_repeat("\0", (TarReader::BLOCK - strlen($data) % TarReader::BLOCK) % TarReader::BLOCK);
  }

  /**
   * Creates a pax record, which begins with its own length.
   *
   * @param string $key
   *   The key.
   * @param string $value
   *   The value.
   *
   * @return string
   *   The record.
   */
  protected function createRecord(string $key, string $value): string {
    $record = sprintf(' %s=%s%s', $key, $value, "\n");
    $length = strlen($record);

    while ($length !== strlen($length . $record)) {
      $length = strlen($length . $record);
    }

    return $length . $record;
  }

  /**
   * Creates a header.
   *
   * @param string $path
   *   The path, of up to 100 bytes.
   * @param string $type
   *   The type of the entry.
   * @param int $size
   *   Bytes of the content.
   * @param int $time
   *   The time of the last change.
   *
   * @return string
   *   The block.
   */
  protected function createHeader(string $path, string $type, int $size, int $time): string {
    $header = pack('a100a8a8a8a12a12a8a1a100a6a2a32a32a8a8a155a12', $path, '0000644', '0000000', '0000000', sprintf('%011o', $size), sprintf('%011o', max(0, $time)), '        ', $type, '', "ustar\0", '00', '', '', '', '', '', '');

    return substr_replace($header, sprintf("%06o\0 ", array_sum(unpack('C*', $header) ?: [])), 148, 8);
  }

}
