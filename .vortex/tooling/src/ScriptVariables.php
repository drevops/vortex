<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Derives the variables of the 'vortex-*' scripts from the project's variables.
 *
 * The 'vortex' application does not use it. The class has no dependencies,
 * because the scripts run without the Composer autoloader.
 */
class ScriptVariables {

  /**
   * Settings of a place by provider, as the setting and the script's name.
   */
  const PLACE_SETTINGS = [
    'acquia' => [
      'KEY' => 'ACQUIA_KEY',
      'SECRET' => 'ACQUIA_SECRET',
      'APP_NAME' => 'ACQUIA_APP_NAME',
      'DB_NAME' => 'ACQUIA_DB_NAME',
      'ENVIRONMENT' => 'ENVIRONMENT',
      'SSH_FILE' => 'SSH_FILE',
      'SSH_FINGERPRINT' => 'SSH_FINGERPRINT',
    ],
    'ftp' => [
      'HOST' => 'FTP_HOST',
      'PORT' => 'FTP_PORT',
      'TLS' => 'FTP_TLS',
      'USER' => 'FTP_USER',
      'PASS' => 'FTP_PASS',
      'DIR' => 'FTP_DIR',
      'FILE' => 'FTP_FILE',
    ],
    'lagoon' => [
      'PROJECT' => 'LAGOON_PROJECT',
      'ENVIRONMENT' => 'ENVIRONMENT',
      'INSTANCE' => 'LAGOON_INSTANCE',
      'INSTANCE_GRAPHQL' => 'LAGOON_INSTANCE_GRAPHQL',
      'SSH_HOST' => 'LAGOON_SSH_HOST',
      'SSH_PORT' => 'LAGOON_SSH_PORT',
      'SSH_FILE' => 'SSH_FILE',
      'SSH_FINGERPRINT' => 'SSH_FINGERPRINT',
    ],
    's3' => [
      'BUCKET' => 'S3_BUCKET',
      'REGION' => 'S3_REGION',
      'PREFIX' => 'S3_PREFIX',
      'KEY' => 'S3_ACCESS_KEY',
      'SECRET' => 'S3_SECRET_KEY',
      'FILE' => 'S3_DB_FILE',
    ],
    'url' => ['ADDRESS' => 'URL', 'UNZIP_PASSWORD' => 'UNZIP_PASSWORD'],
  ];

  /**
   * Derives the variables that are not set.
   *
   * @param array<string, string> $variables
   *   The variables of the process, with the ones of the project.
   * @param array<string, string> $committed
   *   The variables in the committed '.env', which cannot turn sanitizing off.
   *
   * @return array<string, string>
   *   The missing variables of the scripts, keyed by name.
   */
  public static function derive(array $variables, array $committed = []): array {
    $derived = self::deriveDataset($variables, 'DB') + self::deriveDataset($variables, 'DB2') + self::deriveFiles($variables) + self::deriveHosting($variables);

    if (($variables['VORTEX_PROVISION_SANITIZE'] ?? '') === '0' && ($committed['VORTEX_PROVISION_SANITIZE'] ?? '1') === '1') {
      $derived['VORTEX_PROVISION_SANITIZE_DB_SKIP'] = '1';
    }

    return array_diff_key($derived, $variables);
  }

