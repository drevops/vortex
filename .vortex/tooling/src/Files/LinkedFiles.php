<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Files;

use DrevOps\VortexTooling\TemporaryDirectory;

/**
 * A temporary directory with hard links to files, under other paths.
 *
 * It takes no space for the content of the files.
 */
class LinkedFiles {

  /**
   * The directory with the links. It is removed with this object.
   */
  protected TemporaryDirectory $directory;

  /**
   * Absolute paths of the linked files, keyed by the path in the directory.
   *
   * @var array<string, string>
   */
  protected array $files = [];

  /**
   * Links the files.
   *
   * @param iterable<string, string> $files
   *   Absolute paths, keyed by the path that each file gets. They can be found
   *   while they are linked.
   * @param string $parent
   *   A directory on the same filesystem as the files.
   */
  public function __construct(iterable $files, string $parent) {
    $this->directory = new TemporaryDirectory($parent, '.vortex');

    foreach ($files as $path => $file) {
      // The parent can be one of the directories that are searched.
      if (!str_starts_with($file, $this->directory->path . '/')) {
        $this->link((string) $path, $file);
      }
    }
  }

  /**
   * Gets the directory with the links.
   *
   * @return string
   *   The absolute path.
   */
  public function getPath(): string {
    return $this->directory->path;
  }

  /**
   * Makes the files the same as their links.
   *
   * A file whose link was replaced gets the new content, and a file whose link
   * was removed is removed.
   */
  public function apply(): void {
    foreach ($this->files as $path => $file) {
      $link = $this->directory->path . '/' . $path;

      // Renaming a link to the same file changes nothing.
      if (!(file_exists($link) ? @rename($link, $file) : @unlink($file)) && file_exists($file)) {
        throw new \RuntimeException(sprintf('Unable to replace %s.', $file));
      }
    }
  }

  /**
   * Links a file.
   *
   * @param string $path
   *   The path in the directory.
   * @param string $file
   *   The absolute path of the file.
   */
  protected function link(string $path, string $file): void {
    $link = $this->directory->path . '/' . $path;

    if (!is_dir(dirname($link))) {
      @mkdir(dirname($link), 0700, TRUE);
    }

    if (@link($file, $link)) {
      $this->files[$path] = $file;

      return;
    }

    clearstatcache();

    // A site that is in use can remove a file after it was listed.
    if (file_exists($file)) {
      throw new \RuntimeException(sprintf('Unable to create a hard link to %s. The filesystem has to support hard links, and the user has to own the files.', $file));
    }
  }

}
