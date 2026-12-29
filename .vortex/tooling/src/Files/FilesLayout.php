<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Files;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Variables;

/**
 * Where the files are, and which of them no command touches.
 */
class FilesLayout {

  /**
   * Beginning of the paths of private files, wherever the site keeps them.
   */
  const PRIVATE = 'private/';

  /**
   * The copies directory of an environment, which is never read or written.
   */
  const COPIES = 'private/copies';

  /**
   * The paths of files that Drupal makes again.
   */
  const GENERATED = ['css', 'js', 'php', 'styles'];

  /**
   * Absolute path of the public files.
   */
  public readonly string $publicDir;

  /**
   * Absolute path of the private files.
   */
  public readonly string $privateDir;

  /**
   * Absolute paths of the directories that are left alone.
   *
   * @var list<string>
   */
  protected array $protected;

  /**
   * Constructs the layout.
   *
   * @param string $public_dir
   *   The public files directory.
   * @param string|null $private_dir
   *   The private files directory, or NULL for 'private' in the public one.
   * @param list<string> $excludes
   *   Paths to leave out, from the public files directory. '*' stands for any
   *   characters except a slash.
   * @param list<string> $protected
   *   Directories that are left alone, whatever is excluded.
   */
  public function __construct(string $public_dir, ?string $private_dir = NULL, protected array $excludes = [], array $protected = []) {
    $this->publicDir = self::resolve($public_dir);
    $this->privateDir = self::resolve($private_dir ?? $public_dir . '/private');
    $this->protected = array_map(self::resolve(...), $protected);
  }

  /**
   * Finds the files of a dataset.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   * @param list<string> $excludes
   *   Paths to leave out.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset: the files of the site, or the ones of a migration.
   *
   * @return self
   *   The layout, which leaves the copies alone.
   */
  public static function create(Variables $variables, array $excludes = [], Dataset $dataset = Dataset::Files): self {
    $copies = [Copy::getDir($variables, Dataset::Db), Copy::getDir($variables, Dataset::Db2)];
    $migration_dir = self::getMigrationDir($variables);

    if ($dataset === Dataset::Files2) {
      return new self($migration_dir, NULL, $excludes, $copies);
    }

    $read = static fn(string $name): string => $variables->get($name)->value ?? '';
    $webroot = './' . ($read('WEBROOT') ?: 'web');
    $public = $read('VORTEX_FILES_DIR') ?: $webroot . '/sites/default/files';
    $private = $read('DRUPAL_PRIVATE_FILES');
    $private_dir = match (TRUE) {
      $private === '' => $public . '/private',
      str_starts_with($private, '/') => $private,
      default => $webroot . '/' . $private,
    };

    $protected = [...$copies, $migration_dir];

    if (Location::detect($variables->all())->isHosting()) {
      $protected[] = $private_dir . '/files2';
    }

    return new self($public, $private_dir, $excludes, $protected);
  }

  /**
   * Gets the directory with the files that a migration reads.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   *
   * @return string
   *   The directory. On hosting it is next to the one with the copies, where it
   *   outlives a deployment.
   */
  public static function getMigrationDir(Variables $variables): string {
    $dir = $variables->get(Dataset::Files2->variable('DIR'))->value ?? '';

    if ($dir !== '') {
      return $dir;
    }

    $copies = Copy::getDefaultDir($variables);

    return (Location::detect($variables->all())->isHosting() ? dirname($copies) : $copies) . '/files2';
  }

  /**
   * Checks whether a path is left out.
   *
   * @param string $path
   *   Path from the public files directory.
   *
   * @return bool
   *   TRUE if it, or a directory that it is in, is excluded.
   */
  public function isExcluded(string $path): bool {
    $parent = '';

    foreach (explode('/', $path) as $part) {
      $parent = ltrim($parent . '/' . $part, '/');

      if (strtolower($parent) === self::COPIES) {
        return TRUE;
      }

      foreach ($this->excludes as $exclude) {
        if (preg_match('#^' . str_replace('\*', '[^/]*', preg_quote(trim($exclude, '/'), '#')) . '$#Ds', $parent) === 1) {
          return TRUE;
        }
      }
    }

    return FALSE;
  }

