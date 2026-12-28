<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Files;

/**
 * The files of a site, sanitized by 'sanitizer' while they are read.
 *
 * 'sanitizer' reports the links that it leaves out itself, so countLinks() has
 * only the others.
 *
 * The rules of 'sanitizer' match paths from the public files directory, with
 * the private files in 'private/'. A site can keep files in other places, so
 * hard links give 'sanitizer' those paths where it needs them.
 */
class FilesSanitizer extends FileSource {

  /**
   * The end of every tar archive.
   */
  const END_LENGTH = 2 * TarReader::BLOCK;

  /**
   * The files, without those that the layout leaves out.
   */
  protected FileTree $tree;

  /**
   * Constructs the source.
   *
   * @param \DrevOps\VortexTooling\Files\FilesLayout $layout
   *   Where the files are.
   * @param \Closure $run
   *   Receives the arguments of 'sanitizer export files', and returns a
   *   generator with its standard output. It throws when 'sanitizer' fails.
   */
  public function __construct(protected FilesLayout $layout, protected \Closure $run) {
    $this->tree = new FileTree($layout);
  }

  /**
   * {@inheritdoc}
   */
  public function walk(\Closure $visitor): void {
    foreach ($this->openArchives() as $archive) {
      $reader = new TarStreamReader(static fn(): \Generator => $archive);
      $reader->walk($visitor);
      $this->links += $reader->countLinks();
    }
  }

  /**
   * Writes the sanitized files as 1 tar archive.
   *
   * @param \Closure $write
   *   Receives each part of the archive.
   */
  public function writeArchive(\Closure $write): void {
    $end = str_repeat("\0", self::END_LENGTH);

    foreach ($this->openArchives() as $archive) {
      $held = '';

      // A reader stops at the end of the first archive, so only the last end is
      // written.
      foreach ($archive as $data) {
        $held .= $data;

        if (strlen($held) > self::END_LENGTH) {
          $write(substr($held, 0, -self::END_LENGTH));
          $held = substr($held, -self::END_LENGTH);
        }
      }

      if ($held !== $end) {
        throw new \RuntimeException('The archive of sanitizer is not complete.');
      }
    }

    $write($end);
  }

  /**
   * Replaces the files of the site with the sanitized ones.
   *
   * 'sanitizer' also removes the files that its rules exclude.
   */
  public function sanitizeInPlace(): void {
    $is_linked = array_filter($this->layout->getProtectedPaths(), fn(string $path): bool => is_dir($this->layout->publicDir . '/' . $path)) !== [];

    if (is_dir($this->layout->publicDir)) {
      $is_linked ? $this->sanitizeLinked($this->tree->findPublic(), $this->layout->publicDir) : $this->replace($this->layout->publicDir);
    }

    if ($is_linked && $this->tree->findUnusedPrivate()->valid()) {
      $this->sanitizeLinked($this->tree->findUnusedPrivate(), $this->layout->publicDir);
    }

    if (is_dir($this->layout->privateDir) && ($is_linked || $this->layout->isPrivateSeparate())) {
      $this->sanitizeLinked($this->tree->findPrivate(), $this->layout->privateDir);
    }
  }

  /**
   * Starts 'sanitizer' for each place with files.
   *
   * @return \Generator<int, \Generator<int, string>>
   *   The parts of each archive. Read an archive before getting the next one.
   */
  protected function openArchives(): \Generator {
    $this->links = 0;

    if (is_dir($this->layout->publicDir)) {
      $excludes = array_merge(...array_map(static fn(string $path): array => [$path, $path . '/**'], $this->layout->getExcludedPaths()));

      yield ($this->run)('--no-in-place', '--exclude=' . implode(',', $excludes), $this->layout->publicDir);
    }

    if ($this->layout->isPrivateSeparate() && is_dir($this->layout->privateDir)) {
      $before = $this->tree->countLinks();
      $links = new LinkedFiles($this->tree->findPrivate(), $this->layout->privateDir);
      $this->links += $this->tree->countLinks() - $before;

      yield ($this->run)('--no-in-place', $links->getPath());
    }
  }

  /**
   * Sanitizes files through links, so that 'sanitizer' sees no others.
   *
   * @param iterable<string, string> $files
   *   Absolute paths, keyed by the path that the rules match.
   * @param string $dir
   *   The directory that the files are in.
   */
  protected function sanitizeLinked(iterable $files, string $dir): void {
    $links = new LinkedFiles($files, $dir);
    $this->replace($links->getPath());
    $links->apply();
  }

  /**
   * Runs 'sanitizer' on a directory itself.
   *
   * @param string $dir
   *   The directory.
   */
  protected function replace(string $dir): void {
    foreach (($this->run)('--in-place', $dir) as $data) {
      unset($data);
    }
  }

}
