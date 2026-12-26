<?php

declare(strict_types=1);

namespace Drupal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Class EnvironmentSettingsTest.
 *
 * Settings and configs within tests are sorted alphabetically.
 *
 * The main purpose of these tests is to ensure that the settings and configs
 * appear in every environment as expected.
 *
 * phpcs:disable Squiz.WhiteSpace.FunctionSpacing.Before
 * phpcs:disable Squiz.WhiteSpace.FunctionSpacing.After
 * phpcs:disable Squiz.WhiteSpace.FunctionSpacing.AfterLast
 * phpcs:disable Drupal.Classes.ClassDeclaration.CloseBraceAfterBody
 */
#[Group('drupal_settings')]
class EnvironmentSettingsTest extends SettingsTestCase {

  // phpcs:ignore #;< SETTINGS_PROVIDER_ACQUIA

  /**
   * Path to the Acquia settings file fixture.
   */
  protected ?string $acquiaSettingsFixture = NULL;

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if (!is_null($this->acquiaSettingsFixture) && file_exists($this->acquiaSettingsFixture)) {
      unlink($this->acquiaSettingsFixture);
    }

    parent::tearDown();
  }

  // phpcs:ignore #;> SETTINGS_PROVIDER_ACQUIA

  /**
   * Test the detection of the resulting environment type.
   */
  #[DataProvider('dataProviderEnvironmentTypeDetection')]
  public function testEnvironmentTypeDetection(array $vars, string $expected_env): void {
    $this->setEnvVars($vars);

    $this->requireSettingsFile();

    $this->assertEquals($expected_env, $this->settings['environment'], var_export($vars, TRUE));
  }

  /**
   * Data provider for testing environment type detection.
   */
  public static function dataProviderEnvironmentTypeDetection(): \Iterator {
    // By default, the default environment type is local.
    yield [[], self::ENVIRONMENT_LOCAL];

    // CI.
    yield [
      [
        'CI' => 1,
      ],
      self::ENVIRONMENT_CI,
    ];

    // The ENVIRONMENT_TYPE override wins over a detected platform signal.
    yield [
      [
        'ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD,
        'CI' => 1,
      ],
      self::ENVIRONMENT_PROD,
    ];

    // Container.
    yield [
      [
        'LOCALDEV_URL' => 'https://example-site.docker.amazee.io',
      ],
      self::ENVIRONMENT_LOCAL,
    ];

    // #;< SETTINGS_PROVIDER_ACQUIA
    // Acquia.
    yield [
      [
        'AH_SITE_ENVIRONMENT' => TRUE,
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'AH_SITE_ENVIRONMENT' => 'prod',
      ],
      self::ENVIRONMENT_PROD,
    ];
    yield [
      [
        'AH_SITE_ENVIRONMENT' => 'stage',
      ],
      self::ENVIRONMENT_STAGE,
    ];
    yield [
      [
        'AH_SITE_ENVIRONMENT' => 'test',
      ],
      self::ENVIRONMENT_STAGE,
    ];
    yield [
      [
        'AH_SITE_ENVIRONMENT' => 'dev',
      ],
      self::ENVIRONMENT_DEV,
    ];
    yield [
      [
        'AH_SITE_ENVIRONMENT' => 'ode1',
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'AH_SITE_ENVIRONMENT' => 'nonode1',
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    // phpcs:ignore #;> SETTINGS_PROVIDER_ACQUIA

    // phpcs:ignore #;< SETTINGS_PROVIDER_LAGOON
    // Lagoon.
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
      ],
      self::ENVIRONMENT_PREVIEW,
    ];

    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'production',
      ],
      self::ENVIRONMENT_PROD,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_GIT_BRANCH' => 'main',
        'ENVIRONMENT_PRODUCTION_BRANCH' => 'main',
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
      ],
      self::ENVIRONMENT_PROD,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_GIT_BRANCH' => 'main',
        'ENVIRONMENT_PRODUCTION_BRANCH' => 'master',
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
      ],
      self::ENVIRONMENT_STAGE,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_GIT_BRANCH' => 'master',
        'ENVIRONMENT_PRODUCTION_BRANCH' => FALSE,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
      ],
      self::ENVIRONMENT_STAGE,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_GIT_BRANCH' => 'master',
        'ENVIRONMENT_PRODUCTION_BRANCH' => FALSE,
        'LAGOON_ENVIRONMENT_TYPE' => 'production',
      ],
      self::ENVIRONMENT_PROD,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_GIT_BRANCH' => 'main',
        'ENVIRONMENT_PRODUCTION_BRANCH' => FALSE,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
      ],
      self::ENVIRONMENT_STAGE,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_GIT_BRANCH' => 'main',
        'ENVIRONMENT_PRODUCTION_BRANCH' => FALSE,
        'LAGOON_ENVIRONMENT_TYPE' => 'production',
      ],
      self::ENVIRONMENT_PROD,
    ];

    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => 'release',
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => 'release/1.2.3',
      ],
      self::ENVIRONMENT_STAGE,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => 'hotfix',
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => 'hotfix/1.2.3',
      ],
      self::ENVIRONMENT_STAGE,
    ];

    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => FALSE,
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'ENVIRONMENT_PRODUCTION_BRANCH' => FALSE,
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => FALSE,
        'ENVIRONMENT_PRODUCTION_BRANCH' => FALSE,
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => 'somebranch',
        'ENVIRONMENT_PRODUCTION_BRANCH' => FALSE,
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => FALSE,
        'ENVIRONMENT_PRODUCTION_BRANCH' => 'otherbranch',
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => 'somebranch',
        'ENVIRONMENT_PRODUCTION_BRANCH' => 'otherbranch',
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => '',
        'ENVIRONMENT_PRODUCTION_BRANCH' => '',
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => 'mainbranch',
        'ENVIRONMENT_PRODUCTION_BRANCH' => 'mainbranch',
      ],
      self::ENVIRONMENT_PROD,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
        'LAGOON_GIT_BRANCH' => 'develop',
      ],
      self::ENVIRONMENT_DEV,
    ];
    yield [
      [
        'LAGOON_KUBERNETES' => 1,
        'LAGOON_ENVIRONMENT_TYPE' => 'development',
      ],
      self::ENVIRONMENT_PREVIEW,
    ];
    // phpcs:ignore #;> SETTINGS_PROVIDER_LAGOON
  }

  /**
   * Test settings without any environment overrides.
   */
  public function testEnvironmentNoOverrides(): void {
    $this->setEnvVars([
      'ENVIRONMENT_TYPE' => self::ENVIRONMENT_SUT,
    ]);

    $this->requireSettingsFile();

    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['environment_indicator.indicator']['bg_color'] = '#006600';
    $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_SUT;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['system.performance']['cache']['page']['max_age'] = 900;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_SUT;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test environment variable overrides.
   */
  public function testEnvironmentOverrides(): void {
    $this->setEnvVars([
      'ENVIRONMENT_TYPE' => self::ENVIRONMENT_SUT,
      // Database configuration.
      'DATABASE_NAME' => 'custom_db',
      'DATABASE_USERNAME' => 'custom_user',
      'DATABASE_PASSWORD' => 'custom_pass',
      'DATABASE_HOST' => 'custom_host',
      'DATABASE_PORT' => '5432',
      'DATABASE_CHARSET' => 'utf8',
      'DATABASE_COLLATION' => 'utf8_general_ci',
      // General Drupal settings.
      'DRUPAL_CONFIG_PATH' => 'custom_config',
      'DRUPAL_PUBLIC_FILES' => 'custom_public',
      'DRUPAL_PRIVATE_FILES' => 'custom_private',
      'DRUPAL_TEMPORARY_FILES' => 'custom_temp',
      'DRUPAL_HASH_SALT' => 'custom_hash_salt',
      'DRUPAL_TIMEZONE' => 'Australia/Melbourne',
      'DRUPAL_MAINTENANCE_THEME' => 'custom_theme',
      // Performance settings.
      'DRUPAL_CACHE_PAGE_MAX_AGE' => '1800',
    ]);

    $this->requireSettingsFile();

    // Verify database settings.
    $databases['default']['default']['database'] = 'custom_db';
    $databases['default']['default']['username'] = 'custom_user';
    $databases['default']['default']['password'] = 'custom_pass';
    $databases['default']['default']['host'] = 'custom_host';
    $databases['default']['default']['port'] = '5432';
    $databases['default']['default']['charset'] = 'utf8';
    $databases['default']['default']['collation'] = 'utf8_general_ci';
    $databases['default']['default']['driver'] = 'mysql';
    $databases['default']['default']['prefix'] = '';
    // phpcs:ignore #;< MIGRATION
    $databases['migrate']['default']['database'] = 'drupal';
    $databases['migrate']['default']['username'] = 'drupal';
    $databases['migrate']['default']['password'] = 'drupal';
    $databases['migrate']['default']['host'] = 'localhost';
    $databases['migrate']['default']['port'] = '';
    $databases['migrate']['default']['prefix'] = '';
    $databases['migrate']['default']['driver'] = 'mysql';
    // phpcs:ignore #;> MIGRATION
    $this->assertEquals($databases, $this->databases);

    // Verify key config overrides.
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['environment_indicator.indicator']['bg_color'] = '#006600';
    $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_SUT;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['system.performance']['cache']['page']['max_age'] = 1800;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    // Verify settings overrides.
    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['config_sync_directory'] = 'custom_config';
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_SUT;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'custom_public';
    $settings['file_private_path'] = 'custom_private';
    $settings['file_temp_path'] = 'custom_temp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['hash_salt'] = 'custom_hash_salt';
    $settings['maintenance_theme'] = 'custom_theme';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];

    $this->assertSettings($settings);
  }

  /**
   * Test the hash salt resolution.
   */
  #[DataProvider('dataProviderHashSalt')]
  public function testHashSalt(array $vars, string $expected): void {
    $this->setEnvVars($vars);

    $this->requireSettingsFile();

    $this->assertSame($expected, $this->settings['hash_salt']);
  }

  /**
   * Data provider for testHashSalt().
   */
  public static function dataProviderHashSalt(): \Iterator {
    yield 'local, not set' => [['DRUPAL_HASH_SALT' => NULL], hash('sha256', 'localhost')];
    yield 'local, empty' => [['DRUPAL_HASH_SALT' => ''], hash('sha256', 'localhost')];
    yield 'local, not set, custom database host' => [['DRUPAL_HASH_SALT' => NULL, 'DATABASE_HOST' => 'custom_host'], hash('sha256', 'custom_host')];
    yield 'local, set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_LOCAL, 'DRUPAL_HASH_SALT' => 'custom_hash_salt'], 'custom_hash_salt'];
    yield 'ci, not set' => [['CI' => 1, 'DRUPAL_HASH_SALT' => NULL], hash('sha256', 'localhost')];
    yield 'ci, set' => [['CI' => 1, 'DRUPAL_HASH_SALT' => 'custom_hash_salt'], 'custom_hash_salt'];
    yield 'development, set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_DEV, 'DRUPAL_HASH_SALT' => 'custom_hash_salt'], 'custom_hash_salt'];
    yield 'preview, set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_PREVIEW, 'DRUPAL_HASH_SALT' => 'custom_hash_salt'], 'custom_hash_salt'];
    yield 'stage, set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_STAGE, 'DRUPAL_HASH_SALT' => 'custom_hash_salt'], 'custom_hash_salt'];
    yield 'production, set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => 'custom_hash_salt'], 'custom_hash_salt'];
    yield 'custom environment type, set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_SUT, 'DRUPAL_HASH_SALT' => 'custom_hash_salt'], 'custom_hash_salt'];
  }

  /**
   * Test that a missing hash salt stops non-local and non-CI environments.
   */
  #[DataProvider('dataProviderHashSaltMissing')]
  public function testHashSaltMissing(array $vars, string $expected_environment): void {
    $this->setEnvVars($vars);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('DRUPAL_HASH_SALT is not set. Set a unique, long, random value for the "%s" environment.', $expected_environment));

    $this->requireSettingsFile();
  }

  /**
   * Data provider for testHashSaltMissing().
   */
  public static function dataProviderHashSaltMissing(): \Iterator {
    yield 'development, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_DEV, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_DEV];
    yield 'preview, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_PREVIEW, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PREVIEW];
    yield 'stage, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_STAGE, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_STAGE];
    yield 'production, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PROD];
    yield 'production, empty' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => ''], self::ENVIRONMENT_PROD];
    yield 'custom environment type, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_SUT, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_SUT];
    yield 'ci overridden to production, not set' => [['CI' => 1, 'ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PROD];
    // phpcs:ignore #;< SETTINGS_PROVIDER_ACQUIA
    yield 'acquia without a site group, not set' => [['AH_SITE_ENVIRONMENT' => 'prod', 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PROD];
    // phpcs:ignore #;> SETTINGS_PROVIDER_ACQUIA
    // phpcs:ignore #;< SETTINGS_PROVIDER_LAGOON
    yield 'lagoon production, not set' => [['LAGOON_KUBERNETES' => 1, 'LAGOON_ENVIRONMENT_TYPE' => 'production', 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PROD];
    yield 'lagoon development, not set' => [['LAGOON_KUBERNETES' => 1, 'LAGOON_ENVIRONMENT_TYPE' => 'development', 'LAGOON_GIT_BRANCH' => 'develop', 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_DEV];
    // phpcs:ignore #;> SETTINGS_PROVIDER_LAGOON
  }

  /**
   * Test that a repeated include checks the salt against the detected type.
   *
   * The detector initializes only on the first include in a process, so the
   * second include keeps the 'environment' value the caller passed in.
   */
  #[DataProvider('dataProviderHashSaltRepeatedInclude')]
  public function testHashSaltRepeatedInclude(array $vars): void {
    $this->setEnvVars($vars);
    $this->requireSettingsFile();

    $this->requireSettingsFile(['environment' => self::ENVIRONMENT_PROD], [], FALSE);

    $this->assertSame(hash('sha256', $this->databases['default']['default']['host']), $this->settings['hash_salt']);
  }

  /**
   * Data provider for testHashSaltRepeatedInclude().
   */
  public static function dataProviderHashSaltRepeatedInclude(): \Iterator {
    yield 'local' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_LOCAL, 'DRUPAL_HASH_SALT' => NULL]];
    yield 'ci' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_CI, 'DRUPAL_HASH_SALT' => NULL]];
  }

  /**
   * Test per-environment settings for Local environment.
   */
  public function testEnvironmentLocal(): void {
    $this->setEnvVars([
      'ENVIRONMENT_TYPE' => self::ENVIRONMENT_LOCAL,
    ]);

    $this->requireSettingsFile();

    $config['automated_cron.settings']['interval'] = 0;
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.local']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#006600';
    $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_LOCAL;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['shield.settings']['shield_enable'] = FALSE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.logging']['error_level'] = 'all';
    $config['system.performance']['cache']['page']['max_age'] = 900;
    $config['reroute_email.settings']['enable'] = FALSE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['seckit.settings']['seckit_xss']['csp']['checkbox'] = FALSE;
    $config['seckit.settings']['seckit_xss']['csp']['upgrade-req'] = FALSE;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    // phpcs:ignore #;< STORYBOOK
    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
    // phpcs:ignore #;> STORYBOOK
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_LOCAL;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['skip_permissions_hardening'] = TRUE;
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  // phpcs:ignore #;< SETTINGS_PROVIDER_CONTAINER
  /**
   * Test per-environment settings for Local with container provider.
   */
  public function testEnvironmentLocalContainer(): void {
    $this->setEnvVars([
      'LOCALDEV_URL' => 'https://example-site.docker.amazee.io',
    ]);

    $this->requireSettingsFile();

    $config['automated_cron.settings']['interval'] = 0;
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.local']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#006600';
    $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_LOCAL;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['shield.settings']['shield_enable'] = FALSE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.logging']['error_level'] = 'all';
    $config['system.performance']['cache']['page']['max_age'] = 900;
    $config['reroute_email.settings']['enable'] = FALSE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['seckit.settings']['seckit_xss']['csp']['checkbox'] = FALSE;
    $config['seckit.settings']['seckit_xss']['csp']['upgrade-req'] = FALSE;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    // phpcs:ignore #;< STORYBOOK
    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
    // phpcs:ignore #;> STORYBOOK
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_LOCAL;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['skip_permissions_hardening'] = TRUE;
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
      '^example\-site\.docker\.amazee\.io$',
    ];
    $this->assertSettings($settings);
  }
  // phpcs:ignore #;> SETTINGS_PROVIDER_CONTAINER

  // phpcs:ignore #;< SETTINGS_PROVIDER_CIRCLECI
  /**
   * Test per-environment settings for CircleCI.
   */
  public function testEnvironmentCircleCi(): void {
    $this->setEnvVars([
      'CI' => TRUE,
    ]);

    $this->requireSettingsFile();

    $config['automated_cron.settings']['interval'] = 0;
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.ci']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#006600';
    $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_CI;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['shield.settings']['shield_enable'] = FALSE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.logging']['error_level'] = 'all';
    $config['system.mail']['interface']['default'] = 'test_mail_collector';
    $config['system.performance']['cache']['page']['max_age'] = 900;
    $config['reroute_email.settings']['enable'] = FALSE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['seckit.settings']['seckit_xss']['csp']['checkbox'] = FALSE;
    $config['seckit.settings']['seckit_xss']['csp']['upgrade-req'] = FALSE;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    // phpcs:ignore #;< STORYBOOK
    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
    // phpcs:ignore #;> STORYBOOK
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_CI;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['skip_permissions_hardening'] = TRUE;
    $settings['config_sync_directory'] = '../config/default';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }
  // phpcs:ignore #;> SETTINGS_PROVIDER_CIRCLECI

  // phpcs:ignore #;< SETTINGS_PROVIDER_GHA
  /**
   * Test per-environment settings for GitHub Actions.
   */
  public function testEnvironmentGha(): void {
    $this->setEnvVars([
      'CI' => TRUE,
    ]);

    $this->requireSettingsFile();

    $config['automated_cron.settings']['interval'] = 0;
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.ci']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#006600';
    $config['environment_indicator.indicator']['fg_color'] = '#ffffff';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_CI;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['shield.settings']['shield_enable'] = FALSE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.logging']['error_level'] = 'all';
    $config['system.mail']['interface']['default'] = 'test_mail_collector';
    $config['system.performance']['cache']['page']['max_age'] = 900;
    $config['reroute_email.settings']['enable'] = FALSE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['seckit.settings']['seckit_xss']['csp']['checkbox'] = FALSE;
    $config['seckit.settings']['seckit_xss']['csp']['upgrade-req'] = FALSE;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    // phpcs:ignore #;< STORYBOOK
    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
    // phpcs:ignore #;> STORYBOOK
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_CI;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['skip_permissions_hardening'] = TRUE;
    $settings['config_sync_directory'] = '../config/default';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }
  // phpcs:ignore #;> SETTINGS_PROVIDER_GHA

  // phpcs:ignore #;< SETTINGS_PROVIDER_ACQUIA
  /**
   * Test per-environment settings for dynamic environment.
   */
  public function testEnvironmentAcquiaDynamic(): void {
    $this->setEnvVars([
      'AH_SITE_ENVIRONMENT' => 1,
    ]);

    $this->requireSettingsFile();

    $config['acquia_hosting_settings_autoconnect'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.dev']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#4caf50';
    $config['environment_indicator.indicator']['fg_color'] = '#000000';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_PREVIEW;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.performance']['cache']['page']['max_age'] = 900;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = TRUE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_PREVIEW;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test per-environment settings for Dev environment.
   */
  public function testEnvironmentAcquiaDev(): void {
    $this->setEnvVars([
      'AH_SITE_ENVIRONMENT' => 'dev',
    ]);

    $this->requireSettingsFile();

    $config['acquia_hosting_settings_autoconnect'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.dev']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#4caf50';
    $config['environment_indicator.indicator']['fg_color'] = '#000000';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_DEV;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.performance']['cache']['page']['max_age'] = 900;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = TRUE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    // phpcs:ignore #;< STORYBOOK
    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
    // phpcs:ignore #;> STORYBOOK
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_DEV;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test per-environment settings for Test environment.
   */
  public function testEnvironmentAcquiaStage(): void {
    $this->setEnvVars([
      'AH_SITE_ENVIRONMENT' => 'test',
    ]);

    $this->requireSettingsFile();

    $config['acquia_hosting_settings_autoconnect'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.stage']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#fff176';
    $config['environment_indicator.indicator']['fg_color'] = '#000000';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_STAGE;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.performance']['cache']['page']['max_age'] = 900;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = TRUE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_STAGE;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test per-environment settings for Prod environment.
   */
  public function testEnvironmentAcquiaProd(): void {
    $this->setEnvVars([
      'AH_SITE_ENVIRONMENT' => 'prod',
    ]);

    $this->requireSettingsFile();

    $config['acquia_hosting_settings_autoconnect'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['environment_indicator.indicator']['bg_color'] = '#ef5350';
    $config['environment_indicator.indicator']['fg_color'] = '#000000';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_PROD;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['reroute_email.settings']['enable'] = FALSE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['system.performance']['cache']['page']['max_age'] = 900;
    $config['system.performance']['css']['preprocess'] = TRUE;
    $config['system.performance']['js']['preprocess'] = TRUE;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = TRUE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_PROD;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test Acquia config_sync_directory override with DRUPAL_CONFIG_PATH.
   */
  public function testEnvironmentAcquiaConfigPathOverride(): void {
    $this->setEnvVars([
      'AH_SITE_ENVIRONMENT' => 'dev',
      'DRUPAL_CONFIG_PATH' => 'custom_acquia_config',
    ]);

    $this->requireSettingsFile();

    $config['acquia_hosting_settings_autoconnect'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.dev']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#4caf50';
    $config['environment_indicator.indicator']['fg_color'] = '#000000';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_DEV;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.performance']['cache']['page']['max_age'] = 900;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = TRUE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['config_sync_directory'] = 'custom_acquia_config';
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    // phpcs:ignore #;< STORYBOOK
    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
    // phpcs:ignore #;> STORYBOOK
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_DEV;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test Acquia config_sync_directory fallback to config_vcs_directory.
   *
   * When DRUPAL_CONFIG_PATH is not set but config_vcs_directory is provided
   * by the Acquia-included settings file, config_sync_directory should fall
   * back to config_vcs_directory.
   */
  public function testEnvironmentAcquiaConfigVcsDirectoryFallback(): void {
    $this->setEnvVars([
      'AH_SITE_ENVIRONMENT' => 'dev',
    ]);

    // Pre-seed config_vcs_directory to simulate the value set by the
    // Acquia-included settings file from /var/www/site-php/.
    $this->requireSettingsFile([
      'config_vcs_directory' => '/var/www/site-php/mysite/config',
    ]);

    $config['acquia_hosting_settings_autoconnect'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.dev']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#4caf50';
    $config['environment_indicator.indicator']['fg_color'] = '#000000';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_DEV;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.performance']['cache']['page']['max_age'] = 900;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = TRUE;
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['config_sync_directory'] = '/var/www/site-php/mysite/config';
    $settings['config_vcs_directory'] = '/var/www/site-php/mysite/config';
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    // phpcs:ignore #;< STORYBOOK
    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
    // phpcs:ignore #;> STORYBOOK
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_DEV;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test the hash salt supplied by the Acquia settings file.
   */
  #[DataProvider('dataProviderEnvironmentAcquiaHashSalt')]
  public function testEnvironmentAcquiaHashSalt(?string $env_hash_salt): void {
    $this->acquiaSettingsFixture = $this->createAcquiaSettingsFixture("<?php\n\$settings['hash_salt'] = 'acquia_hash_salt';\n");

    $this->setEnvVars([
      'AH_SITE_ENVIRONMENT' => 'prod',
      'AH_SITE_GROUP' => 'mysite',
      'DRUPAL_ACQUIA_SETTINGS_FILE' => $this->acquiaSettingsFixture,
      'DRUPAL_HASH_SALT' => $env_hash_salt,
    ]);

    $this->requireSettingsFile();

    $this->assertSame('acquia_hash_salt', $this->settings['hash_salt']);
  }

  /**
   * Data provider for testEnvironmentAcquiaHashSalt().
   */
  public static function dataProviderEnvironmentAcquiaHashSalt(): \Iterator {
    yield 'variable not set' => [NULL];
    yield 'variable set' => ['custom_hash_salt'];
  }

  /**
   * Test that a repeated include on Acquia does not reject the fallback salt.
   *
   * The detector applies the Acquia settings file, and with it the platform
   * salt, only on the first include in a process.
   */
  public function testEnvironmentAcquiaHashSaltRepeatedInclude(): void {
    $this->acquiaSettingsFixture = $this->createAcquiaSettingsFixture("<?php\n\$settings['hash_salt'] = 'acquia_hash_salt';\n");

    $this->setEnvVars([
      'AH_SITE_ENVIRONMENT' => 'prod',
      'AH_SITE_GROUP' => 'mysite',
      'DRUPAL_ACQUIA_SETTINGS_FILE' => $this->acquiaSettingsFixture,
      'DRUPAL_HASH_SALT' => NULL,
    ]);

    $this->requireSettingsFile();
    $this->assertSame('acquia_hash_salt', $this->settings['hash_salt']);

    $this->requireSettingsFile([], [], FALSE);

    $this->assertSame(hash('sha256', $this->databases['default']['default']['host']), $this->settings['hash_salt']);
    $this->assertSame(self::ENVIRONMENT_PROD, $this->settings['environment']);
  }

  /**
   * Create an Acquia settings file fixture.
   *
   * @param string $content
   *   Content of the settings file.
   *
   * @return string
   *   Path to the settings file fixture.
   */
  protected function createAcquiaSettingsFixture(string $content): string {
    $dir = getcwd() . '/.artifacts/tmp';

    if (!is_dir($dir)) {
      mkdir($dir, 0777, TRUE);
    }

    $file = $dir . '/' . uniqid('acquia-settings-') . '.inc';
    file_put_contents($file, $content);

    return $file;
  }

  // phpcs:ignore #;> SETTINGS_PROVIDER_ACQUIA
  // phpcs:ignore #;< SETTINGS_PROVIDER_LAGOON
  /**
   * Test per-environment settings for preview environment.
   */
  public function testEnvironmentLagoonPreview(): void {
    $this->setEnvVars([
      'LAGOON_KUBERNETES' => 1,
      'LAGOON_ENVIRONMENT_TYPE' => 'development',
      'LAGOON_ROUTES' => 'http://example1.com,https://example2/com',
      'LAGOON_PROJECT' => 'test_project',
      'LAGOON_GIT_BRANCH' => 'test_branch',
      'LAGOON_GIT_SAFE_BRANCH' => 'test_branch',
    ]);

    $this->requireSettingsFile();

    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.dev']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#4caf50';
    $config['environment_indicator.indicator']['fg_color'] = '#000000';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_PREVIEW;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.performance']['cache']['page']['max_age'] = 900;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['cache_prefix'] = 'test_project_test_branch';
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_PREVIEW;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['reverse_proxy'] = TRUE;
    $settings['reverse_proxy_header'] = 'HTTP_TRUE_CLIENT_IP';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^nginx\-php$',
      '^(example1\.com|example2/com)$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test per-environment settings for Dev environment.
   */
  public function testEnvironmentLagoonDev(): void {
    $this->setEnvVars([
      'LAGOON_KUBERNETES' => 1,
      'LAGOON_ENVIRONMENT_TYPE' => 'development',
      'LAGOON_ROUTES' => 'http://example1.com,https://example2/com',
      'LAGOON_PROJECT' => 'test_project',
      'LAGOON_GIT_BRANCH' => 'develop',
      'LAGOON_GIT_SAFE_BRANCH' => 'develop',
    ]);

    $this->requireSettingsFile();

    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.dev']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#4caf50';
    $config['environment_indicator.indicator']['fg_color'] = '#000000';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_DEV;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.performance']['cache']['page']['max_age'] = 900;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['cache_prefix'] = 'test_project_develop';
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    // phpcs:ignore #;< STORYBOOK
    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
    // phpcs:ignore #;> STORYBOOK
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_DEV;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['reverse_proxy'] = TRUE;
    $settings['reverse_proxy_header'] = 'HTTP_TRUE_CLIENT_IP';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^nginx\-php$',
      '^(example1\.com|example2/com)$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test per-environment settings for Test environment.
   */
  public function testEnvironmentLagoonTest(): void {
    $this->setEnvVars([
      'LAGOON_KUBERNETES' => 1,
      'LAGOON_ENVIRONMENT_TYPE' => 'development',
      'LAGOON_ROUTES' => 'http://example1.com,https://example2/com',
      'LAGOON_PROJECT' => 'test_project',
      'LAGOON_GIT_BRANCH' => 'master',
      'LAGOON_GIT_SAFE_BRANCH' => 'master',
    ]);

    $this->requireSettingsFile();

    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['config_split.config_split.stage']['status'] = TRUE;
    $config['environment_indicator.indicator']['bg_color'] = '#fff176';
    $config['environment_indicator.indicator']['fg_color'] = '#000000';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_STAGE;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['system.performance']['cache']['page']['max_age'] = 900;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['cache_prefix'] = 'test_project_master';
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_STAGE;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['reverse_proxy'] = TRUE;
    $settings['reverse_proxy_header'] = 'HTTP_TRUE_CLIENT_IP';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^nginx\-php$',
      '^(example1\.com|example2/com)$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test per-environment settings for Prod environment.
   */
  public function testEnvironmentLagoonProd(): void {
    $this->setEnvVars([
      'LAGOON_KUBERNETES' => 1,
      'LAGOON_ENVIRONMENT_TYPE' => 'production',
      'LAGOON_ROUTES' => 'http://example1.com,https://example2/com',
      'LAGOON_PROJECT' => 'test_project',
      'LAGOON_GIT_BRANCH' => 'production',
      'LAGOON_GIT_SAFE_BRANCH' => 'production',
      'ENVIRONMENT_PRODUCTION_BRANCH' => 'production',
    ]);

    $this->requireSettingsFile();

    $config['backup_migrate.backup_migrate_schedule.offsite_database']['enabled'] = FALSE;
    $config['backup_migrate.backup_migrate_schedule.offsite_files']['enabled'] = FALSE;
    $config['environment_indicator.indicator']['bg_color'] = '#ef5350';
    $config['environment_indicator.indicator']['fg_color'] = '#000000';
    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_PROD;
    $config['environment_indicator.settings']['favicon'] = TRUE;
    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
    $config['reroute_email.settings']['enable'] = FALSE;
    $config['reroute_email.settings']['address'] = 'webmaster@your-site-domain.example';
    $config['reroute_email.settings']['allowed'] = '*@your-site-domain.example';
    $config['system.performance']['cache']['page']['max_age'] = 900;
    $config['system.performance']['css']['preprocess'] = TRUE;
    $config['system.performance']['js']['preprocess'] = TRUE;
    // phpcs:ignore #;< SERVICE_SEARCH
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    // phpcs:ignore #;> SERVICE_SEARCH
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['cache_prefix'] = 'test_project_production';
    $settings['config_exclude_modules'] = [
      // phpcs:ignore #;< MODULE_DEVEL
      'devel',
      // phpcs:ignore #;> MODULE_DEVEL
      // phpcs:ignore #;< MODULE_GENERATED_CONTENT
      'generated_content',
      // phpcs:ignore #;> MODULE_GENERATED_CONTENT
      // phpcs:ignore #;< MODULE_REROUTE_EMAIL
      'reroute_email',
      // phpcs:ignore #;> MODULE_REROUTE_EMAIL
      // phpcs:ignore #;< MODULE_SDC_DEVEL
      'sdc_devel',
      // phpcs:ignore #;> MODULE_SDC_DEVEL
      // phpcs:ignore #;< STORYBOOK
      'storybook',
      // phpcs:ignore #;> STORYBOOK
      // phpcs:ignore #;< MODULE_TESTMODE
      'testmode',
      // phpcs:ignore #;> MODULE_TESTMODE
    ];
    $settings['config_sync_directory'] = '../config/default';
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_PROD;
    // phpcs:ignore #;< MODULE_FAST_404
    $settings['fast404_allow_anon_imagecache'] = TRUE;
    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
    $settings['fast404_path_check'] = FALSE;
    $settings['fast404_respect_redirect'] = FALSE;
    $settings['fast404_url_whitelisting'] = TRUE;
    $settings['fast404_whitelist'] = [
      'index.php',
      'rss.xml',
      'cron.php',
      'xmlrpc.php',
    ];
    // phpcs:ignore #;> MODULE_FAST_404
    $settings['file_public_path'] = 'sites/default/files';
    $settings['file_private_path'] = 'sites/default/files/private';
    $settings['file_temp_path'] = '/tmp';
    $settings['file_scan_ignore_directories'] = [
      'node_modules',
      'bower_components',
    ];
    $settings['hash_salt'] = self::HASH_SALT;
    $settings['maintenance_theme'] = 'claro';
    $settings['reverse_proxy'] = TRUE;
    $settings['reverse_proxy_header'] = 'HTTP_TRUE_CLIENT_IP';
    $settings['trusted_host_patterns'] = [
      '^localhost$',
      '^127\.0\.0\.1$',
      '^nginx\-php$',
      '^(example1\.com|example2/com)$',
      '^(web|app|webserver|nginx|apache|apache2)$',
    ];
    $this->assertSettings($settings);
  }

  /**
   * Test that Lagoon trusts only the hosts of the environment's routes.
   */
  public function testEnvironmentLagoonTrustedHostsLimitedToRoutes(): void {
    $this->setEnvVars([
      'LAGOON_KUBERNETES' => 1,
      'LAGOON_ENVIRONMENT_TYPE' => 'development',
      'LAGOON_ROUTES' => 'https://nginx-php.main.test-project.au2.amazee.io,https://example1.com',
      'LAGOON_AUTOGENERATED_ROUTES' => 'https://nginx-php.main.test-project.au2.amazee.io',
    ]);

    $this->requireSettingsFile();

    $patterns = $this->settings['trusted_host_patterns'];
    $this->assertContains('^nginx\-php$', $patterns);
    $this->assertContains('^(nginx-php\.main\.test-project\.au2\.amazee\.io|example1\.com)$', $patterns);

    $hosts = [
      'nginx-php.main.test-project.au2.amazee.io' => TRUE,
      'example1.com' => TRUE,
      'nginx-php.main.other-project.au2.amazee.io' => FALSE,
      'attacker.amazee.io' => FALSE,
      'nginx-php.main.test-project.au2.amazee.io.attacker.example' => FALSE,
    ];

    foreach ($hosts as $host => $is_trusted) {
      $matches = array_filter($patterns, fn(string $pattern): bool => (bool) preg_match('{' . $pattern . '}i', $host));
      $this->assertSame($is_trusted, !empty($matches), sprintf('Host "%s" is %s.', $host, $is_trusted ? 'trusted' : 'not trusted'));
    }
  }
  // phpcs:ignore #;> SETTINGS_PROVIDER_LAGOON

}
