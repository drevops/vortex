@@ -12,7 +12,7 @@
 Drupal 11 implementation of star wars for star wars Org
 
 [![Build, Test and
-Deploy](https://github.com/star_wars_org/star_wars/actions/workflows/build-test-deploy.combined.yml/badge.svg)](https://github.com/star_wars_org/star_wars/actions/workflows/build-test-deploy.combined.yml)
+Deploy](https://github.com/star_wars_org/star_wars/actions/workflows/build-test-deploy.split.yml/badge.svg)](https://github.com/star_wars_org/star_wars/actions/workflows/build-test-deploy.split.yml)
 
 ![Drupal
 11](https://img.shields.io/badge/Drupal-11-0678BE?logo=drupal&logoColor=white)
@@ -43,11 +43,16 @@
 - Check out the project repository into one of the [supported Docker
   directories](https://docs.docker.com/desktop/settings-and-maintenance/settings/#virtual-file-shares).
 
+- Authenticate with Lagoon
+  1. Create an SSH key and add it to your account in the [Lagoon
+     Dashboard](https://dashboard.amazeeio.cloud/).
+  2. Copy `.env.local.example` to `.env.local`.
+  3. Update the `$VORTEX_HOSTING_LAGOON_SSH_FILE` environment variable in
+     the `.env.local` file with the path to the SSH key.
+
 - `pygmy up`
 
 - `./scripts/vortex-tooling.sh`
-
-- `ahoy up`
 
 - `./vendor/bin/vortex pull db`
 
