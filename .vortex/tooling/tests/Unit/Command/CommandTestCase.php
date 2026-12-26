<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Application;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Base class for tests that run commands in a project directory.
 */
abstract class CommandTestCase extends UnitTestCase {

  /**
   * Working directory to return to after a test.
   */
  protected string $originalDir;

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('VORTEX_');
    self::envUnsetPrefix('AH_');
    self::envUnset('CI');
    // Hides the Docker of the machine that runs the tests. The project's
    // scripts need the other 2 programs.
    mkdir(self::$tmp . '/bin');
    symlink((string) (new ExecutableFinder())->find('bash'), self::$tmp . '/bin/bash');
    symlink(PHP_BINARY, self::$tmp . '/bin/php');
    self::envSet('PATH', self::$tmp . '/bin');

    $this->originalDir = (string) getcwd();
    chdir(self::$tmp);
  }

  protected function tearDown(): void {
    chdir($this->originalDir);

    parent::tearDown();
  }

  /**
   * Runs a command of the application.
   *
   * @param array<string, mixed> $input
   *   The input, with the command name under 'command'.
   * @param \Symfony\Component\Console\Command\Command ...$commands
   *   Commands to add to the application.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function runCommand(array $input, Command ...$commands): ApplicationTester {
    $application = new Application();
    $application->setAutoExit(FALSE);
    $application->addCommands($commands);

    $tester = new ApplicationTester($application);
    $tester->run($input, ['capture_stderr_separately' => TRUE, 'decorated' => FALSE]);

    return $tester;
  }

  /**
   * Creates a Docker client that runs commands in a separate environment.
   *
   * It writes the arguments of each call to 'docker.log' as a JSON line.
   * Copying into the container only exits with 'TEST_CP_EXIT_CODE'.
   *
   * @param array<string, string> $environment
   *   Variables of the container, keyed by name.
   */
  protected function createDocker(array $environment = []): void {
    $script = <<<'PHP'
    #!%s
    <?php
    $arguments = array_slice($argv, 1);
    file_put_contents("docker.log", json_encode($arguments) . "\n", FILE_APPEND);
    if ($arguments[1] === "cp") {
      exit((int) getenv("TEST_CP_EXIT_CODE"));
    }
    // The path in the container does not exist here.
    $arguments = str_replace("/usr/local/bin/vortex-sanitizer", getcwd() . "/bin/sanitizer", $arguments);
    $service = (int) array_search("cli", $arguments, TRUE);
    $passed = array_filter(array_slice($arguments, 3, $service - 3), static fn(string $argument): bool => $argument !== "-e");
    $environment = array_intersect_key(getenv(), array_flip($passed)) + json_decode(%s, TRUE);
    exit(proc_close(proc_open(array_slice($arguments, $service + 1), [1 => STDOUT, 2 => STDERR], $pipes, NULL, $environment)));
    PHP;

    file_put_contents('bin/docker', sprintf($script, PHP_BINARY, var_export(json_encode($environment, JSON_THROW_ON_ERROR), TRUE)));
    chmod('bin/docker', 0755);
  }

  /**
   * Creates programs that record their calls and give prepared responses.
   *
   * Errors are printed without line breaks, so tests can look for them.
   *
   * @param list<string> $names
   *   Names of programs to put on the PATH, or paths of programs.
   * @param array<string, array{0?: string, 1?: int, 2?: int}> $responses
   *   The output, the exit code and the microseconds that the program runs
   *   for, keyed by command line as in getCalls(). A key that ends with '*'
   *   matches every command line that starts with the rest of it. Other calls
   *   print nothing and succeed.
   */
  protected function createPrograms(array $names, array $responses = []): void {
    $script = <<<'PHP'
    #!%s
    <?php
    $call = implode(" ", [basename($argv[0]), ...array_slice($argv, 1)]);
    $input = stream_get_contents(STDIN);
    $call .= $input === "" ? "" : " < " . $input;
    file_put_contents(%s, json_encode($call) . "\n", FILE_APPEND | LOCK_EX);
    $responses = json_decode(%s, TRUE);
    $matches = array_filter($responses, static fn($key): bool => $key === $call || (str_ends_with($key, "*") && str_starts_with($call, substr($key, 0, -1))), ARRAY_FILTER_USE_KEY);
    [$output, $exit_code, $time] = ($responses[$call] ?? reset($matches) ?: []) + ["", 0, 0];
    echo $output;
    usleep($time);
    exit($exit_code);
    PHP;

    $content = sprintf($script, PHP_BINARY, var_export(self::$tmp . '/calls.log', TRUE), var_export(json_encode($responses, JSON_THROW_ON_ERROR), TRUE));

    foreach ($names as $name) {
      $path = str_contains($name, '/') ? $name : self::$tmp . '/bin/' . $name;

      if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0755, TRUE);
      }

      file_put_contents($path, $content);
      chmod($path, 0755);
    }

    self::envSet('COLUMNS', '1000');
  }

  /**
   * Gets the calls of the programs that createPrograms() created.
   *
   * @return list<string>
   *   The command lines, each with its standard input after ' < '.
   */
  protected function getCalls(): array {
    $lines = file_exists(self::$tmp . '/calls.log') ? file(self::$tmp . '/calls.log', FILE_IGNORE_NEW_LINES) : [];

    return array_map(static function (string $line): string {
      $call = json_decode($line, FALSE, flags: JSON_THROW_ON_ERROR);

      return is_string($call) ? $call : '';
    }, $lines ?: []);
  }

  /**
   * Gets the calls of the Docker client.
   *
   * @return list<array<mixed>>
   *   The arguments of each call.
   */
  protected function getDockerCalls(): array {
    $lines = file_exists('docker.log') ? file('docker.log', FILE_IGNORE_NEW_LINES) : [];

    return array_map(static fn(string $line): array => (array) json_decode($line, TRUE, flags: JSON_THROW_ON_ERROR), $lines ?: []);
  }

}
