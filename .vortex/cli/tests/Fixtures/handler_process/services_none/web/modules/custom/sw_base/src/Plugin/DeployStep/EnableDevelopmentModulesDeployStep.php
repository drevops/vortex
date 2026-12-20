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
@@ -141,18 +133,9 @@
     $container->get('theme_installer')->install(['gin']);
     $container->get('config.factory')->getEditable('system.theme')->set('admin', 'gin')->save();
 
-    $this->moduleInstaller->install(['redis']);
-
-    $this->moduleInstaller->install(['clamav']);
-    $this->configFactory->getEditable('clamav.settings')->set('mode_daemon_tcpip.hostname', 'clamav')->save();
-
-    $this->moduleInstaller->install(['search_api', 'search_api_solr']);
-
     $this->moduleInstaller->install(['sdc_devel']);
 
     $this->moduleInstaller->install(['devel']);
-
-    $this->moduleInstaller->install(['sw_search']);
 
     $this->moduleInstaller->install(['sw_demo']);
 
