<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Files;

use DrevOps\VortexTooling\GzipDecoder;

/**
 * The files in a directory, without those that the layout leaves out.
 */
class FileTree extends FileSource {

  /**
   * Constructs the tree.
   *
   * @param \DrevOps\VortexTooling\Files\FilesLayout $layout
   *   Where the files are.
   */
  public function __construct(protected FilesLayout $layout) {}

  /**
   * {@inheritdoc}
   */
  public function walk(\Closure $visitor): void {
    foreach ($this->find() as $path => $file) {
      $visitor((string) $path, (int) filemtime($file), $this->readContent($file));
    }
  }

  /**
   * Finds every file.
   *
   * @return \Generator<string, string>
   *   Absolute paths, keyed by the path from the public files directory.
   */
  public function find(): \Generator {
    $this->links = 0;

    yield from $this->findPublic();
    yield from $this->findPrivate();
  }

  /**
   * Finds every public file.
   *
   * @return \Generator<string, string>
   *   Absolute paths, keyed by the path from the public files directory.
   */
  public function findPublic(): \Generator {
    yield from $this->findIn($this->layout->publicDir, '');
  }

  /**
   * Finds every private file.
   *
   * @return \Generator<string, string>
   *   Absolute paths, keyed by the path from the public files directory.
   */
  public function findPrivate(): \Generator {
    yield from $this->findIn($this->layout->privateDir, FilesLayout::PRIVATE);
  }

  /**
   * Finds every file in a 'private' directory that the site does not use.
   *
   * @return \Generator<string, string>
   *   Absolute paths, keyed by the path from the public files directory.
   */
  public function findUnusedPrivate(): \Generator {
    $dir = $this->layout->publicDir . '/' . rtrim(FilesLayout::PRIVATE, '/');

    if ($this->layout->isPrivateSeparate() && !is_link($dir)) {
      yield from $this->findIn($dir, FilesLayout::PRIVATE);
    }
  }

  /**
   * Checks whether there are no files.
   *
   * @return bool
   *   TRUE if there are none.
   */
  public function isEmpty(): bool {
    return !$this->find()->valid();
  }

  /**
   * Finds the files in a directory.
   *
   * @param string $dir
   *   The absolute path.
   * @param string $prefix
   *   The path from the public files directory, empty or with a slash at the
   *   end.
   *
   * @return \Generator<string, string>
   *   Absolute paths, keyed by the path from the public files directory.
   */
  protected function findIn(string $dir, string $prefix): \Generator {
    if (!is_dir($dir)) {
      return;
    }

    $names = @scandir($dir);

    if ($names === FALSE) {
      throw new \RuntimeException(sprintf('Unable to read the directory %s.', $dir));
    }

    foreach (array_diff($names, ['.', '..']) as $name) {
      $path = $prefix . $name;
      $file = $dir . '/' . $name;

      if ($this->layout->isExcluded($path) || $this->layout->isProtected($file)) {
        continue;
      }

      // find() takes the private files from their own directory.
      if ($prefix === '' && $name . '/' === FilesLayout::PRIVATE && is_dir($file)) {
        continue;
      }

      if (is_link($file)) {
        $this->links++;
      }
      elseif (is_dir($file)) {
        if (!FilesLayout::isSame($file, $this->layout->privateDir)) {
          yield from $this->findIn($file, $path . '/');
        }
      }
      elseif (is_file($file)) {
        yield $path => $file;
      }
    }
  }

  /**
   * Reads a file in parts.
   *
   * @param string $file
   *   Path of the file.
   *
   * @return \Generator<int, string>
   *   The parts.
   */
  protected function readContent(string $file): \Generator {
    $stream = GzipDecoder::open($file, 'rb');

    try {
      while (!feof($stream)) {
        yield GzipDecoder::read($stream, $file);
      }
    }
    finally {
      fclose($stream);
    }
  }

}
