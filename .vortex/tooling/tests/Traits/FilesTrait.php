<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Traits;

/**
 * Creates the files of a site, and a 'sanitizer' for them.
 */
trait FilesTrait {

  /**
   * Creates files that all have the same content.
   *
   * @param string $dir
   *   The directory.
   * @param list<string> $paths
   *   Paths in the directory.
   * @param string $content
   *   The content.
   */
  protected function createFiles(string $dir, array $paths, string $content = 'real'): void {
    foreach ($paths as $path) {
      $file = $dir . '/' . $path;

      if (!is_dir(dirname($file))) {
        mkdir(dirname($file), 0755, TRUE);
      }

      file_put_contents($file, $content);
    }
  }

  /**
   * Reads every file in a directory, hidden ones included.
   *
   * @param string $dir
   *   The directory.
   *
   * @return array<string, string>
   *   Contents keyed by path, in the order of the paths.
   */
  protected function readFiles(string $dir): array {
    $files = [];

    foreach (is_dir($dir) ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) : [] as $file) {
      if ($file instanceof \SplFileInfo) {
        $files[substr($file->getPathname(), strlen($dir) + 1)] = (string) file_get_contents($file->getPathname());
      }
    }

    ksort($files);

    return $files;
  }

  /**
   * Creates a 'sanitizer' for files that takes the options of the real one.
   *
   * It replaces every file except '.htaccess', and leaves 'css/css_*' out. The
   * replacement has the path that the rules would match. Each call adds its
   * options to 'sanitizer.log'.
   *
   * @param string $path
   *   Path of the program.
   * @param int $exit_code
   *   Its exit code.
   * @param int $cut
   *   Bytes to leave out at the end of the archive.
   * @param string $profile
   *   The only profile that it takes.
   */
  protected function createFilesSanitizer(string $path = 'bin/sanitizer', int $exit_code = 0, int $cut = 0, string $profile = 'site'): void {
    $code = <<<'PHP'
    #!%s
    <?php
    if (array_slice($argv, 1, 3) !== ["export", "files", "--profile=%s"]) {
      exit(9);
    }
    $root = array_pop($argv);
    $options = array_slice($argv, 4);
    file_put_contents(%s, implode(" ", $options) . "\n", FILE_APPEND);
    $is_in_place = $options[0] === "--in-place";
    $excludes = ["css/css_*"];
    foreach ($options as $option) {
      if (str_starts_with($option, "--exclude=")) {
        $excludes = [...$excludes, ...explode(",", substr($option, 10))];
      }
    }
    $archive = "";
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
      $path = substr($file->getPathname(), strlen($root) + 1);
      $is_excluded = array_filter($excludes, static fn(string $exclude): bool => str_ends_with($exclude, "/**") ? fnmatch(substr($exclude, 0, -1), $path) : fnmatch($exclude, $path, FNM_PATHNAME)) !== [];
      if ($file->isLink() || ($is_excluded && !$is_in_place)) {
        continue;
      }
      if ($is_excluded) {
        unlink($file->getPathname());
        continue;
      }
      $content = basename($path) === ".htaccess" ? file_get_contents($file->getPathname()) : "sanitized " . $path;
      if ($is_in_place) {
        file_put_contents($file->getPathname() . ".new", $content);
        rename($file->getPathname() . ".new", $file->getPathname());
        continue;
      }
      $header = pack("a100a8a8a8a12a12a8a1a100a8a247", $path, "0000644", "0000000", "0000000", sprintf("%%011o", strlen($content)), sprintf("%%011o", 1000000000), "        ", "0", "", "ustar  ", "");
      $header = substr_replace($header, sprintf("%%06o\0 ", array_sum(unpack("C*", $header))), 148, 8);
      $archive .= $header . $content . str_repeat("\0", (512 - strlen($content) %% 512) %% 512);
    }
    if (!$is_in_place) {
      $archive .= str_repeat("\0", 1024);
      echo substr($archive, 0, strlen($archive) - %d);
    }
    fwrite(STDERR, "report of sanitizer\n");
    exit(%d);
    PHP;

    file_put_contents($path, sprintf($code, PHP_BINARY, $profile, var_export(self::$tmp . '/sanitizer.log', TRUE), $cut, $exit_code));
    chmod($path, 0755);
  }

  /**
   * Reads the options of each call of the 'sanitizer'.
   *
   * @return list<string>
   *   The options, without the directory.
   */
  protected function getSanitizerCalls(): array {
    $path = self::$tmp . '/sanitizer.log';

    return file_exists($path) ? (file($path, FILE_IGNORE_NEW_LINES) ?: []) : [];
  }

}
