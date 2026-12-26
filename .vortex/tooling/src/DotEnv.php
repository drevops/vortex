<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Parses '.env' files.
 */
class DotEnv {

  /**
   * Reads the variables of a file without changing the environment.
   *
   * @param string $file
   *   Path to the file.
   *
   * @return array<string, string>
   *   Values keyed by variable name, or an empty array if there is no file.
   */
  public static function parse(string $file): array {
    $lines = file_exists($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    $values = [];

    foreach ($lines ?: [] as $line) {
      if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
        continue;
      }

      [$name, $value] = explode('=', $line, 2);
      $name = (string) preg_replace('/^export\s+/', '', trim($name));
      $value = trim($value);

      if (preg_match('/^(["\'])(.*)\1$/s', $value, $matches) === 1) {
        $value = $matches[2];
      }

      $values[$name] = $value;
    }

    return $values;
  }

}
