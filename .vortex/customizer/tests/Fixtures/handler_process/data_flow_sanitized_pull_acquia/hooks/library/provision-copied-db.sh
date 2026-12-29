#!/usr/bin/env bash
##
# Acquia Cloud hook: Provision the site with the database that Acquia copied.
#
# The copied database is sanitized, unless 'vortex provision' was asked for real
# data or the environment is Production.

set -eu
[ "${VORTEX_DEBUG-}" = "1" ] && set -x

site="${1:?Missing required site name.}"
target_env="${2:?Missing required target environment name.}"
source_env="${4:?Missing required source environment name.}"

[ "${VORTEX_PROVISION_ACQUIA_SKIP:-}" = "1" ] && echo "Skipping provisioning and sanitizing of the copied database in Acquia environment." && exit 0

pushd "/var/www/html/${site}.${target_env}" >/dev/null || exit 1

# Allow custom PHP runtime configuration for Drush CLI commands.
# The leading colon appends to the default scan directories.
# @see https://github.com/drevops/vortex/issues/1913
PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:$(pwd)/drush/php-ini"
export PHP_INI_SCAN_DIR

export VORTEX_PROVISION_COPIED_FROM="${source_env}"

./vendor/bin/vortex provision --yes

popd >/dev/null || exit 1
