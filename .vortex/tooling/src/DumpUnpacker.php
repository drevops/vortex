<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Gets the dump out of a file that can be compressed.
 *
 * The content decides, because a URL does not always end with the file's name.
 */
class DumpUnpacker {

  /**
   * First bytes of a gzip file.
   */
  const GZIP = "\x1f\x8b";

  /**
   * First bytes of a zip file with at least 1 entry.
   */
  const ZIP = "PK\x03\x04";

  /**
   * Directory that macOS adds to a zip file.
   */
  const MACOS_DIR = '__MACOSX/';

  /**
   * Writes the dump in a file to another file.
   *
   * @param string $source
   *   Path of the file. A file that is not compressed is moved.
   * @param string $target
   *   Path to write to.
   * @param string $password
   *   The password of a zip file. Empty for none.
   */
  public static function unpack(string $source, string $target, #[\SensitiveParameter] string $password = ''): void {
    $start = (string) file_get_contents($source, length: 4);

    if (str_starts_with($start, self::GZIP)) {
      GzipDecoder::decodeFile($source, $target);

      return;
    }

    if ($start === self::ZIP) {
      self::unzip($source, $target, $password);

      return;
    }

    if (!@rename($source, $target)) {
      throw new \RuntimeException(sprintf('Unable to write to %s.', dirname($target)));
    }
  }

  /**
   * Writes the dump in a zip file to another file.
   *
   * @param string $source
   *   Path of the zip file.
   * @param string $target
   *   Path to write to. No name in the zip file is used as a path.
   * @param string $password
   *   The password. Empty for none.
   */
  protected static function unzip(string $source, string $target, #[\SensitiveParameter] string $password): void {
    // @codeCoverageIgnoreStart
    if (!class_exists(\ZipArchive::class)) {
      throw new \RuntimeException('The dump is a zip file, and PHP needs the zip extension to unpack it.');
    }
    // @codeCoverageIgnoreEnd

    $zip = new \ZipArchive();

    if ($zip->open($source, \ZipArchive::RDONLY) !== TRUE) {
      throw new \RuntimeException('The zip file cannot be read. It can be incomplete.');
    }

    try {
      if ($password !== '') {
        $zip->setPassword($password);
      }

      $input = @$zip->getStreamIndex(self::findDump($zip));

      if ($input === FALSE) {
        throw new \RuntimeException('The dump in the zip file cannot be read. The password can be missing or wrong.');
      }

      $output = GzipDecoder::open($target, 'wb');

      try {
        $write = GzipDecoder::createWriter($output, $target);

        while (!feof($input)) {
          $write(GzipDecoder::read($input, 'the dump in the zip file'));
        }
      }
      finally {
        fclose($input);
        fclose($output);
      }
    }
    finally {
      $zip->close();
    }
  }

  /**
   * Finds the dump in a zip file.
   *
   * @param \ZipArchive $zip
   *   The open zip file.
   *
   * @return int
   *   The index of the only file, or of the only one that ends with '.sql'.
   */
  protected static function findDump(\ZipArchive $zip): int {
    $files = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
      $name = (string) $zip->getNameIndex($i);

      if (!str_ends_with($name, '/') && !str_starts_with($name, self::MACOS_DIR)) {
        $files[$i] = strtolower($name);
      }
    }

    $dumps = count($files) === 1 ? $files : array_filter($files, static fn(string $name): bool => str_ends_with($name, '.sql'));

    if (count($dumps) !== 1) {
      throw new \RuntimeException(sprintf('The zip file has to hold 1 dump, but it has %d files, and %d of them end with ".sql".', count($files), count($dumps)));
    }

    return (int) array_key_first($dumps);
  }

}
