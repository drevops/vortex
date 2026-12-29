<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

/**
 * Sanitizes a dump or an image in a container that exists only for that.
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
   * Drush option for queries to a server that is not trusted.
   *
   * The server cannot ask for files of the client. The option replaces the
   * project's client options, so it also turns off TLS: the server's
   * certificate is not known.
   */
  const IMAGE_QUERY_OPTION = '--extra=--loose-disable-ssl --loose-local-infile=0';

  /**
   * Docker options for a container that runs an image from outside.
   *
   * The capabilities are the ones that the start scripts of MySQL and MariaDB
   * images need to change the owner of the data and to leave root.
   */
  const IMAGE_LIMITS = [
    '--security-opt=no-new-privileges',
    '--pids-limit=2048',
    '--cap-drop=ALL',
    '--cap-add=CHOWN',
    '--cap-add=DAC_OVERRIDE',
    '--cap-add=FOWNER',
    '--cap-add=SETGID',
    '--cap-add=SETUID',
  ];

  /**
   * Docker options for a network that has no address of the host.
   */
  const IMAGE_NETWORK = [
    '--internal',
    '--opt=com.docker.network.bridge.gateway_mode_ipv4=isolated',
    '--opt=com.docker.network.bridge.gateway_mode_ipv6=isolated',
  ];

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

    $this->useSpareDatabase($this->startSpareDatabase(...), function () use ($source, $target, $options): void {
      $process = $this->replaceTables($source, '', $options);

      if (!$process->isSuccessful()) {
        throw new \RuntimeException(sprintf('Loading the dump into the spare database failed with exit code %d.', $process->getExitCode()));
      }

      if (!$this->hasTables()) {
        throw new \RuntimeException('The dump has no tables.');
      }

      $this->writeSanitizedDump($target);
    });
  }

  /**
   * Sanitizes the database in an image.
   *
   * The image can run any code. Its container is on an internal network that
   * only the site's tools join, so it reaches no other container, no outside
   * address and not the host.
   *
   * @param string $image
   *   The image on this machine, which holds real data.
   * @param string $tools
   *   The ID of the container with the site's tools, from findContainer().
   * @param array<string, string> $login
   *   The login of the database, keyed by the variable that the site reads it
   *   from.
   * @param string $target
   *   Path to write the sanitized dump to.
   */
  protected function sanitizeImage(string $image, string $tools, array $login, string $target): void {
    $network = $this->createSpareName();
    $start = fn(string $name) => $this->runSpareContainer($name, $network, $image, options: self::IMAGE_LIMITS);

    try {
      $this->runNetworkCommand('create', ...[...self::IMAGE_NETWORK, $network]);
      $this->runNetworkCommand('connect', $network, $tools);

      $this->useSpareDatabase($start, function () use ($target): void {
        if (!$this->hasTables(self::IMAGE_QUERY_OPTION)) {
          throw new \RuntimeException('The database in the image has no tables. An image does not get the data that its database keeps in a volume.');
        }

        $this->writeSanitizedDump($target);
      }, $login, 'The image has to start a MySQL or MariaDB server that accepts the login in its variables.', [self::IMAGE_QUERY_OPTION]);
    }
    finally {
      $this->removeSpareNetwork($network, $tools);
    }
  }

  /**
   * Creates a name for a spare container or network.
   *
   * @return string
   *   The name, which nothing else has.
   */
  protected function createSpareName(): string {
    return self::SPARE_PREFIX . bin2hex(random_bytes(8));
  }

  /**
   * Runs a Docker command that prepares a network.
   *
   * @param string ...$arguments
   *   The arguments after 'docker network'.
   */
  protected function runNetworkCommand(string ...$arguments): void {
    $process = $this->capture(['docker', 'network', ...array_values($arguments)]);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('Docker cannot prepare a network for the spare database: %s', trim($process->getErrorOutput())));
    }
  }

  /**
   * Removes the network of a spare database.
   *
   * @param string $network
   *   Name of the network. It does not have to exist.
   * @param string $tools
   *   The ID of the container with the site's tools.
   */
  protected function removeSpareNetwork(string $network, string $tools): void {
    // It fails when the container never joined, and the removal still works.
    $this->capture(['docker', 'network', 'disconnect', '--force', $network, $tools]);
    $process = $this->capture(['docker', 'network', 'rm', $network]);

    if (!$process->isSuccessful() && preg_match('/not found|no such network/i', $process->getErrorOutput()) !== 1) {
      $this->printError(sprintf('The network of the spare database was not removed. Remove it with "docker network disconnect --force %1$s %2$s" and "docker network rm %1$s".', $network, $tools));
    }
  }

  /**
   * Starts a spare database, uses it and always removes it.
   *
   * @param \Closure $start
   *   Starts the container with the name that it receives.
   * @param \Closure $use
   *   Runs while the site's tools use the spare database.
   * @param array<string, string> $login
   *   Values of the login that differ from the site's, keyed by variable name.
   * @param string $hint
   *   What to check when the database does not answer, or an empty string.
   * @param list<string> $options
   *   More options for Drush when it checks the database.
   */
  protected function useSpareDatabase(\Closure $start, \Closure $use, array $login = [], string $hint = '', array $options = []): void {
    $name = $this->createSpareName();
    $container = $this->container;
    $variables = $this->variables;

    try {
      $this->printNote('Starting the spare database ' . $name);
      $start($name);
      $this->container = $container->withDatabaseHost($name, array_keys($login));
      $this->variables = $variables->with($login);
      $this->waitForSpareDatabase($name, $hint, $options);
      $use();
    }
    finally {
      $this->container = $container;
      $this->variables = $variables;
      $this->removeSpareDatabase($name);
    }
  }

  /**
   * Starts a spare database that runs as the site's own does.
   *
   * @param string $name
   *   Name of the container, which is also its host name.
   */
  protected function startSpareDatabase(string $name): void {
    $network = $this->findSpareNetwork();
    $database = $this->inspectService(self::SPARE_SERVICE);

    $this->runSpareContainer($name, $network, $database['image'], $database['user'], $database['environment']);
  }

  /**
   * Finds the network where the site's tools reach a spare database.
   *
   * @return string
   *   Name of the network.
   */
  protected function findSpareNetwork(): string {
    $networks = array_intersect($this->inspectService(self::SPARE_SERVICE)['networks'], $this->inspectService($this->container::SERVICE)['networks']);

    if ($networks === []) {
      throw new \RuntimeException(sprintf('The containers "%s" and "%s" have no network in common.', self::SPARE_SERVICE, $this->container::SERVICE));
    }

    return reset($networks);
  }

  /**
   * Starts the container of a spare database.
   *
   * Docker runs it without Compose, because Compose would add the volumes of
   * the service, and one of them can hold the site's database.
   *
   * @param string $name
   *   Name of the container, which is also its host name.
   * @param string $network
   *   Name of the network.
   * @param string $image
   *   The image.
   * @param string $user
   *   The user, or an empty string for the one of the image.
   * @param array<string, string> $environment
   *   Variables of the container, keyed by name.
   * @param list<string> $options
   *   More options for 'docker run'.
   */
  protected function runSpareContainer(string $name, string $network, string $image, string $user = '', array $environment = [], array $options = []): void {
    $command = ['docker', 'run', '--detach', '--rm'];
    array_push($command, '--name', $name, '--hostname', $name, '--network', $network);

    if ($user !== '') {
      array_push($command, '--user', $user);
    }

    // Only the names, because other users can see a process's arguments.
    foreach (array_keys($environment) as $variable) {
      array_push($command, '--env', $variable);
    }

    $process = $this->runProcess([...$command, ...$options, $image], $environment + $this->variables->all(), is_quiet: TRUE);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('The spare database did not start: Docker failed with exit code %d.', $process->getExitCode()));
    }
  }

  /**
   * Finds the container of a Compose service.
   *
   * @param string $service
   *   The service.
   *
   * @return string
   *   The ID.
   */
  protected function findContainer(string $service): string {
    $id = trim($this->capture(['docker', 'compose', 'ps', '--quiet', $service])->getOutput());

    if ($id === '') {
      throw new \RuntimeException(sprintf('The container "%s" is not running. Start the site\'s containers with "ahoy up" first.', $service));
    }

    // A service with several containers prints several IDs.
    return explode("\n", $id)[0];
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
    $containers = json_decode($this->capture(['docker', 'container', 'inspect', $this->findContainer($service)])->getOutput(), TRUE);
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
   * @param string $hint
   *   What to check when it does not answer, or an empty string.
   * @param list<string> $options
   *   More options for Drush.
   */
  protected function waitForSpareDatabase(string $name, string $hint, array $options): void {
    $start = hrtime(TRUE);

    while (TRUE) {
      $process = $this->captureDrush('sql:query', 'SELECT @@hostname', ...$options);

      if ($process->isSuccessful()) {
        // The project's settings can name the site's database without reading
        // 'DATABASE_HOST'. Its tables would be dropped.
        if (!str_contains($process->getOutput(), $name)) {
          throw new \RuntimeException('Drush does not use the spare database, so nothing was loaded. The database settings in settings.php have to read the host from DATABASE_HOST.');
        }

        return;
      }

      if (hrtime(TRUE) - $start >= $this->getSpareTimeout() * 1e9) {
        throw new \RuntimeException(rtrim(sprintf('The spare database did not start in %d seconds. %s', $this->getSpareTimeout(), $hint)));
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
