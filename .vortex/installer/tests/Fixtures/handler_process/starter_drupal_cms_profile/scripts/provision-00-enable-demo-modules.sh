@@ -77,11 +77,6 @@
   pass "Skipped installing HTTP response headers: Drupal CLI is not available."
 fi
 
-task "Setting Default Admin as the administration theme."
-drush theme:install default_admin
-drush config:set system.theme admin default_admin
-pass "Set Default Admin as the administration theme."
-
 task "Installing Redis module."
 drush pm:install redis || true
 pass "Installed Redis module."
