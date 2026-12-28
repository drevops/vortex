<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Traits;

use DrevOps\VortexTooling\Files\FileSource;

/**
 * Creates tar archives, also ones that no program would write.
 */
trait ArchiveTrait {

  /**
   * Creates an archive with files.
   *
   * @param array<string, string> $files
   *   Contents keyed by path.
   *
   * @return string
   *   The archive, not compressed.
   */
  protected static function createTar(array $files): string {
    return implode('', array_map(static fn(string $path, string $content): string => self::createEntry($path, $content), array_keys($files), $files)) . str_repeat("\0", 1024);
  }

  /**
   * Creates an entry of an archive.
   *
   * @param string $path
   *   The path.
   * @param string $content
   *   The content.
   * @param string $type
   *   The type.
   * @param array<int, string> $fields
   *   Raw values of header fields, keyed by their position.
   *
   * @return string
   *   The header and the content, with whole blocks.
   */
  protected static function createEntry(string $path, string $content = '', string $type = '0', array $fields = []): string {
    $header = pack('a100a8a8a8a12a12a8a1a100a6a2a247', $path, '0000644', '0000000', '0000000', sprintf('%011o', strlen($content)), sprintf('%011o', 1000000000), '        ', $type, '', "ustar\0", '00', '');

    foreach ($fields as $position => $value) {
      $header = substr_replace($header, $value, $position, strlen($value));
    }

    $header = substr_replace($header, sprintf("%06o\0 ", array_sum(unpack('C*', $header) ?: [])), 148, 8);

    return $header . $content . str_repeat("\0", (512 - strlen($content) % 512) % 512);
  }

  /**
   * Reads every file of a source.
   *
   * @param \DrevOps\VortexTooling\Files\FileSource $source
   *   The source.
   *
   * @return array<string, string>
   *   Contents keyed by path.
   */
  protected static function readSource(FileSource $source): array {
    $files = [];

    $source->walk(static function (string $path, int $time, iterable $content) use (&$files): void {
      $files[$path] = implode('', [...$content]);
    });

    return $files;
  }

}
