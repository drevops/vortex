@@ -11,15 +11,9 @@
 
 Drupal 11 implementation of star wars for star wars Org
 
-[![Build, Test and
-Deploy](https://github.com/star_wars_org/star_wars/actions/workflows/build-test-deploy.combined.yml/badge.svg)](https://github.com/star_wars_org/star_wars/actions/workflows/build-test-deploy.combined.yml)
-
 ![Drupal
 11](https://img.shields.io/badge/Drupal-11-0678BE?logo=drupal&logoColor=white)
 
-![Automated
-updates](https://img.shields.io/badge/Automated%20updates-RenovateBot-brightgreen.svg)
-
 [//]: # (DO NOT REMOVE THE BADGE BELOW. IT IS USED BY VORTEX TO TRACK INTEGRATION)
 
 [![Vortex](https://img.shields.io/badge/Vortex-develop-65ACBC.svg)](https://github.com/drevops/vortex/tree/develop)
@@ -43,6 +37,13 @@
 - Check out the project repository into one of the [supported Docker
   directories](https://docs.docker.com/desktop/settings-and-maintenance/settings/#virtual-file-shares).
 
+- Authenticate with Lagoon
+  1. Create an SSH key and add it to your account in the [Lagoon
+     Dashboard](https://dashboard.amazeeio.cloud/).
+  2. Copy `.env.local.example` to `.env.local`.
+  3. Update the `$VORTEX_HOSTING_LAGOON_SSH_FILE` environment variable in
+     the `.env.local` file with the path to the SSH key.
+
 - `./scripts/vortex-tooling.sh`
 - `./vendor/bin/vortex pull db`
 
@@ -53,8 +54,6 @@
 
 - [FAQs](docs/faqs.md)
 - [Testing](docs/testing.md)
-
-- [CI](docs/ci.md)
 
 - [Deployment](docs/deployment.md)
 
