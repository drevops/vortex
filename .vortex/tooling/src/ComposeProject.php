<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * The services of the project's stack that Docker Compose builds.
 */
class ComposeProject {

  /**
   * Constructs the project.
   *
   * @param string $name
   *   The name of the project.
   * @param array<string, array<mixed>> $services
   *   The services that are built, keyed by name. Each has its 'build'.
   * @param array<mixed> $secrets
   *   The secrets that the builds can use.
   */
  protected function __construct(
    protected string $name,
    protected array $services,
    protected array $secrets,
  ) {}

  /**
   * Reads the output of 'docker compose config --format json'.
   *
   * @param string $json
   *   The output.
   *
   * @return self
   *   The project.
   */
  public static function parse(string $json): self {
    $data = json_decode($json, TRUE);
    $name = is_array($data) ? $data['name'] ?? NULL : NULL;

    if (!is_array($data) || !is_string($name)) {
      throw new \RuntimeException('Docker Compose did not describe the project.');
    }

    $services = [];

    foreach (is_array($data['services'] ?? NULL) ? $data['services'] : [] as $service => $definition) {
      if (is_array($definition) && is_array($definition['build'] ?? NULL)) {
        $services[(string) $service] = $definition;
      }
    }

    return new self($name, $services, is_array($data['secrets'] ?? NULL) ? $data['secrets'] : []);
  }

  /**
   * Gets the names of the services that are built.
   *
   * @return list<string>
   *   The names.
   */
  public function getServices(): array {
    return array_map(strval(...), array_keys($this->services));
  }

  /**
   * Gets the image that the container of a service starts from.
   *
   * @param string $service
   *   The service.
   *
   * @return \DrevOps\VortexTooling\ImageReference
   *   The image on this machine.
   */
  public function getImage(string $service): ImageReference {
    $image = $this->services[$service]['image'] ?? NULL;
    $image = is_string($image) ? $image : $this->name . '-' . $service;

    return ImageReference::parse($image) ?? throw new \RuntimeException(sprintf('The service "%s" has a wrong image name: "%s".', $service, $image));
  }

  /**
   * Creates a Compose file that builds the images with a layer cache.
   *
   * It has no environment of the containers, which can hold secrets.
   *
   * @param array<int|string, \DrevOps\VortexTooling\ImageReference> $caches
   *   The image to take layers from, keyed by service. The built image of such
   *   a service can be the cache of a later build.
   *
   * @return string
   *   The file as JSON, which Compose reads as YAML.
   */
  public function createBuildFile(array $caches): string {
    $services = [];

    foreach ($this->services as $service => $definition) {
      $build = is_array($definition['build']) ? $definition['build'] : [];

      if (isset($caches[$service])) {
        $build['cache_from'] = [...self::getList($build, 'cache_from'), 'type=registry,ref=' . $caches[$service]];
        $build['cache_to'] = array_values(array_unique([...self::getList($build, 'cache_to'), 'type=inline'], SORT_REGULAR));
      }

      // JSON has no difference between an empty list and an empty mapping.
      $build = array_filter($build, static fn(mixed $value): bool => $value !== []);
      $services[$service] = ['build' => $build] + array_intersect_key($definition, ['image' => TRUE, 'platform' => TRUE]);
    }

    // A service can have a number as its name, which PHP writes as a list.
    return HttpClient::encode(['name' => $this->name, 'services' => (object) $services] + ($this->secrets === [] ? [] : ['secrets' => $this->secrets]));
  }

  /**
   * Gets a list of a build.
   *
   * @param array<mixed> $build
   *   The build.
   * @param string $key
   *   The key.
   *
   * @return list<mixed>
   *   The list, or an empty one if there is none.
   */
  protected static function getList(array $build, string $key): array {
    return array_values((array) ($build[$key] ?? []));
  }

}
