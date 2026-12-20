@@ -8,8 +8,6 @@
 use Drupal\Core\DrupalKernelInterface;
 use Drupal\Core\Extension\ModuleHandlerInterface;
 use Drupal\Core\Extension\ModuleInstallerInterface;
-use Drupal\Core\Recipe\Recipe;
-use Drupal\Core\Recipe\RecipeRunner;
 use Drupal\Core\StringTranslation\TranslatableMarkup;
 use Drupal\deploy_steps\Attribute\DeployStep;
 use Drupal\deploy_steps\DeployStepBase;
@@ -53,11 +51,6 @@
   protected DrupalKernelInterface $kernel;
 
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
     $instance->kernel = $container->get('kernel');
-    $app_root = $container->getParameter('app.root');
-    $instance->appRoot = is_string($app_root) ? $app_root : '';
 
     return $instance;
   }
@@ -129,10 +120,6 @@
       'views_bulk_operations',
       'xmlsitemap',
     ]);
-
-    // The recipe imports only the safe sample headers of the module. A re-run
-    // creates only missing headers, so edited headers keep their values.
-    RecipeRunner::processRecipe(Recipe::createFromDirectory(dirname($this->appRoot) . '/recipes/http_response_headers'));
 
     // The module installs above rebuild the container. The theme installer
     // writes 'core.extension' through its own config factory, so one from the
