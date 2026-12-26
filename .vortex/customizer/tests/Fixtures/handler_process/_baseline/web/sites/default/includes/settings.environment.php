<?php

/**
 * @file
 * The project's own environment names.
 *
 * Sets `ENVIRONMENT_TYPE` when the hosting environment matches one of the
 * `VORTEX_ENVIRONMENT_*` variables. The environment detector uses that value
 * instead of detecting the type. Without a match, detection is unchanged.
 *
 * Each variable holds comma-separated names or patterns, such as
 * `VORTEX_ENVIRONMENT_STAGE=staging,release/*`. In a pattern, `*` matches any
 * characters and `?` matches 1 character.
 *
 * Add the project's own rules to the end of this file. A rule sets the type
 * with `putenv('ENVIRONMENT_TYPE=<type>')`, and only when it is not set yet.
 *
 * This file is also loaded outside of Drupal, before Composer dependencies are
 * installed. Use only PHP functions and environment variables here.
 *
 * @see https://www.vortextemplate.com/docs/development/settings#using-your-own-environment-names
 */

declare(strict_types=1);

// The closure keeps the variables out of the including scope.
(static function (): void {
  if (getenv('ENVIRONMENT_TYPE')) {
    return;
  }

  // The deployed branch, or the environment name where the hosting has fixed
  // environments.
  $name = match (TRUE) {
    getenv('LAGOON_KUBERNETES') !== FALSE => (string) getenv('LAGOON_GIT_BRANCH'),
    getenv('AH_SITE_ENVIRONMENT') !== FALSE => (string) getenv('AH_SITE_ENVIRONMENT'),
    default => '',
  };

  if ($name === '') {
    return;
  }

  // The first match wins, so production protections apply when lists overlap.
  $types = [
    'VORTEX_ENVIRONMENT_PROD' => 'production',
    'VORTEX_ENVIRONMENT_STAGE' => 'stage',
    'VORTEX_ENVIRONMENT_UAT' => 'uat',
    'VORTEX_ENVIRONMENT_DEV' => 'development',
  ];

  foreach ($types as $variable => $type) {
    foreach (explode(',', (string) getenv($variable)) as $pattern) {
      $regex = str_replace(['\*', '\?'], ['.*', '.'], preg_quote(trim($pattern), '/'));

      if (preg_match('/^' . $regex . '$/D', $name)) {
        putenv('ENVIRONMENT_TYPE=' . $type);

        return;
      }
    }
  }
})();
