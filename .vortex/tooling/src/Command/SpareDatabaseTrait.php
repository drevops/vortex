<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

/**
 * Sanitizes a dump in a database container that exists only for that.
 *
 * The site's own database is never changed.
 */
trait SpareDatabaseTrait {

  use DumpLoaderTrait;
  use SanitizedDumpTrait;

  /**
   * Beginning of the name of a spare database container.
   */
  const SPARE_PREFIX = 'vortex-spare-';

  /**
   * Seconds that the spare database has to start in.
   */
  const SPARE_TIMEOUT = 120;

  /**
   * Compose service whose image the spare database runs.
   */
  const SPARE_SERVICE = 'database';

  /**
   * Sanitizes a dump.
   *
   * @param string $source
   *   Path of the dump with real data.
   * @param string $target
   *   Path to write the sanitized dump to.
   */
  protected function sanitizeDump(string $source, string $target): void {
    $options = $this->findClientOptions();
    $name = self::SPARE_PREFIX . bin2hex(random_bytes(8));
    $container = $this->container;

    try {
      $this->printNote('Starting the spare database ' . $name);
      $this->startSpareDatabase($name);
      $this->container = $container->withDatabaseHost($name);
      $this->waitForSpareDatabase($name);

      $process = $this->replaceTables($source, '', $options);

      if (!$process->isSuccessful()) {
        throw new \RuntimeException(sprintf('Loading the dump into the spare database failed with exit code %d.', $process->getExitCode()));
      }

      if (!$this->hasTables()) {
        throw new \RuntimeException('The dump has no tables.');
      }

      $this->writeSanitizedDump($target);
    }
    finally {
      $this->container = $container;
      $this->removeSpareDatabase($name);
    }
  }

  /**
   * Starts the spare database.
   *
   * Docker runs it without Compose, because Compose would add the volumes of
   * the service, and one of them can hold the site's database.
   *
   * @param string $name
   *   Name of the container, which is also its host name.
   */
  protected function startSpareDatabase(string $name): void {
    $database = $this->inspectService(self::SPARE_SERVICE);
    $networks = array_intersect($database['networks'], $this->inspectService($this->container::SERVICE)['networks']);

    if ($networks === []) {
      throw new \RuntimeException(sprintf('The containers "%s" and "%s" have no network in common.', self::SPARE_SERVICE, $this->container::SERVICE));
    }

    $command = ['docker', 'run', '--detach', '--rm'];
    array_push($command, '--name', $name, '--hostname', $name, '--network', reset($networks));

    if ($database['user'] !== '') {
      array_push($command, '--user', $database['user']);
    }

    // Only the names, because other users can see a process's arguments.
    foreach (array_keys($database['environment']) as $variable) {
      array_push($command, '--env', $variable);
    }

    $process = $this->runProcess([...$command, $database['image']], $database['environment'] + $this->variables->all(), is_quiet: TRUE);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('The spare database did not start: Docker failed with exit code %d.', $process->getExitCode()));
    }
  }

  /**
   * Finds out how the container of a Compose service runs.
   *
   * @param string $service
   *   The service.
   *
   * @return array{image: string, user: string, networks: list<string>, environment: array<string, string>}
   *   The ID of the image, the user, the names of the networks, and the
   *   variables that set up a database.
   */
  protected function inspectService(string $service): array {
    $id = trim($this->capture(['docker', 'compose', 'ps', '--quiet', $service])->getOutput());

    if ($id === '') {
      throw new \RuntimeException(sprintf('The container "%s" is not running. Start the site\'s containers with "ahoy up" first.', $service));
    }

    // A service with several containers prints several IDs.
    $containers = json_decode($this->capture(['docker', 'container', 'inspect', explode("\n", $id)[0]])->getOutput(), TRUE);
    $data = is_array($containers) && is_array($containers[0] ?? NULL) ? $containers[0] : [];
    $config = is_array($data['Config'] ?? NULL) ? $data['Config'] : [];
    $settings = is_array($data['NetworkSettings'] ?? NULL) ? $data['NetworkSettings'] : [];
    $image = $data['Image'] ?? NULL;
    $environment = [];

    if (!is_string($image) || $image === '') {
      throw new \RuntimeException(sprintf('Docker did not describe the container "%s".', $service));
    }

    foreach (is_array($config['Env'] ?? NULL) ? $config['Env'] : [] as $variable) {
      if (is_string($variable) && preg_match('/^((?:MARIADB|MYSQL)_\w+)=(.*)$/Ds', $variable, $matches) === 1) {
        $environment[$matches[1]] = $matches[2];
      }
    }

    return [
      'image' => $image,
      'user' => is_string($config['User'] ?? NULL) ? $config['User'] : '',
      'networks' => array_map(strval(...), array_keys(is_array($settings['Networks'] ?? NULL) ? $settings['Networks'] : [])),
      'environment' => $environment,
    ];
  }

  /**
   * Waits until the site's tools use the spare database.
   *
   * @param string $name
   *   Name of the container.
   */
  protected function waitForSpareDatabase(string $name): void {
    $start = hrtime(TRUE);

    while (TRUE) {
      $process = $this->captureDrush('sql:query', 'SELECT @@hostname');

      if ($process->isSuccessful()) {
        // The project's settings can name the site's database without reading
        // 'DATABASE_HOST'. Its tables would be dropped.
        if (!str_contains($process->getOutput(), $name)) {
          throw new \RuntimeException('Drush does not use the spare database, so nothing was loaded. The database settings in settings.php have to read the host from DATABASE_HOST.');
        }

        return;
      }

      if (hrtime(TRUE) - $start >= $this->getSpareTimeout() * 1e9) {
        throw new \RuntimeException(sprintf('The spare database did not start in %d seconds.', $this->getSpareTimeout()));
      }

      $this->waitForSpare();
    }
  }

  /**
   * Gets the time that the spare database has to start in.
   *
   * @return int
   *   The time in seconds.
   */
  protected function getSpareTimeout(): int {
    return self::SPARE_TIMEOUT;
  }

  /**
   * Waits before the spare database is checked again.
   */
  protected function waitForSpare(): void {
    sleep(1);
  }

  /**
   * Removes the spare database with its data.
   *
   * @param string $name
   *   Name of the container. It does not have to exist.
   */
  protected function removeSpareDatabase(string $name): void {
    $process = $this->capture(['docker', 'rm', '--force', '--volumes', $name]);

    // Some versions of Docker fail for a container that does not exist.
    if (!$process->isSuccessful() && stripos($process->getErrorOutput(), 'no such container') === FALSE) {
      $this->printError(sprintf('The spare database was not removed, and it can hold real data. Remove it with "docker rm --force --volumes %s".', $name));
    }
  }

}
