@@ -7,7 +7,6 @@
 use DrevOps\EnvironmentDetector\Environment;
 use Drupal\Core\Extension\ModuleHandlerInterface;
 use Drupal\Core\Extension\ModuleInstallerInterface;
-use Drupal\Core\Extension\ThemeInstallerInterface;
 use Drupal\Core\Recipe\Recipe;
 use Drupal\Core\Recipe\RecipeRunner;
 use Drupal\Core\StringTranslation\TranslatableMarkup;
@@ -48,11 +47,6 @@
   protected ModuleHandlerInterface $moduleHandler;
 
   /**
-   * The theme installer.
-   */
-  protected ThemeInstallerInterface $themeInstaller;
-
-  /**
    * The Drupal application root.
    */
   protected string $appRoot;
@@ -64,7 +58,6 @@
     $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
     $instance->moduleInstaller = $container->get('module_installer');
     $instance->moduleHandler = $container->get('module_handler');
-    $instance->themeInstaller = $container->get('theme_installer');
     $app_root = $container->getParameter('app.root');
     $instance->appRoot = is_string($app_root) ? $app_root : '';
 
@@ -125,9 +118,6 @@
     // The recipe imports only the safe sample headers of the module. A re-run
     // creates only missing headers, so edited headers keep their values.
     RecipeRunner::processRecipe(Recipe::createFromDirectory(dirname($this->appRoot) . '/recipes/http_response_headers'));
-
-    $this->themeInstaller->install(['gin']);
-    $this->configFactory->getEditable('system.theme')->set('admin', 'gin')->save();
 
     $this->moduleInstaller->install(['redis']);
 
