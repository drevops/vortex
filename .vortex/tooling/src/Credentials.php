<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\VortexTooling\Decision\Hosting;

/**
 * Finds the credentials that an environment has, and the ones it lacks.
 *
 * It reads variables and looks for key files, and connects to nothing.
 */
class Credentials {

  /**
   * Constructs the credentials.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables of the environment.
   */
  public function __construct(protected Variables $variables) {}

  /**
   * Finds what is missing to log in to a place.
   *
   * @param \DrevOps\VortexTooling\Place $place
   *   The place.
   *
   * @return list<string>
   *   A problem for each missing credential, naming its variable.
   */
  public function findMissingForPlace(Place $place): array {
    $problems = array_values(array_diff($place->findMissing(TRUE), $place->findMissing()));

    return $place->provider === Provider::Lagoon ? array_merge($problems, $this->findMissingSsh($place->settingVariable('SSH'))) : $problems;
  }

  /**
   * Finds the credentials of a place that are set.
   *
   * @param \DrevOps\VortexTooling\Place $place
   *   The place.
   *
   * @return list<string>
   *   The variables, or an empty array if they are not enough to log in.
   */
  public function findSetForPlace(Place $place): array {
    if ($place->provider === Provider::Lagoon) {
      return $this->findSetSsh($place->settingVariable('SSH'));
    }

    $required = array_intersect($place->provider->getRequired($place->kind, $place->dataset), Provider::CREDENTIALS);

    return $this->findSetTogether(array_map($place->settingVariable(...), array_values($required)));
  }

  /**
   * Finds what is missing to log in to the hosting.
   *
   * @param \DrevOps\VortexTooling\Decision\Hosting $hosting
   *   The hosting.
   * @param bool $needs_ssh
   *   Whether Acquia is reached over SSH too. Lagoon always is.
   *
   * @return list<string>
   *   A problem for each missing setting, naming its variable.
   */
  public function findMissingForHosting(Hosting $hosting, bool $needs_ssh): array {
    return match ($hosting) {
      Hosting::None => ['VORTEX_HOSTING must be lagoon or acquia to read an environment.'],
      Hosting::Lagoon => array_merge($this->findUnset('VORTEX_HOSTING_LAGOON_PROJECT'), $this->findMissingSsh('VORTEX_HOSTING_LAGOON_SSH')),
      Hosting::Acquia => [
        ...$this->findUnset('VORTEX_HOSTING_ACQUIA_APP_NAME', 'VORTEX_HOSTING_ACQUIA_KEY', 'VORTEX_HOSTING_ACQUIA_SECRET'),
        ...($needs_ssh ? $this->findMissingSsh('VORTEX_HOSTING_ACQUIA_SSH') : []),
      ],
    };
  }

  /**
   * Finds the credentials of the hosting that are set.
   *
   * @param \DrevOps\VortexTooling\Decision\Hosting $hosting
   *   The hosting.
   *
   * @return list<string>
   *   The variables, or an empty array if they are not enough to log in.
   */
  public function findSetForHosting(Hosting $hosting): array {
    return match ($hosting) {
      Hosting::None => [],
      Hosting::Lagoon => $this->findSetSsh('VORTEX_HOSTING_LAGOON_SSH'),
      Hosting::Acquia => array_merge($this->findSetTogether([
        'VORTEX_HOSTING_ACQUIA_KEY',
        'VORTEX_HOSTING_ACQUIA_SECRET',
      ]), $this->findSetSsh('VORTEX_HOSTING_ACQUIA_SSH')),
    };
  }

