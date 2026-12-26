@@ -48,7 +48,7 @@
 fi
 
 task "Setting site name."
-drush php:eval "\Drupal::service('config.factory')->getEditable('system.site')->set('name', 'star wars')->save();"
+drush php:eval "\Drupal::service('config.factory')->getEditable('system.site')->set('name', 'New hope')->save();"
 pass "Set site name."
 
 # Use the core Navigation module as the administration interface and remove
@@ -100,13 +100,13 @@
 # Note that deployment hooks for already enabled modules have run in the
 # parent "vortex-provision" script.
 task "Installing custom site modules."
-drush pm:install sw_base
+drush pm:install the_force_base
 
-drush pm:install sw_newrelic
+drush pm:install the_force_newrelic
 
-drush pm:install sw_search
+drush pm:install the_force_search
 
-drush pm:install sw_demo
+drush pm:install the_force_demo
 pass "Installed custom site modules."
 
 task "Running deployment hooks."
