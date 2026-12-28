<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Symfony\Component\Process\Process;

/**
 * Database images on this machine and in registries.
 */
class DockerImages {

  /**
   * Label with the name of the copy that an image was made from.
   */
  const LABEL = 'vortex.copy';

  /**
   * Tag that an image has while its own tag is replaced.
   */
  const TEMPORARY_TAG = 'vortex-pulling';

  /**
   * Tag that a changed image has until it gets its own tag.
   */
  const CHANGED_TAG = 'vortex-unlabelled';

  /**
   * Start of the tag of the image that an export makes first and does not keep.
   */
  const DRAFT_TAG = 'vortex-exporting';

  /**
   * Constructs the images.
   *
   * @param \Closure $capture
   *   Runs the command line that it receives, prints nothing and returns the
   *   finished process.
   * @param \Closure $run
   *   Does the same, and prints the output.
   */
  public function __construct(protected \Closure $capture, protected \Closure $run) {}

  /**
   * Finds an image on this machine.
   *
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image.
   *
   * @return \DrevOps\VortexTooling\ImageDetails|null
   *   The details, or NULL if it is not here.
   */
  public function find(ImageReference $image): ?ImageDetails {
    $process = $this->call($this->capture, ['docker', 'image', 'inspect', (string) $image]);

    if (!$process->isSuccessful()) {
      if (stripos($process->getErrorOutput(), 'no such image') !== FALSE) {
        return NULL;
      }

      throw new \RuntimeException(sprintf('Docker cannot read the image %s: %s', $image, trim($process->getErrorOutput())));
    }

    $images = json_decode($process->getOutput(), TRUE);
    $data = is_array($images) && is_array($images[0] ?? NULL) ? $images[0] : [];
    $digests = [];

    foreach (array_filter(self::getArray($data, 'RepoDigests'), is_string(...)) as $name) {
      $digests[] = substr((string) strrchr($name, '@'), 1);
    }

    $id = $data['Id'] ?? NULL;

    if (!is_string($id)) {
      throw new \RuntimeException(sprintf('Docker gave no ID for the image %s.', $image));
    }

    return new ImageDetails($id, $digests, self::findCopy([self::getArray($data, 'Config')]), self::parseTime(self::getArray($data, 'Metadata')['LastTagTime'] ?? NULL));
  }

  /**
   * Finds an image in its registry, without downloading it.
   *
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image.
   * @param \DrevOps\VortexTooling\DockerLogin|null $login
   *   The login to use, or NULL for the one of this machine.
   *
   * @return \DrevOps\VortexTooling\ImageDetails|null
   *   The details with 1 digest, or NULL if the registry does not have it.
   */
  public function findRemote(ImageReference $image, ?DockerLogin $login = NULL): ?ImageDetails {
    $command = ['buildx', 'imagetools', 'inspect', '--format', '{{json .}}', (string) $image];
    $process = $this->call($this->capture, ['docker', ...($login?->getOptions() ?? []), ...$command]);

    if (!$process->isSuccessful()) {
      $error = trim($process->getErrorOutput());

      if (preg_match('/: not found$/Di', $error) === 1) {
        return NULL;
      }

      throw new \RuntimeException(sprintf('The registry did not describe the image %s: %s', $image, $error));
    }

    $data = json_decode($process->getOutput(), TRUE);
    $data = is_array($data) ? $data : [];
    $digest = self::getArray($data, 'manifest')['digest'] ?? NULL;

    if (!is_string($digest) || !ImageReference::parse($image->getName() . '@' . $digest) instanceof ImageReference) {
      throw new \RuntimeException(sprintf('The registry gave no digest for the image %s.', $image));
    }

    $config = self::getArray($data, 'image');
    // An image for several platforms has 1 configuration for each.
    $configs = array_key_exists('config', $config) ? [$config] : array_values(array_filter($config, is_array(...)));

    $copy = self::findCopy(array_map(static fn(array $config): array => self::getArray($config, 'config'), $configs));

    return new ImageDetails($digest, [$digest], $copy, self::parseTime($configs[0]['created'] ?? NULL));
  }

  /**
   * Downloads an image.
   *
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image.
   * @param \DrevOps\VortexTooling\DockerLogin|null $login
   *   The login to use, or NULL for the one of this machine.
   */
  public function pull(ImageReference $image, ?DockerLogin $login = NULL): void {
    $this->mustRun(['docker', ...($login?->getOptions() ?? []), 'pull', (string) $image], sprintf('Docker cannot download the image %s', $image));
  }

