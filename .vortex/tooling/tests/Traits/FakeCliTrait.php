<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Traits;

/**
 * Creates executables that record their calls and give prepared responses.
 *
 * They work in the current directory.
 */
trait FakeCliTrait {

  /**
   * Creates an executable.
   *
   * @param string $path
   *   Path of the executable.
   * @param array<mixed>|string ...$responses
   *   The responses, in order. An array is printed as JSON, and a string goes
   *   to the error output of a failed run. The last one is repeated.
   */
  protected function createFakeCli(string $path, array|string ...$responses): void {
    $script = <<<'PHP'
    $arguments = array_slice($argv, 1);
    $file = in_array("--config-file", $arguments, TRUE) ? $arguments[array_search("--config-file", $arguments, TRUE) + 1] : NULL;
    $directory = $file === NULL ? getenv("ACLI_HOME") : dirname($file);
    $call = [
      "arguments" => $arguments,
      "directory" => $directory,
      "mode" => is_dir((string) $directory) ? decoct(fileperms($directory) & 0777) : NULL,
      "configuration" => $file === NULL ? NULL : file_get_contents($file),
      "environment" => array_filter(getenv(), static fn(string $name): bool => preg_match("/^(ACLI_|XDG_CACHE_HOME)/", $name) === 1, ARRAY_FILTER_USE_KEY),
    ];
    file_put_contents("cli.log", json_encode($call) . "\n", FILE_APPEND);

    if ($file !== NULL && in_array("add", $arguments, TRUE)) {
      file_put_contents($file, "configured");
      exit(0);
    }

    $responses = json_decode(file_get_contents(%s), TRUE);
    $response = $responses[0] ?? [];
    file_put_contents(%1$s, json_encode(count($responses) > 1 ? array_slice($responses, 1) : $responses));

    if (is_string($response)) {
      fwrite(STDERR, $response);
      exit(3);
    }

    print json_encode($response, JSON_UNESCAPED_SLASHES);
    PHP;

    file_put_contents($path . '.json', json_encode(array_values($responses), JSON_THROW_ON_ERROR));
    $this->createProgram($path, sprintf($script, var_export(realpath($path . '.json'), TRUE)));
  }

  /**
   * Gets the calls of every executable.
   *
   * @return list<array{arguments: list<string>, directory: string, mode: string, configuration: string|null, environment: array<string, string>}>
   *   The calls, in order.
   */
  protected function getCliCalls(): array {
    $lines = file_exists('cli.log') ? file('cli.log', FILE_IGNORE_NEW_LINES) : [];

    // @phpstan-ignore return.type
    return array_map(static fn(string $line): mixed => json_decode($line, TRUE, flags: JSON_THROW_ON_ERROR), $lines ?: []);
  }

}
