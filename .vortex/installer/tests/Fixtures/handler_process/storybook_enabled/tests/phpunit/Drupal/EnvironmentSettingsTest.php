@@ -120,6 +120,7 @@
       'generated_content',
       'reroute_email',
       'sdc_devel',
+      'storybook',
       'testmode',
     ];
     $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
@@ -218,6 +219,7 @@
       'generated_content',
       'reroute_email',
       'sdc_devel',
+      'storybook',
       'testmode',
     ];
     $settings['config_sync_directory'] = 'custom_config';
@@ -342,9 +344,11 @@
       'generated_content',
       'reroute_email',
       'sdc_devel',
+      'storybook',
       'testmode',
     ];
     $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
+    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
     $settings['entity_update_batch_size'] = 50;
     $settings['environment'] = self::ENVIRONMENT_LOCAL;
     $settings['fast404_allow_anon_imagecache'] = TRUE;
@@ -414,9 +418,11 @@
       'generated_content',
       'reroute_email',
       'sdc_devel',
+      'storybook',
       'testmode',
     ];
     $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
+    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
     $settings['entity_update_batch_size'] = 50;
     $settings['environment'] = self::ENVIRONMENT_LOCAL;
     $settings['fast404_allow_anon_imagecache'] = TRUE;
@@ -529,9 +535,11 @@
       'generated_content',
       'reroute_email',
       'sdc_devel',
+      'storybook',
       'testmode',
     ];
     $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
+    $settings['container_yamls'][1] = $this->app_root . '/' . $this->site_path . '/includes/modules/services.storybook.yml';
     $settings['entity_update_batch_size'] = 50;
     $settings['environment'] = self::ENVIRONMENT_CI;
     $settings['fast404_allow_anon_imagecache'] = TRUE;
