#!/usr/bin/env bash
##
# Acquia Cloud hook: Purge edge cache in an environment.
#
# Environment variables must be set in Acquia UI globally or for each environment.

set -eu
[ "${VORTEX_DEBUG-}" = "1" ] && set -x

site="${1:?Missing required site name.}"
target_env="${2:?Missing required target environment name.}"

[ "${VORTEX_PURGE_CACHE_ACQUIA_SKIP:-}" = "1" ] && echo "Skipping purging of cache in Acquia environment." && exit 0

pushd "/var/www/html/${site}.${target_env}" >/dev/null || exit 1

./vendor/bin/vortex purge cache --yes

popd >/dev/null || exit 1
