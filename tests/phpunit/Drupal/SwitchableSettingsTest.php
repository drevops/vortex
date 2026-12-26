<?php

declare(strict_types=1);

namespace Drupal;

// phpcs:ignore #;< MODULE_FAST_404
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
// phpcs:ignore #;> MODULE_FAST_404
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Class ToggleableSettingsTest.
 *
 * Tests for Drupal settings that can be enabled or disabled. These are "unit"
 * tests for the business logic of specific settings' variables.
 *
 * Tests appear in the alphabetical order as per files
 * in "sites/default/includes".
 */
#[Group('drupal_settings')]
class SwitchableSettingsTest extends SettingsTestCase {

  // phpcs:ignore #;< MODULE_FAST_404

  /**
   * Path to the contrib modules directory fixture.
   */
  protected ?string $contribFixture = NULL;

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if (!is_null($this->contribFixture)) {
      $this->removeContribFixture($this->contribFixture);
    }

    parent::tearDown();
  }

  // phpcs:ignore #;> MODULE_FAST_404
  // phpcs:ignore #;< OFFSITE_BACKUPS

  /**
   * Test off-site backups config.
   */
  #[DataProvider('dataProviderBackupMigrate')]
  public function testBackupMigrate(string $env, array $vars, bool $expected_enabled, array $pre_config = []): void {
    $this->setEnvVars($vars + ['ENVIRONMENT_TYPE' => $env]);

    $this->requireSettingsFile([], $pre_config);

    foreach (['offsite_database', 'offsite_files'] as $id) {
      $this->assertSame($expected_enabled, $this->config['backup_migrate.backup_migrate_schedule.' . $id]['enabled']);

      $destination = 'backup_migrate.backup_migrate_destination.' . $id;

      if ($expected_enabled) {
        $this->assertSame(['s3_bucket' => 'example-bucket', 's3_region' => 'ap-southeast-2'], $this->config[$destination]['config']);
      }
      else {
        $this->assertArrayNotHasKey($destination, $this->config);
      }
    }
  }

  /**
   * Data provider for testBackupMigrate().
   */
  public static function dataProviderBackupMigrate(): \Iterator {
    $vars = [
      'DRUPAL_BACKUP_S3_BUCKET' => 'example-bucket',
      'DRUPAL_BACKUP_S3_REGION' => 'ap-southeast-2',
      'DRUPAL_BACKUP_S3_ACCESS_KEY' => 'example_access_key',
      'DRUPAL_BACKUP_S3_SECRET_KEY' => 'example_secret_key',
    ];

    $pre_config = [
      'backup_migrate.backup_migrate_schedule.offsite_database' => ['enabled' => TRUE],
      'backup_migrate.backup_migrate_schedule.offsite_files' => ['enabled' => TRUE],
    ];

    yield 'production' => [self::ENVIRONMENT_PROD, $vars, TRUE];
    yield 'production, no variables' => [self::ENVIRONMENT_PROD, [], FALSE];
    yield 'production, no variables, schedules enabled' => [self::ENVIRONMENT_PROD, [], FALSE, $pre_config];

    foreach (array_keys($vars) as $name) {
      yield 'production, unset ' . $name => [self::ENVIRONMENT_PROD, array_diff_key($vars, [$name => TRUE]), FALSE];
      yield 'production, empty ' . $name => [self::ENVIRONMENT_PROD, [$name => ''] + $vars, FALSE];
    }

    foreach ([self::ENVIRONMENT_LOCAL, self::ENVIRONMENT_CI, self::ENVIRONMENT_DEV, self::ENVIRONMENT_STAGE, self::ENVIRONMENT_PREVIEW, self::ENVIRONMENT_SUT] as $env) {
      yield $env => [$env, $vars, FALSE];
      yield $env . ', schedules enabled' => [$env, $vars, FALSE, $pre_config];
    }
  }

  // phpcs:ignore #;> OFFSITE_BACKUPS
  // phpcs:ignore #;< SERVICE_ANTIVIRUS

  /**
   * Test ClamAV config.
   */
  #[DataProvider('dataProviderClamav')]
  public function testClamav(array $vars, array $expected_present, array $expected_absent = []): void {
    $this->setEnvVars($vars);

    $this->requireSettingsFile();

    $this->assertConfigContains($expected_present);
    $this->assertConfigNotContains($expected_absent);
  }

  /**
   * Data provider for testClamav().
   */
  public static function dataProviderClamav(): \Iterator {
    yield 'daemon mode with custom host and port' => [
      [
        'DRUPAL_CLAMAV_ENABLED' => 1,
        'DRUPAL_CLAMAV_MODE' => 'daemon',
        'CLAMAV_HOST' => 'custom_clamav_host',
        'CLAMAV_PORT' => 3333,
      ],
      [
        'clamav.settings' => [
          'scan_mode' => 0,
          'mode_daemon_tcpip' => ['hostname' => 'custom_clamav_host', 'port' => 3333],
        ],
      ],
    ];

    yield 'daemon mode with defaults' => [
      [
        'DRUPAL_CLAMAV_ENABLED' => 1,
        'DRUPAL_CLAMAV_MODE' => 'daemon',
      ],
      [
        'clamav.settings' => [
          'scan_mode' => 0,
          'mode_daemon_tcpip' => ['hostname' => 'antivirus', 'port' => 3310],
        ],
      ],
    ];

    yield 'executable mode' => [
      [
        'DRUPAL_CLAMAV_ENABLED' => 1,
        'CLAMAV_HOST' => 'custom_clamav_host',
        'CLAMAV_PORT' => 3333,
      ],
      [
        'clamav.settings' => ['scan_mode' => 1, 'executable_path' => '/usr/bin/clamscan'],
      ],
    ];

    yield 'variable not set' => [
      [],
      [],
      ['clamav.settings' => ['scan_mode' => NULL]],
    ];

    yield 'variable set to an empty value' => [
      ['DRUPAL_CLAMAV_ENABLED' => ''],
      [],
      ['clamav.settings' => ['scan_mode' => NULL]],
    ];

    yield 'variable set to zero' => [
      ['DRUPAL_CLAMAV_ENABLED' => '0'],
      [],
      ['clamav.settings' => ['scan_mode' => NULL]],
    ];

    yield 'variable set to a non-numeric truthy value' => [
      ['DRUPAL_CLAMAV_ENABLED' => 'true'],
      [],
      ['clamav.settings' => ['scan_mode' => NULL]],
    ];
  }

  // phpcs:ignore #;> SERVICE_ANTIVIRUS
  // phpcs:ignore #;< MODULE_CONFIG_SPLIT

  /**
   * Test Config Split config.
   */
  #[DataProvider('dataProviderConfigSplit')]
  public function testConfigSplit(string $env, array $expected_present, array $expected_absent): void {
    $this->setEnvVars([
      'ENVIRONMENT_TYPE' => $env,
    ]);

    $this->requireSettingsFile();

    $this->assertConfigContains($expected_present);
    $this->assertConfigNotContains($expected_absent);
  }

  /**
   * Data provider for testConfigSplit().
   */
  public static function dataProviderConfigSplit(): \Iterator {
    yield [
      self::ENVIRONMENT_LOCAL,
      [
        'config_split.config_split.local' => ['status' => TRUE],
      ],
      [
        'config_split.config_split.stage' => NULL,
        'config_split.config_split.dev' => NULL,
        'config_split.config_split.ci' => NULL,
      ],
    ];
    yield [
      self::ENVIRONMENT_CI,
      [
        'config_split.config_split.ci' => ['status' => TRUE],
      ],
      [
        'config_split.config_split.stage' => NULL,
        'config_split.config_split.dev' => NULL,
        'config_split.config_split.local' => NULL,
      ],
    ];
    yield [
      self::ENVIRONMENT_DEV,
      [
        'config_split.config_split.dev' => ['status' => TRUE],
      ],
      [
        'config_split.config_split.stage' => NULL,
        'config_split.config_split.ci' => NULL,
        'config_split.config_split.local' => NULL,
      ],
    ];
    yield [
      self::ENVIRONMENT_STAGE,
      [
        'config_split.config_split.stage' => ['status' => TRUE],
      ],
      [
        'config_split.config_split.dev' => NULL,
        'config_split.config_split.ci' => NULL,
        'config_split.config_split.local' => NULL,
      ],
    ];
    yield [
      self::ENVIRONMENT_PROD,
      [],
      [
        'config_split.config_split.stage' => NULL,
        'config_split.config_split.dev' => NULL,
        'config_split.config_split.ci' => NULL,
        'config_split.config_split.local' => NULL,
      ],
    ];
    yield [
      self::ENVIRONMENT_SUT,
      [],
      [
        'config_split.config_split.stage' => NULL,
        'config_split.config_split.dev' => NULL,
        'config_split.config_split.ci' => NULL,
        'config_split.config_split.local' => NULL,
      ],
    ];
  }

  // phpcs:ignore #;> MODULE_CONFIG_SPLIT
  // phpcs:ignore #;< MODULE_ENVIRONMENT_INDICATOR

  /**
   * Test Environment Indicator config.
   */
  #[DataProvider('dataProviderEnvironmentIndicator')]
  public function testEnvironmentIndicator(string $env, array $expected_present, array $expected_absent = []): void {
    $this->setEnvVars([
      'ENVIRONMENT_TYPE' => $env,
    ]);

    $this->requireSettingsFile();

    $this->assertConfigContains($expected_present);
    $this->assertConfigNotContains($expected_absent);
  }

  /**
   * Data provider for testEnvironmentIndicator().
   */
  public static function dataProviderEnvironmentIndicator(): \Iterator {
    yield [
      self::ENVIRONMENT_LOCAL,
      [
        'environment_indicator.indicator' => ['name' => self::ENVIRONMENT_LOCAL, 'bg_color' => '#006600', 'fg_color' => '#ffffff'],
        'environment_indicator.settings' => ['toolbar_integration' => [TRUE], 'favicon' => TRUE],
      ],
    ];
    yield [
      self::ENVIRONMENT_CI,
      [
        'environment_indicator.indicator' => ['name' => self::ENVIRONMENT_CI, 'bg_color' => '#006600', 'fg_color' => '#ffffff'],
        'environment_indicator.settings' => ['toolbar_integration' => [TRUE], 'favicon' => TRUE],
      ],
    ];
    yield [
      self::ENVIRONMENT_DEV,
      [
        'environment_indicator.indicator' => ['name' => self::ENVIRONMENT_DEV, 'bg_color' => '#4caf50', 'fg_color' => '#000000'],
        'environment_indicator.settings' => ['toolbar_integration' => [TRUE], 'favicon' => TRUE],
      ],
    ];
    yield [
      self::ENVIRONMENT_STAGE,
      [
        'environment_indicator.indicator' => ['name' => self::ENVIRONMENT_STAGE, 'bg_color' => '#fff176', 'fg_color' => '#000000'],
        'environment_indicator.settings' => ['toolbar_integration' => [TRUE], 'favicon' => TRUE],
      ],
    ];
    yield [
      self::ENVIRONMENT_PROD,
      [
        'environment_indicator.indicator' => ['name' => self::ENVIRONMENT_PROD, 'bg_color' => '#ef5350', 'fg_color' => '#000000'],
        'environment_indicator.settings' => ['toolbar_integration' => [TRUE], 'favicon' => TRUE],
      ],
    ];
    yield [
      self::ENVIRONMENT_SUT,
      [
        'environment_indicator.indicator' => ['name' => self::ENVIRONMENT_SUT, 'bg_color' => '#006600', 'fg_color' => '#ffffff'],
        'environment_indicator.settings' => ['toolbar_integration' => [TRUE], 'favicon' => TRUE],
      ],
    ];
  }

  // phpcs:ignore #;> MODULE_ENVIRONMENT_INDICATOR
  // phpcs:ignore #;< MODULE_FAST_404

  /**
   * Test Fast 404 settings.
   *
   * Runs isolated so that the module stub owns the 'fast404_preboot()'
   * declaration and its invocation marker is conclusive.
   */
  #[DataProvider('dataProviderFast404')]
  #[RunInSeparateProcess]
  #[PreserveGlobalState(FALSE)]
  public function testFast404(bool $module_installed, array $expected_present, array $expected_absent = []): void {
    $contrib_path = $this->createContribFixture($module_installed);

    $this->requireModuleSettingsFile('fast_404', $contrib_path);

    $this->assertSettingsContains($expected_present);
    $this->assertSettingsNotContains($expected_absent);
    $this->assertSame($module_installed, file_exists($contrib_path . '/fast_404/preboot'), 'Preboot invocation');
  }

  /**
   * Data provider for testFast404().
   */
  public static function dataProviderFast404(): \Iterator {
    yield 'module installed' => [
      TRUE,
      [
        'fast404_exts' => '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i',
        'fast404_allow_anon_imagecache' => TRUE,
        'fast404_url_whitelisting' => TRUE,
        'fast404_whitelist' => ['index.php', 'rss.xml', 'cron.php', 'xmlrpc.php'],
        'fast404_path_check' => FALSE,
        'fast404_respect_redirect' => FALSE,
        'fast404_html' => '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>',
      ],
    ];
    yield 'module not installed' => [
      FALSE,
      [],
      [
        'fast404_exts' => NULL,
        'fast404_allow_anon_imagecache' => NULL,
        'fast404_url_whitelisting' => NULL,
        'fast404_whitelist' => NULL,
        'fast404_path_check' => NULL,
        'fast404_respect_redirect' => NULL,
        'fast404_html' => NULL,
      ],
    ];
  }

  /**
   * Create a contrib modules directory fixture.
   *
   * The Fast 404 module is not required by the project, so its settings file
   * guard can only be satisfied by a stub.
   *
   * @param bool $with_fast404
   *   Create a stub of the Fast 404 module within the fixture. The stub marks
   *   the directory when its preboot function is called.
   *
   * @return string
   *   Path to the contrib modules directory fixture.
   */
  protected function createContribFixture(bool $with_fast404): string {
    $this->contribFixture = getcwd() . '/.artifacts/tmp/' . uniqid('contrib-');

    mkdir($this->contribFixture, 0777, TRUE);

    if ($with_fast404) {
      $stub = <<<'PHP'
        <?php

        function fast404_preboot(array $settings = []): void {
          touch(__DIR__ . '/preboot');
        }

        PHP;

      mkdir($this->contribFixture . '/fast_404');
      file_put_contents($this->contribFixture . '/fast_404/fast404.inc', $stub);
    }

    return $this->contribFixture;
  }

  /**
   * Remove the contrib modules directory fixture.
   *
   * @param string $path
   *   Path to the contrib modules directory fixture.
   */
  protected function removeContribFixture(string $path): void {
    foreach (glob($path . '/*/*') ?: [] as $file) {
      unlink($file);
    }

    foreach (glob($path . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
      rmdir($dir);
    }

    rmdir($path);
  }

  // phpcs:ignore #;> MODULE_FAST_404
  // phpcs:ignore #;< SERVICE_CACHE

  /**
   * Test Redis settings.
   */
  #[DataProvider('dataProviderRedis')]
  public function testRedis(array $vars, bool $expected_enabled, array $expected_settings): void {
    $this->setEnvVars($vars);

    $this->requireSettingsFile();

    $this->assertSame($expected_enabled, array_key_exists('bootstrap_container_definition', $this->settings), 'Bootstrap container definition');
    unset($this->settings['bootstrap_container_definition']);

    if ($expected_enabled) {
      $this->assertSettingsContains($expected_settings);

      return;
    }

    $this->assertSettingsNotContains($expected_settings);
  }

  /**
   * Data provider for testRedis().
   */
  public static function dataProviderRedis(): \Iterator {
    $disabled_settings = ['redis.connection' => ['interface' => NULL], 'cache' => ['default' => NULL]];

    yield 'default port' => [
      [
        'DRUPAL_REDIS_ENABLED' => 1,
        'REDIS_HOST' => 'redis_host',
        'VORTEX_REDIS_EXTENSION_LOADED' => 1,
      ],
      TRUE,
      [
        'redis.connection' => ['interface' => 'PhpRedis', 'host' => 'redis_host', 'port' => '6379'],
        'cache' => ['default' => 'cache.backend.redis'],
      ],
    ];

    yield 'custom host and port' => [
      [
        'DRUPAL_REDIS_ENABLED' => 1,
        'REDIS_HOST' => 'custom_redis_host',
        'REDIS_SERVICE_PORT' => 6380,
        'VORTEX_REDIS_EXTENSION_LOADED' => 1,
      ],
      TRUE,
      [
        'redis.connection' => ['interface' => 'PhpRedis', 'host' => 'custom_redis_host', 'port' => 6380],
        'cache' => ['default' => 'cache.backend.redis'],
      ],
    ];

    yield 'variable not set' => [
      ['VORTEX_REDIS_EXTENSION_LOADED' => 1],
      FALSE,
      $disabled_settings,
    ];

    yield 'variable set to an empty value' => [
      ['DRUPAL_REDIS_ENABLED' => '', 'VORTEX_REDIS_EXTENSION_LOADED' => 1],
      FALSE,
      $disabled_settings,
    ];

    yield 'variable set to zero' => [
      ['DRUPAL_REDIS_ENABLED' => '0', 'VORTEX_REDIS_EXTENSION_LOADED' => 1],
      FALSE,
      $disabled_settings,
    ];

    yield 'variable set to a non-numeric truthy value' => [
      ['DRUPAL_REDIS_ENABLED' => 'true', 'VORTEX_REDIS_EXTENSION_LOADED' => 1],
      FALSE,
      $disabled_settings,
    ];
  }

  // phpcs:ignore #;> SERVICE_CACHE
  // phpcs:ignore #;< MODULE_RENAME_ADMIN_PATHS

  /**
   * Test Rename Admin Paths config.
   */
  #[DataProvider('dataProviderRenameAdminPaths')]
  public function testRenameAdminPaths(array $vars, ?string $expected_path): void {
    $this->setEnvVars($vars);

    $this->requireSettingsFile();

    if ($expected_path === NULL) {
      $this->assertArrayNotHasKey('rename_admin_paths.settings', $this->config);

      return;
    }

    $this->assertConfigContains(['rename_admin_paths.settings' => ['user_path' => TRUE, 'user_path_value' => $expected_path]]);
  }

  /**
   * Data provider for testRenameAdminPaths().
   */
  public static function dataProviderRenameAdminPaths(): \Iterator {
    yield 'variable not set' => [[], NULL];
    yield 'variable set to an empty value' => [['DRUPAL_USER_PATH' => ''], NULL];
    yield 'variable set to slashes only' => [['DRUPAL_USER_PATH' => '//'], NULL];
    yield 'variable set' => [['DRUPAL_USER_PATH' => 'staff'], 'staff'];
    yield 'variable set with surrounding slashes' => [['DRUPAL_USER_PATH' => '/staff/'], 'staff'];
  }

  // phpcs:ignore #;> MODULE_RENAME_ADMIN_PATHS

  // phpcs:ignore #;< SERVICE_SEARCH

  /**
   * Test Search API server settings with defaults.
   */
  public function testSearchApiDefaults(): void {
    $this->requireSettingsFile();

    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;

    $this->assertConfigContains($config);
  }

  /**
   * Test Search API server settings with custom host and port.
   */
  public function testSearchApiCustom(): void {
    $this->setEnvVars([
      'SOLR_HOST' => 'custom_solr_host',
      'SOLR_PORT' => 9999,
    ]);

    $this->requireSettingsFile();

    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'custom_solr_host';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 9999;

    $this->assertConfigContains($config);
  }

  // phpcs:ignore #;> SERVICE_SEARCH

  // phpcs:ignore #;< MODULE_SHIELD

  /**
   * Test Shield config.
   */
  #[DataProvider('dataProviderShield')]
  public function testShield(string $env, array $vars, array $expected_present, array $expected_absent = [], array $pre_config = []): void {
    $this->setEnvVars($vars + ['ENVIRONMENT_TYPE' => $env]);

    $this->requireSettingsFile([], $pre_config);

    $this->assertConfigContains($expected_present);
    $this->assertConfigNotContains($expected_absent);
  }

  /**
   * Data provider for testShield().
   */
  public static function dataProviderShield(): \Iterator {
    yield [
      self::ENVIRONMENT_LOCAL,
      [],
      [
        'shield.settings' => ['shield_enable' => FALSE],
      ],
      [
        'shield.settings' => ['credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];
    yield [
      self::ENVIRONMENT_LOCAL,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
      ],
      [
        'shield.settings' => ['shield_enable' => FALSE],
      ],
      [
        'shield.settings' => ['credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];
    yield [
      self::ENVIRONMENT_LOCAL,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
      ],
      [
        'shield.settings' => ['shield_enable' => FALSE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];

    yield [
      self::ENVIRONMENT_CI,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
      ],
      [
        'shield.settings' => ['shield_enable' => FALSE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];

    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
      ],
      [
        'shield.settings' => ['shield_enable' => TRUE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];

    yield [
      self::ENVIRONMENT_STAGE,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
      ],
      [
        'shield.settings' => ['shield_enable' => TRUE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];

    yield [
      self::ENVIRONMENT_PROD,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
      ],
      [
        'shield.settings' => ['credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
      [
        'shield.settings' => ['shield_enable' => FALSE],
      ],
    ];

    yield [
      self::ENVIRONMENT_SUT,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
      ],
      [
        'shield.settings' => ['shield_enable' => TRUE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];

    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
        'DRUPAL_SHIELD_DISABLED' => '',
      ],
      [
        'shield.settings' => ['shield_enable' => TRUE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];

    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
        'DRUPAL_SHIELD_DISABLED' => 0,
      ],
      [
        'shield.settings' => ['shield_enable' => TRUE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
        'DRUPAL_SHIELD_DISABLED' => 1,
      ],
      [
        'shield.settings' => ['shield_enable' => FALSE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];

    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
        'DRUPAL_SHIELD_DISABLED' => '0',
      ],
      [
        'shield.settings' => ['shield_enable' => TRUE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
        'DRUPAL_SHIELD_DISABLED' => '1',
      ],
      [
        'shield.settings' => ['shield_enable' => FALSE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
        'DRUPAL_SHIELD_DISABLED' => 'false',
      ],
      [
        'shield.settings' => ['shield_enable' => TRUE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
        'DRUPAL_SHIELD_DISABLED' => 'true',
      ],
      [
        'shield.settings' => ['shield_enable' => TRUE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_PRINT' => 'drupal_shield_print',
        'DRUPAL_SHIELD_DISABLED' => '01',
      ],
      [
        'shield.settings' => ['shield_enable' => TRUE, 'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']], 'print' => 'drupal_shield_print'],
      ],
    ];

    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_DISABLED' => TRUE,
      ],
      [
        'shield.settings' => ['shield_enable' => FALSE],
      ],
    ];
    yield [
      self::ENVIRONMENT_STAGE,
      [
        'DRUPAL_SHIELD_DISABLED' => TRUE,
      ],
      [
        'shield.settings' => ['shield_enable' => FALSE],
      ],
    ];
    yield [
      self::ENVIRONMENT_PROD,
      [
        'DRUPAL_SHIELD_DISABLED' => TRUE,
      ],
      [
        'shield.settings' => ['shield_enable' => FALSE],
      ],
    ];

    // ACME challenge passthrough tests.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_ALLOW_ACME_CHALLENGE' => 1,
      ],
      [
        'shield.settings' => [
          'shield_enable' => TRUE,
          'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']],
          'method' => 0,
          'paths' => '/.well-known/acme-challenge/*',
        ],
      ],
    ];
    yield [
      self::ENVIRONMENT_LOCAL,
      [
        'DRUPAL_SHIELD_ALLOW_ACME_CHALLENGE' => 1,
      ],
      [
        'shield.settings' => [
          'shield_enable' => FALSE,
          'method' => 0,
          'paths' => '/.well-known/acme-challenge/*',
        ],
      ],
    ];
    // ACME challenge disabled - verify settings are absent.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
      ],
      [
        'shield.settings' => [
          'shield_enable' => TRUE,
          'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']],
        ],
      ],
      [
        'shield.settings' => ['method' => NULL, 'paths' => NULL],
      ],
    ];
    // ACME challenge with empty value - should not set.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_ALLOW_ACME_CHALLENGE' => '',
      ],
      [
        'shield.settings' => [
          'shield_enable' => TRUE,
          'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']],
        ],
      ],
      [
        'shield.settings' => ['method' => NULL, 'paths' => NULL],
      ],
    ];
    // ACME challenge with 0 value - should not set.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_ALLOW_ACME_CHALLENGE' => 0,
      ],
      [
        'shield.settings' => [
          'shield_enable' => TRUE,
          'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']],
        ],
      ],
      [
        'shield.settings' => ['method' => NULL, 'paths' => NULL],
      ],
    ];
    // ACME challenge with a non-numeric truthy value - should not set.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_ALLOW_ACME_CHALLENGE' => 'true',
      ],
      [
        'shield.settings' => [
          'shield_enable' => TRUE,
          'credentials' => ['shield' => ['user' => 'drupal_shield_user', 'pass' => 'drupal_shield_pass']],
        ],
      ],
      [
        'shield.settings' => ['method' => NULL, 'paths' => NULL],
      ],
    ];

    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_ALLOW_ACME_CHALLENGE' => 1,
      ],
      [
        'shield.settings' => [
          'method' => 0,
          'paths' => "/custom/path/*\n/.well-known/acme-challenge/*",
        ],
      ],
      [],
      [
        'shield.settings' => ['paths' => '/custom/path/*'],
      ],
    ];
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_ALLOW_ACME_CHALLENGE' => 1,
      ],
      [
        'shield.settings' => [
          'method' => 0,
          'paths' => "/.well-known/acme-challenge/*\n/other/path/*",
        ],
      ],
      [],
      [
        'shield.settings' => ['paths' => "/.well-known/acme-challenge/*\n/other/path/*"],
      ],
    ];
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
        'DRUPAL_SHIELD_ALLOW_ACME_CHALLENGE' => 1,
      ],
      [
        'shield.settings' => [
          'method' => 0,
          'paths' => "/admin/*\n/api/*\n/.well-known/acme-challenge/*",
        ],
      ],
      [],
      [
        'shield.settings' => ['paths' => "/admin/*\n/api/*"],
      ],
    ];
  }

  // phpcs:ignore #;> MODULE_SHIELD
  // phpcs:ignore #;< MODULE_REROUTE_EMAIL

  /**
   * Test Reroute Email config.
   */
  #[DataProvider('dataProviderRerouteEmail')]
  public function testRerouteEmail(string $env, array $vars, array $expected_present, array $expected_absent = []): void {
    $this->setEnvVars($vars + ['ENVIRONMENT_TYPE' => $env]);

    $this->requireSettingsFile();

    $this->assertConfigContains($expected_present);
    $this->assertConfigNotContains($expected_absent);
  }

  /**
   * Data provider for testRerouteEmail().
   */
  public static function dataProviderRerouteEmail(): \Iterator {
    // Local: disabled by default.
    yield [
      self::ENVIRONMENT_LOCAL,
      [],
      [
        'reroute_email.settings' => ['enable' => FALSE, 'address' => 'webmaster@your-site-domain.example', 'allowed' => '*@your-site-domain.example'],
      ],
    ];

    // CI: disabled by default.
    yield [
      self::ENVIRONMENT_CI,
      [],
      [
        'reroute_email.settings' => ['enable' => FALSE, 'address' => 'webmaster@your-site-domain.example', 'allowed' => '*@your-site-domain.example'],
      ],
    ];

    // Dev: enabled by default.
    yield [
      self::ENVIRONMENT_DEV,
      [],
      [
        'reroute_email.settings' => ['enable' => TRUE, 'address' => 'webmaster@your-site-domain.example', 'allowed' => '*@your-site-domain.example'],
      ],
    ];

    // SUT: enabled by default.
    yield [
      self::ENVIRONMENT_SUT,
      [],
      [
        'reroute_email.settings' => ['enable' => TRUE, 'address' => 'webmaster@your-site-domain.example', 'allowed' => '*@your-site-domain.example'],
      ],
    ];

    // Stage: enabled by default.
    yield [
      self::ENVIRONMENT_STAGE,
      [],
      [
        'reroute_email.settings' => ['enable' => TRUE, 'address' => 'webmaster@your-site-domain.example', 'allowed' => '*@your-site-domain.example'],
      ],
    ];

    // Prod: disabled by default.
    yield [
      self::ENVIRONMENT_PROD,
      [],
      [
        'reroute_email.settings' => ['enable' => FALSE, 'address' => 'webmaster@your-site-domain.example', 'allowed' => '*@your-site-domain.example'],
      ],
    ];

    // Dev with DRUPAL_REROUTE_EMAIL_DISABLED: forced off.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_REROUTE_EMAIL_DISABLED' => 1,
      ],
      [
        'reroute_email.settings' => ['enable' => FALSE],
      ],
    ];

    // SUT with DRUPAL_REROUTE_EMAIL_DISABLED: forced off.
    yield [
      self::ENVIRONMENT_SUT,
      [
        'DRUPAL_REROUTE_EMAIL_DISABLED' => 1,
      ],
      [
        'reroute_email.settings' => ['enable' => FALSE],
      ],
    ];

    // Stage with DRUPAL_REROUTE_EMAIL_DISABLED: forced off.
    yield [
      self::ENVIRONMENT_STAGE,
      [
        'DRUPAL_REROUTE_EMAIL_DISABLED' => 1,
      ],
      [
        'reroute_email.settings' => ['enable' => FALSE],
      ],
    ];

    // Custom address and allowed list.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_REROUTE_EMAIL_ADDRESS' => 'dev@example.com',
        'DRUPAL_REROUTE_EMAIL_ALLOWED' => '*@example.com',
      ],
      [
        'reroute_email.settings' => ['enable' => TRUE, 'address' => 'dev@example.com', 'allowed' => '*@example.com'],
      ],
    ];

    // DRUPAL_REROUTE_EMAIL_DISABLED with empty value: not disabled.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_REROUTE_EMAIL_DISABLED' => '',
      ],
      [
        'reroute_email.settings' => ['enable' => TRUE],
      ],
    ];

    // DRUPAL_REROUTE_EMAIL_DISABLED with 0: not disabled.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_REROUTE_EMAIL_DISABLED' => 0,
      ],
      [
        'reroute_email.settings' => ['enable' => TRUE],
      ],
    ];

    // DRUPAL_REROUTE_EMAIL_DISABLED with string '1': disabled.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_REROUTE_EMAIL_DISABLED' => '1',
      ],
      [
        'reroute_email.settings' => ['enable' => FALSE],
      ],
    ];

    // DRUPAL_REROUTE_EMAIL_DISABLED with a non-numeric truthy value: not
    // disabled.
    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_REROUTE_EMAIL_DISABLED' => 'true',
      ],
      [
        'reroute_email.settings' => ['enable' => TRUE],
      ],
    ];
  }

  // phpcs:ignore #;> MODULE_REROUTE_EMAIL
  // phpcs:ignore #;< MODULE_STAGE_FILE_PROXY

  /**
   * Test Stage File Proxy config.
   */
  #[DataProvider('dataProviderStageFileProxy')]
  public function testStageFileProxy(string $env, array $vars, array $expected_present, array $expected_absent = []): void {
    $this->setEnvVars($vars + ['ENVIRONMENT_TYPE' => $env]);

    $this->requireSettingsFile();

    $this->assertConfigContains($expected_present);
    $this->assertConfigNotContains($expected_absent);
  }

  /**
   * Data provider for testStageFileProxy().
   */
  public static function dataProviderStageFileProxy(): \Iterator {
    yield [
      self::ENVIRONMENT_LOCAL,
      [],
      [],
      [
        'stage_file_proxy.settings' => ['hotlink' => FALSE, 'origin' => 'https://example.com/'],
      ],
    ];
    yield [
      self::ENVIRONMENT_LOCAL,
      [
        'DRUPAL_STAGE_FILE_PROXY_ORIGIN' => 'https://example.com/',
      ],
      [
        'stage_file_proxy.settings' => ['hotlink' => FALSE, 'origin' => 'https://example.com/'],
      ],
      [],
    ];
    yield [
      self::ENVIRONMENT_LOCAL,
      [
        'DRUPAL_STAGE_FILE_PROXY_ORIGIN' => 'https://example.com/',
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
      ],
      [
        'stage_file_proxy.settings' => ['hotlink' => FALSE, 'origin' => 'https://drupal_shield_user:drupal_shield_pass@example.com/'],
      ],
      [],
    ];
    yield [
      self::ENVIRONMENT_LOCAL,
      [
        'DRUPAL_STAGE_FILE_PROXY_ORIGIN' => 'https://example.com/',
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
      ],
      [
        'stage_file_proxy.settings' => ['hotlink' => FALSE, 'origin' => 'https://example.com/'],
      ],
      [],
    ];

    yield [
      self::ENVIRONMENT_CI,
      [
        'DRUPAL_STAGE_FILE_PROXY_ORIGIN' => 'https://example.com/',
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
      ],
      [
        'stage_file_proxy.settings' => ['hotlink' => FALSE, 'origin' => 'https://drupal_shield_user:drupal_shield_pass@example.com/'],
      ],
      [],
    ];

    yield [
      self::ENVIRONMENT_DEV,
      [
        'DRUPAL_STAGE_FILE_PROXY_ORIGIN' => 'https://example.com/',
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
      ],
      [
        'stage_file_proxy.settings' => ['hotlink' => FALSE, 'origin' => 'https://drupal_shield_user:drupal_shield_pass@example.com/'],
      ],
      [],
    ];

    yield [
      self::ENVIRONMENT_STAGE,
      [
        'DRUPAL_STAGE_FILE_PROXY_ORIGIN' => 'https://example.com/',
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
      ],
      [
        'stage_file_proxy.settings' => ['hotlink' => FALSE, 'origin' => 'https://drupal_shield_user:drupal_shield_pass@example.com/'],
      ],
      [],
    ];

    yield [
      self::ENVIRONMENT_PROD,
      [
        'DRUPAL_STAGE_FILE_PROXY_ORIGIN' => 'https://example.com/',
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
      ],
      [],
      [
        'stage_file_proxy.settings' => ['hotlink' => FALSE, 'origin' => 'https://drupal_shield_user:drupal_shield_pass@example.com/'],
      ],
    ];

    yield [
      self::ENVIRONMENT_SUT,
      [
        'DRUPAL_STAGE_FILE_PROXY_ORIGIN' => 'https://example.com/',
        'DRUPAL_SHIELD_USER' => 'drupal_shield_user',
        'DRUPAL_SHIELD_PASS' => 'drupal_shield_pass',
      ],
      [
        'stage_file_proxy.settings' => ['hotlink' => FALSE, 'origin' => 'https://drupal_shield_user:drupal_shield_pass@example.com/'],
      ],
      [],
    ];
  }

  // phpcs:ignore #;> MODULE_STAGE_FILE_PROXY

  /**
   * Test mail collector config.
   */
  #[DataProvider('dataProviderMailCollector')]
  public function testMailCollector(string $env, array $expected_present, array $expected_absent = []): void {
    $this->setEnvVars(['ENVIRONMENT_TYPE' => $env]);

    $this->requireSettingsFile();

    $this->assertConfigContains($expected_present);
    $this->assertConfigNotContains($expected_absent);
  }

  /**
   * Data provider for testMailCollector().
   */
  public static function dataProviderMailCollector(): \Iterator {
    // CI: messages are collected instead of being handed to the transport.
    yield [
      self::ENVIRONMENT_CI,
      [
        'system.mail' => ['interface' => ['default' => 'test_mail_collector']],
      ],
    ];

    // Local: the mail catcher of the local stack receives the message.
    yield [
      self::ENVIRONMENT_LOCAL,
      [],
      [
        'system.mail' => ['interface' => ['default' => 'test_mail_collector']],
      ],
    ];

    // Dev: rerouted, then delivered to the rerouting address.
    yield [
      self::ENVIRONMENT_DEV,
      [],
      [
        'system.mail' => ['interface' => ['default' => 'test_mail_collector']],
      ],
    ];

    // SUT: a custom environment is rerouted, not collected.
    yield [
      self::ENVIRONMENT_SUT,
      [],
      [
        'system.mail' => ['interface' => ['default' => 'test_mail_collector']],
      ],
    ];

    // Stage: rerouted, then delivered to the rerouting address.
    yield [
      self::ENVIRONMENT_STAGE,
      [],
      [
        'system.mail' => ['interface' => ['default' => 'test_mail_collector']],
      ],
    ];

    // Prod: delivered to the original recipients.
    yield [
      self::ENVIRONMENT_PROD,
      [],
      [
        'system.mail' => ['interface' => ['default' => 'test_mail_collector']],
      ],
    ];
  }

  /**
   * Test trusted host patterns settings.
   */
  #[DataProvider('dataProviderTrustedHostPatterns')]
  public function testTrustedHostPatterns(array $vars, array $expected_patterns): void {
    $this->setEnvVars($vars);

    $this->requireSettingsFile();

    $this->assertSame($expected_patterns, $this->settings['trusted_host_patterns']);
  }

  /**
   * Data provider for testTrustedHostPatterns().
   */
  public static function dataProviderTrustedHostPatterns(): \Iterator {
    yield 'empty environment variable' => [
      [],
      [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
      ],
    ];
    yield 'single domain' => [
      ['DRUPAL_TRUSTED_HOSTS' => 'example.com'],
      [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
        '^example\.com$',
      ],
    ];
    yield 'multiple domains' => [
      ['DRUPAL_TRUSTED_HOSTS' => 'example.com,www.example.com,cdn.example.org'],
      [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
        '^example\.com$',
        '^www\.example\.com$',
        '^cdn\.example\.org$',
      ],
    ];
    yield 'whitespace and empty values' => [
      ['DRUPAL_TRUSTED_HOSTS' => ' example.com , , www.example.com '],
      [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
        '^example\.com$',
        '^www\.example\.com$',
      ],
    ];
    yield 'special regex characters' => [
      ['DRUPAL_TRUSTED_HOSTS' => 'sub-domain.example.com,test.example-site.org'],
      [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
        '^sub\-domain\.example\.com$',
        '^test\.example\-site\.org$',
      ],
    ];
    yield 'complex domains' => [
      ['DRUPAL_TRUSTED_HOSTS' => 'api.v2.example.com,cdn-assets.example-site.co.uk'],
      [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
        '^api\.v2\.example\.com$',
        '^cdn\-assets\.example\-site\.co\.uk$',
      ],
    ];
    yield 'duplicates' => [
      ['DRUPAL_TRUSTED_HOSTS' => 'example.com,test.org,example.com,another.com,test.org'],
      [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
        '^example\.com$',
        '^test\.org$',
        '^example\.com$',
        '^another\.com$',
        '^test\.org$',
      ],
    ];
    yield 'uppercase hosts' => [
      ['DRUPAL_TRUSTED_HOSTS' => 'EXAMPLE.COM,Test.ORG,www.EXAMPLE-SITE.CO.UK'],
      [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
        '^example\.com$',
        '^test\.org$',
        '^www\.example\-site\.co\.uk$',
      ],
    ];
    yield 'explicit localhost' => [
      ['DRUPAL_TRUSTED_HOSTS' => 'localhost,example.com,localhost,test.org'],
      [
        '^localhost$',
        '^127\.0\.0\.1$',
        '^(web|app|webserver|nginx|apache|apache2)$',
        '^localhost$',
        '^example\.com$',
        '^localhost$',
        '^test\.org$',
      ],
    ];
  }

}
