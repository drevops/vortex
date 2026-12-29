@@ -25,6 +25,22 @@
 class EnvironmentSettingsTest extends SettingsTestCase {
 
   /**
+   * Path to the Acquia settings file fixture.
+   */
+  protected ?string $acquiaSettingsFixture = NULL;
+
+  /**
+   * {@inheritdoc}
+   */
+  protected function tearDown(): void {
+    if (!is_null($this->acquiaSettingsFixture) && file_exists($this->acquiaSettingsFixture)) {
+      unlink($this->acquiaSettingsFixture);
+    }
+
+    parent::tearDown();
+  }
+
+  /**
    * Test the detection of the resulting environment type.
    */
   #[DataProvider('dataProviderEnvironmentTypeDetection')]
@@ -68,6 +84,50 @@
       self::ENVIRONMENT_LOCAL,
     ];
 
+    // Acquia.
+    yield [
+      [
+        'AH_SITE_ENVIRONMENT' => TRUE,
+      ],
+      self::ENVIRONMENT_PREVIEW,
+    ];
+    yield [
+      [
+        'AH_SITE_ENVIRONMENT' => 'prod',
+      ],
+      self::ENVIRONMENT_PROD,
+    ];
+    yield [
+      [
+        'AH_SITE_ENVIRONMENT' => 'stage',
+      ],
+      self::ENVIRONMENT_STAGE,
+    ];
+    yield [
+      [
+        'AH_SITE_ENVIRONMENT' => 'test',
+      ],
+      self::ENVIRONMENT_STAGE,
+    ];
+    yield [
+      [
+        'AH_SITE_ENVIRONMENT' => 'dev',
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+    yield [
+      [
+        'AH_SITE_ENVIRONMENT' => 'ode1',
+      ],
+      self::ENVIRONMENT_PREVIEW,
+    ];
+    yield [
+      [
+        'AH_SITE_ENVIRONMENT' => 'nonode1',
+      ],
+      self::ENVIRONMENT_PREVIEW,
+    ];
+
   }
 
   /**
@@ -100,6 +160,20 @@
     yield 'local, not applied' => [['VORTEX_ENVIRONMENT_PROD' => '*'] + $names, self::ENVIRONMENT_LOCAL];
     yield 'ci, not applied' => [['CI' => 1, 'VORTEX_ENVIRONMENT_PROD' => '*'] + $names, self::ENVIRONMENT_CI];
 
+    yield 'acquia, prod name' => [['AH_SITE_ENVIRONMENT' => 'live'] + $names, self::ENVIRONMENT_PROD];
+    yield 'acquia, stage name' => [['AH_SITE_ENVIRONMENT' => 'staging'] + $names, self::ENVIRONMENT_STAGE];
+    yield 'acquia, stage pattern' => [['AH_SITE_ENVIRONMENT' => 'qa2'] + $names, self::ENVIRONMENT_STAGE];
+    yield 'acquia, uat pattern' => [['AH_SITE_ENVIRONMENT' => 'acceptance'] + $names, self::ENVIRONMENT_UAT];
+    yield 'acquia, dev name' => [['AH_SITE_ENVIRONMENT' => 'integration'] + $names, self::ENVIRONMENT_DEV];
+    yield 'acquia, name wins over detection' => [['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_ENVIRONMENT_UAT' => 'test'] + $names, self::ENVIRONMENT_UAT];
+    yield 'acquia, no match, prod' => [['AH_SITE_ENVIRONMENT' => 'prod'] + $names, self::ENVIRONMENT_PROD];
+    yield 'acquia, no match, preview' => [['AH_SITE_ENVIRONMENT' => 'ode1'] + $names, self::ENVIRONMENT_PREVIEW];
+    yield 'acquia, no match, part of a name' => [['AH_SITE_ENVIRONMENT' => 'live2'] + $names, self::ENVIRONMENT_PREVIEW];
+    yield 'acquia, empty names' => [['AH_SITE_ENVIRONMENT' => 'dev', 'VORTEX_ENVIRONMENT_PROD' => ''], self::ENVIRONMENT_DEV];
+    yield 'acquia, type already set' => [['AH_SITE_ENVIRONMENT' => 'live', 'ENVIRONMENT_TYPE' => self::ENVIRONMENT_STAGE] + $names, self::ENVIRONMENT_STAGE];
+    yield 'acquia, type set to empty' => [['AH_SITE_ENVIRONMENT' => 'live', 'ENVIRONMENT_TYPE' => ''] + $names, self::ENVIRONMENT_PROD];
+    yield 'acquia, several match, prod first' => [['AH_SITE_ENVIRONMENT' => 'live', 'VORTEX_ENVIRONMENT_DEV' => '*'] + $names, self::ENVIRONMENT_PROD];
+
   }
 
   /**
@@ -109,7 +183,7 @@
   public function testEnvironmentNamesStandalone(array $vars, string $expected): void {
     $this->setEnvVars($vars);
 
-    $process = new Process([PHP_BINARY, '-r', 'require $argv[1]; echo getenv("ENVIRONMENT_TYPE");', getcwd() . '/web/sites/default/includes/settings.environment.php'], NULL, getenv());
+    $process = new Process([PHP_BINARY, '-r', 'require $argv[1]; echo getenv("ENVIRONMENT_TYPE");', getcwd() . '/docroot/sites/default/includes/settings.environment.php'], NULL, getenv());
     $process->mustRun();
 
     $this->assertSame($expected, $process->getOutput());
@@ -120,6 +194,8 @@
    */
   public static function dataProviderEnvironmentNamesStandalone(): \Iterator {
     yield 'no names' => [[], ''];
+    yield 'acquia, match' => [['AH_SITE_ENVIRONMENT' => 'accept', 'VORTEX_ENVIRONMENT_UAT' => 'accept'], self::ENVIRONMENT_UAT];
+    yield 'acquia, no match' => [['AH_SITE_ENVIRONMENT' => 'prod', 'VORTEX_ENVIRONMENT_UAT' => 'accept'], ''];
   }
 
   /**
@@ -228,6 +304,13 @@
     $databases['default']['default']['collation'] = 'utf8_general_ci';
     $databases['default']['default']['driver'] = 'mysql';
     $databases['default']['default']['prefix'] = '';
+    $databases['migrate']['default']['database'] = 'drupal';
+    $databases['migrate']['default']['username'] = 'drupal';
+    $databases['migrate']['default']['password'] = 'drupal';
+    $databases['migrate']['default']['host'] = 'localhost';
+    $databases['migrate']['default']['port'] = '';
+    $databases['migrate']['default']['prefix'] = '';
+    $databases['migrate']['default']['driver'] = 'mysql';
     $this->assertEquals($databases, $this->databases);
 
     // Verify key config overrides.
@@ -344,6 +427,7 @@
     yield 'production, empty' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => ''], self::ENVIRONMENT_PROD];
     yield 'custom environment type, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_SUT, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_SUT];
     yield 'ci overridden to production, not set' => [['CI' => 1, 'ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PROD];
+    yield 'acquia without a site group, not set' => [['AH_SITE_ENVIRONMENT' => 'prod', 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PROD];
   }
 
   /**
@@ -592,6 +676,507 @@
       '^(web|app|webserver|nginx|apache|apache2)$',
     ];
     $this->assertSettings($settings);
+  }
+
+  /**
+   * Test per-environment settings for dynamic environment.
+   */
+  public function testEnvironmentAcquiaDynamic(): void {
+    $this->setEnvVars([
+      'AH_SITE_ENVIRONMENT' => 1,
+    ]);
+
+    $this->requireSettingsFile();
+
+    $config['acquia_hosting_settings_autoconnect'] = FALSE;
+    $config['config_split.config_split.dev']['status'] = TRUE;
+    $config['environment_indicator.indicator']['bg_color'] = '#4caf50';
+    $config['environment_indicator.indicator']['fg_color'] = '#000000';
+    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_PREVIEW;
+    $config['environment_indicator.settings']['favicon'] = TRUE;
+    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
+    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
+    $config['reroute_email.settings']['enable'] = TRUE;
+    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
+    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
+    $config['shield.settings']['shield_enable'] = TRUE;
+    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
+    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
+    $config['system.performance']['cache']['page']['max_age'] = 900;
+    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
+    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = TRUE;
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
+    $settings['entity_update_batch_size'] = 50;
+    $settings['environment'] = self::ENVIRONMENT_PREVIEW;
+    $settings['fast404_allow_anon_imagecache'] = TRUE;
+    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
+    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
+    $settings['fast404_path_check'] = FALSE;
+    $settings['fast404_respect_redirect'] = FALSE;
+    $settings['fast404_url_whitelisting'] = TRUE;
+    $settings['fast404_whitelist'] = [
+      'index.php',
+      'rss.xml',
+      'cron.php',
+      'xmlrpc.php',
+    ];
+    $settings['file_public_path'] = 'sites/default/files';
+    $settings['file_private_path'] = 'sites/default/files/private';
+    $settings['file_temp_path'] = '/tmp';
+    $settings['file_scan_ignore_directories'] = [
+      'node_modules',
+      'bower_components',
+    ];
+    $settings['config_sync_directory'] = '../config/default';
+    $settings['hash_salt'] = self::HASH_SALT;
+    $settings['maintenance_theme'] = 'claro';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^127\.0\.0\.1$',
+      '^(web|app|webserver|nginx|apache|apache2)$',
+    ];
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test per-environment settings for Dev environment.
+   */
+  public function testEnvironmentAcquiaDev(): void {
+    $this->setEnvVars([
+      'AH_SITE_ENVIRONMENT' => 'dev',
+    ]);
+
+    $this->requireSettingsFile();
+
+    $config['acquia_hosting_settings_autoconnect'] = FALSE;
+    $config['config_split.config_split.dev']['status'] = TRUE;
+    $config['environment_indicator.indicator']['bg_color'] = '#4caf50';
+    $config['environment_indicator.indicator']['fg_color'] = '#000000';
+    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_DEV;
+    $config['environment_indicator.settings']['favicon'] = TRUE;
+    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
+    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
+    $config['reroute_email.settings']['enable'] = TRUE;
+    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
+    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
+    $config['shield.settings']['shield_enable'] = TRUE;
+    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
+    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
+    $config['system.performance']['cache']['page']['max_age'] = 900;
+    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
+    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = TRUE;
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
+    $settings['entity_update_batch_size'] = 50;
+    $settings['environment'] = self::ENVIRONMENT_DEV;
+    $settings['fast404_allow_anon_imagecache'] = TRUE;
+    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
+    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
+    $settings['fast404_path_check'] = FALSE;
+    $settings['fast404_respect_redirect'] = FALSE;
+    $settings['fast404_url_whitelisting'] = TRUE;
+    $settings['fast404_whitelist'] = [
+      'index.php',
+      'rss.xml',
+      'cron.php',
+      'xmlrpc.php',
+    ];
+    $settings['file_public_path'] = 'sites/default/files';
+    $settings['file_private_path'] = 'sites/default/files/private';
+    $settings['file_temp_path'] = '/tmp';
+    $settings['file_scan_ignore_directories'] = [
+      'node_modules',
+      'bower_components',
+    ];
+    $settings['config_sync_directory'] = '../config/default';
+    $settings['hash_salt'] = self::HASH_SALT;
+    $settings['maintenance_theme'] = 'claro';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^127\.0\.0\.1$',
+      '^(web|app|webserver|nginx|apache|apache2)$',
+    ];
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test per-environment settings for Test environment.
+   */
+  public function testEnvironmentAcquiaStage(): void {
+    $this->setEnvVars([
+      'AH_SITE_ENVIRONMENT' => 'test',
+    ]);
+
+    $this->requireSettingsFile();
+
+    $config['acquia_hosting_settings_autoconnect'] = FALSE;
+    $config['config_split.config_split.stage']['status'] = TRUE;
+    $config['environment_indicator.indicator']['bg_color'] = '#fff176';
+    $config['environment_indicator.indicator']['fg_color'] = '#000000';
+    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_STAGE;
+    $config['environment_indicator.settings']['favicon'] = TRUE;
+    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
+    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
+    $config['reroute_email.settings']['enable'] = TRUE;
+    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
+    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
+    $config['shield.settings']['shield_enable'] = TRUE;
+    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
+    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
+    $config['system.performance']['cache']['page']['max_age'] = 900;
+    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
+    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = TRUE;
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
+    $settings['entity_update_batch_size'] = 50;
+    $settings['environment'] = self::ENVIRONMENT_STAGE;
+    $settings['fast404_allow_anon_imagecache'] = TRUE;
+    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
+    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
+    $settings['fast404_path_check'] = FALSE;
+    $settings['fast404_respect_redirect'] = FALSE;
+    $settings['fast404_url_whitelisting'] = TRUE;
+    $settings['fast404_whitelist'] = [
+      'index.php',
+      'rss.xml',
+      'cron.php',
+      'xmlrpc.php',
+    ];
+    $settings['file_public_path'] = 'sites/default/files';
+    $settings['file_private_path'] = 'sites/default/files/private';
+    $settings['file_temp_path'] = '/tmp';
+    $settings['file_scan_ignore_directories'] = [
+      'node_modules',
+      'bower_components',
+    ];
+    $settings['config_sync_directory'] = '../config/default';
+    $settings['hash_salt'] = self::HASH_SALT;
+    $settings['maintenance_theme'] = 'claro';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^127\.0\.0\.1$',
+      '^(web|app|webserver|nginx|apache|apache2)$',
+    ];
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test per-environment settings for Prod environment.
+   */
+  public function testEnvironmentAcquiaProd(): void {
+    $this->setEnvVars([
+      'AH_SITE_ENVIRONMENT' => 'prod',
+    ]);
+
+    $this->requireSettingsFile();
+
+    $config['acquia_hosting_settings_autoconnect'] = FALSE;
+    $config['environment_indicator.indicator']['bg_color'] = '#ef5350';
+    $config['environment_indicator.indicator']['fg_color'] = '#000000';
+    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_PROD;
+    $config['environment_indicator.settings']['favicon'] = TRUE;
+    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
+    $config['reroute_email.settings']['enable'] = FALSE;
+    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
+    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
+    $config['system.performance']['cache']['page']['max_age'] = 900;
+    $config['system.performance']['css']['preprocess'] = TRUE;
+    $config['system.performance']['js']['preprocess'] = TRUE;
+    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
+    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = TRUE;
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
+    $settings['entity_update_batch_size'] = 50;
+    $settings['environment'] = self::ENVIRONMENT_PROD;
+    $settings['fast404_allow_anon_imagecache'] = TRUE;
+    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
+    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
+    $settings['fast404_path_check'] = FALSE;
+    $settings['fast404_respect_redirect'] = FALSE;
+    $settings['fast404_url_whitelisting'] = TRUE;
+    $settings['fast404_whitelist'] = [
+      'index.php',
+      'rss.xml',
+      'cron.php',
+      'xmlrpc.php',
+    ];
+    $settings['file_public_path'] = 'sites/default/files';
+    $settings['file_private_path'] = 'sites/default/files/private';
+    $settings['file_temp_path'] = '/tmp';
+    $settings['file_scan_ignore_directories'] = [
+      'node_modules',
+      'bower_components',
+    ];
+    $settings['config_sync_directory'] = '../config/default';
+    $settings['hash_salt'] = self::HASH_SALT;
+    $settings['maintenance_theme'] = 'claro';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^127\.0\.0\.1$',
+      '^(web|app|webserver|nginx|apache|apache2)$',
+    ];
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test Acquia config_sync_directory override with DRUPAL_CONFIG_PATH.
+   */
+  public function testEnvironmentAcquiaConfigPathOverride(): void {
+    $this->setEnvVars([
+      'AH_SITE_ENVIRONMENT' => 'dev',
+      'DRUPAL_CONFIG_PATH' => 'custom_acquia_config',
+    ]);
+
+    $this->requireSettingsFile();
+
+    $config['acquia_hosting_settings_autoconnect'] = FALSE;
+    $config['config_split.config_split.dev']['status'] = TRUE;
+    $config['environment_indicator.indicator']['bg_color'] = '#4caf50';
+    $config['environment_indicator.indicator']['fg_color'] = '#000000';
+    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_DEV;
+    $config['environment_indicator.settings']['favicon'] = TRUE;
+    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
+    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
+    $config['reroute_email.settings']['enable'] = TRUE;
+    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
+    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
+    $config['shield.settings']['shield_enable'] = TRUE;
+    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
+    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
+    $config['system.performance']['cache']['page']['max_age'] = 900;
+    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
+    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = TRUE;
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['config_sync_directory'] = 'custom_acquia_config';
+    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
+    $settings['entity_update_batch_size'] = 50;
+    $settings['environment'] = self::ENVIRONMENT_DEV;
+    $settings['fast404_allow_anon_imagecache'] = TRUE;
+    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
+    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
+    $settings['fast404_path_check'] = FALSE;
+    $settings['fast404_respect_redirect'] = FALSE;
+    $settings['fast404_url_whitelisting'] = TRUE;
+    $settings['fast404_whitelist'] = [
+      'index.php',
+      'rss.xml',
+      'cron.php',
+      'xmlrpc.php',
+    ];
+    $settings['file_public_path'] = 'sites/default/files';
+    $settings['file_private_path'] = 'sites/default/files/private';
+    $settings['file_temp_path'] = '/tmp';
+    $settings['file_scan_ignore_directories'] = [
+      'node_modules',
+      'bower_components',
+    ];
+    $settings['hash_salt'] = self::HASH_SALT;
+    $settings['maintenance_theme'] = 'claro';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^127\.0\.0\.1$',
+      '^(web|app|webserver|nginx|apache|apache2)$',
+    ];
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test Acquia config_sync_directory fallback to config_vcs_directory.
+   *
+   * When DRUPAL_CONFIG_PATH is not set but config_vcs_directory is provided
+   * by the Acquia-included settings file, config_sync_directory should fall
+   * back to config_vcs_directory.
+   */
+  public function testEnvironmentAcquiaConfigVcsDirectoryFallback(): void {
+    $this->setEnvVars([
+      'AH_SITE_ENVIRONMENT' => 'dev',
+    ]);
+
+    // Pre-seed config_vcs_directory to simulate the value set by the
+    // Acquia-included settings file from /var/www/site-php/.
+    $this->requireSettingsFile([
+      'config_vcs_directory' => '/var/www/site-php/mysite/config',
+    ]);
+
+    $config['acquia_hosting_settings_autoconnect'] = FALSE;
+    $config['config_split.config_split.dev']['status'] = TRUE;
+    $config['environment_indicator.indicator']['bg_color'] = '#4caf50';
+    $config['environment_indicator.indicator']['fg_color'] = '#000000';
+    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_DEV;
+    $config['environment_indicator.settings']['favicon'] = TRUE;
+    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
+    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
+    $config['reroute_email.settings']['enable'] = TRUE;
+    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
+    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
+    $config['shield.settings']['shield_enable'] = TRUE;
+    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
+    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
+    $config['system.performance']['cache']['page']['max_age'] = 900;
+    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
+    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = TRUE;
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['config_sync_directory'] = '/var/www/site-php/mysite/config';
+    $settings['config_vcs_directory'] = '/var/www/site-php/mysite/config';
+    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
+    $settings['entity_update_batch_size'] = 50;
+    $settings['environment'] = self::ENVIRONMENT_DEV;
+    $settings['fast404_allow_anon_imagecache'] = TRUE;
+    $settings['fast404_exts'] = '/^(?!\/robots)^(?!\/system\/files).*\.(txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i';
+    $settings['fast404_html'] = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML+RDFa 1.0//EN" "http://www.w3.org/MarkUp/DTD/xhtml-rdfa-1.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>';
+    $settings['fast404_path_check'] = FALSE;
+    $settings['fast404_respect_redirect'] = FALSE;
+    $settings['fast404_url_whitelisting'] = TRUE;
+    $settings['fast404_whitelist'] = [
+      'index.php',
+      'rss.xml',
+      'cron.php',
+      'xmlrpc.php',
+    ];
+    $settings['file_public_path'] = 'sites/default/files';
+    $settings['file_private_path'] = 'sites/default/files/private';
+    $settings['file_temp_path'] = '/tmp';
+    $settings['file_scan_ignore_directories'] = [
+      'node_modules',
+      'bower_components',
+    ];
+    $settings['hash_salt'] = self::HASH_SALT;
+    $settings['maintenance_theme'] = 'claro';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^127\.0\.0\.1$',
+      '^(web|app|webserver|nginx|apache|apache2)$',
+    ];
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test the hash salt supplied by the Acquia settings file.
+   */
+  #[DataProvider('dataProviderEnvironmentAcquiaHashSalt')]
+  public function testEnvironmentAcquiaHashSalt(?string $env_hash_salt): void {
+    $this->acquiaSettingsFixture = $this->createAcquiaSettingsFixture("<?php\n\$settings['hash_salt'] = 'acquia_hash_salt';\n");
+
+    $this->setEnvVars([
+      'AH_SITE_ENVIRONMENT' => 'prod',
+      'AH_SITE_GROUP' => 'mysite',
+      'DRUPAL_ACQUIA_SETTINGS_FILE' => $this->acquiaSettingsFixture,
+      'DRUPAL_HASH_SALT' => $env_hash_salt,
+    ]);
+
+    $this->requireSettingsFile();
+
+    $this->assertSame('acquia_hash_salt', $this->settings['hash_salt']);
+  }
+
+  /**
+   * Data provider for testEnvironmentAcquiaHashSalt().
+   */
+  public static function dataProviderEnvironmentAcquiaHashSalt(): \Iterator {
+    yield 'variable not set' => [NULL];
+    yield 'variable set' => ['custom_hash_salt'];
+  }
+
+  /**
+   * Test that a repeated include on Acquia does not reject the fallback salt.
+   *
+   * The detector applies the Acquia settings file, and with it the platform
+   * salt, only on the first include in a process.
+   */
+  public function testEnvironmentAcquiaHashSaltRepeatedInclude(): void {
+    $this->acquiaSettingsFixture = $this->createAcquiaSettingsFixture("<?php\n\$settings['hash_salt'] = 'acquia_hash_salt';\n");
+
+    $this->setEnvVars([
+      'AH_SITE_ENVIRONMENT' => 'prod',
+      'AH_SITE_GROUP' => 'mysite',
+      'DRUPAL_ACQUIA_SETTINGS_FILE' => $this->acquiaSettingsFixture,
+      'DRUPAL_HASH_SALT' => NULL,
+    ]);
+
+    $this->requireSettingsFile();
+    $this->assertSame('acquia_hash_salt', $this->settings['hash_salt']);
+
+    $this->requireSettingsFile([], [], FALSE);
+
+    $this->assertSame(hash('sha256', $this->databases['default']['default']['host']), $this->settings['hash_salt']);
+    $this->assertSame(self::ENVIRONMENT_PROD, $this->settings['environment']);
+  }
+
+  /**
+   * Create an Acquia settings file fixture.
+   *
+   * @param string $content
+   *   Content of the settings file.
+   *
+   * @return string
+   *   Path to the settings file fixture.
+   */
+  protected function createAcquiaSettingsFixture(string $content): string {
+    $dir = getcwd() . '/.artifacts/tmp';
+
+    if (!is_dir($dir)) {
+      mkdir($dir, 0777, TRUE);
+    }
+
+    $file = $dir . '/' . uniqid('acquia-settings-') . '.inc';
+    file_put_contents($file, $content);
+
+    return $file;
   }
 
 }
