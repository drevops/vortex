@@ -129,6 +129,9 @@
 if (!defined('ENVIRONMENT_STAGE')) {
   define('ENVIRONMENT_STAGE', 'stage');
 }
+if (!defined('ENVIRONMENT_UAT')) {
+  define('ENVIRONMENT_UAT', 'uat');
+}
 if (!defined('ENVIRONMENT_PROD')) {
   define('ENVIRONMENT_PROD', 'prod');
 }
@@ -175,6 +178,14 @@
       require $file;
     }
   }
+}
+
+////////////////////////////////////////////////////////////////////////////////
+///                          MIGRATION SETTINGS                              ///
+////////////////////////////////////////////////////////////////////////////////
+// @todo Migration. Remove when migration configuration is no longer required.
+if (file_exists($app_root . '/' . $site_path . '/settings.migration.php')) {
+  require $app_root . '/' . $site_path . '/settings.migration.php';
 }
 
 ////////////////////////////////////////////////////////////////////////////////
