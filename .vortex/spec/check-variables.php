#!/usr/bin/env php
<?php

/**
 * @file
 * Checks Vortex variable names against the 2.x naming rules.
 *
 * Usage:
 *   php .vortex/spec/check-variables.php <file-or-directory>...
 *
 * Reads every 'VORTEX_*' name in the given files and reports each one that
 * breaks the rules in spec-v2.html, sections 11 and 12. An HTML file
 * is read only up to its first appendix, which quotes the current names.
 *
 * Exits with 1 when any name breaks a rule.
 */

declare(strict_types=1);

const DATASETS = ['DB', 'DB2', 'FILES', 'FILES2'];

const DATABASE_DATASETS = ['DB', 'DB2'];

const ORIGIN_PROVIDERS = ['ACQUIA', 'FTP', 'LAGOON', 'S3', 'URL'];

const DEPOT_PROVIDERS = ['FTP', 'REGISTRY', 'S3'];

const SETTINGS = [
  'ACQUIA' => ['KEY', 'SECRET', 'APP_NAME', 'ENVIRONMENT', 'DB_NAME', 'BACKUP_WAIT_INTERVAL', 'BACKUP_MAX_WAIT', 'SSH_FILE', 'SSH_FINGERPRINT', 'SSH_KEY', 'REMOTE_DIR'],
  'FTP' => ['HOST', 'PORT', 'TLS', 'USER', 'PASS', 'DIR', 'FILE'],
  'LAGOON' => ['PROJECT', 'ENVIRONMENT', 'INSTANCE', 'INSTANCE_GRAPHQL', 'REUSE_MAX_AGE', 'STATUS_RETRIES', 'STATUS_INTERVAL', 'DOWNLOAD_TIMEOUT', 'SSH_HOST', 'SSH_PORT', 'SSH_FILE', 'SSH_FINGERPRINT', 'SSH_KEY', 'REMOTE_DIR'],
  'REGISTRY' => ['HOST', 'REPOSITORY', 'BASE', 'USER', 'PASS'],
  'S3' => ['KEY', 'SECRET', 'BUCKET', 'REGION', 'PREFIX', 'FILE', 'STORAGE_CLASS'],
  'URL' => ['ADDRESS', 'UNZIP_PASSWORD'],
];

const HOSTING_SETTINGS = [
  'ACQUIA' => ['KEY', 'SECRET', 'APP_NAME', 'DB_NAME', 'BACKUP_WAIT_INTERVAL', 'BACKUP_MAX_WAIT', 'SSH_FILE', 'SSH_FINGERPRINT', 'SSH_KEY'],
  'LAGOON' => ['PROJECT', 'INSTANCE', 'INSTANCE_GRAPHQL', 'REUSE_MAX_AGE', 'STATUS_RETRIES', 'STATUS_INTERVAL', 'DOWNLOAD_TIMEOUT', 'SSH_HOST', 'SSH_PORT', 'SSH_FILE', 'SSH_FINGERPRINT', 'SSH_KEY'],
];

const ENVIRONMENTS = ['PROD', 'STAGE', 'UAT', 'DEV'];

const OPERATION_PARAMETERS = [
  'PULL' => ['FROM', 'DEPOT', 'SANITIZE', 'NEW', 'EXCLUDE', 'MAX_AGE_HOURS', 'SKIP'],
  'PUSH' => ['DEPOTS', 'SANITIZE'],
  'IMPORT' => ['SANITIZE'],
  'EXPORT' => ['SANITIZE', 'KEEP_DAYS', 'STRUCTURE_TABLES'],
  'SANITIZE' => ['EMAIL', 'PASSWORD', 'REPLACE_USERNAME_WITH_EMAIL', 'SQL_FILE', 'SCRIPT'],
];

