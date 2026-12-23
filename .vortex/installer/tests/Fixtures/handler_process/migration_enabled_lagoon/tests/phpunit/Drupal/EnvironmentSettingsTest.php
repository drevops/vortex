@@ -58,6 +58,222 @@
       self::ENVIRONMENT_LOCAL,
     ];
 
+    // Lagoon.
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'production',
+      ],
+      self::ENVIRONMENT_PROD,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_GIT_BRANCH' => 'main',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => 'main',
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      ],
+      self::ENVIRONMENT_PROD,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_GIT_BRANCH' => 'main',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => 'master',
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      ],
+      self::ENVIRONMENT_UAT,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_GIT_BRANCH' => 'main',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => 'production',
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      ],
+      self::ENVIRONMENT_UAT,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_GIT_BRANCH' => 'main',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => '0',
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      ],
+      self::ENVIRONMENT_UAT,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_GIT_BRANCH' => 'production',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => 'production',
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      ],
+      self::ENVIRONMENT_PROD,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_GIT_BRANCH' => 'master',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => 'production',
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      ],
+      self::ENVIRONMENT_STAGE,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_GIT_BRANCH' => 'master',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => FALSE,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      ],
+      self::ENVIRONMENT_STAGE,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_GIT_BRANCH' => 'master',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => FALSE,
+        'LAGOON_ENVIRONMENT_TYPE' => 'production',
+      ],
+      self::ENVIRONMENT_PROD,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_GIT_BRANCH' => 'main',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => FALSE,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      ],
+      self::ENVIRONMENT_STAGE,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_GIT_BRANCH' => 'main',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => FALSE,
+        'LAGOON_ENVIRONMENT_TYPE' => 'production',
+      ],
+      self::ENVIRONMENT_PROD,
+    ];
+
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => 'release',
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => 'release/__VERSION__',
+      ],
+      self::ENVIRONMENT_STAGE,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => 'hotfix',
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => 'hotfix/__VERSION__',
+      ],
+      self::ENVIRONMENT_STAGE,
+    ];
+
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => FALSE,
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => FALSE,
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => FALSE,
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => FALSE,
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => 'somebranch',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => FALSE,
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => FALSE,
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => 'otherbranch',
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => 'somebranch',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => 'otherbranch',
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => '',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => '',
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+        'LAGOON_GIT_BRANCH' => 'mainbranch',
+        'VORTEX_LAGOON_PRODUCTION_BRANCH' => 'mainbranch',
+      ],
+      self::ENVIRONMENT_PROD,
+    ];
+    yield [
+      [
+        'LAGOON_KUBERNETES' => 1,
+        'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      ],
+      self::ENVIRONMENT_DEV,
+    ];
   }
 
   /**
@@ -163,6 +379,13 @@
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
@@ -273,6 +496,8 @@
     yield 'prod, empty' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => ''], self::ENVIRONMENT_PROD];
     yield 'custom environment type, not set' => [['ENVIRONMENT_TYPE' => self::ENVIRONMENT_SUT, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_SUT];
     yield 'ci overridden to prod, not set' => [['CI' => 1, 'ENVIRONMENT_TYPE' => self::ENVIRONMENT_PROD, 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PROD];
+    yield 'lagoon production, not set' => [['LAGOON_KUBERNETES' => 1, 'LAGOON_ENVIRONMENT_TYPE' => 'production', 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_PROD];
+    yield 'lagoon development, not set' => [['LAGOON_KUBERNETES' => 1, 'LAGOON_ENVIRONMENT_TYPE' => 'development', 'DRUPAL_HASH_SALT' => NULL], self::ENVIRONMENT_DEV];
   }
 
   /**
@@ -529,6 +754,449 @@
     ];
 
     $this->assertSettings($settings);
+  }
+
+  /**
+   * Test per-environment settings for preview environment.
+   */
+  public function testEnvironmentLagoonPreview(): void {
+    $this->setEnvVars([
+      'LAGOON_KUBERNETES' => 1,
+      'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      'LAGOON_ROUTES' => 'http://example1.com,https://example2/com',
+      'LAGOON_PROJECT' => 'test_project',
+      'LAGOON_GIT_BRANCH' => 'test_branch',
+      'LAGOON_GIT_SAFE_BRANCH' => 'test_branch',
+    ]);
+
+    $this->requireSettingsFile();
+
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
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = FALSE;
+    $settings['cache_prefix']['default'] = 'test_project_test_branch';
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['config_sync_directory'] = '../config/default';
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
+    $settings['reverse_proxy'] = TRUE;
+    $settings['reverse_proxy_header'] = 'HTTP_TRUE_CLIENT_IP';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^nginx\-php$',
+      '^example1\.com$',
+      '^example2$',
+    ];
+
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test per-environment settings for Dev environment.
+   */
+  public function testEnvironmentLagoonDev(): void {
+    $this->setEnvVars([
+      'LAGOON_KUBERNETES' => 1,
+      'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      'LAGOON_ROUTES' => 'http://example1.com,https://example2/com',
+      'LAGOON_PROJECT' => 'test_project',
+      'LAGOON_GIT_BRANCH' => 'develop',
+      'LAGOON_GIT_SAFE_BRANCH' => 'develop',
+    ]);
+
+    $this->requireSettingsFile();
+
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
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = FALSE;
+    $settings['cache_prefix']['default'] = 'test_project_develop';
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['config_sync_directory'] = '../config/default';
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
+    $settings['reverse_proxy'] = TRUE;
+    $settings['reverse_proxy_header'] = 'HTTP_TRUE_CLIENT_IP';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^nginx\-php$',
+      '^example1\.com$',
+      '^example2$',
+    ];
+
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test per-environment settings for Test environment.
+   */
+  public function testEnvironmentLagoonTest(): void {
+    $this->setEnvVars([
+      'LAGOON_KUBERNETES' => 1,
+      'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      'LAGOON_ROUTES' => 'http://example1.com,https://example2/com',
+      'LAGOON_PROJECT' => 'test_project',
+      'LAGOON_GIT_BRANCH' => 'master',
+      'LAGOON_GIT_SAFE_BRANCH' => 'master',
+    ]);
+
+    $this->requireSettingsFile();
+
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
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = FALSE;
+    $settings['cache_prefix']['default'] = 'test_project_master';
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['config_sync_directory'] = '../config/default';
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
+    $settings['hash_salt'] = self::HASH_SALT;
+    $settings['maintenance_theme'] = 'claro';
+    $settings['reverse_proxy'] = TRUE;
+    $settings['reverse_proxy_header'] = 'HTTP_TRUE_CLIENT_IP';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^nginx\-php$',
+      '^example1\.com$',
+      '^example2$',
+    ];
+
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test per-environment settings for UAT environment.
+   */
+  public function testEnvironmentLagoonUat(): void {
+    $this->setEnvVars([
+      'LAGOON_KUBERNETES' => 1,
+      'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      'LAGOON_ROUTES' => 'http://example1.com,https://example2/com',
+      'LAGOON_PROJECT' => 'test_project',
+      'LAGOON_GIT_BRANCH' => 'main',
+      'LAGOON_GIT_SAFE_BRANCH' => 'main',
+      'VORTEX_LAGOON_PRODUCTION_BRANCH' => 'production',
+    ]);
+
+    $this->requireSettingsFile();
+
+    $config['config_split.config_split.uat']['status'] = TRUE;
+    $config['environment_indicator.indicator']['bg_color'] = '#e5922f';
+    $config['environment_indicator.indicator']['fg_color'] = '#000000';
+    $config['environment_indicator.indicator']['name'] = self::ENVIRONMENT_UAT;
+    $config['environment_indicator.settings']['favicon'] = TRUE;
+    $config['environment_indicator.settings']['toolbar_integration'] = [TRUE];
+    $config['robotstxt.settings']['content'] = "User-agent: *\nDisallow: /";
+    $config['reroute_email.settings']['enable'] = FALSE;
+    $config['reroute_email.settings']['address'] = 'webmaster@star-wars.com';
+    $config['reroute_email.settings']['allowed'] = '*@star-wars.com';
+    $config['shield.settings']['shield_enable'] = TRUE;
+    $config['xmlsitemap.settings']['disable_cron_regeneration'] = TRUE;
+    $config['xmlsitemap_engines.settings']['submit'] = FALSE;
+    $config['system.performance']['cache']['page']['max_age'] = 900;
+    $config['system.performance']['css']['preprocess'] = TRUE;
+    $config['system.performance']['js']['preprocess'] = TRUE;
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = FALSE;
+    $settings['cache_prefix']['default'] = 'test_project_main';
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['config_sync_directory'] = '../config/default';
+    $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
+    $settings['entity_update_batch_size'] = 50;
+    $settings['environment'] = self::ENVIRONMENT_UAT;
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
+    $settings['reverse_proxy'] = TRUE;
+    $settings['reverse_proxy_header'] = 'HTTP_TRUE_CLIENT_IP';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^nginx\-php$',
+      '^example1\.com$',
+      '^example2$',
+    ];
+
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test per-environment settings for Prod environment.
+   */
+  public function testEnvironmentLagoonProd(): void {
+    $this->setEnvVars([
+      'LAGOON_KUBERNETES' => 1,
+      'LAGOON_ENVIRONMENT_TYPE' => 'production',
+      'LAGOON_ROUTES' => 'http://example1.com,https://example2/com',
+      'LAGOON_PROJECT' => 'test_project',
+      'LAGOON_GIT_BRANCH' => 'production',
+      'LAGOON_GIT_SAFE_BRANCH' => 'production',
+      'VORTEX_LAGOON_PRODUCTION_BRANCH' => 'production',
+    ]);
+
+    $this->requireSettingsFile();
+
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
+    $this->assertConfig($config);
+
+    $settings['auto_create_htaccess'] = FALSE;
+    $settings['cache_prefix']['default'] = 'test_project_production';
+    $settings['config_exclude_modules'] = [
+      'devel',
+      'generated_content',
+      'reroute_email',
+      'sdc_devel',
+      'testmode',
+    ];
+    $settings['config_sync_directory'] = '../config/default';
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
+    $settings['hash_salt'] = self::HASH_SALT;
+    $settings['maintenance_theme'] = 'claro';
+    $settings['reverse_proxy'] = TRUE;
+    $settings['reverse_proxy_header'] = 'HTTP_TRUE_CLIENT_IP';
+    $settings['trusted_host_patterns'] = [
+      '^localhost$',
+      '^nginx\-php$',
+      '^example1\.com$',
+      '^example2$',
+    ];
+
+    $this->assertSettings($settings);
+  }
+
+  /**
+   * Test trusted host patterns for Lagoon routes without a scheme.
+   */
+  public function testEnvironmentLagoonSchemelessRoutes(): void {
+    $this->setEnvVars([
+      'LAGOON_KUBERNETES' => 1,
+      'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      'LAGOON_ROUTES' => 'Example1.com:8443 , example2.com/subpath',
+    ]);
+
+    $this->requireSettingsFile();
+
+    $this->assertSettingsContains([
+      'trusted_host_patterns' => [
+        '^localhost$',
+        '^nginx\-php$',
+        '^example1\.com$',
+        '^example2\.com$',
+      ],
+    ]);
+  }
+
+  /**
+   * Test that Lagoon trusts only the hosts of the environment's routes.
+   */
+  public function testEnvironmentLagoonTrustedHostsLimitedToRoutes(): void {
+    $this->setEnvVars([
+      'LAGOON_KUBERNETES' => 1,
+      'LAGOON_ENVIRONMENT_TYPE' => 'development',
+      'LAGOON_ROUTES' => 'https://nginx-php.main.test-project.au2.amazee.io,https://example1.com',
+      'LAGOON_AUTOGENERATED_ROUTES' => 'https://nginx-php.main.test-project.au2.amazee.io',
+    ]);
+
+    $this->requireSettingsFile();
+
+    $patterns = $this->settings['trusted_host_patterns'];
+    $this->assertSame([
+      '^localhost$',
+      '^nginx\-php$',
+      '^nginx\-php\.main\.test\-project\.au2\.amazee\.io$',
+      '^example1\.com$',
+    ], $patterns);
+
+    $hosts = [
+      'nginx-php.main.test-project.au2.amazee.io' => TRUE,
+      'example1.com' => TRUE,
+      'nginx-php.main.other-project.au2.amazee.io' => FALSE,
+      'attacker.amazee.io' => FALSE,
+      'nginx-php.main.test-project.au2.amazee.io.attacker.example' => FALSE,
+    ];
+
+    foreach ($hosts as $host => $is_trusted) {
+      $matches = array_filter($patterns, fn(string $pattern): bool => (bool) preg_match('{' . $pattern . '}i', $host));
+      $this->assertSame($is_trusted, !empty($matches), sprintf('Host "%s" is %s.', $host, $is_trusted ? 'trusted' : 'not trusted'));
+    }
   }
 
 }
