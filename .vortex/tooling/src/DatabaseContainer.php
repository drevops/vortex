<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Symfony\Component\Process\Process;

/**
 * The container that runs a database.
 */
class DatabaseContainer {

  /**
   * Query that writes the tables to disk.
   */
  const LOCK = 'FLUSH TABLES WITH READ LOCK';

  /**
   * Shell script that upgrades the system tables.
   *
   * MySQL does it when it starts, and has no program for it.
   */
  const UPGRADE = 'if command -v mariadb-upgrade >/dev/null 2>&1; then mariadb-upgrade --force || mariadb-upgrade --force; fi';

  /**
   * Constructs the container.
   *
   * @param \Closure $capture
   *   Runs the command line that it receives, prints nothing and returns the
   *   finished process.
   * @param \Closure $run
   *   Does the same, and prints the output.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset in the database.
   */
  public function __construct(protected \Closure $capture, protected \Closure $run, protected Dataset $dataset) {}

  /**
   * Gets the ID of the container.
   *
   * @return string
   *   The ID.
   */
  public function getId(): string {
    $id = trim($this->read(['docker', 'compose', 'ps', '--quiet', $this->dataset->getService()], 'Docker cannot find the database container'));

    if (preg_match('/^[a-f0-9]+$/D', $id) !== 1) {
      throw new \RuntimeException(sprintf('The container of the service "%s" is not running.', $this->dataset->getService()));
    }

    return $id;
  }

  /**
   * Finds out why an image of the container would be wrong.
   *
   * @param \DrevOps\VortexTooling\DockerImages $images
   *   The images.
   * @param bool $is_sanitized
   *   Whether the image has to be free of real data.
   * @param string $base
   *   The empty image to start from, or an empty string if it is not known.
   * @param \DrevOps\VortexTooling\ImageReference|null $source
   *   The image that Compose builds the container from, or NULL if it is not
   *   known.
   *
   * @return string|null
   *   The problem, or NULL if there is none.
   */
  public function findProblem(DockerImages $images, bool $is_sanitized, string $base, ?ImageReference $source): ?string {
    $container = $this->inspect();
    $data_dir = $this->getDataDir();
    $start = $base === '' ? 'Start the container from the empty image that the BASE setting of a registry depot names' : sprintf('Run "vortex import %s image %s"', $this->dataset->getName(), $base);

    foreach (is_array($container['Mounts'] ?? NULL) ? $container['Mounts'] : [] as $mount) {
      $path = is_array($mount) && is_string($mount['Destination'] ?? NULL) ? rtrim($mount['Destination'], '/') . '/' : '';

      if ($path !== '' && (str_starts_with($data_dir, $path) || str_starts_with($path, $data_dir))) {
        return sprintf('The database keeps its data in a volume, and an image does not get the data of a volume. %s, and load the data again.', $start);
      }
    }

    if (!$is_sanitized || $this->hasCleanLayers($images, $container, $base, $source)) {
      return NULL;
    }

    return sprintf('The database container started from an image that can have real data, and its layers would be in the new image. Run "vortex export %s dump". %s, load the dump, and export the image again.', $this->dataset->getName(), $start);
  }

  /**
   * Checks whether the image under the container has no real data.
   *
   * @param \DrevOps\VortexTooling\DockerImages $images
   *   The images.
   * @param array<mixed> $container
   *   What Docker says about the container.
   * @param string $base
   *   The empty image to start from.
   * @param \DrevOps\VortexTooling\ImageReference|null $source
   *   The image that Compose builds the container from.
   *
   * @return bool
   *   TRUE if the image was made from a sanitized copy or from the empty image.
   */
  protected function hasCleanLayers(DockerImages $images, array $container, string $base, ?ImageReference $source): bool {
    $config = is_array($container['Config'] ?? NULL) ? $container['Config'] : [];
    $label = is_array($config['Labels'] ?? NULL) ? $config['Labels'][DockerImages::LABEL] ?? NULL : NULL;

    // An image with an empty label was committed without a name for its data.
    if ($label !== NULL) {
      return is_string($label) && Copy::parse($label)?->sanitized;
    }

    $reference = ImageReference::parse($base);
    $image = $container['Image'] ?? NULL;

    if (!$reference instanceof ImageReference || !$source instanceof ImageReference || !is_string($image)) {
      return FALSE;
    }

    $base_layers = $images->findLayers((string) $reference);

    // An image that was downloaded by its digest does not have its tag here.
    if ($base_layers === []) {
      $remote = $images->findRemote($reference);
      $base_layers = $remote instanceof ImageDetails ? $images->findLayers((string) $reference->withDigest($remote->id)) : [];
    }

    if ($base_layers === [] || array_slice($images->findLayers($image), 0, count($base_layers)) !== $base_layers) {
      return FALSE;
    }

    // Only the project's Dockerfile may add layers to the empty image. An image
    // that was seeded with data starts with the same layers.
    $source = $source->tag === NULL && $source->digest === NULL ? $source->withTag(ImageReference::LATEST) : $source;
    $tagged = $images->find($source)?->time;
    $created = DockerImages::parseTime($container['Created'] ?? NULL);

    return $images->findLayers((string) $source) === $base_layers && $tagged instanceof \DateTimeImmutable && $created instanceof \DateTimeImmutable && $tagged <= $created;
  }

