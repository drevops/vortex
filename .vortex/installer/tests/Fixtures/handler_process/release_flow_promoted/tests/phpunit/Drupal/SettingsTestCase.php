@@ -40,6 +40,11 @@
   final const ENVIRONMENT_STAGE = 'stage';
 
   /**
+   * Defines a constant for the name of the 'uat' environment.
+   */
+  final const ENVIRONMENT_UAT = 'uat';
+
+  /**
    * Defines a constant for the name of the 'dev' environment.
    */
   final const ENVIRONMENT_DEV = 'dev';
@@ -67,6 +72,7 @@
   const ALLOWED_ENV_VARS = [
     // Service variables.
     'DATABASE_',
+    'DATABASE2_',
     'REDIS_',
     'CLAMAV_',
     'COMPOSE_',
