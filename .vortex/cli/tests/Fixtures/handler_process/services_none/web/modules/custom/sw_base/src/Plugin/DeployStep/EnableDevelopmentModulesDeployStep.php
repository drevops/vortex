@@ -129,18 +129,9 @@
     $this->themeInstaller->install(['gin']);
     $this->configFactory->getEditable('system.theme')->set('admin', 'gin')->save();
 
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
 
