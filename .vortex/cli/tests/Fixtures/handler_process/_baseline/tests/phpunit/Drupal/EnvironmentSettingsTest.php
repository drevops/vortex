<?php

declare(strict_types=1);

namespace Drupal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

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

  }

  /**
   * Test that the project's own environment names set the environment type.
   */
  #[DataProvider('dataProviderEnvironmentNames')]
  public function testEnvironmentNames(array $vars, string $expected_env): void {
    $this->setEnvVars($vars);

    $this->requireSettingsFile();
    $this->assertEquals($expected_env, $this->settings['environment']);
    $this->assertEquals($expected_env, getenv('ENVIRONMENT_TYPE'));

    // A repeated include in the same process keeps the type.
    $this->requireSettingsFile(reset_detector: FALSE);
    $this->assertEquals($expected_env, $this->settings['environment']);
  }

  /**
   * Data provider for testing the project's own environment names.
   */
  public static function dataProviderEnvironmentNames(): \Iterator {
    $names = [
      'VORTEX_ENVIRONMENT_PROD' => 'live',
      'VORTEX_ENVIRONMENT_STAGE' => 'staging, candidate/*,,qa?',
      'VORTEX_ENVIRONMENT_UAT' => 'accept*',
      'VORTEX_ENVIRONMENT_DEV' => 'integration',
    ];

    yield 'local, not applied' => [['VORTEX_ENVIRONMENT_PROD' => '*'] + $names, self::ENVIRONMENT_LOCAL];
    yield 'ci, not applied' => [['CI' => 1, 'VORTEX_ENVIRONMENT_PROD' => '*'] + $names, self::ENVIRONMENT_CI];

  }

  /**
   * Test that the environment names file loads without Drupal and Composer.
   */
  #[DataProvider('dataProviderEnvironmentNamesStandalone')]
  public function testEnvironmentNamesStandalone(array $vars, string $expected): void {
    $this->setEnvVars($vars);

    $process = new Process([PHP_BINARY, '-r', 'require $argv[1]; echo getenv("ENVIRONMENT_TYPE");', getcwd() . '/web/sites/default/includes/settings.environment.php'], NULL, getenv());
    $process->mustRun();

    $this->assertSame($expected, $process->getOutput());
  }

  /**
   * Data provider for testing the environment names file without Drupal.
   */
  public static function dataProviderEnvironmentNamesStandalone(): \Iterator {
    yield 'no names' => [[], ''];
  }

  /**
   * Test settings without any environment overrides.
   */
  public function testEnvironmentNoOverrides(): void {
    $this->setEnvVars([
      'ENVIRONMENT_TYPE' => self::ENVIRONMENT_SUT,
    ]);

    $this->requireSettingsFile();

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
    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
    $config['system.performance']['cache']['page']['max_age'] = 900;
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      'devel',
      'generated_content',
      'reroute_email',
      'sdc_devel',
      'testmode',
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_SUT;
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
    $this->assertEquals($databases, $this->databases);

    // Verify key config overrides.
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
    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
    $config['system.performance']['cache']['page']['max_age'] = 1800;
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    $this->assertConfig($config);

    // Verify settings overrides.
    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      'devel',
      'generated_content',
      'reroute_email',
      'sdc_devel',
      'testmode',
    ];
    $settings['config_sync_directory'] = 'custom_config';
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_SUT;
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
    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
    $config['seckit.settings']['seckit_xss']['csp']['checkbox'] = FALSE;
    $config['seckit.settings']['seckit_xss']['csp']['upgrade-req'] = FALSE;
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      'devel',
      'generated_content',
      'reroute_email',
      'sdc_devel',
      'testmode',
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_LOCAL;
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

  /**
   * Test per-environment settings for Local with container provider.
   */
  public function testEnvironmentLocalContainer(): void {
    $this->setEnvVars([
      'LOCALDEV_URL' => 'https://example-site.docker.amazee.io',
    ]);

    $this->requireSettingsFile();

    $config['automated_cron.settings']['interval'] = 0;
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
    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
    $config['seckit.settings']['seckit_xss']['csp']['checkbox'] = FALSE;
    $config['seckit.settings']['seckit_xss']['csp']['upgrade-req'] = FALSE;
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      'devel',
      'generated_content',
      'reroute_email',
      'sdc_devel',
      'testmode',
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_LOCAL;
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

  /**
   * Test per-environment settings for GitHub Actions.
   */
  public function testEnvironmentGha(): void {
    $this->setEnvVars([
      'CI' => TRUE,
    ]);

    $this->requireSettingsFile();

    $config['automated_cron.settings']['interval'] = 0;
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
    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
    $config['seckit.settings']['seckit_xss']['csp']['checkbox'] = FALSE;
    $config['seckit.settings']['seckit_xss']['csp']['upgrade-req'] = FALSE;
    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
    $this->assertConfig($config);

    $settings['auto_create_htaccess'] = FALSE;
    $settings['config_exclude_modules'] = [
      'devel',
      'generated_content',
      'reroute_email',
      'sdc_devel',
      'testmode',
    ];
    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
    $settings['entity_update_batch_size'] = 50;
    $settings['environment'] = self::ENVIRONMENT_CI;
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

}
