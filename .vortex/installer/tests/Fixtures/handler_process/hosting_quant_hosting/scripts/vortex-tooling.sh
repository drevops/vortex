@@ -53,6 +53,12 @@
   fi
 }
 
+# The application, with its composer.json and vendor/, lives in 'src/' on the
+# host and in the working directory inside the container.
+if [ -f ./src/composer.json ]; then
+  cd ./src
+fi
+
 # Already installed and its binaries linked - nothing to do.
 if [ -d ./vendor/drevops/vortex-tooling ] && ls ./vendor/bin/vortex-* >/dev/null 2>&1; then
   exit 0
