@@ -114,6 +114,7 @@
       'generated_content',
       'reroute_email',
       'sdc_devel',
+      'storybook',
       'testmode',
     ];
     $settings['container_yamls'][0] = $this->app_root . '/' . $this->site_path . '/services.yml';
@@ -212,6 +213,7 @@
       'generated_content',
       'reroute_email',
       'sdc_devel',
+      'storybook',
       'testmode',
     ];
     $settings['config_sync_directory'] = 'custom_config';
@@ -336,9 +338,11 @@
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
@@ -408,9 +412,11 @@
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
@@ -523,9 +529,11 @@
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
