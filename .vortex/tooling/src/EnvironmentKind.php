<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\VortexTooling\Decision\Location;

/**
 * The kinds of environment that differ in what they have to reach.
 */
enum EnvironmentKind: string {

  // A person's machine.
  case Local = 'local';

  // A CI job that uses data.
  case CiData = 'ci-data';

  // The scheduled CI job that refreshes the data.
  case CiNightly = 'ci-nightly';

  case CiDeploy = 'ci-deploy';

  // A CI job that uses no data and deploys nothing.
  case CiOther = 'ci-other';

  // An environment on Lagoon other than Production.
  case Lagoon = 'lagoon';

  // An environment on Acquia other than Production.
  case Acquia = 'acquia';

  case Production = 'production';

  /**
   * Finds the kind from an environment's variables.
   *
   * @param array<string, string> $variables
   *   Variables of the environment, keyed by name.
   *
   * @return self
   *   The kind.
   */
  public static function detect(array $variables): self {
    return match (Location::detect($variables)) {
      Location::Local => self::Local,
      Location::Production => self::Production,
      Location::Hosting => ($variables['AH_SITE_ENVIRONMENT'] ?? '') !== '' ? self::Acquia : self::Lagoon,
      Location::Ci => match (self::findJob($variables)) {
        'deploy', 'deploy-tags' => self::CiDeploy,
        'lint', 'cleanup' => self::CiOther,
        'refresh-database' => self::CiNightly,
        'build' => ($variables['GITHUB_EVENT_NAME'] ?? '') === 'schedule' ? self::CiNightly : self::CiData,
        // A project can add jobs, and a missing key has to stop them too.
        default => self::CiData,
      },
    };
  }

  /**
   * Finds the name of the CI job.
   *
   * @param array<string, string> $variables
   *   Variables of the environment, keyed by name.
   *
   * @return string
   *   The name, or an empty string if the CI provider gives none.
   */
  public static function findJob(array $variables): string {
    $job = $variables['GITHUB_JOB'] ?? '';

    return $job !== '' ? $job : $variables['CIRCLE_JOB'] ?? '';
  }

  /**
   * Checks whether the environment is a CI job.
   *
   * @return bool
   *   TRUE if it is.
   */
  public function isCi(): bool {
    return in_array($this, [self::CiData, self::CiNightly, self::CiDeploy, self::CiOther], TRUE);
  }

  /**
   * Checks whether the environment is on hosting.
   *
   * @return bool
   *   TRUE if it is.
   */
  public function isHosting(): bool {
    return in_array($this, [self::Lagoon, self::Acquia, self::Production], TRUE);
  }

}
