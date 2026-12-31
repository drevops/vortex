@@ -31,7 +31,7 @@
   #[DataProvider('dataProviderResponse')]
   #[RunInSeparateProcess]
   public function testResponse(string $path): void {
-    require_once dirname(__DIR__, 3) . '/web/modules/contrib/fast_404/src/Fast404.php';
+    require_once dirname(__DIR__, 3) . '/docroot/modules/contrib/fast_404/src/Fast404.php';
     new Settings([]);
 
     $fast_404 = new Fast404(Request::create($path));
