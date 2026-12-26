@@ -16,10 +16,6 @@
  * The main purpose of these tests is to ensure that the settings and configs
  * appear in every environment as expected.
  *
- * phpcs:disable Squiz.WhiteSpace.FunctionSpacing.Before
- * phpcs:disable Squiz.WhiteSpace.FunctionSpacing.After
- * phpcs:disable Squiz.WhiteSpace.FunctionSpacing.AfterLast
- * phpcs:disable Drupal.Classes.ClassDeclaration.CloseBraceAfterBody
  */
 #[Group('drupal_settings')]
 class EnvironmentSettingsTest extends SettingsTestCase {
@@ -520,9 +516,9 @@
   }
 
   /**
-   * Test per-environment settings for GitHub Actions.
+   * Test per-environment settings for CircleCI.
    */
-  public function testEnvironmentGha(): void {
+  public function testEnvironmentCircleCi(): void {
     $this->setEnvVars([
       'CI' => TRUE,
     ]);
