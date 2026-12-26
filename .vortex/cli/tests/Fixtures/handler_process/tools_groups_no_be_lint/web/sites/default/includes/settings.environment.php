@@ -50,7 +50,6 @@
 
   foreach ($types as $variable => $type) {
     foreach (explode(',', (string) getenv($variable)) as $pattern) {
-      // phpcs:ignore Drupal.Functions.DiscouragedFunctions.Found
       if (fnmatch(trim($pattern), $name)) {
         putenv('ENVIRONMENT_TYPE=' . $type);
 
