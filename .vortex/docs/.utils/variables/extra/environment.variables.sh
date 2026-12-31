#!/usr/bin/env bash
##
# Additional environment variables discovered from the current environment.
# shellcheck disable=SC2034

# Docker Compose project name.
#
# Sets the project name for a Docker Compose project. Influences container and
# network names.
#
# Defaults to the name of the project directory.
COMPOSE_PROJECT_NAME=

# Override the detected environment type.
#
# Set before detection to force a specific environment type. Read by the
# environment detector.
ENVIRONMENT_TYPE=

# Names or patterns of the production environment.
#
# Comma-separated. Matched with the deployed branch or the environment name of
# the hosting. A match sets the environment type to `production`.
#
# @see https://www.vortextemplate.com/docs/development/settings#using-your-own-environment-names
VORTEX_ENVIRONMENT_PROD=

# Names or patterns of the stage environment.
#
# Comma-separated. Matched with the deployed branch or the environment name of
# the hosting. A match sets the environment type to `stage`.
#
# @see https://www.vortextemplate.com/docs/development/settings#using-your-own-environment-names
VORTEX_ENVIRONMENT_STAGE=

# Names or patterns of the UAT environment.
#
# Comma-separated. Matched with the deployed branch or the environment name of
# the hosting. A match sets the environment type to `uat`.
#
# @see https://www.vortextemplate.com/docs/development/settings#using-your-own-environment-names
VORTEX_ENVIRONMENT_UAT=

# Names or patterns of the development environment.
#
# Comma-separated. Matched with the deployed branch or the environment name of
# the hosting. A match sets the environment type to `development`.
#
# @see https://www.vortextemplate.com/docs/development/settings#using-your-own-environment-names
VORTEX_ENVIRONMENT_DEV=

# Drupal hash salt.
#
# Secures one-time login links, password-reset URLs, and CSRF/form tokens.
# Required in every environment except local and CI: set a long, random, unique
# value as a platform variable or secret, or Drupal stops with an error. In local
# and CI environments, a fallback is derived from the database host.
#
# @see https://www.vortextemplate.com/docs/development/settings
DRUPAL_HASH_SALT="<generated from database host in local and CI>"

# Path that replaces '/user' in every user route, such as '/user/login'.
#
# Set it as a platform variable on the hosting environment, so the path is not
# committed to the repository. Unset or empty keeps '/user'.
#
# @see https://www.vortextemplate.com/docs/development/modules/contributed-modules#rename-admin-paths
DRUPAL_USER_PATH=

# Directory that keeps the copies of the database.
#
# Defaults to a directory that the platform doesn't share or back up on hosting.
VORTEX_DB_DIR=./.data

# Directory that keeps the copies of the migration database.
VORTEX_DB2_DIR=./.data

# Set to `1` to let Drush run commands that replace the data of a production site alias.
VORTEX_DRUSH_PRODUCTION_GUARD_SKIP=
