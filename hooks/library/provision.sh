#!/usr/bin/env bash
##
# Acquia Cloud hook: Provision the site and keep its database.
#

set -eu
[ "${VORTEX_DEBUG-}" = "1" ] && set -x

site="${1:?Missing required site name.}"
target_env="${2:?Missing required target environment name.}"

[ "${VORTEX_PROVISION_ACQUIA_SKIP:-}" = "1" ] && echo "Skipping provisioning of the site in Acquia environment." && exit 0

pushd "/var/www/html/${site}.${target_env}" >/dev/null || exit 1

# Allow custom PHP runtime configuration for Drush CLI commands.
# The leading colon appends to the default scan directories.
# @see https://github.com/drevops/vortex/issues/1913
PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:$(pwd)/drush/php-ini"
export PHP_INI_SCAN_DIR

# The result is only shown in the log.
./vendor/bin/vortex check setup || true

#;< MIGRATION
# Variables that are already set, even to nothing, keep their values.
vars="$(export -p)"
# shellcheck disable=SC1091
. ./.env
eval "${vars}"

pull_db=(--yes)
import_db=(--yes)
pull_files=(--yes)

if [ "${target_env}" = "prod" ]; then
  pull_db+=(--from=origin --raw)
  pull_files+=(--from=origin --raw)

  if [ -n "${VORTEX_DB2_PULL_FROM:-}" ] && [ -z "${VORTEX_DB2_ORIGIN:-}" ]; then
    echo "==> The migration database has no origin, so Production does not get it."
    VORTEX_DB2_PULL_FROM=
  fi

  if [ -n "${VORTEX_FILES2_PULL_FROM:-}" ] && [ -z "${VORTEX_FILES2_ORIGIN:-}" ]; then
    echo "==> The migration files have no origin, so Production does not get them."
    VORTEX_FILES2_PULL_FROM=
  fi
elif [[ ${VORTEX_DB2_PULL_FROM:-} =~ ^origin[0-9]*$ ]]; then
  # Hosting can only sanitize a database after it is loaded.
  pull_db+=(--raw)
  import_db+=(--sanitized)
fi

if [ -n "${VORTEX_DB2_PULL_FROM:-}" ]; then
  # The copy can have real data, so it is removed after it is loaded.
  VORTEX_DB2_DIR="$(mktemp -d)"
  export VORTEX_DB2_DIR
  trap 'rm -rf "${VORTEX_DB2_DIR}"' EXIT
  ./vendor/bin/vortex pull db2 "${pull_db[@]}"
  ./vendor/bin/vortex import db2 "${import_db[@]}"
  rm -rf "${VORTEX_DB2_DIR}"
fi

if [ -n "${VORTEX_FILES2_PULL_FROM:-}" ] && [ "${VORTEX_FILES2_PULL_SKIP:-}" != "1" ]; then
  dir="${VORTEX_FILES2_DIR:-/mnt/gfs/${site}.${target_env}/nobackup/files2}"
  if [ -d "${dir}" ] && [ -n "$(find "${dir}" -type f -print -quit)" ]; then
    echo "==> The environment has the migration files already."
  else
    ./vendor/bin/vortex pull files2 "${pull_files[@]}"
  fi
fi
#;> MIGRATION

./vendor/bin/vortex provision --keep-db --yes

popd >/dev/null || exit 1
