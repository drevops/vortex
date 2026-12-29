@@ -1,7 +1,7 @@
 <div align="center">
   <a href="" rel="noopener">
   <img width=200px height=100px
-    src="web/themes/custom/star_wars/logo.svg"
+    src="docroot/themes/custom/star_wars/logo.svg"
     alt="star wars Logo"></a>
 </div>
 
@@ -12,7 +12,7 @@
 Drupal 11 implementation of star wars for star wars Org
 
 [![Build, Test and
-Deploy](https://github.com/star_wars_org/star_wars/actions/workflows/build-test-deploy.combined.yml/badge.svg)](https://github.com/star_wars_org/star_wars/actions/workflows/build-test-deploy.combined.yml)
+Deploy](https://github.com/star_wars_org/star_wars/actions/workflows/build-test-deploy.split.yml/badge.svg)](https://github.com/star_wars_org/star_wars/actions/workflows/build-test-deploy.split.yml)
 
 ![Drupal
 11](https://img.shields.io/badge/Drupal-11-0678BE?logo=drupal&logoColor=white)
@@ -43,11 +43,17 @@
 - Check out the project repository into one of the [supported Docker
   directories](https://docs.docker.com/desktop/settings-and-maintenance/settings/#virtual-file-shares).
 
+- Authenticate with Acquia Cloud API
+  1. Create your Acquia Cloud API token:<br/>
+     Acquia Cloud UI -> Account -> API tokens -> Create Token
+  2. Copy `.env.local.example` to `.env.local`.
+  3. Populate the `$VORTEX_HOSTING_ACQUIA_KEY` and
+     `$VORTEX_HOSTING_ACQUIA_SECRET` environment variables in the
+     `.env.local` file with the values generated in step 1.
+
 - `pygmy up`
 
 - `./scripts/vortex-tooling.sh`
-
-- `ahoy up`
 
 - `./vendor/bin/vortex pull db`
 
