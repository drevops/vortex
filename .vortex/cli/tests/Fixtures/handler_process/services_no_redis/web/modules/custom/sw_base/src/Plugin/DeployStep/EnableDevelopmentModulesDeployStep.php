@@ -141,8 +141,6 @@
     $container->get('theme_installer')->install(['gin']);
     $container->get('config.factory')->getEditable('system.theme')->set('admin', 'gin')->save();
 
-    $this->moduleInstaller->install(['redis']);
-
     $this->moduleInstaller->install(['clamav']);
     $this->configFactory->getEditable('clamav.settings')->set('mode_daemon_tcpip.hostname', 'clamav')->save();
 