const PROVISION_PARAMETERS = ['FROM', 'TYPE', 'OVERRIDE_DB', 'SANITIZE', 'FALLBACK_TO_PROFILE', 'USE_MAINTENANCE_MODE', 'POST_OPERATIONS_SKIP', 'CACHE_REBUILD_AFTER_DB_UPDATE_SKIP', 'CONFIG_IMPORT_REPEAT', 'LOG', 'VERIFY_CONFIG_UNCHANGED_AFTER_UPDATE', 'VERIFY_CONFIG_UNCHANGED_AFTER_PROVISION', 'VERIFY_STATUS_REPORT', 'VERIFY_STATUS_REPORT_EXCLUDE', 'ACQUIA_SKIP', 'SKIP', 'LOG_ACTIVE'];

// Steps of 'vortex provision'; each takes VORTEX_PROVISION_<step>_OPTIONS.
const PROVISION_STEPS = ['LOAD_DB', 'INSTALL_PROFILE', 'ENABLE_MAINTENANCE', 'SET_SITE_UUID', 'UPDATE_DB', 'CLEAR_CACHE_AFTER_UPDATE', 'IMPORT_CONFIG', 'CLEAR_CACHE_AFTER_CONFIG', 'ENABLE_MODULES', 'RUN_DEPLOY_HOOKS', 'SANITIZE_DB', 'DISABLE_MAINTENANCE', 'CHECK_CONFIG', 'CHECK_STATUS'];

// First words of names outside the data schema, which are not checked.
const OUTSIDE_PREFIXES = ['CHECK', 'CI', 'COMPOSER', 'CORRECTION', 'DBUI', 'DEBUG', 'DEPLOY', 'DREVOPS', 'FRONTEND', 'HOST', 'LAGOONCLI', 'LOCALDEV', 'LOGIN', 'NOTIFY', 'PLATFORM', 'PURGE', 'SCRIPTS', 'SHOW', 'SSH', 'STACK', 'UNBLOCK', 'YES'];

const FORBIDDEN_WORDS = ['PROVIDER', 'STORE', 'SOURCE', 'FETCH'];

const SCRIPT_VERBS = ['PULL', 'PUSH', 'IMPORT', 'EXPORT', 'SANITIZE', 'REFRESH', 'CLEAN', 'INSTALL'];

const DATABASE_ONLY_SETTINGS = [
  'ACQUIA' => ['DB_NAME', 'BACKUP_WAIT_INTERVAL', 'BACKUP_MAX_WAIT'],
  'LAGOON' => ['REUSE_MAX_AGE', 'STATUS_RETRIES', 'STATUS_INTERVAL', 'DOWNLOAD_TIMEOUT'],
];

const FILES_ONLY_SETTINGS = [
  'ACQUIA' => ['REMOTE_DIR'],
];

const SANITIZE_PARAMETERS = [
  'DB' => ['EMAIL', 'PASSWORD', 'REPLACE_USERNAME_WITH_EMAIL', 'SQL_FILE', 'SCRIPT'],
  'DB2' => ['SQL_FILE', 'SCRIPT'],
  'FILES' => ['SCRIPT'],
  'FILES2' => ['SCRIPT'],
];

/**
 * Returns the reason a name breaks the rules, or NULL when it follows them.
 *
 * Names outside the data schema, such as 'VORTEX_NOTIFY_*', are not checked
 * and return NULL.
 */