  /**
   * Finds what is missing to deploy.
   *
   * @return list<string>
   *   A problem for each missing setting, naming its variable.
   */
  public function findMissingForDeployment(): array {
    $problems = $this->findUnset('VORTEX_DEPLOY_TYPES');

    foreach (array_map(trim(...), explode(',', $this->getValue('VORTEX_DEPLOY_TYPES'))) as $type) {
      // The Lagoon CLI deploys when there is no token.
      $has_lagoon_login = $type === 'lagoon' && $this->findSetSsh('VORTEX_HOSTING_LAGOON_SSH') !== [];

      array_push($problems, ...match (TRUE) {
        $type === 'artifact' => $this->findUnset('VORTEX_DEPLOY_ARTIFACT_SRC', 'VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE', 'VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL'),
        $type === 'webhook' => $this->findUnset('VORTEX_DEPLOY_WEBHOOK_URL'),
        $type === 'lagoon' && !$has_lagoon_login => $this->findUnset('VORTEX_DEPLOY_LAGOON_WEBHOOK_TOKEN'),
        default => [],
      });
    }

    return $problems;
  }

  /**
   * Finds the credentials that are set and can only deploy.
   *
   * @return list<string>
   *   The variables.
   */
  public function findSetForDeployment(): array {
    return array_values(array_filter(['VORTEX_DEPLOY_LAGOON_WEBHOOK_TOKEN', 'VORTEX_DEPLOY_WEBHOOK_URL'], fn(string $name): bool => $this->getValue($name) !== ''));
  }

  /**
   * Finds the variables that have no value.
   *
   * @param string ...$names
   *   The variables.
   *
   * @return list<string>
   *   A problem for each of them.
   */
  protected function findUnset(string ...$names): array {
    $problems = [];

    foreach ($names as $name) {
      if ($this->getValue($name) === '') {
        $variable = $this->variables->get($name);
        $problems[] = sprintf('%s is required, but it is %s.', $name, $variable instanceof Variable ? 'empty in ' . $variable->source : 'not set');
      }
    }

    return $problems;
  }

  /**
   * Finds variables that only work together.
   *
   * @param list<string> $names
   *   The variables.
   *
   * @return list<string>
   *   The same variables, or an empty array if any has no value.
   */
  protected function findSetTogether(array $names): array {
    return $this->findUnset(...$names) === [] ? $names : [];
  }

  /**
   * Finds what is missing to log in over SSH.
   *
   * @param string $prefix
   *   The beginning of the variables, such as 'VORTEX_HOSTING_LAGOON_SSH'.
   *
   * @return list<string>
   *   The problem, or an empty array if there is a key.
   */
  protected function findMissingSsh(string $prefix): array {
    $file = $this->variables->get($prefix . '_FILE');

    // An empty file means that the SSH agent has the key.
    if ($this->findSetSsh($prefix) !== [] || $file?->value === '') {
      return [];
    }

    if ($file instanceof Variable) {
      return [sprintf('%s_FILE names a file that does not exist (%s).', $prefix, $file->source)];
    }

    if (SshKey::find(NULL, '', (string) getenv('HOME')) !== '') {
      return [];
    }

    return [sprintf('%s_KEY is required, but it is not set, and ~/.ssh has no key. %s_FILE can name a key file, and an empty value uses the SSH agent.', $prefix, $prefix)];
  }

  /**
   * Finds the variables that give an SSH key.
   *
   * A key in '~/.ssh' is left out, because it can be for something else.
   *
   * @param string $prefix
   *   The beginning of the variables, such as 'VORTEX_HOSTING_LAGOON_SSH'.
   *
   * @return list<string>
   *   The variables.
   */
  protected function findSetSsh(string $prefix): array {
    $names = array_filter([$prefix . '_KEY', $prefix . '_FINGERPRINT'], fn(string $name): bool => $this->getValue($name) !== '');

    return [...array_values($names), ...(is_file($this->getValue($prefix . '_FILE')) ? [$prefix . '_FILE'] : [])];
  }

  /**
   * Gets the value of a variable.
   *
   * @param string $name
   *   The variable name.
   *
   * @return string
   *   The value, or an empty string if the variable is unset.
   */
  protected function getValue(string $name): string {
    return $this->variables->get($name)->value ?? '';
  }

}
