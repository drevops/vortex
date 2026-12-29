#!/usr/bin/env bash
##
# Acquia Cloud hook: Sanitize the files that Acquia copied.
#
# The copied files are sanitized, unless 'vortex pull files' was asked for real
# files or the environment is Production.

set -eu
[ "${VORTEX_DEBUG-}" = "1" ] && set -x

site="${1:?Missing required site name.}"
target_env="${2:?Missing required target environment name.}"

[ "${VORTEX_PROVISION_ACQUIA_SKIP:-}" = "1" ] && echo "Skipping sanitizing of the copied files in Acquia environment." && exit 0

pushd "/var/www/html/${site}.${target_env}" >/dev/null || exit 1

# Files that nothing is known about are sanitized.
mark="$(./vendor/bin/vortex take copy-note files || true)"

if [ "${mark}" = "raw" ]; then
  echo "The copied files are kept as they are."
else
  ./vendor/bin/vortex sanitize files --yes
fi

popd >/dev/null || exit 1
