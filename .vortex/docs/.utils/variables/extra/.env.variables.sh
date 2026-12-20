#!/usr/bin/env bash
##
# Additional environment variables used in this project, but commented-out in .env
#
# shellcheck disable=SC2034

# Name of the database container image to use.
#
# See https://github.com/drevops/database-data-images to seed your DB image.
VORTEX_DB_IMAGE=

# Source of the database dump file the nightly CI job imports into a clean
# base image to build the database container image: url, ftp, acquia, lagoon
# or s3.
VORTEX_REFRESH_DB_SOURCE=

# Rebuild the migration database container image from the second database
# dump file in the nightly CI job. Disabled when unset.
VORTEX_REFRESH_DB2_PROCEED=

# Source of the second database dump file the nightly CI job imports into a
# clean base image to rebuild the migration database container image: url,
# ftp, acquia, lagoon or s3.
VORTEX_REFRESH_DB2_SOURCE=

# Destinations the nightly CI job pushes the sanitized database dump to
# besides the database store: ftp, s3 or both, such as "ftp,s3".
VORTEX_PUSH_DB_DESTINATIONS=

# Destinations the nightly CI job pushes the second database dump to, as
# fetched, besides the database store: ftp, s3 or both.
VORTEX_PUSH_DB2_DESTINATIONS=

# Also push a copy of each dump named with the time of the push, such as
# db_20261111-180000.sql, to keep a history of the pushed dumps.
VORTEX_PUSH_DB_TIMESTAMPED_COPY=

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
