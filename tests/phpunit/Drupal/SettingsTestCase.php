<?php

declare(strict_types=1);

namespace Drupal;

use DrevOps\EnvironmentDetector\Environment;
use PHPUnit\Framework\TestCase;

/**
 * Class SettingsTestCase.
 *
 * Base class for testing Drupal settings.
 *
 *  phpcs:disable Drupal.NamingConventions.ValidVariableName.LowerCamelName
 */
abstract class SettingsTestCase extends TestCase {

  /**
   * Defines a constant for the name of the 'testing' environment.
   *
   * This is used to differentiate between the environment names set in
   * settings.php and the environment used to test configs and settings
   * in environment-less way.
   */
  final const ENVIRONMENT_SUT = 'env-testing';

  /**
   * Defines a constant for the name of the 'local' environment.
   */
  final const ENVIRONMENT_LOCAL = 'local';

  /**
   * Defines a constant for the name of the 'ci' environment.
   */
  final const ENVIRONMENT_CI = 'ci';

  /**
   * Defines a constant for the name of the 'stage' environment.
   */
  final const ENVIRONMENT_STAGE = 'stage';

  /**
   * Defines a constant for the name of the 'uat' environment.
   */
  final const ENVIRONMENT_UAT = 'uat';

  /**
   * Defines a constant for the name of the 'development' environment.
   */
  final const ENVIRONMENT_DEV = 'development';

  /**
   * Defines a constant for the name of the 'production' environment.
   */
  final const ENVIRONMENT_PROD = 'production';

  /**
   * Defines a constant for the name of the 'preview' environment.
   */
  final const ENVIRONMENT_PREVIEW = 'preview';

  /**
   * Defines a constant for the hash salt set by default in every test.
   */
  final const HASH_SALT = 'test_hash_salt';

  /**
   * Defines a constant for the allowed environment variables.
   *
   * These variables are used to filter the environment variables that are set
   * during the test setup. This is to ensure that only relevant variables are
   * set and to avoid conflicts with other environment variables.
   *
   * Consumer sites should update this list if they need to add additional
   * environment variables that are not part of the default set.
   */
  const ALLOWED_ENV_VARS = [
    // Service variables.
    'DATABASE_',
    // phpcs:ignore #;< MIGRATION
    'DATABASE2_',
    // phpcs:ignore #;> MIGRATION
    'REDIS_',
    'CLAMAV_',
    'COMPOSE_',
    'GITHUB_',
    'PACKAGE_',
    'DOCKER_',
    // Vortex and Drupal variables.
    'VORTEX_',
    'DRUPAL_',
    // Environment detector variables.
    'ENVIRONMENT_',
    'LOCALDEV_URL',
  ];

  /**
   * Application root.
   *
   * @var string
   */
  protected $app_root;

  /**
   * Site path.
   *
   * @var string
   */
  protected $site_path;

  /**
   * Array of configuration.
   *
   * @var array
   */
  protected $config;

  /**
   * Array of settings.
   *
   * @var array
   */
  protected $settings;

  /**
   * Array of databases.
   *
   * @var array
   */
  protected $databases;

  /**
   * Array of environment variables.
   *
   * @var array
   */
  protected $envVars = [];

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->unsetEnvVars();