function check_name(string $name): ?string {
  $words = explode('_', substr($name, strlen('VORTEX_')));

  foreach (FORBIDDEN_WORDS as $forbidden) {
    if (in_array($forbidden, $words, TRUE)) {
      return sprintf('uses the word %s, which is never part of a name', $forbidden);
    }
  }

  $joined = '_' . implode('_', $words) . '_';

  if (str_contains($joined, '_CONTAINER_REGISTRY_') || str_contains($joined, '_REGISTRY_CONTAINER_')) {
    return 'puts CONTAINER next to REGISTRY; REGISTRY alone names the provider';
  }

  $first = $words[0];
  $rest = implode('_', array_slice($words, 1));

  if (in_array($first, SCRIPT_VERBS, TRUE)) {
    return sprintf('starts with the operation %s; operations follow the dataset: VORTEX_<dataset>_%s_<parameter>', $first, $first);
  }

  if ($first === 'PROVISION') {
    $is_step_option = str_ends_with($rest, '_OPTIONS') && in_array(substr($rest, 0, -strlen('_OPTIONS')), PROVISION_STEPS, TRUE);

    return $is_step_option || in_array($rest, PROVISION_PARAMETERS, TRUE) ? NULL : sprintf('%s is not a provisioning parameter', $rest);
  }

  if (isset(SETTINGS[$first])) {
    return sprintf('starts with the provider %s; HOSTING or a dataset and a location go first: VORTEX_HOSTING_%s_*, VORTEX_<dataset>_ORIGIN_%s_* or VORTEX_<dataset>_DEPOT_%s_*', $first, $first, $first, $first);
  }

  if ($first === 'HOSTING') {
    return $rest === '' ? NULL : check_hosting_name($rest);
  }

  if ($first === 'ENVIRONMENT') {
    return in_array($rest, ENVIRONMENTS, TRUE) ? NULL : sprintf('%s is not one of %s', $rest, implode(', ', ENVIRONMENTS));
  }

  if (in_array($first, DATASETS, TRUE)) {
    return check_dataset_name($first, $rest);
  }

  if (in_array($first, OUTSIDE_PREFIXES, TRUE)) {
    return NULL;
  }

  // An unknown first word followed by data words is a typo or a misordered
  // data name, such as 'VORTEX_DB3_ORIGIN' or 'VORTEX_SEED_DB_IMAGE_DIR'.
  $data_words = array_merge(DATASETS, SCRIPT_VERBS, array_keys(SETTINGS), ['ORIGIN', 'DEPOT', 'DEPOTS']);
  $found = array_values(array_intersect(array_slice($words, 1), $data_words));

  if ($found !== []) {
    return sprintf('starts with the unknown word %s but uses the data word %s; data names start with a dataset, PROVISION or HOSTING', $first, $found[0]);
  }

  return NULL;
}

/**
 * Checks a setting of the project's hosting: VORTEX_HOSTING_<provider>_<setting>.
 */
function check_hosting_name(string $rest): ?string {
  foreach (HOSTING_SETTINGS as $provider => $settings) {
    if (str_starts_with($rest, $provider . '_')) {
      $setting = substr($rest, strlen($provider) + 1);

      return in_array($setting, $settings, TRUE) ? NULL : sprintf('%s is not a setting of the %s hosting', $setting, $provider);
    }
  }

  return sprintf('%s is not a hosting setting; the hosting is one of %s', $rest, implode(', ', array_keys(HOSTING_SETTINGS)));
}

/**
 * Checks the part of a dataset variable that follows the dataset.
 */
