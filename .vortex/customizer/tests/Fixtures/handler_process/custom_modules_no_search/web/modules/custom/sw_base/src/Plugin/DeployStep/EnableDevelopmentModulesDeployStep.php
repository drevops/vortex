@@ -96,14 +96,6 @@
       $this->moduleInstaller->uninstall(['toolbar']);
     }
 
-    // The 'sw_search' install hook uninstalls core Search while 'sw_search' is
-    // still installing, and the installer then invokes 'hook_modules_installed'
-    // with a module list that still has Search. Removing Search up front
-    // leaves that hook nothing stale to call.
-    if ($this->moduleHandler->moduleExists('search')) {
-      $this->moduleInstaller->uninstall(['search']);
-    }
-
     $this->moduleInstaller->install([
       'coffee',
       'config_split',
@@ -151,8 +143,6 @@
     $this->moduleInstaller->install(['sdc_devel']);
 
     $this->moduleInstaller->install(['devel']);
-
-    $this->moduleInstaller->install(['sw_search']);
 
     $this->moduleInstaller->install(['sw_demo']);
 
