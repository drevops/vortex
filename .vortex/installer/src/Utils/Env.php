<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Utils;

class Env {

  const TRUE = 'true';

  const FALSE = 'false';

  const NULL = 'null';

  /**
   * Reliable wrapper to work with environment values.
   */
  public static function get(string $name, mixed $default = NULL): mixed {
    $vars = getenv();

    return $vars[$name] ?? $default;
  }

  public static function put(string $name, string $value): void {
    putenv($name . '=' . $value);
  }

  public static function getFromDotenv(string $name, string $dir): ?string {
    // Environment variables always take precedence.
    $env_value = self::get($name);
    if ($env_value !== NULL) {
      return $env_value;
    }

    $file = $dir . '/.env';
    if (!File::isReadable($file)) {
      return NULL;
    }

    $parsed = self::parseDotenv($file);

    return $parsed !== [] ? ($parsed[$name] ?? NULL) : NULL;
  }

  /**
   * Get a value from the environment or the '.env' file, as written.
   *
   * Only the variable's own line is read, so INI keywords such as 'off' stay
   * strings and other values in the file cannot affect the result.
   *
   * @param string $name
   *   Variable name.
   * @param string $dir
   *   Directory with the '.env' file.
   *
   * @return string|null
   *   The value without its outer quotes, or NULL when it is not set.
   */
  public static function getRawFromDotenv(string $name, string $dir): ?string {
    // Environment variables always take precedence.
    $env_value = self::get($name);
    if ($env_value !== NULL) {
      return $env_value;
    }

    $file = $dir . '/.env';
    if (!File::isReadable($file)) {
      return NULL;
    }

    if (!preg_match_all('/^' . preg_quote($name, '/') . '=(.*)$/m', File::read($file), $matches)) {
      return NULL;
    }

    // The last assignment wins, as it does in a shell.
    $value = trim((string) end($matches[1]));

    // A quoted value ends at its closing quote, so a trailing comment is not
    // part of it.
    if (preg_match('/^(["\'])(.*?)\1/', $value, $quoted)) {
      return $quoted[2];
    }

    return trim((string) preg_replace('/\s+#.*$/', '', $value));
  }

  /**
   * Load values from .env file into current runtime.
   *
   * @param string $filename
   *   Filename to load.
   * @param bool $override_existing
   *   Override existing values.
   */
  public static function putFromDotenv(string $filename = '.env', bool $override_existing = FALSE): void {
    $values = self::parseDotenv($filename);

    foreach ($values as $var => $value) {
      if (!self::get($var) || $override_existing) {
        putenv($var . '=' . $value);
      }
    }

    $GLOBALS['_ENV'] ??= [];
    $GLOBALS['_SERVER'] ??= [];

    if ($override_existing) {
      $GLOBALS['_ENV'] = $values + $GLOBALS['_ENV'];
      $GLOBALS['_SERVER'] = $values + $GLOBALS['_SERVER'];
    }
    else {
      $GLOBALS['_ENV'] += $values;
      $GLOBALS['_SERVER'] += $values;
    }
  }

  /**
   * Parse .env file.
   *
   * @param string $filename
   *   Filename to parse.
   *
   * @return array<string,string>
   *   Array of parsed values, key is the variable name.
   */
  public static function parseDotenv(string $filename = '.env'): array {
    if (!File::isReadable($filename)) {
      return [];
    }

    $contents = File::read($filename);

    // Replace all # not inside quotes.
    $contents = preg_replace('/#(?=(?:(?:[^"]*"){2})*[^"]*$)/', ';', $contents);

    set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$errors): bool {
      $errors[] = [
        'errno' => $errno,
        'message' => $errstr,
        'file' => $errfile,
        'line' => $errline,
      ];

      return TRUE;
    });

    $result = parse_ini_string((string) $contents);

    restore_error_handler();

    if ($result === FALSE) {
      $message = array_reduce($errors ?? [], fn(string $carry, array $error): string => $carry . $error['message'] . PHP_EOL, '');

      throw new \RuntimeException(sprintf('Unable to parse file "%s": %s.', $filename, $message));
    }

    return $result;
  }

  /**
   * Set value in .env file.
   *
   * @param string $name
   *   Variable name.
   * @param string|null $value
   *   Value to set. If null, the variable will be removed if present,
   *   or added with just '=' if not present.
   * @param string $filename
   *   Filename to write to.
   * @param bool $enabled
   *   If TRUE, the variable will be written normally (e.g., VAR=value).
   *   If FALSE, the variable will be written as commented
   *   out (e.g., # VAR=value).
   *   Default is TRUE.
   *
   * @return array<string,string>
   *   Array of parsed values after modification.
   */
  public static function writeValueDotenv(string $name, ?string $value = NULL, string $filename = '.env', bool $enabled = TRUE): array {
    if (!File::isReadable($filename)) {
      throw new \RuntimeException(sprintf('File "%s" is not readable.', $filename));
    }

    $contents = File::read($filename);

    // Pattern to match the variable name and its value, including multiline
    // quoted values. Matches both normal and commented-out variables.
    $pattern = '/^#?\s*(' . preg_quote($name, '/') . ')=("(?:[^"\\\\]|\\\\.)*"|[^\r\n]*)/m';

    if ($value === NULL) {
      if (preg_match($pattern, $contents)) {
        $contents = preg_replace($pattern, '', $contents);
        // Clean up any double newlines that might result from removal.
        $contents = preg_replace('/\n\n+/', "\n\n", (string) $contents);
      }
      else {
        if (!str_ends_with($contents, "\n")) {
          $contents .= "\n";
        }
        $prefix = $enabled ? '' : '# ';
        $contents .= $prefix . $name . "=\n";
      }
    }
    else {
      $new_value = self::formatValueForDotenv($value);
      $prefix = $enabled ? '' : '# ';
      $replacement = $prefix . '$1=' . $new_value;

      if (preg_match($pattern, $contents)) {
        $contents = preg_replace($pattern, $replacement, $contents);
      }
      else {
        if (!str_ends_with($contents, "\n")) {
          $contents .= "\n";
        }
        $contents .= $prefix . $name . '=' . $new_value . "\n";
      }
    }

    File::dump($filename, $contents);

    return self::parseDotenv($filename);
  }

  /**
   * Format a value for .env file with proper quoting.
   *
   * @param string $value
   *   The value to format.
   *
   * @return string
   *   The formatted value with quotes if needed.
   */
  protected static function formatValueForDotenv(string $value): string {
    if (preg_match('/[\s#$!;&|><*?(){}[\]`\'"]/', $value)) {
      $escaped = str_replace('\\', '\\\\', $value);
      $escaped = str_replace('"', '\\"', $escaped);
      return '"' . $escaped . '"';
    }

    return $value;
  }

  public static function toValue(string $value): mixed {
    if (str_contains($value, ',')) {
      return Converter::fromList($value);
    }

    if (is_numeric($value)) {
      return (int) $value;
    }

    if ($value === self::TRUE) {
      return TRUE;
    }

    if ($value === self::FALSE) {
      return FALSE;
    }

    if ($value === self::NULL) {
      return NULL;
    }

    return $value;
  }

}