function check_dataset_name(string $dataset, string $rest): ?string {
  $is_database = in_array($dataset, DATABASE_DATASETS, TRUE);

  $definitions = ['DIR', 'ORIGIN', 'DEPOTS', 'DEPOT_KEEP_DAYS'];

  if ($is_database) {
    array_push($definitions, 'STORAGE', 'IMAGE');
  }

  if (in_array($rest, $definitions, TRUE)) {
    return NULL;
  }

  foreach (['ORIGIN' => ORIGIN_PROVIDERS, 'DEPOT' => DEPOT_PROVIDERS] as $location => $providers) {
    if (!str_starts_with($rest, $location . '_')) {
      continue;
    }

    $setting_part = substr($rest, strlen($location) + 1);

    foreach ($providers as $provider) {
      if (!str_starts_with($setting_part, $provider . '_')) {
        continue;
      }

      if ($provider === 'REGISTRY' && !$is_database) {
        return 'a registry depot exists only in database datasets';
      }

      $setting = substr($setting_part, strlen($provider) + 1);

      if (!in_array($setting, SETTINGS[$provider], TRUE)) {
        return sprintf('%s is not one of the %s settings', $setting, $provider);
      }

      if (!$is_database && in_array($setting, DATABASE_ONLY_SETTINGS[$provider] ?? [], TRUE)) {
        return sprintf('%s %s applies to database datasets only', $provider, $setting);
      }

      if ($is_database && in_array($setting, FILES_ONLY_SETTINGS[$provider] ?? [], TRUE)) {
        return sprintf('%s %s applies to files datasets only', $provider, $setting);
      }

      return NULL;
    }

    return sprintf('the %s provider is not one of %s', strtolower($location), implode(', ', $providers));
  }

  foreach (OPERATION_PARAMETERS as $operation => $parameters) {
    if (!str_starts_with($rest, $operation . '_')) {
      continue;
    }

    $parameter = substr($rest, strlen($operation) + 1);

    if (!in_array($parameter, $parameters, TRUE)) {
      return sprintf('%s is not a %s parameter', $parameter, $operation);
    }

    if ($operation === 'SANITIZE' && !in_array($parameter, SANITIZE_PARAMETERS[$dataset], TRUE)) {
      return sprintf('SANITIZE_%s does not apply to %s; it takes %s', $parameter, $dataset, implode(', ', SANITIZE_PARAMETERS[$dataset]));
    }

    if ($is_database && in_array($parameter, ['EXCLUDE', 'FORCE', 'SKIP'], TRUE)) {
      return sprintf('PULL_%s applies to files datasets only', $parameter);
    }

    if (!$is_database && ($operation === 'IMPORT' || $parameter === 'STRUCTURE_TABLES')) {
      return sprintf('%s_%s applies to database datasets only', $operation, $parameter);
    }

    return NULL;
  }

  return sprintf('%s is not a definition, a location setting or a command default', $rest);
}

/**
 * Returns the text to scan: an HTML file stops at its first appendix.
 */
function read_text(string $path): string {
  $text = (string) file_get_contents($path);

  if (str_ends_with($path, '.html')) {
    $appendix = strpos($text, 'id="s-appendix-');
    $text = $appendix === FALSE ? $text : substr($text, 0, $appendix);
    $text = html_entity_decode(strip_tags($text));
  }

  return $text;
}

/**
 * Returns every file under the given paths.
 */
function collect_files(array $paths): array {
  $files = [];

  foreach ($paths as $path) {
    if (is_file($path)) {
      $files[] = $path;

      continue;
    }

    if (!is_dir($path)) {
      throw new RuntimeException(sprintf('Not a file or directory: %s', $path));
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
      if ($file->isFile()) {
        $files[] = $file->getPathname();
      }
    }
  }

  sort($files);

  return $files;
}

function main(array $argv): int {
  $paths = array_slice($argv, 1);

  if ($paths === []) {
    fwrite(STDERR, "Usage: php check-variables.php <file-or-directory>...\n");

    return 2;
  }

  $violations = [];
  $checked = 0;

  foreach (collect_files($paths) as $file) {
    foreach (explode("\n", read_text($file)) as $index => $line) {
      // A name ending in '_' is a pattern prefix, such as 'VORTEX_DB_PULL_*', and
      // one followed by '$' or '{' is an indexed lookup, such as
      // 'VORTEX_DB${index}_IMAGE'; neither is a complete name.
      preg_match_all('/\bVORTEX_[A-Z0-9_]*[A-Z0-9]\b(?![_$\{])/', $line, $matches);

      foreach (array_unique($matches[0]) as $name) {
        $checked++;
        $reason = check_name($name);

        if ($reason !== NULL) {
          $violations[$name][] = sprintf('%s:%d: %s', $file, $index + 1, $reason);
        }
      }
    }
  }

  ksort($violations);

  foreach ($violations as $name => $places) {
    printf("%s\n  %s\n", $name, implode("\n  ", array_unique($places)));
  }

  printf("Checked %d names: %d break the rules.\n", $checked, count($violations));

  return $violations === [] ? 0 : 1;
}

exit(main($argv));
