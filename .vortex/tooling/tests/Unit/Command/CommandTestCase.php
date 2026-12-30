<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Application;
use DrevOps\VortexTooling\Tests\Traits\AcquiaStorageTrait;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Base class for tests that run commands in a project directory.
 */
abstract class CommandTestCase extends UnitTestCase {

  use AcquiaStorageTrait;

  /**
   * Working directory to return to after a test.
   */
  protected string $originalDir;

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('VORTEX_');
    self::envUnsetPrefix('AH_');
    self::envSet('AH_SITE_GROUP', 'mysite');
    self::setAcquiaStorage(self::$tmp . '/gfs');
    self::envUnset('CI');
    // Hides the repository of the CI job that runs the tests.
    self::envUnsetMultiple(['GITHUB_EVENT_PATH', 'GITHUB_REPOSITORY', 'GITHUB_SERVER_URL', 'CIRCLE_REPOSITORY_URL']);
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
    self::setAcquiaStorage();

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
   * It writes the arguments of each call to 'docker.log' as a JSON line. Its
   * images are in 'docker.json': the ones on this machine under 'local', the
   * ones in registries under 'remote', and the one that the database container
   * runs under 'running'. A command in the 'fail' list fails. Copying into the
   * container only exits with 'TEST_CP_EXIT_CODE'. The project's configuration
   * is in 'compose.json'. A build from the standard input saves that input to
   * 'build.json', its variables to 'build-env.json' and its login to
   * 'build-config.json'. The containers of the site have the descriptions under
   * 'containers', and one that 'docker run' starts keeps its database in
   * 'spare.json'. A test of an image export describes the database container
   * under 'container' instead, with its 'data' directory.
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
    if ((array_slice($arguments, 0, 2) !== ["compose", "exec"] || in_array($arguments[3], ["database", "database2"], TRUE)) && array_slice($arguments, 0, 2) !== ["compose", "cp"]) {
      $state = json_decode(file_get_contents("docker.json"), TRUE) + ["local" => [], "remote" => [], "running" => NULL, "container" => NULL, "fail" => []];
      if ($arguments[0] === "--config") {
        copy($arguments[1] . "/config.json", "docker-config.json");
        $arguments = array_slice($arguments, 2);
      }
      $command = implode(" ", array_slice($arguments, 0, in_array($arguments[0], ["commit", "create", "pull", "push", "rm", "tag"], TRUE) ? 1 : 2));
      $name = end($arguments);
      foreach ($state["fail"] as $failing) {
        if (str_starts_with(implode(" ", $arguments), $failing)) {
          fwrite(STDERR, "denied: " . $failing . "\n");
          exit(7);
        }
      }
      if ($command === "image inspect") {
        $image = $state["local"][$name] ?? NULL;
        if ($image !== NULL && in_array("--format", $arguments, TRUE)) {
          echo json_encode(in_array("{{json .Config}}", $arguments, TRUE) ? ["Env" => $image["env"] ?? [], "Labels" => $image["labels"] ?? NULL] : $image["layers"] ?? []);
          exit(0);
        }
        if ($image === NULL) {
          echo "[]\n";
          fwrite(STDERR, "Error response from daemon: No such image: " . $name . "\n");
          exit(1);
        }
        $repository = preg_replace("/[:@][^\/]*$/", "", $name);
        echo json_encode([["Id" => $image["digest"], "RepoDigests" => [$repository . "@" . $image["digest"]], "Config" => ["Labels" => isset($image["copy"]) ? ["vortex.copy" => $image["copy"]] : NULL], "Metadata" => ["LastTagTime" => $image["time"] ?? "0001-01-01T00:00:00Z"]]]);
      }
      elseif ($command === "image ls") {
        echo implode("\n", array_map(static fn(string $key): string => str_replace("docker.io/", "", $key), array_keys($state["local"]))) . "\n<none>:<none>\n";
      }
      elseif ($command === "compose ps") {
        echo match (TRUE) {
          $state["container"] !== NULL => "abc123\n",
          isset($state["containers"][$name]) => $name . "-id\n",
          default => "",
        };
      }
      elseif ($command === "container inspect") {
        echo json_encode([$state["container"] ?? $state["containers"][substr($name, 0, -3)]]);
      }
      elseif ($command === "compose exec") {
        echo str_contains($name, "@@datadir") ? ($state["container"]["data"] ?? "/home/db-data/") . "\n" : "";
      }
      elseif ($command === "commit") {
        $label = preg_match('/^LABEL vortex\.copy="(.*)"$/D', $arguments[2] ?? "", $matches) ? $matches[1] : NULL;
        $source = $state["created"][$arguments[count($arguments) - 2]] ?? NULL;
        $state["local"][$name] = ["digest" => "sha256:" . hash("sha256", uniqid()), "copy" => $label ?? $state["local"][$source]["copy"]];
      }
      elseif ($command === "create") {
        isset($state["local"][$name]) || exit(1);
        $state["created"][$arguments[1] === "--name" ? $arguments[2] : "def456"] = $name;
        echo "def456\n";
      }
      elseif ($command === "rm") {
        unset($state["created"][$name]);
        if (($state["created"] ?? []) === []) {
          unset($state["created"]);
        }
        if ($arguments[1] === "--force" && file_exists("spare.json")) {
          unlink("spare.json");
        }
      }
      elseif ($command === "push") {
        $state["remote"][$name] = $state["local"][$name] ?? exit(1);
      }
      elseif ($command === "buildx imagetools" && $arguments[2] === "create") {
        $state["remote"][$arguments[(int) array_search("--tag", $arguments, TRUE) + 1]] = $state["remote"][$name] ?? exit(1);
      }
      elseif ($command === "buildx imagetools") {
        [$repository, $digest] = explode("@", $name) + [1 => NULL];
        $matches = array_filter($state["remote"], static fn(array $image, string $key): bool => $key === $name || ($image["digest"] === $digest && str_starts_with($key, $repository . ":")), ARRAY_FILTER_USE_BOTH);
        $image = reset($matches) ?: NULL;
        if ($image === NULL) {
          fwrite(STDERR, "ERROR: " . $name . ": not found\n");
          exit(1);
        }
        $config = ["created" => $image["time"] ?? "2026-12-25T02:00:00.123456789Z", "config" => ["Labels" => isset($image["copy"]) ? ["vortex.copy" => $image["copy"]] : NULL]];
        echo json_encode(["name" => $name, "manifest" => ["digest" => $image["digest"]], "image" => ($image["platforms"] ?? 1) === 1 ? $config : ["linux/amd64" => $config, "linux/arm64" => $config]]);
      }
      elseif ($command === "pull") {
        [$repository, $digest] = explode("@", $name) + [1 => NULL];
        foreach ($state["remote"] as $remote_name => $image) {
          if ($remote_name === $name || ($digest === $image["digest"] && str_starts_with($remote_name, $repository . ":"))) {
            $state["local"][$name] = array_diff_key($image, ["time" => 0]);
          }
        }
        isset($state["local"][$name]) || exit(1);
      }
      elseif ($command === "tag") {
        $image = $state["local"][$arguments[1]] ?? exit(1);
        // The containerd store keeps the time of a tag that does not change.
        if (($state["local"][$name]["digest"] ?? "") !== $image["digest"]) {
          $state["local"][$name] = ["time" => gmdate("Y-m-d\TH:i:s") . ".123456789Z"] + $image;
        }
      }
      elseif ($command === "image rm") {
        if (!isset($state["local"][$name])) {
          fwrite(STDERR, "Error response from daemon: No such image: " . $name . "\n");
          exit(1);
        }
        unset($state["local"][$name]);
      }
      elseif ($command === "network create") {
        $state["networks"][$name] = [];
      }
      elseif ($command === "network connect") {
        $state["networks"][$arguments[2]][] = $name;
      }
      elseif ($command === "network disconnect") {
        $state["networks"][$arguments[3]] = [];
      }
      elseif ($command === "network rm") {
        unset($state["networks"][$name]);
      }
      elseif ($command === "compose up") {
        $image = getenv($name === "database2" ? "VORTEX_DB2_IMAGE" : "VORTEX_DB_IMAGE");
        $state["running"] = $state["local"][$image . (str_contains(basename($image), ":") ? "" : ":latest")]["digest"] ?? NULL;
        if (file_exists("image-site.json")) {
          copy("image-site.json", "site.json");
        }
      }
      elseif ($command === "compose config") {
        echo file_get_contents("compose.json");
      }
      elseif ($command === "compose --project-directory") {
        file_put_contents("build.json", stream_get_contents(STDIN));
        file_put_contents("build-env.json", json_encode(getenv()));
        getenv("DOCKER_CONFIG") && copy(getenv("DOCKER_CONFIG") . "/config.json", "build-config.json");
      }
      elseif ($command === "run --detach") {
        $state["variables"] = array_intersect_key(getenv(), array_flip(preg_grep("/^(MARIADB|MYSQL)_/", $arguments)));
        file_put_contents("spare.json", json_encode(["tables" => ["from_image"], "copy" => NULL]));
      }
      elseif (!in_array($command, ["compose build", "compose rm"], TRUE)) {
        fwrite(STDERR, "unknown command: " . $command . "\n");
        exit(9);
      }
      file_put_contents("docker.json", json_encode($state));
      exit(0);
    }
    $service = (int) array_search("cli", $arguments, TRUE);
    $passed = array_filter(array_slice($arguments, 3, $service - 3), static fn(string $argument): bool => $argument !== "-e");
    parse_str(implode("&", preg_grep("/=/", $passed)), $values);
    $environment = $values + array_intersect_key(getenv(), array_flip($passed)) + json_decode(%s, TRUE);
    exit(proc_close(proc_open(array_slice($arguments, $service + 1), [1 => STDOUT, 2 => STDERR], $pipes, NULL, $environment)));
    PHP;

