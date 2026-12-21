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

  /**
   * GDPR dumper settings, identical in every environment.
   */
  protected const GDPR_DUMPER_SETTINGS = [
    'gdpr_expressions' => [
      'users_field_data' => ['init' => 'uid'],
    ],
    'gdpr_replacements' => [
      'comment_field_data' => [
        'name' => ['formatter' => 'userName'],
        'mail' => ['formatter' => 'safeEmail'],
        'homepage' => ['formatter' => 'url'],
        'hostname' => ['formatter' => 'ipv4'],
      ],
      'users_field_data' => [
        'name' => ['formatter' => 'userName', 'unique' => TRUE],
        'mail' => ['formatter' => 'safeEmail', 'unique' => TRUE],
        'pass' => ['formatter' => 'clear'],
      ],
      'node_field_data' => [
        'title' => ['formatter' => 'sentence'],
      ],
      'node_field_revision' => [
        'title' => ['formatter' => 'sentence'],
      ],
    ],
  ];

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
    // The default environment type is local.
    yield [[], self::ENVIRONMENT_LOCAL];

    // CI.
    yield [
      [
        'CI' => 1,
      ],
      self::ENVIRONMENT_CI,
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
    $config['gdpr_dumper.settings'] = self::GDPR_DUMPER_SETTINGS;
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
    $config['system.performance']['cache']['page']['max_age'] = 900;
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
    $config['gdpr_dumper.settings'] = self::GDPR_DUMPER_SETTINGS;
    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
    $config['shield.settings']['shield_enable'] = TRUE;
    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
    $config['reroute_email.settings']['enable'] = TRUE;
    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
    $config['system.performance']['cache']['page']['max_age'] = 1800;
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
    yield 'dev, set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_DEV, 'DRUPAL_HASH_SALT' => 'custom_hash_salt'], 'custom_hash_salt'];
    yield 'stage, set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_STAGE, 'DRUPAL_HASH_SALT' => 'custom_hash_salt'], 'custom_hash_salt'];
    yield 'prod, set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => 'custom_hash_salt'], 'custom_hash_salt'];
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
    yield 'dev, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_DEV, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_DEV];
    yield 'stage, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_STAGE, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_STAGE];
    yield 'prod, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PROD];
    yield 'prod, empty' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => ''], self::ENVIRONMENT_PROD];
    yield 'custom environment type, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_SUT, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_SUT];
    yield 'ci overridden to prod, not set' => [['CI' => 1, 'ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PROD];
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
    $config['gdpr_dumper.settings'] = self::GDPR_DUMPER_SETTINGS;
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
    $config['gdpr_dumper.settings'] = self::GDPR_DUMPER_SETTINGS;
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
      '^example\-site\.docker\.amazee\.io$',
      '^nginx$',
    ];

    $this->assertSettings($settings);
  }

  /**
   * Test trusted host patterns for multiple container provider URLs.
   */
  public function testEnvironmentLocalContainerMultipleUrls(): void {
    $this->setEnvVars([
      'LOCALDEV_URL' => 'https://example-site.docker.amazee.io , http://second-site.docker.amazee.io,',
    ]);

    $this->requireSettingsFile();

    $this->assertSettingsContains([
      'trusted_host_patterns' => [
        '^localhost$',
        '^example\-site\.docker\.amazee\.io$',
        '^second\-site\.docker\.amazee\.io$',
        '^nginx$',
      ],
    ]);
  }

  /**
   * Test trusted host patterns for container provider URLs without a scheme.
   */
  public function testEnvironmentLocalContainerSchemelessUrls(): void {
    $this->setEnvVars([
      'LOCALDEV_URL' => 'Example-Site.docker.amazee.io:8080 , second-site.docker.amazee.io/subpath',
    ]);

    $this->requireSettingsFile();

    $this->assertSettingsContains([
      'trusted_host_patterns' => [
        '^localhost$',
        '^example\-site\.docker\.amazee\.io$',
        '^second\-site\.docker\.amazee\.io$',
        '^nginx$',
      ],
    ]);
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
    $config['gdpr_dumper.settings'] = self::GDPR_DUMPER_SETTINGS;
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
    ];

    $this->assertSettings($settings);
  }

}
