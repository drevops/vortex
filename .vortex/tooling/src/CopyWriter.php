<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Writes copies, so that a file has a copy's name only when it is complete.
 */
class CopyWriter {

  /**
   * Beginning of the last line that 'sanitizer' writes to a dump.
   *
   * The database's own client writes the same words without the colon.
   */
  const LAST_LINE = '-- Dump completed on: ';

  /**
   * Saves an export of this machine.
   *
   * @param string $path
   *   Path of the copy.
   * @param \Closure $write
   *   Writes the copy to the path that it receives.
   */
  public static function saveExport(string $path, \Closure $write): void {
    self::save($path, $write, Copy::parse(basename($path))?->time->getTimestamp() ?? time());
  }

  /**
   * Saves a pulled copy, which becomes the one that was pulled last.
   *
   * Only the owner can read a raw database.
   *
   * @param string $path
   *   Path of the copy.
   * @param \Closure $write
   *   Writes the copy to the path that it receives.
   */
  public static function savePulled(string $path, \Closure $write): void {
    $copy = Copy::parse(basename($path));
    $is_raw = $copy instanceof Copy && !$copy->sanitized && $copy->extension === 'sql';

    self::save($path, static function (string $temporary) use ($write, $is_raw): void {
      // A later chmod() would not close a file that was opened before it.
      $umask = umask();
      umask($is_raw ? 0077 : $umask);

      try {
        $write($temporary);
      }
      finally {
        umask($umask);
      }
    });
  }

  /**
   * Makes a copy that is already here the one that was pulled last.
   *
   * @param string $path
   *   Path of the copy.
   */
  public static function markPulled(string $path): void {
    self::setDate($path, self::getPullDate($path));
  }

  /**
   * Checks that a copy, or a file with any other name, is complete.
   *
   * Only a sanitized dump has a sure sign that it is complete. Any other file
   * has to be readable and not empty.
   *
   * @param string $path
   *   Path of the file or directory.
   * @param string|null $name
   *   The name to check it against. The name in the path by default.
   */
  public static function check(string $path, ?string $name = NULL): void {
    clearstatcache();

    $name ??= basename($path);
    $copy = Copy::parse($name);

    if (!file_exists($path)) {
      throw new \RuntimeException(sprintf('%s does not exist.', $name));
    }

    if (!is_readable($path)) {
      throw new \RuntimeException(sprintf('%s cannot be read.', $name));
    }

    $is_dir = is_dir($path);

    if ($copy instanceof Copy && $is_dir !== ($copy->extension === '')) {
      throw new \RuntimeException(sprintf('%s has to be a %s.', $name, $is_dir ? 'file' : 'directory'));
    }

    if ($is_dir) {
      return;
    }

    if (filesize($path) === 0) {
      throw new \RuntimeException(sprintf('%s is empty.', $name));
    }

    if ($copy?->sanitized && $copy->extension === 'sql' && !self::hasLastLine($path)) {
      throw new \RuntimeException(sprintf('%s is not complete: it does not end with the last line of a sanitized dump.', $name));
    }
  }

  /**
   * Checks that a file is a complete dump of a dataset.
   *
   * @param string $path
   *   Path of the file. It can have any name.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   */
  public static function checkDump(string $path, Dataset $dataset): void {
    if (!file_exists($path)) {
      throw new \RuntimeException(sprintf('%s does not exist.', $path));
    }

    if (!is_file($path)) {
      throw new \RuntimeException(sprintf('%s is not a file.', $path));
    }

    $copy = Copy::parse(basename($path));

    if ($copy instanceof Copy && $copy->dataset !== $dataset) {
      throw new \RuntimeException(sprintf('%s is a copy of "%s", not of "%s".', $path, strtolower($copy->dataset->value), strtolower($dataset->value)));
    }

    self::check($path);
  }

  /**
   * Creates an empty file that only its owner can read.
   *
   * @param string $path
   *   The path.
   */
  public static function createPrivateFile(string $path): void {
    // A later chmod() would not close a file that was opened before it.
    $umask = umask(0077);

    try {
      if (!@touch($path)) {
        throw new \RuntimeException(sprintf('Unable to write to %s.', dirname($path)));
      }
    }
    finally {
      umask($umask);
    }
  }

  /**
   * Writes a copy under a temporary name, checks it and renames it.
   *
   * @param string $path
   *   Path of the copy.
   * @param \Closure $write
   *   Writes the copy to the path that it receives.
   * @param int|null $date
   *   The file date, or NULL for the date of a pull.
   */
  protected static function save(string $path, \Closure $write, ?int $date = NULL): void {
    $dir = dirname($path);

    if (!is_dir($dir) && !@mkdir($dir, 0755, TRUE) && !is_dir($dir)) {
      throw new \RuntimeException(sprintf('Unable to create the directory %s.', $dir));
    }

    // The same directory, because a rename is atomic only inside 1 filesystem.
    $temporary = sprintf('%s/.%s.%s.tmp', $dir, basename($path), bin2hex(random_bytes(4)));

    try {
      $write($temporary);
      self::check($temporary, basename($path));
      self::setDate($temporary, $date ?? self::getPullDate($path));

      if (!@rename($temporary, $path)) {
        throw new \RuntimeException(sprintf('Unable to save %s.', $path));
      }
    }
    finally {
      self::remove($temporary);
    }
  }

  /**
   * Gets the file date for a copy that is pulled now.
   *
   * @param string $path
   *   Path of the copy.
   *
   * @return int
   *   The date as a Unix timestamp.
   */
  protected static function getPullDate(string $path): int {
    $copy = Copy::parse(basename($path));
    $date = time();

    if (!$copy instanceof Copy) {
      return $date;
    }

    $last = Copy::findPulledLast(dirname($path), $copy->dataset);

    // File dates have whole seconds, so 2 pulls can happen in the same one.
    if ($last instanceof Copy) {
      $date = max($date, (int) filemtime(dirname($path) . '/' . $last) + 1);
    }

    // A copy with the time in its name as its file date counts as an export.
    return $copy->time->getTimestamp() === $date ? $date + 1 : $date;
  }

  /**
   * Sets the date of a file or directory.
   *
   * @param string $path
   *   The path.
   * @param int $date
   *   The date as a Unix timestamp.
   */
  protected static function setDate(string $path, int $date): void {
    if (!is_writable($path) || !@touch($path, $date)) {
      throw new \RuntimeException(sprintf('Unable to set the date of %s.', $path));
    }
  }

  /**
   * Checks whether a dump ends with the last line that 'sanitizer' writes.
   *
   * @param string $path
   *   Path of the dump.
   *
   * @return bool
   *   TRUE if it does, FALSE otherwise.
   */
  protected static function hasLastLine(string $path): bool {
    $end = (string) file_get_contents($path, offset: max(0, (int) filesize($path) - 256));

    return preg_match('/(?:^|\n)' . preg_quote(self::LAST_LINE, '/') . '[^\n]+\n$/D', $end) === 1;
  }

  /**
   * Removes a file or a directory with everything in it.
   *
   * @param string $path
   *   The path.
   */
  protected static function remove(string $path): void {
    if (is_link($path) || is_file($path)) {
      unlink($path);

      return;
    }

    if (!is_dir($path)) {
      return;
    }

    foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $name) {
      self::remove($path . '/' . $name);
    }

    rmdir($path);
  }

}
