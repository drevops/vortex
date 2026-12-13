#!/usr/bin/env bash
##
# Provision the site once per build in a hosting environment.
#
# Quant Hosting runs the scripts in /quant-entrypoint.d/ on every container
# start: a deployment, a restart and every task of a scaled environment. The
# provisioning script compares the build of this image with the build the
# database was last provisioned by, and exits early when they match.
#
# QUANT_ENV_TYPE is 'local' or unset on a developer machine and in CI, where
# the site is provisioned explicitly with 'ahoy provision'.

set -eu

if [ "${QUANT_ENV_TYPE:-local}" = "local" ]; then
  echo "Skipped provisioning on container start in the local environment."
  exit 0
fi

cd /opt/drupal

# Run as the web server user, so the files the provisioning writes stay
# writable by the web server.
exec gosu www-data ./vendor/bin/vortex-provision-quant-hosting
