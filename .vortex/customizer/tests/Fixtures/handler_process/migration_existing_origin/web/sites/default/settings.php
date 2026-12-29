@@ -14,10 +14,6 @@
  * environments.
  * @see https://www.vortextemplate.com/docs/development/settings
  *
- * phpcs:disable Drupal.Commenting.InlineComment.NoSpaceBefore
- * phpcs:disable Drupal.Commenting.InlineComment.SpacingAfter
- * phpcs:disable DrupalPractice.Commenting.CommentEmptyLine.SpacingAfter
- * phpcs:disable DrupalPractice.CodeAnalysis.VariableAnalysis.UnusedVariable
  */
 
 declare(strict_types=1);
@@ -54,7 +50,6 @@
 
 $app_root ??= DRUPAL_ROOT;
 $site_path ??= 'sites/default';
-// @phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
 $contrib_path = $app_root . '/' . (is_dir($app_root . '/modules/contrib') ? 'modules/contrib' : 'modules');
 
 // Public files directory relative to the Drupal root.
@@ -140,6 +135,14 @@
       require $file;
     }
   }
+}
+
+////////////////////////////////////////////////////////////////////////////////
+///                          MIGRATION SETTINGS                              ///
+////////////////////////////////////////////////////////////////////////////////
+// @todo Migration. Remove when migration configuration is no longer required.
+if (file_exists($app_root . '/' . $site_path . '/settings.migration.php')) {
+  require $app_root . '/' . $site_path . '/settings.migration.php';
 }
 
 ////////////////////////////////////////////////////////////////////////////////
