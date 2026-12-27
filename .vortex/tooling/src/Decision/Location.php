<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\NamePatterns;

/**
 * Where a command does its work.
 */
enum Location: string {

  // A person's machine.
  case Local = 'local';

  case Ci = 'ci';

  // A hosting environment other than Production.
  case Hosting = 'hosting';

  case Production = 'production';

  /**
   * Finds the location from an environment's variables.
   *
   * A hosting environment is Production when the hosting says so, or when
   * 'VORTEX_ENVIRONMENT_PROD' names it. Either one is enough. Names and
   * patterns match as in the site's 'settings.environment.php'.
   *
   * @param array<string, string> $variables
   *   Variables of the environment, keyed by name.
   *
   * @return self
   *   The location.
   */
  public static function detect(array $variables): self {
    $acquia_name = $variables['AH_SITE_ENVIRONMENT'] ?? '';
    $lagoon_type = $variables['LAGOON_ENVIRONMENT_TYPE'] ?? '';
    $is_hosting = $acquia_name !== '' || in_array($lagoon_type, ['production', 'development'], TRUE) || isset($variables['LAGOON_KUBERNETES']);

    if (!$is_hosting) {
      return in_array(strtolower($variables['CI'] ?? ''), ['', '0', 'false'], TRUE) ? self::Local : self::Ci;
    }

    return self::isProductionByHosting($variables) || self::isProductionByName($variables) ? self::Production : self::Hosting;
  }

  /**
   * Checks whether the hosting says that an environment is Production.
   *
   * @param array<string, string> $variables
   *   Variables of the environment, keyed by name.
   *
   * @return bool|null
   *   The answer, or NULL if the hosting does not say.
   */
  public static function isProductionByHosting(array $variables): ?bool {
    $acquia_name = $variables['AH_SITE_ENVIRONMENT'] ?? '';
    $lagoon_type = $variables['LAGOON_ENVIRONMENT_TYPE'] ?? '';

    return match (TRUE) {
      $acquia_name === 'prod', $lagoon_type === 'production' => TRUE,
      $acquia_name !== '', $lagoon_type === 'development' => FALSE,
      default => NULL,
    };
  }

  /**
   * Checks whether the project's settings make an environment Production.
   *
   * @param array<string, string> $variables
   *   Variables of the environment, keyed by name.
   *
   * @return bool|null
   *   The answer, or NULL if the project does not say, or the hosting gives the
   *   environment no name.
   */
  public static function isProductionByName(array $variables): ?bool {
    $patterns = $variables['VORTEX_ENVIRONMENT_PROD'] ?? '';
    $name = EnvironmentName::findHostingName($variables);

    return $patterns === '' || $name === '' ? NULL : NamePatterns::matches($patterns, $name);
  }

  /**
   * Checks whether the location is an environment on the hosting.
   *
   * @return bool
   *   TRUE for Production and every other hosting environment.
   */
  public function isHosting(): bool {
    return $this === self::Hosting || $this === self::Production;
  }

}
