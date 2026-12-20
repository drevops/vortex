@@ -8,8 +8,6 @@
 use Drupal\Core\Extension\ModuleHandlerInterface;
 use Drupal\Core\Extension\ModuleInstallerInterface;
 use Drupal\Core\Extension\ThemeInstallerInterface;
-use Drupal\Core\Recipe\Recipe;
-use Drupal\Core\Recipe\RecipeRunner;
 use Drupal\Core\StringTranslation\TranslatableMarkup;
 use Drupal\deploy_steps\Attribute\DeployStep;
 use Drupal\deploy_steps\DeployStepBase;
@@ -53,11 +51,6 @@
   protected ThemeInstallerInterface $themeInstaller;
 
   /**
-   * The Drupal application root.
-   */
-  protected string $appRoot;
-
-  /**
    * {@inheritdoc}
    */
   public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
@@ -65,8 +58,6 @@
     $instance->moduleInstaller = $container->get('module_installer');
     $instance->moduleHandler = $container->get('module_handler');
     $instance->themeInstaller = $container->get('theme_installer');
-    $app_root = $container->getParameter('app.root');
-    $instance->appRoot = is_string($app_root) ? $app_root : '';
 
     return $instance;
   }
@@ -121,10 +112,6 @@
       'views_bulk_operations',
       'xmlsitemap',
     ]);
-
-    // The recipe imports only the safe sample headers of the module. A re-run
-    // creates only missing headers, so edited headers keep their values.
-    RecipeRunner::processRecipe(Recipe::createFromDirectory(dirname($this->appRoot) . '/recipes/http_response_headers'));
 
     $this->themeInstaller->install(['gin']);
     $this->configFactory->getEditable('system.theme')->set('admin', 'gin')->save();