  /**
   * Sends an image to its registry.
   *
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image, with the tag to send.
   * @param \DrevOps\VortexTooling\DockerLogin|null $login
   *   The login to use, or NULL for the one of this machine.
   */
  public function push(ImageReference $image, ?DockerLogin $login = NULL): void {
    $this->mustRun(['docker', ...($login?->getOptions() ?? []), 'push', (string) $image], sprintf('Docker cannot send the image %s', $image));
  }

  /**
   * Tags an image, which sets the time when it was last tagged.
   *
   * @param \DrevOps\VortexTooling\ImageReference $source
   *   The image.
   * @param \DrevOps\VortexTooling\ImageReference $target
   *   The name to give it.
   */
  public function tag(ImageReference $source, ImageReference $target): void {
    $current = $this->find($target);

    // Docker's containerd store keeps the old time when an image already has
    // the tag, so the tag is removed first. The other tag keeps the image.
    if ($current instanceof ImageDetails && $current->id === $this->find($source)?->id) {
      $temporary = $target->withTag(self::TEMPORARY_TAG);
      $this->addTag($source, $temporary);
      $this->untag($target);
      $this->addTag($temporary, $target);
      $this->untag($temporary);

      return;
    }

    $this->addTag($source, $target);
  }

  /**
   * Tags an image, without the label that names its copy.
   *
   * @param \DrevOps\VortexTooling\ImageReference $source
   *   The image. It stays as it is.
   * @param \DrevOps\VortexTooling\ImageReference $target
   *   The name to give to the image without the label.
   */
  public function tagWithoutCopy(ImageReference $source, ImageReference $target): void {
    if (!$this->find($source)?->copy instanceof Copy) {
      $this->tag($source, $target);

      return;
    }

    $temporary = $target->withTag(self::CHANGED_TAG);
    $container = 'vortex-label-' . bin2hex(random_bytes(8));

    // Docker changes a label only in a new image. The container never starts.
    try {
      $this->mustRun(['docker', 'create', '--name', $container, (string) $source], sprintf('Docker cannot create a container from the image %s', $source));
      $change = sprintf('LABEL %s=""', self::LABEL);
      $this->mustRun(['docker', 'commit', '--change', $change, $container, (string) $temporary], sprintf('Docker cannot remove the label of the image %s', $source));
    }
    finally {
      $this->call($this->capture, ['docker', 'rm', '--force', '--volumes', $container]);
    }

    $this->tag($temporary, $target);
    $this->untag($temporary);
  }

  /**
   * Adds a tag to an image.
   *
   * @param \DrevOps\VortexTooling\ImageReference $source
   *   The image.
   * @param \DrevOps\VortexTooling\ImageReference $target
   *   The name to give it.
   */
  protected function addTag(ImageReference $source, ImageReference $target): void {
    $this->mustRun(['docker', 'tag', (string) $source, (string) $target], sprintf('Docker cannot tag the image %s as %s', $source, $target));
  }

  /**
   * Removes a tag. An image without any other tag is removed with it.
   *
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image with the tag.
   */
  public function untag(ImageReference $image): void {
    $this->mustRun(['docker', 'image', 'rm', (string) $image], sprintf('Docker cannot remove the tag %s', $image));
  }

  /**
   * Lists the names of the images on this machine.
   *
   * @return list<\DrevOps\VortexTooling\ImageReference>
   *   The names, each with a tag.
   */
  public function listNames(): array {
    $process = $this->call($this->capture, ['docker', 'image', 'ls', '--format', '{{.Repository}}:{{.Tag}}']);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException('Docker cannot list the images: ' . trim($process->getErrorOutput()));
    }

