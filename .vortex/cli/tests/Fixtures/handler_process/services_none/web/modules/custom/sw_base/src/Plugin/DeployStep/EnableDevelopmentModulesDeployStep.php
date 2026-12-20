@@ -133,18 +133,9 @@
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
 
