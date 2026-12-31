@@ -19,6 +19,11 @@
     $config['environment_indicator.indicator']['fg_color'] = '#000000';
     break;
 
+  case ENVIRONMENT_UAT:
+    $config['environment_indicator.indicator']['bg_color'] = '#e5922f';
+    $config['environment_indicator.indicator']['fg_color'] = '#000000';
+    break;
+
   case ENVIRONMENT_STAGE:
     $config['environment_indicator.indicator']['bg_color'] = '#fff176';
     $config['environment_indicator.indicator']['fg_color'] = '#000000';
