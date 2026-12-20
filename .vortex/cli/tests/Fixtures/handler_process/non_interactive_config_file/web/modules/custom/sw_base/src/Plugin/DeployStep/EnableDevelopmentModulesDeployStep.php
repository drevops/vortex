@@ -129,8 +129,6 @@
     $this->themeInstaller->install(['gin']);
     $this->configFactory->getEditable('system.theme')->set('admin', 'gin')->save();
 
-    $this->moduleInstaller->install(['redis']);
-
     $this->moduleInstaller->install(['clamav']);
     $this->configFactory->getEditable('clamav.settings')->set('mode_daemon_tcpip.hostname', 'clamav')->save();
 