  /**
   * Derives the variables of a database.
   *
   * @param array<string, string> $variables
   *   The variables.
   * @param string $dataset
   *   The dataset: 'DB' or 'DB2'.
   *
   * @return array<string, string>
   *   The variables of the scripts.
   */
  protected static function deriveDataset(array $variables, string $dataset): array {
    $prefix = 'VORTEX_' . $dataset;

    if (!isset($variables[$prefix . '_PULL_FROM'])) {
      return [];
    }

    $fetch = 'VORTEX_FETCH_' . $dataset;
    $push = 'VORTEX_PUSH_' . $dataset;
    $from = $variables[$prefix . '_PULL_FROM'];
    $origin = $variables[$prefix . '_ORIGIN'] ?? '';
    $file = strtolower($dataset) . '.sql';
    $depots = self::findDepots($variables, $prefix);
    $push_to = array_filter(array_map(trim(...), explode(',', $variables[$prefix . '_PUSH_TO'] ?? '')));
    // The first depot of a provider gives the settings, so the depot to pull
    // from goes first, and then the ones to push to.
    $depots = array_intersect_key($depots, [$from => TRUE]) + array_intersect_key($depots, array_flip($push_to)) + $depots;
    $dumps = array_intersect($depots, ['ftp', 's3']);
    $store = $dumps[$from] ?? '';
    $is_image = ($variables[$prefix . '_STORAGE'] ?? '') === 'image';
    $origin_source = self::findSource($variables, $from, $origin);

    $derived = [
      $fetch . '_FILE' => $file,
      $fetch . '_SOURCE' => $is_image ? 'container_registry' : $origin_source,
      $fetch . '_STORE' => $is_image ? '' : $store,
      $fetch . '_ENVIRONMENT' => self::findEnvironment($variables, $from),
      // The store is always pushed to, so it is not named again.
      $push . '_DESTINATIONS' => implode(',', array_diff(array_unique(array_intersect_key($dumps, array_flip($push_to))), [$store])),
    ];

    if ($is_image) {
      $derived['VORTEX_REFRESH_' . $dataset . '_SOURCE'] = $origin_source;
      $derived['VORTEX_REFRESH_' . $dataset . '_PROCEED'] = in_array('registry', array_intersect_key($depots, array_flip($push_to)), TRUE) ? '1' : '';
    }

    // The scripts have 1 set of settings per provider. All of them come from
    // the same place, so the credentials of a server never reach another one.
    $settings = self::renameSettings($variables, $prefix . '_ORIGIN', $origin, $fetch);
    $providers = [];

    foreach ($depots as $name => $provider) {
      if (in_array($provider, $providers, TRUE)) {
        continue;
      }

      $providers[] = $provider;
      $variable = $prefix . '_' . strtoupper($name);

      if ($provider === 'registry') {
        $registry = $variable . '_REGISTRY_';
        // Both databases share these names. An empty value keeps the settings
        // of another registry out.
        $settings += [
          'VORTEX_CONTAINER_REGISTRY' => $variables[$registry . 'HOST'] ?? '',
          'VORTEX_CONTAINER_REGISTRY_USER' => $variables[$registry . 'USER'] ?? '',
          'VORTEX_CONTAINER_REGISTRY_PASS' => $variables[$registry . 'PASS'] ?? '',
        ];

        continue;
      }

      $settings += self::renameSettings($variables, $variable, $provider, $push);

      if ($provider !== $origin) {
        $settings += self::renameSettings($variables, $variable, $provider, $fetch);
      }
    }

    if (in_array('ftp', [$origin, ...$depots], TRUE)) {
      $settings += [$fetch . '_FTP_PORT' => '21', $fetch . '_FTP_TLS' => '1', $fetch . '_FTP_FILE' => $file];
    }

    // Without its own values, a push uses the ones of the fetch.
    if (in_array('ftp', $depots, TRUE)) {
      $settings += [$push . '_FTP_PORT' => '21', $push . '_FTP_TLS' => '1', $push . '_FTP_FILE' => $file];
    }

    return $settings + $derived;
  }

  /**
   * Derives the variables of the public files.
   *
   * @param array<string, string> $variables
   *   The variables.
   *
   * @return array<string, string>
   *   The variables of the scripts.
   */
  protected static function deriveFiles(array $variables): array {
    if (!isset($variables['VORTEX_FILES_PULL_FROM'])) {
      return [];
    }

    $from = $variables['VORTEX_FILES_PULL_FROM'];
    $origin = $variables['VORTEX_FILES_ORIGIN'] ?? '';

    return self::renameSettings($variables, 'VORTEX_FILES_ORIGIN', $origin, 'VORTEX_FETCH_FILES') + [
      'VORTEX_FETCH_FILES_SOURCE' => self::findSource($variables, $from, $origin),
      'VORTEX_FETCH_FILES_ENVIRONMENT' => self::findEnvironment($variables, $from),
    ];
  }

  /**
   * Derives the variables of the project's hosting.
   *
   * @param array<string, string> $variables
   *   The variables.
   *
   * @return array<string, string>
   *   The variables of the scripts.
   */
  protected static function deriveHosting(array $variables): array {
    $derived = self::rename($variables, [
      'VORTEX_HOSTING_ACQUIA_KEY' => 'VORTEX_ACQUIA_KEY',
      'VORTEX_HOSTING_ACQUIA_SECRET' => 'VORTEX_ACQUIA_SECRET',
      'VORTEX_HOSTING_ACQUIA_APP_NAME' => 'VORTEX_ACQUIA_APP_NAME',
      'VORTEX_HOSTING_ACQUIA_DB_NAME' => 'VORTEX_FETCH_DB_ACQUIA_DB_NAME',
      'VORTEX_HOSTING_LAGOON_PROJECT' => 'LAGOON_PROJECT',
    ]);

    $hosting = $variables['VORTEX_HOSTING'] ?? '';

    if ($hosting !== 'acquia' && $hosting !== 'lagoon') {
      return $derived;
    }

    foreach (['VORTEX_FETCH_DB', 'VORTEX_FETCH_FILES'] as $fetch) {
      $names = ['SSH_FILE' => 'SSH_FILE', 'SSH_FINGERPRINT' => 'SSH_FINGERPRINT'];
      $names += $hosting === 'lagoon' ? [
        'SSH_HOST' => 'LAGOON_SSH_HOST',
        'SSH_PORT' => 'LAGOON_SSH_PORT',
        'INSTANCE' => 'LAGOON_INSTANCE',
        'INSTANCE_GRAPHQL' => 'LAGOON_INSTANCE_GRAPHQL',
      ] : [];

      foreach ($names as $setting => $name) {
        $derived += self::rename($variables, ['VORTEX_HOSTING_' . strtoupper($hosting) . '_' . $setting => $fetch . '_' . $name]);
      }
    }

    return $derived;
  }

