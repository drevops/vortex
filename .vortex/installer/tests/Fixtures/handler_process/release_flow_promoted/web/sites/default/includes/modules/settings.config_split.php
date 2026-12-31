@@ -8,6 +8,10 @@
 declare(strict_types=1);
 
 switch ($settings['environment']) {
+  case ENVIRONMENT_UAT:
+    $config['config_split.config_split.uat']['status'] = TRUE;
+    break;
+
   case ENVIRONMENT_STAGE:
     $config['config_split.config_split.stage']['status'] = TRUE;
     break;