    parent::tearDown();
  }

  /**
   * Set environment variables.
   *
   * @param array $vars
   *   Array of environment variables.
   */
  protected function setEnvVars(array $vars): void {
    // Unset the existing environment variable if not set in the test.
    $vars['TMP'] ??= NULL;

    // Unset the existing environment variable if not set in the test.
    $vars['DRUPAL_CONFIG_PATH'] ??= NULL;

    // Do not enforce the CI environment unless it is explicitly set.
    $vars['CI'] ??= FALSE;

    // Do not let a real CI platform variable leak in and activate a detector
    // platform during the test run. NULL unsets it so the platform reports
    // inactive; an empty string would still count as present.
    $vars['CIRCLECI'] ??= NULL;

    // Clear any leaked detected type unless a test pre-sets ENVIRONMENT_TYPE to
    // force one (the detector treats a pre-set value as an override).
    $vars['ENVIRONMENT_TYPE'] ??= NULL;

    // Hosted environments require a hash salt. A test passes NULL to unset it.
    if (!array_key_exists('DRUPAL_HASH_SALT', $vars)) {
      $vars['DRUPAL_HASH_SALT'] = self::HASH_SALT;
    }

    // Filtered real vars without a value to unset them in the lines below.
    $vars_real = self::getRealEnvVarsFilteredNoValues(static::ALLOWED_ENV_VARS);

    // Passed vars + existing vars + filtered real vars.
    $this->envVars = $vars + $this->envVars + $vars_real;

    foreach ($this->envVars as $name => $value) {
      // Unset the variable if it has a value of NULL.
      if (is_null($value)) {
        putenv($name);
      }
      else {
        putenv(sprintf('%s=%s', $name, $value));
      }
    }
  }

  /**
   * Get real environment variables with no values.
   *
   * @param array $prefixes
   *   Array of prefixes to filter the variables by.
   *
   * @return array
   *   Array of environment variables.
   */
  protected static function getRealEnvVarsFilteredNoValues(array $prefixes = []): array {
    $vars = getenv();

    $vars = array_filter(array_keys($vars), static fn(string $key): bool => array_any($prefixes, fn($prefix): bool => str_starts_with($key, (string) $prefix)));

    return array_fill_keys($vars, NULL);
  }

  /**
   * Set environment variables.
   */
  protected function unsetEnvVars(): void {
    foreach (array_keys($this->envVars) as $name) {
      putenv($name);
    }
  }

  /**
   * Require settings file.
   *
   * @param array $pre_settings
   *   Array of settings to pre-populate.
   * @param array $pre_config
   *   Array of config to pre-populate.
   * @param bool $reset_detector
   *   Whether to reset the environment detector before the require. Without a
   *   reset, the require behaves like a repeated include in the same process.
   */
  protected function requireSettingsFile(array $pre_settings = [], array $pre_config = [], bool $reset_detector = TRUE): void {
    $app_root = getcwd() . '/web';

    if (!file_exists($app_root)) {
      throw new \RuntimeException('Could not determine application root.');
    }

    $site_path = 'sites/default';
    $config = $pre_config;
    $settings = $pre_settings;
    $databases = [];

    // Reset the detector and the type it caches so each settings.php require
    // re-detects from the variables set for this test. The detector's Drupal
    // context holds the local $settings/$config by reference (via
    // environment.drupal.php), so its changes are captured in the local
    // variables above.
    if ($reset_detector) {
      Environment::reset(TRUE);
    }

    putenv('DRUPAL_SETTINGS_LOCAL_SKIP=1');
    require $app_root . DIRECTORY_SEPARATOR . $site_path . DIRECTORY_SEPARATOR . 'settings.php';
    putenv('DRUPAL_SETTINGS_LOCAL_SKIP');

    $this->app_root = $app_root;
    $this->site_path = $site_path;
    $this->config = $config;
    $this->settings = $settings;
    $this->databases = $databases;
  }

  /**
   * Require a per-module settings file with an explicit contrib path.
   *
   * Per-module settings files guarded by the presence of a module directory
   * are unreachable through the site's own contrib path when the module is not
   * required by the project.
   *
   * @param string $module
   *   Module name as it appears in the `settings.<module>.php` file name.
   * @param string $contrib_path
   *   Path to the contrib modules directory to expose to the settings file.
   * @param array $pre_settings
   *   Array of settings to pre-populate.
   * @param array $pre_config
   *   Array of configs to pre-populate.
   */
  protected function requireModuleSettingsFile(string $module, string $contrib_path, array $pre_settings = [], array $pre_config = []): void {
    $app_root = getcwd() . '/web';

    if (!file_exists($app_root)) {
      throw new \RuntimeException('Could not determine application root.');
    }

    $site_path = 'sites/default';
    $file = implode(DIRECTORY_SEPARATOR, [$app_root, $site_path, 'includes', 'modules', sprintf('settings.%s.php', $module)]);

    if (!file_exists($file)) {
      throw new \RuntimeException(sprintf('Settings file %s does not exist.', $file));
    }

    $config = $pre_config;
    $settings = $pre_settings;

    require $file;

    $this->app_root = $app_root;
    $this->site_path = $site_path;
    $this->config = $config;
    $this->settings = $settings;
  }

  /**
   * Assert that config retrieved from the real settings file match test data.
   *
   * @param array $expected
   *   Array of expected configs.
   * @param array $expected_keys_only
   *   Array of expected configs that will be asserted by keys and data type
   *   only. This is used for cases when the data should exist but the value
   *   is static. Supports only top-level keys.
   */
  protected function assertConfig(array $expected, array $expected_keys_only = []): void {
    $actual_keys_only = array_intersect_key($this->config, $expected_keys_only);
    $actual = array_diff_key($this->config, $expected_keys_only);

    $this->assertEquals($expected, $actual, 'Configs');
    $this->assertArrayContainsKeysTypes($expected_keys_only, $actual_keys_only, 'Config');
  }

  /**
   * Assert that config contains partial data.
   *
   * @param array $expected
   *   Array of expected configs.
   */
  protected function assertConfigContains(array $expected): void {
    $this->assertArraySubset($expected, $this->config, 'Config array contains');
  }

  /**
   * Assert that config does not contain partial data.
   *
   * @param array $expected
   *   Array of expected configs.
   */
  protected function assertConfigNotContains(array $expected): void {
    $this->assertArrayNotSubset($expected, $this->config, 'Config array does not contain');
  }

  /**
   * Assert that settings retrieved from the real settings file match test data.
   *
   * @param array $expected
   *   Array of expected setting.
   * @param array $expected_keys_only
   *   Array of expected setting that will be asserted by keys and data type
   *   only. This is used for cases when the data should exist but the value
   *   is static. Supports only top-level keys.
   */
  protected function assertSettings(array $expected, array $expected_keys_only = []): void {
    $actual_keys_only = array_intersect_key($this->settings, $expected_keys_only);
    $actual = array_diff_key($this->settings, $expected_keys_only);

    $this->assertEquals($expected, $actual, 'Settings');
    $this->assertArrayContainsKeysTypes($expected_keys_only, $actual_keys_only, 'Settings');
  }

  /**
   * Assert that settings contain partial data.
   *
   * @param array $expected
   *   Array of expected settings.
   */
  protected function assertSettingsContains(array $expected): void {
    $this->assertArraySubset($expected, $this->settings, 'Settings array contains');
  }

  /**
   * Assert that settings do not contain partial data.
   *
   * @param array $expected
   *   Array of expected settings.
   */
  protected function assertSettingsNotContains(array $expected): void {
    $this->assertArrayNotSubset($expected, $this->settings, 'Settings array does not contain');
  }

  /**
   * Assert that an array contains a subset.
   *
   * @param array $subset
   *   Array of subset to search for.
   * @param array $haystack
   *   Array to search in.
   * @param string $message
   *   Message to display on failure.
   */
  protected function assertArraySubset(array $subset, array $haystack, string $message = ''): void {
    foreach ($subset as $key => $value) {
      $this->assertTrue(array_key_exists($key, $haystack), $message . sprintf(': Key %s does not exist.', $key));

      if (is_array($value)) {
        $this->assertArraySubset($value, $haystack[$key], $message);
      }
      else {
        $this->assertEquals($value, $haystack[$key], $message);
      }
    }
  }

  /**
   * Assert that an array does not contain a subset.
   *
   * This is not a mirror of the assertArraySubset: it does not check the value
   * of the key, only the key itself.
   *
   * @param array $subset
   *   Array of subset to search for.
   * @param array $haystack
   *   Array to search in.
   * @param string $message
   *   Message to display on failure.
   */
  protected function assertArrayNotSubset(array $subset, array $haystack, string $message = ''): void {
    foreach ($subset as $key => $value) {
      if (is_array($value)) {
        $this->assertArrayNotSubset($value, $haystack[$key] ?? [], $message);
        continue;
      }

      $this->assertFalse(array_key_exists($key, $haystack), $message . sprintf(': Key %s exists at the deepest level.', $key));
    }
  }

  /**
   * Assert that an array contains a subset by keys and value data types.
   *
   * Used for cases when the data in array path should exist but the value
   * itself does not matter.
   *
   * @param array $subset
   *   Array to search for.
   * @param array $haystack
   *   Array to search in.
   * @param string $message
   *   Message to display on failure.
   */
  protected function assertArrayContainsKeysTypes(array $subset, array $haystack, string $message = ''): void {
    $message = empty($message) ? $message : $message . ': ';
    foreach ($subset as $key => $value) {
      $this->assertArrayHasKey($key, $haystack, $message . 'Keys of key-only values match');
      $this->assertEquals(gettype($value), gettype($haystack[$key]), $message . 'Types of key-only values match');
    }
  }

}
