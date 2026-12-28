<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Files;

use DrevOps\VortexTooling\GzipDecoder;
use DrevOps\VortexTooling\Remote\Report;

/**
 * Adds and replaces files, and never removes any.
 */
class FilesWriter {

  /**
   * Names that change how a web server treats a directory, or that it runs.
   *
   * Apache can also run a file whose PHP extension is not the last one.
   */
  const EXECUTABLE = '/^(\.htaccess|\.user\.ini|web\.config)$|\.(php\d*|phtml|phar|pht|phps)(\.|$)/Di';

  /**
   * Number of files that did not exist before.
   */
  public int $added = 0;

  /**
   * Number of files that had other content before.
   */
  public int $replaced = 0;

  /**
   * Number of files that had the same content already.
   */
  public int $unchanged = 0;

  /**
   * Number of files that were left out because a web server could run them.
   */
  public int $executable = 0;

  /**
   * Absolute paths of directories, keyed by the path of the directory.
   *
   * NULL for a directory whose files are left out.
   *
   * @var array<string, string|null>
   */
  protected array $dirs = [];

  /**
   * Constructs the writer.
   *
   * @param \DrevOps\VortexTooling\Files\FilesLayout $layout
   *   Where the files go.
   * @param bool $isTrusted
   *   Whether the files are the site's own, so that none are left out as code.
   */
  public function __construct(protected FilesLayout $layout, protected bool $isTrusted = FALSE) {}

  /**
   * Reads every file and checks that it can be written, without writing it.
   *
   * @param \DrevOps\VortexTooling\Files\FileSource $source
   *   The files.
   */
  public function check(FileSource $source): void {
    $this->dirs = [];

    $this->walk($source, function (string $path, int $time, iterable $content): void {
      $this->findTarget($path);

      // Only the whole content shows that a source is complete.
      foreach ($content as $data) {
        unset($data);
      }
    });
  }

  /**
   * Writes every file that is new or different.
   *
   * @param \DrevOps\VortexTooling\Files\FileSource $source
   *   The files.
   */
  public function write(FileSource $source): void {
    $this->dirs = [];
    $this->executable = 0;

    $this->walk($source, function (string $path, int $time, iterable $content): void {
      $target = $this->findTarget($path);

      if ($target !== NULL) {
        $this->writeFile($target, $time, $content);
      }
    });
  }

  /**
   * Visits every file, with errors that are safe to print.
   *
   * @param \DrevOps\VortexTooling\Files\FileSource $source
   *   The files.
   * @param \Closure $visitor
   *   The visitor.
   */
  protected function walk(FileSource $source, \Closure $visitor): void {
    try {
      $source->walk($visitor);
    }
    catch (\RuntimeException $exception) {
      // A path in the message can hold control characters. The console prints
      // a previous exception too, so it is not passed on.
      throw new \RuntimeException(Report::clean($exception->getMessage()));
    }
  }

  /**
   * Finds where a file goes.
   *
   * @param string $path
   *   Path from the public files directory.
   *
   * @return string|null
   *   The absolute path, or NULL to leave the file out.
   */
  protected function findTarget(string $path): ?string {
    if ($this->layout->isExcluded($path)) {
      return NULL;
    }

    // The place of the files is trusted with data, not with code. Drupal
    // writes its own '.htaccess' files again.
    if (!$this->isTrusted && preg_match(self::EXECUTABLE, basename($path)) === 1) {
      $this->executable++;

      return NULL;
    }

    $parent = str_contains($path, '/') ? dirname($path) . '/' : '';
    $dir = array_key_exists($parent, $this->dirs) ? $this->dirs[$parent] : ($this->dirs[$parent] = $this->findDir($parent));
    $target = $dir . '/' . basename($path);

    if ($dir === NULL || $this->layout->isProtected($target)) {
      return NULL;
    }

    if (is_dir($target) && !is_link($target)) {
      throw new \RuntimeException(sprintf('%s is a directory here, but a file in the copy.', $target));
    }

    return $target;
  }

  /**
   * Finds the directory that a file goes to.
   *
   * @param string $parent
   *   Path from the public files directory, empty or with a slash at the end.
   *
   * @return string|null
   *   The absolute path, or NULL if its files are left out.
   */
  protected function findDir(string $parent): ?string {
    [$dir, $rest] = $this->layout->locate($parent);

    foreach (array_filter(explode('/', $rest), static fn(string $part): bool => $part !== '') as $part) {
      $dir .= '/' . $part;

      if ($this->layout->isProtected($dir)) {
        return NULL;
      }

      // The target of a link can be anywhere, also in the copies directory.
      if (is_link($dir)) {
        throw new \RuntimeException(sprintf('%s is a link here, but a directory in the copy.', $dir));
      }

      if (file_exists($dir) && !is_dir($dir)) {
        throw new \RuntimeException(sprintf('%s is a file here, but a directory in the copy.', $dir));
      }
    }

    return $dir;
  }

  /**
   * Writes a file if it is new or different.
   *
   * @param string $target
   *   The absolute path.
   * @param int $time
   *   The time of the last change.
   * @param iterable<string> $content
   *   The content.
   */
  protected function writeFile(string $target, int $time, iterable $content): void {
    $dir = dirname($target);

    if (!is_dir($dir) && !@mkdir($dir, 0777, TRUE) && !is_dir($dir)) {
      throw new \RuntimeException(sprintf('Unable to create the directory %s.', $dir));
    }

    // The same directory, because a rename is atomic only inside 1 filesystem.
    $temporary = sprintf('%s/.vortex-%s.tmp', $dir, bin2hex(random_bytes(8)));

    try {
      $file = GzipDecoder::open($temporary, 'xb');
      $write = GzipDecoder::createWriter($file, $target);

      try {
        foreach ($content as $data) {
          $write($data);
        }
      }
      finally {
        fclose($file);
      }

      $this->replace($temporary, $target, $time);
    }
    finally {
      if (is_file($temporary)) {
        unlink($temporary);
      }
    }
  }

  /**
   * Gives a complete file its name, unless the same one is there already.
   *
   * @param string $temporary
   *   Path of the complete file.
   * @param string $target
   *   Path of the file to add or replace.
   * @param int $time
   *   The time of the last change.
   */
  protected function replace(string $temporary, string $target, int $time): void {
    clearstatcache();
    $exists = is_file($target) && !is_link($target);

    if ($exists && filesize($target) === filesize($temporary) && hash_file('sha256', $target) === hash_file('sha256', $temporary)) {
      $this->unchanged++;

      return;
    }

    if ($exists) {
      // Drupal makes some of its files read-only.
      chmod($temporary, (int) fileperms($target) & 0777);
    }

    touch($temporary, $time);

    if (!@rename($temporary, $target)) {
      throw new \RuntimeException(sprintf('Unable to write to %s.', $target));
    }

    $exists ? $this->replaced++ : $this->added++;
  }

}
