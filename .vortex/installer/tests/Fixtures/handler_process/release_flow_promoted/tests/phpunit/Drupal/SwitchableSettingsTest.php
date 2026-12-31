@@ -182,6 +182,18 @@
       ],
     ];
     yield [
+      self::ENVIRONMENT_UAT,
+      [
+        'config_split.config_split.uat' => ['status' => TRUE],
+      ],
+      [
+        'config_split.config_split.stage' => NULL,
+        'config_split.config_split.dev' => NULL,
+        'config_split.config_split.ci' => NULL,
+        'config_split.config_split.local' => NULL,
+      ],
+    ];
+    yield [
       self::ENVIRONMENT_PROD,
       [],
       [
@@ -251,6 +263,13 @@
       ],
     ];
     yield [
+      self::ENVIRONMENT_UAT,
+      [
+        'environment_indicator.indicator' => ['name' => self::ENVIRONMENT_UAT, 'bg_color' => '#e5922f', 'fg_color' => '#000000'],
+        'environment_indicator.settings' => ['toolbar_integration' => [TRUE], 'favicon' => TRUE],
+      ],
+    ];
+    yield [
       self::ENVIRONMENT_PROD,
       [
         'environment_indicator.indicator' => ['name' => self::ENVIRONMENT_PROD, 'bg_color' => '#ef5350', 'fg_color' => '#000000'],
@@ -935,6 +954,15 @@
       [],
       [
         'reroute_email.settings' => ['enable' => TRUE, 'address' => 'webmaster@star-wars.com', 'allowed' => '*@star-wars.com'],
+      ],
+    ];
+
+    // UAT: disabled by default, so real email reaches its recipients.
+    yield [
+      self::ENVIRONMENT_UAT,
+      [],
+      [
+        'reroute_email.settings' => ['enable' => FALSE, 'address' => 'webmaster@star-wars.com', 'allowed' => '*@star-wars.com'],
       ],
     ];
 
