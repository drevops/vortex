@@ -78,6 +78,7 @@
   const ALLOWED_ENV_VARS = [
     // Service variables.
     'DATABASE_',
+    'DATABASE2_',
     'REDIS_',
     'CLAMAV_',
     'COMPOSE_',
@@ -228,7 +229,7 @@
    *   reset, the require behaves like a repeated include in the same process.
    */
   protected function requireSettingsFile(array $pre_settings = [], array $pre_config = [], bool $reset_detector = TRUE): void {
-    $app_root = getcwd() . '/web';
+    $app_root = getcwd() . '/docroot';
 
     if (!file_exists($app_root)) {
       throw new \RuntimeException('Could not determine application root.');
@@ -276,7 +277,7 @@
    *   Array of configs to pre-populate.
    */
   protected function requireModuleSettingsFile(string $module, string $contrib_path, array $pre_settings = [], array $pre_config = []): void {
-    $app_root = getcwd() . '/web';
+    $app_root = getcwd() . '/docroot';
 
     if (!file_exists($app_root)) {
       throw new \RuntimeException('Could not determine application root.');