  /**
   * Finds the source that the scripts fetch from when no store is used.
   *
   * @param array<string, string> $variables
   *   The variables.
   * @param string $from
   *   The usual place to pull from.
   * @param string $origin
   *   The provider of the origin, or an empty string without one.
   *
   * @return string
   *   The source, or 'none'.
   */
  protected static function findSource(array $variables, string $from, string $origin): string {
    $hosting = $variables['VORTEX_HOSTING'] ?? '';
    $is_environment = preg_match('/^(?:(?:origin|depot)\d*)?$/D', $from) !== 1;

    if ($origin !== '' && !($is_environment && $hosting !== '')) {
      return $origin;
    }

    return $from !== '' && $hosting !== '' ? $hosting : 'none';
  }

  /**
   * Finds the hosting environment that the scripts fetch from.
   *
   * @param array<string, string> $variables
   *   The variables.
   * @param string $from
   *   The usual place to pull from. A depot is filled from Production.
   *
   * @return string
   *   The name of the environment or the branch.
   */
  protected static function findEnvironment(array $variables, string $from): string {
    $name = preg_match('/^(?:(?:origin|depot)\d*)?$/D', $from) === 1 ? 'prod' : $from;

    if (!in_array($name, ['prod', 'stage', 'uat', 'dev'], TRUE)) {
      return $name;
    }

    // The variable can have several names, and patterns that name no single
    // environment.
    $names = array_filter(array_map(trim(...), explode(',', $variables['VORTEX_ENVIRONMENT_' . strtoupper($name)] ?? '')), static fn(string $name): bool => $name !== '' && strpbrk($name, '*?') === FALSE);

    return reset($names) ?: ($name === 'prod' && ($variables['VORTEX_HOSTING'] ?? '') === 'lagoon' ? 'main' : $name);
  }

  /**
   * Finds the depots of a dataset.
   *
   * @param array<string, string> $variables
   *   The variables.
   * @param string $prefix
   *   The beginning of the dataset's variables.
   *
   * @return array<string, string>
   *   The providers, keyed by the name of the depot, such as 'depot2'.
   */
  protected static function findDepots(array $variables, string $prefix): array {
    $depots = [];

    foreach ($variables as $name => $value) {
      if ($value !== '' && preg_match('/^' . $prefix . '_(DEPOT\d*)$/D', $name, $matches) === 1) {
        $depots[strtolower($matches[1])] = $value;
      }
    }

    ksort($depots, SORT_NATURAL);

    return $depots;
  }

  /**
   * Gives the settings of a place the names that the scripts read.
   *
   * @param array<string, string> $variables
   *   The variables.
   * @param string $place
   *   The variable of the place, such as 'VORTEX_DB_DEPOT2'.
   * @param string $provider
   *   The provider of the place.
   * @param string $prefix
   *   The beginning of the names that the scripts read.
   *
   * @return array<string, string>
   *   The variables of the scripts.
   */
  protected static function renameSettings(array $variables, string $place, string $provider, string $prefix): array {
    $names = [];

    foreach (self::PLACE_SETTINGS[$provider] ?? [] as $setting => $name) {
      $names[$place . '_' . strtoupper($provider) . '_' . $setting] = $prefix . '_' . $name;
    }

    return self::rename($variables, $names);
  }

  /**
   * Renames the variables that are set.
   *
   * @param array<string, string> $variables
   *   The variables.
   * @param array<string, string> $names
   *   The new names, keyed by the current ones.
   *
   * @return array<string, string>
   *   The values, keyed by the new names.
   */
  protected static function rename(array $variables, array $names): array {
    $renamed = [];

    foreach ($names as $from => $to) {
      if (isset($variables[$from])) {
        $renamed[$to] = $variables[$from];
      }
    }

    return $renamed;
  }

}
