<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Files;

/**
 * A set of files that can be read more than once.
 *
 * Paths start at the public files directory. The private files are in
 * 'private/', wherever the site keeps them.
 */
abstract class FileSource {

  /**
   * Number of links that the last walk() left out.
   */
  protected int $links = 0;

  /**
   * Visits every file.
   *
   * @param \Closure $visitor
   *   Receives the path, the time of the last change as a Unix timestamp, and
   *   the content as an iterable of strings. It can leave the content unread.
   *
   * @throws \RuntimeException
   *   When the files are not complete, or a path is not safe.
   */
  abstract public function walk(\Closure $visitor): void;

  /**
   * Gets the number of links that the last walk() left out.
   *
   * @return int
   *   The number.
   */
  public function countLinks(): int {
    return $this->links;
  }

  /**
   * Checks and simplifies a path from an archive.
   *
   * @param string $path
   *   The path.
   *
   * @return string
   *   The path without '.' and empty parts. It is empty for the root.
   */
  protected static function cleanPath(string $path): string {
    $parts = array_filter(explode('/', $path), static fn(string $part): bool => $part !== '' && $part !== '.');

    if (str_starts_with($path, '/') || str_contains($path, "\0") || in_array('..', $parts, TRUE)) {
      throw new \RuntimeException(sprintf('The archive has an unsafe path: %s.', json_encode($path, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES)));
    }

    return implode('/', $parts);
  }

}
