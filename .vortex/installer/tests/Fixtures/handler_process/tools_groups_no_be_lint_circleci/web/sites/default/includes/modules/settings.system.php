@@ -16,6 +16,12 @@
   $config['system.performance']['js']['preprocess'] = TRUE;
 }
 
+if ($settings['environment'] === ENVIRONMENT_UAT) {
+  // Always aggregate CSS and JS files in UAT.
+  $config['system.performance']['css']['preprocess'] = TRUE;
+  $config['system.performance']['js']['preprocess'] = TRUE;
+}
+
 if ($settings['environment'] === ENVIRONMENT_LOCAL || $settings['environment'] === ENVIRONMENT_CI) {
   // Never harden permissions on sites/default/files.
   $settings['skip_permissions_hardening'] = TRUE;
