<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * A registry login for 1 run, which leaves the person's own logins as they are.
 *
 * The login is in a temporary copy of Docker's configuration, which is removed
 * with this object.
 */
class DockerLogin {

  /**
   * Name under which Docker keeps the login of Docker Hub.
   */
  const DOCKER_HUB_KEY = 'https://index.docker.io/v1/';

  /**
   * Parts of Docker's configuration directory that commands need.
   *
   * Without the contexts, Docker can look for its daemon in the wrong place.
   * Buildx keeps the list of its builders in the last one.
   */
  const LINKED = ['cli-plugins', 'contexts', 'buildx'];

  /**
   * The directory with the configuration.
   */
  protected TemporaryDirectory $directory;

  /**
   * Constructs a login.
   *
   * @param string $host
   *   The registry.
   * @param string $user
   *   The user name.
   * @param string $pass
   *   The password.
   * @param string $own_dir
   *   Docker's own configuration directory. It does not have to exist.
   * @param string $parent
   *   Directory to create the temporary one in.
   * @param bool $keep_others
   *   Whether to keep the logins of other registries that are in Docker's own
   *   configuration. The ones in a credential helper are never kept.
   */
  public function __construct(string $host, string $user, #[\SensitiveParameter] string $pass, string $own_dir, string $parent, bool $keep_others = FALSE) {
    $this->directory = new TemporaryDirectory($parent, 'docker-config');

    $config = json_decode((string) @file_get_contents($own_dir . '/config.json'), TRUE);
    $config = is_array($config) ? $config : [];
    $others = $keep_others && is_array($config['auths'] ?? NULL) ? $config['auths'] : [];
    // A credential helper would be used instead of the login.
    unset($config['credsStore'], $config['credHelpers']);
    $config['auths'] = [$host === ImageReference::DOCKER_HUB ? self::DOCKER_HUB_KEY : $host => ['auth' => base64_encode($user . ':' . $pass)]] + $others;

    file_put_contents($this->directory->path . '/config.json', json_encode($config, JSON_THROW_ON_ERROR));

    foreach (self::LINKED as $name) {
      $path = realpath($own_dir . '/' . $name);

      if ($path !== FALSE) {
        symlink($path, $this->directory->path . '/' . $name);
      }
    }
  }

  /**
   * Creates the login of a registry depot.
   *
   * @param \DrevOps\VortexTooling\Place $depot
   *   The depot.
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   * @param string $parent
   *   Directory to create the temporary one in.
   *
   * @return self|null
   *   The login, or NULL if the depot has none.
   */
  public static function create(Place $depot, Variables $variables, string $parent): ?self {
    $user = $depot->find('USER')->value ?? '';

    return $user === '' ? NULL : new self(DatabaseImage::getDepotImage($depot)->host, $user, $depot->get('PASS'), self::getOwnDir($variables), $parent);
  }

  /**
   * Gets Docker's own configuration directory.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   *
   * @return string
   *   The directory.
   */
  public static function getOwnDir(Variables $variables): string {
    return ($variables->get('DOCKER_CONFIG')->value ?? '') ?: ($variables->get('HOME')->value ?? '') . '/.docker';
  }

  /**
   * Gets the options that make Docker use the login.
   *
   * @return list<string>
   *   The options. They go before the Docker command.
   */
  public function getOptions(): array {
    return ['--config', $this->directory->path];
  }

  /**
   * Gets the variables that make a build use the login.
   *
   * Compose starts other programs, which do not get its options.
   *
   * @return array<string, string>
   *   Values keyed by variable name.
   */
  public function getEnvironment(): array {
    return ['DOCKER_CONFIG' => $this->directory->path];
  }

}
