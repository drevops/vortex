<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\VortexTooling\Decision\Location;
use Symfony\Component\Process\ExecutableFinder;

/**
 * The 'cli' container, where Drush and other tools of the site run.
 *
 * The container receives finished commands and the values in use, so nothing
 * in it reads the settings or asks for an approval again.
 */
class Container {

  /**
   * The Compose service of the container.
   */
  const SERVICE = 'cli';

  /**
   * Variables of the shell that the site's tools use.
   */
  const PASSED = '/^(?:(?:DRUPAL|ENVIRONMENT|VORTEX)_\w+|LOCALDEV_URL)$/D';

  /**
   * Variables whose values differ between the host and the container.
   */
  const NOT_PASSED = '/^(?:DATABASE\d*_\w+|HOME|PATH|TMPDIR)$/D';

  /**
   * Host of the database to use, or an empty string for the site's own.
   */
  protected string $databaseHost = '';

  /**
   * Variable that the project's settings read the host from.
   */
  protected string $databaseHostVariable = 'DATABASE_HOST';

  /**
   * More variables to pass, which are the login of the database.
   *
   * @var list<string>
   */
  protected array $databaseVariables = [];

  /**
   * Constructs the container.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables of the place where the application runs.
   */
  public function __construct(protected Variables $variables) {}

  /**
   * Checks whether Docker can be used here.
   *
   * @return bool
   *   TRUE on the host. FALSE inside the container and on hosting.
   */
  public function hasDocker(): bool {
    if (Location::detect($this->variables->all())->isHosting()) {
      return FALSE;
    }

    return (new ExecutableFinder())->find('docker') !== NULL;
  }

  /**
   * Creates a copy whose commands use a database on another host.
   *
   * It has an effect only with Docker, and only when the project's settings
   * read the host from the variable.
   *
   * @param string $host
   *   The host.
   * @param list<string> $variables
   *   Names of variables that replace the ones of the container, such as
   *   'DATABASE_NAME'. Without them the name, the user and the password stay
   *   the same. The commands have to run with their values as environment.
   * @param string $host_variable
   *   The variable with the host.
   *
   * @return self
   *   The copy.
   */
  public function withDatabaseHost(string $host, array $variables = [], string $host_variable = 'DATABASE_HOST'): self {
    $container = clone $this;
    $container->databaseHost = $host;
    $container->databaseVariables = $variables;
    $container->databaseHostVariable = $host_variable;

    return $container;
  }

  /**
   * Prepares a command to run in the container.
   *
   * @param list<string> $command
   *   The command and its arguments. Paths are relative to the project's root
   *   directory.
   * @param list<string> $variables
   *   Names of more variables to pass. The command has to run with their values
   *   as environment.
   *
   * @return list<string>
   *   The command that enters the container, or the same command when there is
   *   no container to enter. It has to run with the variables in use as its
   *   environment.
   */
  public function wrap(array $command, array $variables = []): array {
    if (!$this->hasDocker()) {
      return $command;
    }

    $options = [];

    // Only the names, because other users can see a process's arguments.
    foreach ([...$this->findPassed(), ...$this->databaseVariables, ...$variables] as $name) {
      array_push($options, '-e', $name);
    }

    if ($this->databaseHost !== '') {
      array_push($options, '-e', $this->databaseHostVariable . '=' . $this->databaseHost);
    }

    return ['docker', 'compose', 'exec', '-T', ...$options, self::SERVICE, ...$command];
  }

  /**
   * Gets the command that copies a file into the container.
   *
   * @param string $path
   *   The path on the host. A link is followed.
   * @param string $target
   *   The absolute path in the container.
   *
   * @return list<string>
   *   The command. It has to run with the variables in use as its environment.
   */
  public function getCopyCommand(string $path, string $target): array {
    return ['docker', 'compose', 'cp', '-L', $path, self::SERVICE . ':' . $target];
  }

  /**
   * Finds the variables that the container receives from the host.
   *
   * @return list<string>
   *   The variable names, sorted.
   */
  protected function findPassed(): array {
    $files = $this->variables->files();
    $names = [];

    foreach (array_keys($this->variables->all()) as $name) {
      // PHP turns an array key such as '1' into a number.
      $name = (string) $name;
      $is_used = array_key_exists($name, $files) || preg_match(self::PASSED, $name) === 1;

      if ($is_used && preg_match('/^[A-Za-z_]\w*$/D', $name) === 1 && preg_match(self::NOT_PASSED, $name) !== 1) {
        $names[] = $name;
      }
    }

    sort($names, SORT_STRING);

    return $names;
  }

}
