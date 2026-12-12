#!/usr/bin/env bash
##
# Make the files directories writable by the web server.
#
# The directories are mount points: a host directory locally and a persistent
# volume in a hosting environment. A mount point starts owned by root and not
# writable by the group, so the web server, which runs as 'www-data' in the
# 'root' group, could not write uploads into it.

set -eu

for dir in "${DRUPAL_PUBLIC_FILES:-sites/default/files}" "${DRUPAL_PRIVATE_FILES:-sites/default/files/private}"; do
  # Paths are relative to the web root unless they are absolute.
  case "${dir}" in
    /*) ;;
    *) dir="/opt/drupal/${WEBROOT:-web}/${dir}" ;;
  esac

  if mkdir -p "${dir}" && chgrp root "${dir}" && chmod 2775 "${dir}"; then
    echo "Files directory ${dir} is writable by the web server."
  else
    echo "Unable to change permissions of the files directory ${dir}."
  fi
done