    file_put_contents('bin/docker', sprintf($script, PHP_BINARY, var_export(json_encode($environment, JSON_THROW_ON_ERROR), TRUE)));
    chmod('bin/docker', 0755);
    file_put_contents('docker.json', '{}');
  }

  /**
   * Creates a Docker client with images.
   *
   * @param array<string, array<mixed>> $images
   *   The images, keyed by where they are and by full name. An image has a
   *   'digest', and optionally a 'copy' and a 'time'.
   */
  protected function createDockerWithImages(array $images = []): void {
    $this->createDocker(['PATH' => self::$tmp . '/bin']);
    file_put_contents('docker.json', json_encode((object) $images, JSON_THROW_ON_ERROR));
  }

  /**
   * Creates programs that record their calls and give prepared responses.
   *
   * Errors are printed without line breaks, so tests can look for them.
   *
   * @param list<string> $names
   *   Names of programs to put on the PATH, or paths of programs.
   * @param array<string, array{0?: string, 1?: int, 2?: int, 3?: string}> $responses
   *   The output, the exit code, the microseconds that the program runs for
   *   and the error output, keyed by command line as in getCalls(). A key that ends with '*'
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
    [$output, $exit_code, $time, $error] = ($responses[$call] ?? reset($matches) ?: []) + ["", 0, 0, ""];
    echo $output;
    fwrite(STDERR, $error);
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
   * Gets the calls of the Docker client that do not run a site's command.
   *
   * @return list<string>
   *   The command lines, with 'DIR' for a directory of a configuration.
   */
  protected function getImageCalls(): array {
    $calls = array_map(static fn(array $call): string => implode(' ', array_filter($call, is_string(...))), $this->getDockerCalls());
    $calls = array_filter($calls, static fn(string $call): bool => preg_match('/^compose (exec|cp) /', $call) !== 1);

    return array_values(array_map(static fn(string $call): string => (string) preg_replace('/^--config \S+/', '--config DIR', $call), $calls));
  }

  /**
   * Reads the images of the Docker client.
   *
   * @return array<mixed>
   *   The images, as in createDocker().
   */
  protected function readImages(): array {
    return (array) json_decode((string) file_get_contents('docker.json'), TRUE, flags: JSON_THROW_ON_ERROR);
  }

  /**
   * Reads what the Docker client knows about an image on this machine.
   *
   * @param string $name
   *   The full name.
   *
   * @return array<string>
   *   The text values, keyed as in createDockerWithImages().
   */
  protected function readLocalImage(string $name): array {
    $local = (array) ($this->readImages()['local'] ?? []);

    return array_filter((array) ($local[$name] ?? []), is_string(...));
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
