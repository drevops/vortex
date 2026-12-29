#!/usr/bin/env bash
##
# Additional environment variables used in this project, but commented-out in .env
#
# shellcheck disable=SC2034

# Name of the database container image to use.
#
# See https://github.com/drevops/database-data-images to seed your DB image.
VORTEX_DB_IMAGE=

# Depots the nightly CI job pushes the sanitized database to, separated by
# commas, such as "depot,depot2".
VORTEX_DB_PUSH_TO=

# Sanitize a raw copy of the database after it is loaded. Set to 0 to keep
# the real data. Not accepted in .env.
VORTEX_PROVISION_SANITIZE=1

# Unblock admin account when logging in.
VORTEX_UNBLOCK_ADMIN=1

# Drupal admin email. May need to be reset if database was sanitized.
DRUPAL_ADMIN_EMAIL=

# Drupal site name.
# Used only when installing from profile.
DRUPAL_SITE_NAME="${VORTEX_PROJECT}"

# Drupal site email.
# Used only when installing from profile.
DRUPAL_SITE_EMAIL="webmaster@your-site-domain.example"
