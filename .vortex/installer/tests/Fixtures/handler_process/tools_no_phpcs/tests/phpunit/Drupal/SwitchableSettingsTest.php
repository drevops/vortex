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
