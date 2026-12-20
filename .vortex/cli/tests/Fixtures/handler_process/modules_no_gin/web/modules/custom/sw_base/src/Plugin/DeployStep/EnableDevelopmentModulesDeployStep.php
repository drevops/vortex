@@ -134,13 +134,6 @@
     // creates only missing headers, so edited headers keep their values.
     RecipeRunner::processRecipe(Recipe::createFromDirectory(dirname($this->appRoot) . '/recipes/http_response_headers'));
 
-    // The module installs above rebuild the container. The theme installer
-    // writes 'core.extension' through its own config factory, so one from the
-    // original container would drop the modules installed since.
-    $container = $this->kernel->getContainer();
-    $container->get('theme_installer')->install(['gin']);
-    $container->get('config.factory')->getEditable('system.theme')->set('admin', 'gin')->save();
-
     $this->moduleInstaller->install(['redis']);
 
     $this->moduleInstaller->install(['clamav']);
