@@ -11,7 +11,6 @@
  *
  * Base class for testing Drupal settings.
  *
- *  phpcs:disable Drupal.NamingConventions.ValidVariableName.LowerCamelName
  */
 abstract class SettingsTestCase extends TestCase {
 
@@ -38,6 +37,11 @@
    * Defines a constant for the name of the 'stage' environment.
    */
   final const ENVIRONMENT_STAGE = 'stage';
+
+  /**
+   * Defines a constant for the name of the 'uat' environment.
+   */
+  final const ENVIRONMENT_UAT = 'uat';
 
   /**
    * Defines a constant for the name of the 'dev' environment.
