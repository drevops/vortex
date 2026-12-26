<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * A log that only the current user can read, because it can have secrets.
 */
class LogFile {

  /**
   * The open file, or NULL after finish().
   *
   * @var resource|null
   */
  protected $handle;

  /**
   * Creates an empty log.
   *
   * Another user can plant a symlink or a directory under a shared parent such
   * as '/tmp', so only a real directory of the current user is accepted, and
   * an existing file is replaced and never written to.
   *
   * @param string $path
   *   Path of the log. Its directory is created when it does not exist.
   */
  public function __construct(string $path) {
    $dir = dirname($path);

    if (!is_link($dir) && !is_dir($dir)) {
      @mkdir($dir, 0700, TRUE);
    }

    if (is_link($dir) || !is_dir($dir) || fileowner($dir) !== (function_exists('posix_geteuid') ? posix_geteuid() : getmyuid()) || !@chmod($dir, 0700)) {
      throw new \RuntimeException(sprintf('%s is not a directory owned by the current user.', $dir));
    }

    if (file_exists($path) || is_link($path)) {
      @unlink($path);
    }

    $umask = umask(0077);
    $handle = @fopen($path, 'x');
    umask($umask);

    if ($handle === FALSE) {
      throw new \RuntimeException(sprintf('%s cannot be created.', $path));
    }

    $this->handle = $handle;
  }

  /**
   * Adds text to the log.
   *
   * @param string $text
   *   The text.
   */
  public function write(string $text): void {
    if (is_resource($this->handle)) {
      @fwrite($this->handle, $text);
    }
  }

  /**
   * Closes the log.
   */
  public function finish(): void {
    if (is_resource($this->handle)) {
      fclose($this->handle);
    }

    $this->handle = NULL;
  }

}
