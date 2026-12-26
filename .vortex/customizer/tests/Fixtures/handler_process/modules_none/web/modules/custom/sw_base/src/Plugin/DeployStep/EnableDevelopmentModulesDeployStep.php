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
@@ -104,43 +95,6 @@
       $this->moduleInstaller->uninstall(['search']);
     }
 
-    $this->moduleInstaller->install([
-      'coffee',
-      'config_split',
-      'config_update',
-      'media',
-      'diff',
-      'entity_usage',
-      'environment_indicator',
-      'field_group',
-      'linkit',
-      'menu_trail_by_path',
-      'metatag',
-      'navigation_extra_tools',
-      'pathauto',
-      'redirect',
-      'rename_admin_paths',
-      'reroute_email',
-      'robotstxt',
-      'scheduled_transitions',
-      'schema_metatag',
-      'shield',
-      'stage_file_proxy',
-      'views_bulk_operations',
-      'xmlsitemap',
-    ]);
-
-    // The recipe imports only the safe sample headers of the module. A re-run
-    // creates only missing headers, so edited headers keep their values.
-    RecipeRunner::processRecipe(Recipe::createFromDirectory(dirname($this->appRoot) . '/recipes/http_response_headers'));
-
-    // The module installs above rebuild the container. The theme installer
-    // writes 'core.extension' through its own config factory, so one from the
-    // original container would drop the modules installed since.
-    $container = $this->kernel->getContainer();
-    $container->get('theme_installer')->install(['gin']);
-    $container->get('config.factory')->getEditable('system.theme')->set('admin', 'gin')->save();
-
     $this->moduleInstaller->install(['redis']);
 
     $this->moduleInstaller->install(['clamav']);
@@ -148,23 +102,10 @@
 
     $this->moduleInstaller->install(['search_api', 'search_api_solr']);
 
-    $this->moduleInstaller->install(['sdc_devel']);
-
-    $this->moduleInstaller->install(['devel']);
-
     $this->moduleInstaller->install(['sw_search']);
 
     $this->moduleInstaller->install(['sw_demo']);
 
-    // The module creates its content while it installs, and only when
-    // GENERATED_CONTENT_CREATE is set, so it installs after the modules that
-    // supply the generated content plugins.
-    if (getenv('DRUPAL_GENERATED_CONTENT_SKIP') !== '1') {
-      putenv('GENERATED_CONTENT_CREATE=1');
-    }
-
-    $this->moduleInstaller->install(['generated_content']);
-    putenv('GENERATED_CONTENT_CREATE');
   }
 
 }