    // Docker prints '<none>' for a missing part, which is not a name.
    return array_values(array_filter(array_map(ImageReference::parse(...), explode("\n", trim($process->getOutput())))));
  }

  /**
   * Finds the layers of an image on this machine.
   *
   * @param string $image
   *   The name or the ID.
   *
   * @return list<string>
   *   The digests, from the bottom one up. Empty if the image is not here.
   */
  public function findLayers(string $image): array {
    $process = $this->call($this->capture, ['docker', 'image', 'inspect', '--format', '{{json .RootFS.Layers}}', $image]);
    $layers = $process->isSuccessful() ? json_decode($process->getOutput(), TRUE) : NULL;

    return is_array($layers) ? array_values(array_filter($layers, is_string(...))) : [];
  }

  /**
   * Finds the configuration of an image on this machine.
   *
   * @param string $image
   *   The name or the ID.
   *
   * @return array<mixed>|null
   *   The configuration, or NULL if the image is not here.
   */
  public function findConfig(string $image): ?array {
    $process = $this->call($this->capture, ['docker', 'image', 'inspect', '--format', '{{json .Config}}', $image]);
    $config = $process->isSuccessful() ? json_decode($process->getOutput(), TRUE) : NULL;

    return is_array($config) ? $config : NULL;
  }

  /**
   * Makes an image from a container.
   *
   * Docker's own image store keeps the configuration of the container in the
   * image, next to the changed one. So a second container, which never runs, is
   * created with the changed configuration, and the image is made from that.
   *
   * @param string $container
   *   The ID of the container.
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The name of the image.
   * @param \DrevOps\VortexTooling\Copy $copy
   *   The copy that the data came from.
   * @param list<string> $changes
   *   Dockerfile instructions that change the configuration of the image.
   */
  public function commit(string $container, ImageReference $image, Copy $copy, array $changes = []): void {
    $error = sprintf('Docker cannot make the image %s', $image);
    // Exports of other containers can run at the same time.
    $draft = $image->withTag(self::DRAFT_TAG . '-' . substr($container, 0, 12));
    $options = [];

    foreach ([sprintf('LABEL %s="%s"', self::LABEL, $copy), ...$changes] as $change) {
      array_push($options, '--change', $change);
    }

    $this->mustRun(['docker', 'commit', ...$options, $container, (string) $draft], $error);

    try {
      $process = $this->call($this->capture, ['docker', 'create', '--pull', 'never', (string) $draft]);
      $id = trim($process->getOutput());

      if (!$process->isSuccessful() || $id === '') {
        throw new \RuntimeException(sprintf('%s: %s', $error, trim($process->getErrorOutput())));
      }

      try {
        $this->mustRun(['docker', 'commit', $id, (string) $image], $error);
      }
      finally {
        $this->call($this->capture, ['docker', 'rm', '--volumes', $id]);
      }
    }
    finally {
      $this->untag($draft);
    }
  }

  /**
   * Tags an image inside its registry. The tags on this machine do not change.
   *
   * @param \DrevOps\VortexTooling\ImageReference $source
   *   The image.
   * @param \DrevOps\VortexTooling\ImageReference $target
   *   The name to give it.
   * @param \DrevOps\VortexTooling\DockerLogin|null $login
   *   The login to use, or NULL for the one of this machine.
   */
  public function tagRemote(ImageReference $source, ImageReference $target, ?DockerLogin $login = NULL): void {
    // An index around the image would give the 2 tags different digests.
    $options = ['--prefer-index=false', '--tag', (string) $target];
    $command = ['buildx', 'imagetools', 'create', ...$options, (string) $source];

    $this->mustRun(['docker', ...($login?->getOptions() ?? []), ...$command], sprintf('The registry cannot tag the image %s as %s', $source, $target));
  }

  /**
   * Runs a command that has to succeed.
   *
   * @param list<string> $command_line
   *   The command line.
   * @param string $error
   *   What failed.
   */
  protected function mustRun(array $command_line, string $error): void {
    $process = $this->call($this->run, $command_line);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('%s: it failed with exit code %d.', $error, $process->getExitCode()));
    }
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

  /**
   * Finds the copy that an image was made from.
   *
   * @param list<array<mixed>> $configs
   *   The configuration for each platform.
   *
   * @return \DrevOps\VortexTooling\Copy|null
   *   The copy, or NULL if the platforms do not have the same one.
   */
  protected static function findCopy(array $configs): ?Copy {
    $names = array_unique(array_map(static function (array $config): string {
      $name = self::getArray($config, 'Labels')[self::LABEL] ?? '';

      return is_string($name) ? $name : '';
    }, $configs));

    return count($names) === 1 ? Copy::parse(reset($names)) : NULL;
  }

  /**
   * Reads a time.
   *
   * @param mixed $value
   *   The time as text.
   *
   * @return \DateTimeImmutable|null
   *   The time in whole seconds, or NULL if there is none.
   */
  public static function parseTime(mixed $value): ?\DateTimeImmutable {
    // Docker writes the year 1 for an image that was never tagged.
    if (!is_string($value) || str_starts_with($value, '0001-')) {
      return NULL;
    }

    $time = \DateTimeImmutable::createFromFormat(\DateTimeInterface::RFC3339, (string) preg_replace('/\.\d+/', '', $value));

    return $time instanceof \DateTimeImmutable ? $time : NULL;
  }

  /**
   * Gets a list or an object from decoded JSON.
   *
   * @param array<mixed> $data
   *   The data.
   * @param string $key
   *   The key.
   *
   * @return array<mixed>
   *   The value, or an empty array if there is none.
   */
  protected static function getArray(array $data, string $key): array {
    $value = $data[$key] ?? [];

    return is_array($value) ? $value : [];
  }

}
