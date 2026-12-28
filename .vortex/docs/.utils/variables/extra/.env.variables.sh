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

# Depots the nightly CI job pushes the migration database to, as fetched,
# separated by commas. A depot with a registry gets a rebuilt image.
VORTEX_DB2_PUSH_TO=

# Also push a copy of each dump named with the time of the push, such as
# db_20261111-180000.sql, to keep a history of the pushed dumps.
VORTEX_PUSH_DB_TIMESTAMPED_COPY=

# Sanitize a raw copy of the database after it is loaded. Set to 0 to keep
# the real data. Not accepted in .env.
VORTEX_PROVISION_SANITIZE=1

# Password replacement used for sanitized database.
VORTEX_PROVISION_SANITIZE_DB_PASSWORD="<RANDOM STRING>"

# Container registry name.
#
# Provide port, if required as `<server_name>:<port>`.
VORTEX_CONTAINER_REGISTRY="${VORTEX_CONTAINER_REGISTRY:-docker.io}"

# Unblock admin account when logging in.
VORTEX_UNBLOCK_ADMIN=1

# Replace username with email after database sanitization. Useful when email
# is used as username.
VORTEX_PROVISION_SANITIZE_DB_REPLACE_USERNAME_WITH_EMAIL=0

# Drupal admin email. May need to be reset if database was sanitized.
DRUPAL_ADMIN_EMAIL=

# Drupal site name.
# Used only when installing from profile.
DRUPAL_SITE_NAME="${VORTEX_PROJECT}"

# Drupal site email.
# Used only when installing from profile.
DRUPAL_SITE_EMAIL="webmaster@your-site-domain.example"