  /**
   * Checks whether a directory is left alone.
   *
   * @param string $dir
   *   The absolute path.
   *
   * @return bool
   *   TRUE if it is.
   */
  public function isProtected(string $dir): bool {
    foreach ($this->protected as $protected) {
      // A filesystem can ignore the case of a name.
      if (strtolower($dir) === strtolower($protected) || self::isSame($dir, $protected)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Checks whether the private files are not in 'private' in the public ones.
   *
   * @return bool
   *   TRUE if they are in another place.
   */
  public function isPrivateSeparate(): bool {
    return $this->privateDir !== $this->publicDir . '/' . rtrim(self::PRIVATE, '/');
  }

  /**
   * Gets the paths that a tool has to leave alone in the public directory.
   *
   * @return list<string>
   *   Paths from the public files directory, which can be missing.
   */
  public function getProtectedPaths(): array {
    $paths = [self::COPIES];

    foreach ($this->isPrivateSeparate() ? [...$this->protected, $this->privateDir] : $this->protected as $dir) {
      if ($dir !== $this->publicDir && self::isInside($dir, $this->publicDir)) {
        $paths[] = substr($dir, strlen($this->publicDir) + 1);
      }
    }

    return array_values(array_unique($paths));
  }

  /**
   * Gets the paths that a tool has to leave out of the public directory.
   *
   * @return list<string>
   *   Paths from the public files directory. '*' stands for any characters
   *   except a slash.
   */
  public function getExcludedPaths(): array {
    $excludes = array_map(static fn(string $exclude): string => trim($exclude, '/'), $this->excludes);

    // The private files then come from their own directory.
    if ($this->isPrivateSeparate()) {
      $excludes[] = rtrim(self::PRIVATE, '/');
    }

    return array_values(array_unique([...$excludes, ...$this->getProtectedPaths()]));
  }

  /**
   * Checks whether a path is a directory, or is inside it.
   *
   * @param string $path
   *   The path, which can be missing.
   * @param string $dir
   *   The directory, which can be missing.
   *
   * @return bool
   *   TRUE if it is. The case of names is ignored, as some filesystems do.
   */
  public static function isInside(string $path, string $dir): bool {
    return str_starts_with(strtolower(self::resolve($path)) . '/', rtrim(strtolower(self::resolve($dir)), '/') . '/');
  }

  /**
   * Finds the directory that a path starts in.
   *
   * @param string $path
   *   Path from the public files directory.
   *
   * @return array{string, string}
   *   The absolute path of the directory, and the rest of the path.
   */
  public function locate(string $path): array {
    if (!str_starts_with($path, self::PRIVATE)) {
      return [$this->publicDir, $path];
    }

    return [$this->privateDir, substr($path, strlen(self::PRIVATE))];
  }

  /**
   * Checks whether 2 paths are the same directory.
   *
   * @param string $a
   *   The first path.
   * @param string $b
   *   The second path.
   *
   * @return bool
   *   TRUE if both exist and are the same.
   */
  public static function isSame(string $a, string $b): bool {
    if (!is_dir($a) || !is_dir($b)) {
      return FALSE;
    }

    $a = stat($a);
    $b = stat($b);

    return $a !== FALSE && $b !== FALSE && $a['dev'] === $b['dev'] && $a['ino'] === $b['ino'];
  }

  /**
   * Gets the absolute path of a directory that can be missing.
   *
   * @param string $dir
   *   The directory.
   *
   * @return string
   *   The path, without links in the part that exists.
   */
  protected static function resolve(string $dir): string {
    $missing = [];

    while (!file_exists($dir)) {
      array_unshift($missing, basename($dir));
      $dir = dirname($dir);
    }

    $path = (string) realpath($dir);

    foreach ($missing as $name) {
      $path = match ($name) {
        '.' => $path,
        '..' => dirname($path),
        default => rtrim($path, '/') . '/' . $name,
      };
    }

    return $path;
  }

}