  /**
   * Finds the changes that keep the container's settings out of its image.
   *
   * A commit copies the variables and the labels that Compose gave the
   * container. They can have passwords and paths of this machine.
   *
   * @param \DrevOps\VortexTooling\DockerImages $images
   *   The images.
   *
   * @return list<string>
   *   Dockerfile instructions that restore the values of the image under the
   *   container, and empty the others.
   */
  public function findChanges(DockerImages $images): array {
    $container = $this->inspect();
    $image = $container['Image'] ?? NULL;
    $before = is_string($image) ? $images->findConfig($image) : NULL;
    $changes = [];

    if ($before === NULL) {
      throw new \RuntimeException('Docker cannot read the image that the database container started from.');
    }

    $config = is_array($container['Config'] ?? NULL) ? $container['Config'] : [];

    foreach (['Env' => 'ENV', 'Labels' => 'LABEL'] as $key => $instruction) {
      $is_list = $key === 'Env';
      $original = self::readValues($before[$key] ?? NULL, $is_list);

      foreach (self::readValues($config[$key] ?? NULL, $is_list) as $name => $value) {
        $name = (string) $name;
        $restored = $original[$name] ?? '';

        if ($name === DockerImages::LABEL || $value === ($original[$name] ?? NULL)) {
          continue;
        }

        if (preg_match('/^[\w.\/-]+$/D', $name) !== 1 || preg_match('/[\r\n]/', $restored) === 1) {
          throw new \RuntimeException(sprintf('The value of "%s" in the database container cannot be kept out of the image.', $name));
        }

        $changes[] = sprintf('%s %s="%s"', $instruction, $name, addcslashes($restored, '\\"$'));
      }
    }

    return $changes;
  }

  /**
   * Reads the variables or the labels of a configuration.
   *
   * @param mixed $data
   *   A list of variables, each with its value after '=', or labels keyed by
   *   name.
   * @param bool $is_list
   *   Whether the data is a list. PHP turns the name of a label such as '123'
   *   into a number, so the key does not tell.
   *
   * @return array<string>
   *   The values, keyed by name.
   */
  protected static function readValues(mixed $data, bool $is_list): array {
    $values = [];

    foreach (is_array($data) ? array_filter($data, is_string(...)) : [] as $name => $value) {
      if ($is_list) {
        [$name, $value] = explode('=', $value, 2) + [1 => ''];
      }

      $values[$name] = $value;
    }

    return $values;
  }

  /**
   * Reads what Docker says about the container.
   *
   * @return array<mixed>
   *   The data.
   */
  protected function inspect(): array {
    $containers = json_decode($this->read(['docker', 'container', 'inspect', $this->getId()], 'Docker cannot read the database container'), TRUE);

    return is_array($containers) && is_array($containers[0] ?? NULL) ? $containers[0] : [];
  }

  /**
   * Prepares the server for a commit of its container.
   */
  public function prepare(): void {
    $this->execute(['mysql', '--execute', self::LOCK], 'lock the tables');
    $this->execute(['sh', '-c', self::UPGRADE], 'upgrade the system tables');
    $this->execute(['mysql', '--execute', self::LOCK], 'lock the tables after the upgrade');
  }

  /**
   * Gets the directory with the data.
   *
   * @return string
   *   The path in the container, with a slash at the end.
   */
  protected function getDataDir(): string {
    $command = ['mysql', '--skip-column-names', '--batch', '--execute', 'SELECT @@datadir'];
    $path = trim($this->read(['docker', 'compose', 'exec', '-T', $this->dataset->getService(), ...$command], 'The database server does not answer'));

    if (!str_starts_with($path, '/')) {
      throw new \RuntimeException('The database server did not say where it keeps its data.');
    }

    return rtrim($path, '/') . '/';
  }

  /**
   * Runs a command in the container.
   *
   * @param list<string> $command
   *   The command and its arguments.
   * @param string $action
   *   What the command does, for the error message.
   */
  protected function execute(array $command, string $action): void {
    $process = $this->call($this->run, ['docker', 'compose', 'exec', '-T', $this->dataset->getService(), ...$command]);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('Unable to %s: it failed with exit code %d.', $action, $process->getExitCode()));
    }
  }

  /**
   * Runs a command and gets its output.
   *
   * @param list<string> $command_line
   *   The command line.
   * @param string $error
   *   What failed.
   *
   * @return string
   *   The output.
   */
  protected function read(array $command_line, string $error): string {
    $process = $this->call($this->capture, $command_line);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('%s: %s', $error, trim($process->getErrorOutput())));
    }

    return $process->getOutput();
  }

  /**
   * Runs a command.
   *
   * @param \Closure $run
   *   Runs the command line.
   * @param list<string> $command_line
   *   The command line.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function call(\Closure $run, array $command_line): Process {
    $process = $run($command_line);

    return $process instanceof Process ? $process : throw new \LogicException('A command has to return its process.');
  }

}
