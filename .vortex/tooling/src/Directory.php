<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Walks and removes directories without following symbolic links.
 */
class Directory {

  /**
   * Visits every entry of a directory, parents before their children.
   *
   * @param string $dir
   *   The directory. Nothing is visited if it does not exist.
   * @param \Closure $visitor
   *   Receives an \SplFileInfo for each entry. When it returns FALSE for a
   *   directory, the entries of that directory are not visited.
   */
  public static function walk(string $dir, \Closure $visitor): void {
    if (is_link($dir) || !is_dir($dir)) {
      return;
    }

    foreach (array_diff(@scandir($dir) ?: [], ['.', '..']) as $entry) {
      $item = new \SplFileInfo($dir . '/' . $entry);

      if ($visitor($item) !== FALSE) {
        self::walk($item->getPathname(), $visitor);
      }
    }
  }

  /**
   * Removes a file, a link or a directory with its contents.
   *
   * What cannot be removed is left in place. The target of a link is kept.
   *
   * @param string $path
   *   The path. Nothing happens if it does not exist.
   */
  public static function remove(string $path): void {
    if (is_link($path) || !is_dir($path)) {
      @unlink($path);

      return;
    }

    foreach (array_diff(@scandir($path) ?: [], ['.', '..']) as $entry) {
      self::remove($path . '/' . $entry);
    }

    @rmdir($path);
  }

}
