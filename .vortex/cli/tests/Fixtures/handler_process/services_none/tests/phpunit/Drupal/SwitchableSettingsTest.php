@@ -38,87 +38,6 @@
   }
 
   /**
-   * Test ClamAV config.
-   */
-  #[DataProvider('dataProviderClamav')]
-  public function testClamav(array $vars, array $expected_present, array $expected_absent = []): void {
-    $this->setEnvVars($vars);
-
-    $this->requireSettingsFile();
-
-    $this->assertConfigContains($expected_present);
-    $this->assertConfigNotContains($expected_absent);
-  }
-
-  /**
-   * Data provider for testClamav().
-   */
-  public static function dataProviderClamav(): \Iterator {
-    yield 'daemon mode with custom host and port' => [
-      [
-        'DRUPAL_CLAMAV_ENABLED' => 1,
-        'DRUPAL_CLAMAV_MODE' => 'daemon',
-        'CLAMAV_HOST' => 'custom_clamav_host',
-        'CLAMAV_PORT' => 3333,
-      ],
-      [
-        'clamav.settings' => [
-          'scan_mode' => 0,
-          'mode_daemon_tcpip' => ['hostname' => 'custom_clamav_host', 'port' => 3333],
-        ],
-      ],
-    ];
-
-    yield 'daemon mode with defaults' => [
-      [
-        'DRUPAL_CLAMAV_ENABLED' => 1,
-        'DRUPAL_CLAMAV_MODE' => 'daemon',
-      ],
-      [
-        'clamav.settings' => [
-          'scan_mode' => 0,
-          'mode_daemon_tcpip' => ['hostname' => 'antivirus', 'port' => 3310],
-        ],
-      ],
-    ];
-
-    yield 'executable mode' => [
-      [
-        'DRUPAL_CLAMAV_ENABLED' => 1,
-        'CLAMAV_HOST' => 'custom_clamav_host',
-        'CLAMAV_PORT' => 3333,
-      ],
-      [
-        'clamav.settings' => ['scan_mode' => 1, 'executable_path' => '/usr/bin/clamscan'],
-      ],
-    ];
-
-    yield 'variable not set' => [
-      [],
-      [],
-      ['clamav.settings' => ['scan_mode' => NULL]],
-    ];
-
-    yield 'variable set to an empty value' => [
-      ['DRUPAL_CLAMAV_ENABLED' => ''],
-      [],
-      ['clamav.settings' => ['scan_mode' => NULL]],
-    ];
-
-    yield 'variable set to zero' => [
-      ['DRUPAL_CLAMAV_ENABLED' => '0'],
-      [],
-      ['clamav.settings' => ['scan_mode' => NULL]],
-    ];
-
-    yield 'variable set to a non-numeric truthy value' => [
-      ['DRUPAL_CLAMAV_ENABLED' => 'true'],
-      [],
-      ['clamav.settings' => ['scan_mode' => NULL]],
-    ];
-  }
-
-  /**
    * Test Config Split config.
    */
   #[DataProvider('dataProviderConfigSplit')]
@@ -370,85 +289,6 @@
   }
 
   /**
-   * Test Redis settings.
-   */
-  #[DataProvider('dataProviderRedis')]
-  public function testRedis(array $vars, bool $expected_enabled, array $expected_settings): void {
-    $this->setEnvVars($vars);
-
-    $this->requireSettingsFile();
-
-    $this->assertSame($expected_enabled, array_key_exists('bootstrap_container_definition', $this->settings), 'Bootstrap container definition');
-    unset($this->settings['bootstrap_container_definition']);
-
-    if ($expected_enabled) {
-      $this->assertSettingsContains($expected_settings);
-
-      return;
-    }
-
-    $this->assertSettingsNotContains($expected_settings);
-  }
-
-  /**
-   * Data provider for testRedis().
-   */
-  public static function dataProviderRedis(): \Iterator {
-    $disabled_settings = ['redis.connection' => ['interface' => NULL], 'cache' => ['default' => NULL]];
-
-    yield 'default port' => [
-      [
-        'DRUPAL_REDIS_ENABLED' => 1,
-        'REDIS_HOST' => 'redis_host',
-        'VORTEX_REDIS_EXTENSION_LOADED' => 1,
-      ],
-      TRUE,
-      [
-        'redis.connection' => ['interface' => 'PhpRedis', 'host' => 'redis_host', 'port' => '6379'],
-        'cache' => ['default' => 'cache.backend.redis'],
-      ],
-    ];
-
-    yield 'custom host and port' => [
-      [
-        'DRUPAL_REDIS_ENABLED' => 1,
-        'REDIS_HOST' => 'custom_redis_host',
-        'REDIS_SERVICE_PORT' => 6380,
-        'VORTEX_REDIS_EXTENSION_LOADED' => 1,
-      ],
-      TRUE,
-      [
-        'redis.connection' => ['interface' => 'PhpRedis', 'host' => 'custom_redis_host', 'port' => 6380],
-        'cache' => ['default' => 'cache.backend.redis'],
-      ],
-    ];
-
-    yield 'variable not set' => [
-      ['VORTEX_REDIS_EXTENSION_LOADED' => 1],
-      FALSE,
-      $disabled_settings,
-    ];
-
-    yield 'variable set to an empty value' => [
-      ['DRUPAL_REDIS_ENABLED' => '', 'VORTEX_REDIS_EXTENSION_LOADED' => 1],
-      FALSE,
-      $disabled_settings,
-    ];
-
-    yield 'variable set to zero' => [
-      ['DRUPAL_REDIS_ENABLED' => '0', 'VORTEX_REDIS_EXTENSION_LOADED' => 1],
-      FALSE,
-      $disabled_settings,
-    ];
-
-    yield 'variable set to a non-numeric truthy value' => [
-      ['DRUPAL_REDIS_ENABLED' => 'true', 'VORTEX_REDIS_EXTENSION_LOADED' => 1],
-      FALSE,
-      $disabled_settings,
-    ];
-  }
-
-  /**
    * Test Rename Admin Paths config.
    */
   #[DataProvider('dataProviderRenameAdminPaths')]
@@ -475,35 +315,6 @@
     yield 'variable set to slashes only' => [['DRUPAL_USER_PATH' => '//'], NULL];
     yield 'variable set' => [['DRUPAL_USER_PATH' => 'staff'], 'staff'];
     yield 'variable set with surrounding slashes' => [['DRUPAL_USER_PATH' => '/staff/'], 'staff'];
-  }
-
-  /**
-   * Test Search API server settings with defaults.
-   */
-  public function testSearchApiDefaults(): void {
-    $this->requireSettingsFile();
-
-    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'search';
-    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 8983;
-
-    $this->assertConfigContains($config);
-  }
-
-  /**
-   * Test Search API server settings with custom host and port.
-   */
-  public function testSearchApiCustom(): void {
-    $this->setEnvVars([
-      'SOLR_HOST' => 'custom_solr_host',
-      'SOLR_PORT' => 9999,
-    ]);
-
-    $this->requireSettingsFile();
-
-    $config['search_api.server.solr']['backend_config']['connector_config']['host'] = 'custom_solr_host';
-    $config['search_api.server.solr']['backend_config']['connector_config']['port'] = 9999;
-
-    $this->assertConfigContains($config);
   }
 
   /**
