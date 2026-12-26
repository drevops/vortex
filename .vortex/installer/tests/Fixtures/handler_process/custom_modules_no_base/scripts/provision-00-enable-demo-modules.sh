@@ -100,7 +100,6 @@
 # Note that deployment hooks for already enabled modules have run in the
 # parent "vortex-provision" script.
 task "Installing custom site modules."
-drush pm:install sw_base
 
 drush pm:install sw_newrelic
 
