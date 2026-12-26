@@ -38,6 +38,60 @@
   }
 
   /**
+   * Test off-site backups config.
+   */
+  #[DataProvider('dataProviderBackupMigrate')]
+  public function testBackupMigrate(string $env, array $vars, bool $expected_enabled, array $pre_config = []): void {
+    $this->setEnvVars($vars + ['ENVIRONMENT_TYPE' => $env]);
+
+    $this->requireSettingsFile([], $pre_config);
+
+    foreach (['offsite_database', 'offsite_files'] as $id) {
+      $this->assertSame($expected_enabled, $this->config['backup_migrate.backup_migrate_schedule.' . $id]['enabled']);
+
+      $destination = 'backup_migrate.backup_migrate_destination.' . $id;
+
+      if ($expected_enabled) {
+        $this->assertSame(['s3_bucket' => 'example-bucket', 's3_region' => 'ap-southeast-2'], $this->config[$destination]['config']);
+      }
+      else {
+        $this->assertArrayNotHasKey($destination, $this->config);
+      }
+    }
+  }
+
+  /**
+   * Data provider for testBackupMigrate().
+   */
+  public static function dataProviderBackupMigrate(): \Iterator {
+    $vars = [
+      'DRUPAL_BACKUP_S3_BUCKET' => 'example-bucket',
+      'DRUPAL_BACKUP_S3_REGION' => 'ap-southeast-2',
+      'DRUPAL_BACKUP_S3_ACCESS_KEY' => 'example_access_key',
+      'DRUPAL_BACKUP_S3_SECRET_KEY' => 'example_secret_key',
+    ];
+
+    $pre_config = [
+      'backup_migrate.backup_migrate_schedule.offsite_database' => ['enabled' => TRUE],
+      'backup_migrate.backup_migrate_schedule.offsite_files' => ['enabled' => TRUE],
+    ];
+
+    yield 'production' => [self::ENVIRONMENT_PROD, $vars, TRUE];
+    yield 'production, no variables' => [self::ENVIRONMENT_PROD, [], FALSE];
+    yield 'production, no variables, schedules enabled' => [self::ENVIRONMENT_PROD, [], FALSE, $pre_config];
+
+    foreach (array_keys($vars) as $name) {
+      yield 'production, unset ' . $name => [self::ENVIRONMENT_PROD, array_diff_key($vars, [$name => TRUE]), FALSE];
+      yield 'production, empty ' . $name => [self::ENVIRONMENT_PROD, [$name => ''] + $vars, FALSE];
+    }
+
+    foreach ([self::ENVIRONMENT_LOCAL, self::ENVIRONMENT_CI, self::ENVIRONMENT_DEV, self::ENVIRONMENT_STAGE, self::ENVIRONMENT_PREVIEW, self::ENVIRONMENT_SUT] as $env) {
+      yield $env => [$env, $vars, FALSE];
+      yield $env . ', schedules enabled' => [$env, $vars, FALSE, $pre_config];
+    }
+  }
+
+  /**
    * Test ClamAV config.
    */
   #[DataProvider('dataProviderClamav')]
