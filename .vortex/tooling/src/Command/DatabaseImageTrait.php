<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\DockerImages;
use Symfony\Component\Process\Process;

/**
 * Reads database images, and runs the database container from one.
 */
trait DatabaseImageTrait {

  /**
   * Compose service of the database.
   */
  const DATABASE_SERVICE = 'database';

  /**
   * Seconds that the database has to start in.
   */
  const DATABASE_TIMEOUT = 120;

  /**
   * Directory for a temporary registry login.
   */
  const LOGIN_DIR = '.artifacts/tmp';

  /**
   * Whether the last load got as far as dropping the tables.
   */
  protected bool $hasDroppedTables = FALSE;

  /**
   * Creates the object that reads and changes database images.
   *
   * @return \DrevOps\VortexTooling\DockerImages
   *   The images.
   */
  protected function createImages(): DockerImages {
    return new DockerImages($this->capture(...), $this->runTool(...));
  }

  /**
   * Runs a program on this machine and prints its output.
   *
   * @param list<string> $command_line
   *   The program and its arguments.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function runTool(array $command_line): Process {
    return $this->runProcess($command_line, $this->variables->all());
  }

  /**
   * Replaces the database container and its volume with new ones.
   *
   * The new container starts from the image that its variable names.
   */
  protected function recreateDatabase(): void {
    $this->hasDroppedTables = FALSE;

    // The default builder uses the images on this machine.
    // Another one can read the tag in the registry, where it can have moved.
    // The build comes first, so that a failed one leaves the old container.
    foreach ([['build', '--builder', 'default'], ['rm', '--force', '--stop', '--volumes'], ['up', '--detach']] as $arguments) {
      $process = $this->runTool(['docker', 'compose', ...$arguments, $this->dataset->getService()]);

      if (!$process->isSuccessful()) {
        throw new \RuntimeException(sprintf('"docker compose %s" failed with exit code %d.', $arguments[0], $process->getExitCode()));
      }

      $this->hasDroppedTables = $this->hasDroppedTables || $arguments[0] === 'rm';
    }

    $start = hrtime(TRUE);

    while (!$this->isDatabaseReady()) {
      if (hrtime(TRUE) - $start >= static::DATABASE_TIMEOUT * 1e9) {
        throw new \RuntimeException(sprintf('The database did not start in %d seconds. Run "docker compose logs %s" to see why.', static::DATABASE_TIMEOUT, $this->dataset->getService()));
      }

      $this->waitForDatabase();
    }
  }

  /**
   * Checks whether the site can use its database.
   *
   * @return bool
   *   TRUE if a query succeeds.
   */
  protected function isDatabaseReady(): bool {
    return $this->captureDrush('sql:query', 'SELECT 1')->isSuccessful();
  }

  /**
   * Waits before the database is checked again.
   */
  protected function waitForDatabase(): void {
    sleep(1);
  }

}
