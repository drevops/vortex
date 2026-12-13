#!/usr/bin/env bash
##
# Load the Xdebug extension when XDEBUG_ENABLE is set.
#
# The development image ships the extension installed and commented out. Use
# 'ahoy debug' or 'XDEBUG_ENABLE=true docker compose up -d' to switch it on.
# The deployed image does not have the extension.

set -eu

xdebug_ini="/usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini"

if [ "${XDEBUG_ENABLE:-}" != "true" ] && [ "${XDEBUG_ENABLE:-}" != "1" ]; then
  exit 0
fi

if [ ! -f "${xdebug_ini}" ]; then
  echo "Xdebug is not installed in this image."
  exit 0
fi

if [ "${QUANT_ENV_TYPE:-local}" = "production" ]; then
  echo "Xdebug is not loaded in the production environment."
  exit 0
fi

host="${DOCKERHOST:-}"
if [ -z "${host}" ]; then
  if getent hosts host.docker.internal >/dev/null 2>&1; then
    host="host.docker.internal"
  else
    host="$(ip route 2>/dev/null | awk '/default/ {print $3; exit}')"
  fi
fi

{
  echo "zend_extension=xdebug"
  [ -n "${host}" ] && echo "xdebug.client_host=${host}"
} >"${xdebug_ini}"

echo "Xdebug is enabled. Client host: ${host:-not detected}."
