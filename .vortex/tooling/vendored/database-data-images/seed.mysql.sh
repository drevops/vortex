#!/usr/bin/env bash
##
# Seed image with a database from a file.
# @see https://github.com/drevops/database-data-images/blob/main/mysql/seed.mysql.sh
#
# The seeding process has 3 stages:
# 1. Create extracted DB files by starting a temporary container and
#    importing the database. With SANITIZE_PROCEED set to 1, the database is
#    first imported and sanitized in another container, and its export is
#    imported instead.
# 2. Build a new image from the base image and extracted DB files.
# 3. Start a container from the new image and verify that the database was
#    imported.
#
# Usage:
# ./seed.mysql.sh path/to/db.sql myorg/myimage:latest
#
# ./seed.mysql.sh path/to/db.sql ghcr.io/myorg/myimage:latest
#
# DESTINATION_IMAGE=myorg/myimage:latest ./seed.mysql.sh path/to/db.sql
#
# SANITIZE_PROCEED=1 ./seed.mysql.sh path/to/db.sql myorg/myimage:latest
#
# SANITIZE_PROCEED=1 SANITIZE_FILE=path/to/sanitize.sql ./seed.mysql.sh path/to/db.sql myorg/myimage:latest
#
# DESTINATION_PLATFORMS=linux/amd64,linux/arm64 ./seed.mysql.sh path/to/db.sql myorg/myimage:latest
#
# DOCKER_DEFAULT_PLATFORM=linux/amd64 ./seed.mysql.sh path/to/db.sql myorg/myimage:latest
#
# shellcheck disable=SC2002,SC2015

set -eu
[ -n "${DEBUG:-}" ] && set -x

DB_FILE="${DB_FILE:-${1-}}"

# DST_IMAGE is a deprecated alias of DESTINATION_IMAGE.
DESTINATION_IMAGE="${DESTINATION_IMAGE:-${DST_IMAGE:-${2-}}}"

# Sanitization runs only when this is 1, not for 'true' or any other value.
SANITIZE_PROCEED="${SANITIZE_PROCEED:-0}"

# File with SQL queries that sanitize the imported database before capture.
SANITIZE_FILE="${SANITIZE_FILE:-./scripts/sanitize.sql}"

# Exporting the databases needs a known data directory path, so Stage 1 uses
# this same base image.
BASE_IMAGE="${BASE_IMAGE:-drevops/db-data-mysql-8.4:latest}"

# Some shells report the platform incorrectly; in such cases, run as
# `DOCKER_DEFAULT_PLATFORM=linux/amd64 ./seed.mysql.sh path/to/db.sql myorg/myimage:latest`
DOCKER_DEFAULT_PLATFORM="${DOCKER_DEFAULT_PLATFORM:-}"

case "$(uname -m)" in
  x86_64) HOST_PLATFORM="linux/amd64" ;;
  arm64 | aarch64) HOST_PLATFORM="linux/arm64" ;;
  *) HOST_PLATFORM="linux/$(uname -m)" ;;
esac

# Defaults to the host platform, so Stage 3 starts and tests the Stage 2
# image natively on the machine running the seeding.
DESTINATION_PLATFORMS="${DESTINATION_PLATFORMS:-${HOST_PLATFORM}}"

LOG_DIR="${LOG_DIR:-.logs}"

TMP_STRUCTURE_DIR="${TMP_STRUCTURE_DIR:-.db-structure}"

# Number of image layers the database files are spread across: 'auto' or a
# number from 1 to 64. Docker pulls several layers of an image at once, so a
# large database pulls faster from several layers than from 1.
DB_LAYERS="${DB_LAYERS:-auto}"

# Bytes of database files per layer when DB_LAYERS is 'auto', which uses at
# least 1 and at most 8 layers.
DB_LAYER_SIZE="${DB_LAYER_SIZE:-536870912}"

TMP_SANITIZED_DB_FILE="${TMP_SANITIZED_DB_FILE:-.db-sanitized.sql}"

LOG_IS_VERBOSE="${LOG_IS_VERBOSE:-}"

# ------------------------------------------------------------------------------

# @formatter:off
info() { [ -z "${TERM_NO_COLOR:-}" ] && tput colors >/dev/null 2>&1 && printf "\n[\033[36mINFO\033[0m] %s\n\n" "${1}" || printf "\n[INFO] %s\n" "${1}"; }
task() { [ -z "${TERM_NO_COLOR:-}" ] && tput colors >/dev/null 2>&1 && printf "[\033[34mTASK\033[0m] %s\n" "${1}" || printf "[TASK] %s\n" "${1}"; }
pass() { [ -z "${TERM_NO_COLOR:-}" ] && tput colors >/dev/null 2>&1 && printf "[ \033[32mOK\033[0m ] %s\n" "${1}" || printf "[ OK ] %s\n" "${1}"; }
fail() { [ -z "${TERM_NO_COLOR:-}" ] && tput colors >/dev/null 2>&1 && printf "\033[31m[FAIL] %s\033[0m\n" "${1}" || printf "[FAIL] %s\n" "${1}"; }
note() { printf "       %s\n" "${1}"; }
# @formatter:on

[ -z "${DB_FILE}" ] && fail "Path to the database dump file must be provided as the first argument." && exit 1
[ -z "${DESTINATION_IMAGE}" ] && fail "Destination Docker image name must be provided as the second argument." && exit 1
[ ! -f "${DB_FILE}" ] && fail "Specified database dump file ${DB_FILE} does not exist." && exit 1
[ "${SANITIZE_PROCEED}" = "1" ] && [ ! -f "${SANITIZE_FILE}" ] && fail "Specified sanitization file ${SANITIZE_FILE} does not exist." && exit 1
[ "${SANITIZE_PROCEED}" = "1" ] && [ -e "${TMP_SANITIZED_DB_FILE}" ] && fail "Sanitized database export file ${TMP_SANITIZED_DB_FILE} already exists; remove it or set TMP_SANITIZED_DB_FILE to another path." && exit 1
[ "${BASE_IMAGE##*/}" = "${BASE_IMAGE}" ] && fail "${BASE_IMAGE} should be in a format myorg/myimage." && exit 1
[ "${DESTINATION_IMAGE##*/}" = "${DESTINATION_IMAGE}" ] && fail "${DESTINATION_IMAGE} should be in a format myorg/myimage." && exit 1
# Docker limits an image to 127 layers, and the base image holds some of them.
[ "${DB_LAYERS}" != "auto" ] && { [[ ! ${DB_LAYERS} =~ ^[1-9][0-9]?$ ]] || [ "${DB_LAYERS}" -gt 64 ]; } && fail "DB_LAYERS should be 'auto' or a number from 1 to 64." && exit 1
[[ ! ${DB_LAYER_SIZE} =~ ^[1-9][0-9]{0,15}$ ]] && fail "DB_LAYER_SIZE should be a positive number of bytes." && exit 1

restore_dockerignore() {
  # A bare 'return' run from the EXIT trap returns the trap's failure status.
  [ ! -f ".dockerignore.bak" ] && return 0

  task "Restore .dockerignore from .dockerignore.bak"
  mv .dockerignore.bak .dockerignore

  if [ ! -f ".dockerignore" ]; then
    fail "Unable to restore .dockerignore from .dockerignore.bak"
    exit 1
  fi

  pass "Restored .dockerignore from .dockerignore.bak"
}

# Removes the container that a failure left running, keeping its logs.
remove_running_container() {
  # A bare 'return' run from the EXIT trap returns the trap's failure status.
  [ -z "${running_cid}" ] && return 0

  log_container "${running_cid}" "stopped-" || true
  docker rm -f -v "${running_cid}" >/dev/null || true
  note "Removed container ${running_cid}"
}

# Collect logs and display them when the script exits with an error.
cleanup() {
  if [ $? -ne 0 ]; then
    fail "Collecting logs after failure."
    remove_running_container

    # An unmatched glob stays literal, so check for a log file before looping.
    if [ -z "${LOG_IS_VERBOSE}" ] && compgen -G "${LOG_DIR}/*.log" >/dev/null; then
      for log_file in "${LOG_DIR}"/*.log; do
        echo
        note "--- Displaying ${log_file} ---"
        echo
        cat "${log_file}"
        echo
      done
    else
      note "No logs available to display."
    fi

    restore_dockerignore

    if [ "${SANITIZE_PROCEED}" = "1" ]; then
      rm -f "${TMP_SANITIZED_DB_FILE}"
    fi
  fi
}

running_cid=""

trap cleanup EXIT

log_container() {
  name="${1?Missing log name}"
  prefix="${2-}"

  mkdir -p "${LOG_DIR}" >/dev/null
  log_file="${LOG_DIR}/${prefix}${name}.log"

  if [ -n "${LOG_IS_VERBOSE}" ]; then
    docker logs "${name}" | tee -a "${log_file}"
  else
    docker logs "${name}" &>>"${log_file}"
  fi
}

wait_for_db_service() {
  cid="${1}"

  user=()
  [ -n "${2-}" ] && user=("--user=${2}")

  echo -n "       Waiting for the service to become ready."
  # The image has no 'nc', so the port check uses Bash's '/dev/tcp'.
  if ! docker exec "${user[@]}" -i "${cid}" bash -c "until (exec 3<>/dev/tcp/localhost/3306) 2>/dev/null; do sleep 1; echo -n .; done; echo"; then
    fail "MySQL service did not start successfully."
    log_container "${cid}"
    exit 1
  fi
  log_container "${cid}"
  pass "MySQL is running."
}

assert_db_system_tables_present() {
  user=()
  [ -n "${2-}" ] && user=("--user=${2}")

  if docker exec "${user[@]}" "${1}" /usr/bin/mysql -e "SHOW TABLES FROM performance_schema;" | grep -q user_variables; then
    pass "Database system tables present."
  else
    fail "Database system tables are not present in container ${1}"
    exit 1
  fi
}

assert_db_was_imported() {
  user=()
  [ -n "${2-}" ] && user=("--user=${2}")

  if docker exec "${user[@]}" "${1}" /usr/bin/mysql --skip-column-names --batch -e "SHOW TABLES;" | grep -q .; then
    pass "Imported database exists."
  else
    fail "Imported database does not exist in container ${1}"
    exit 1
  fi
}

import_db() {
  task "Import database from the ${2} file."
  cat "${2}" | docker exec -i "${1}" /usr/bin/mysql
  assert_db_was_imported "${1}"
}

# Prints the checksums of the system tables that hold accounts, grants, time
# zones, plugins, servers and functions. Importing ordinary dumps leaves them
# unchanged, unlike the statistics tables in the same database. A table that
# does not exist gets a NULL checksum and no error, so a missing table is
# reported as a failure.
checksum_system_tables() {
  checksums="$(docker exec "${1}" /usr/bin/mysql --skip-column-names --batch -e "CHECKSUM TABLE mysql.user, mysql.global_grants, mysql.db, mysql.tables_priv, mysql.columns_priv, mysql.procs_priv, mysql.proxies_priv, mysql.role_edges, mysql.default_roles, mysql.time_zone, mysql.time_zone_leap_second, mysql.time_zone_name, mysql.time_zone_transition, mysql.time_zone_transition_type, mysql.plugin, mysql.servers, mysql.func, mysql.component;")"

  if [[ ${checksums} == *NULL* ]]; then
    # The caller captures stdout, so the message goes to stderr.
    fail "Unable to read the checksums of the tables in the 'mysql' system database." >&2
    exit 1
  fi

  echo "${checksums}"
}

# Sets 'cid' to the ID of the started container.
start_container() {
  task "Start container from the image ${1}"

  user=()
  [ -n "${2-}" ] && user=("--user=${2}")

  cid="$(docker run "${user[@]}" -d "${1}" 2>"${LOG_DIR}/container-start.log")"
  running_cid="${cid}"
  cat "${LOG_DIR}/container-start.log" >>"${LOG_DIR}/${cid}.log" && rm "${LOG_DIR}/container-start.log" || true

  wait_for_db_service "${cid}" "${2-}"
  assert_db_system_tables_present "${cid}" "${2-}"

  pass "Started container ${cid}"
}

stop_container() {
  task "Stop and remove container ${1}"
  log_container "${1}" "stopped-"
  docker stop "${1}" >/dev/null
  docker rm -v "${1}" >/dev/null
  running_cid=""
  pass "Stopped and removed container ${1}"
}

# ------------------------------------------------------------------------------

info "Started database seeding."

rm -Rf "${LOG_DIR}" >/dev/null
mkdir -p "${LOG_DIR}" >/dev/null

rm -Rf "${TMP_STRUCTURE_DIR}" >/dev/null
mkdir -p "${TMP_STRUCTURE_DIR}/layer-1" >/dev/null

if [ -n "${DOCKER_DEFAULT_PLATFORM}" ]; then
  note "Source platform architecture: ${DOCKER_DEFAULT_PLATFORM}"
fi

# Normalize image - add ":latest" if tag was not provided. A registry port
# also follows a ':', so only the last path component is checked for a tag.
destination_image_basename="${DESTINATION_IMAGE##*/}"
[ -n "${destination_image_basename##*:*}" ] && DESTINATION_IMAGE="${DESTINATION_IMAGE}:latest"
note "Host platform: ${HOST_PLATFORM}"
note "Destination image: ${DESTINATION_IMAGE}"
note "Destination platform(s): ${DESTINATION_PLATFORMS}"

if [ "${SANITIZE_PROCEED}" = "1" ]; then
  note "Sanitization: enabled; the queries from ${SANITIZE_FILE} run before the database is captured."
else
  note "Sanitization: disabled; set SANITIZE_PROCEED=1 to sanitize the database before it is captured."
fi

if [ -n "${DST_IMAGE:-}" ]; then
  note "DST_IMAGE is deprecated; use DESTINATION_IMAGE instead."
fi

if [ -f ".dockerignore" ]; then
  task "Move .dockerignore to .dockerignore.bak"
  mv .dockerignore .dockerignore.bak
  if [ ! -f ".dockerignore.bak" ]; then
    fail "Unable to move .dockerignore to .dockerignore.bak"
    exit 1
  fi
  pass "Moved .dockerignore to .dockerignore.bak"
fi

info "Stage 1: Produce database structure files from dump file"

task "Pull the base image ${BASE_IMAGE}."
docker pull "${BASE_IMAGE}"
pass "Pulled the base image ${BASE_IMAGE}."

import_file="${DB_FILE}"

# Sanitizing in place leaves the replaced values in the captured InnoDB redo
# log, so the queries run in another container whose export is imported.
if [ "${SANITIZE_PROCEED}" = "1" ]; then
  start_container "${BASE_IMAGE}"
  system_tables_before_import="$(checksum_system_tables "${cid}")"
  import_db "${cid}" "${DB_FILE}"

  task "Sanitize database with queries from the ${SANITIZE_FILE} file."
  # The redirect fails on an unreadable file, so the step cannot pass without
  # reading it.
  if ! docker exec -i "${cid}" /usr/bin/mysql --default-character-set=utf8mb4 <"${SANITIZE_FILE}"; then
    fail "Unable to sanitize database with queries from the ${SANITIZE_FILE} file."
    exit 1
  fi
  pass "Sanitized database with queries from the ${SANITIZE_FILE} file."

  # The export carries databases only, so changes the dump or the queries make
  # to these system tables would be missing from the image.
  system_tables_after_sanitization="$(checksum_system_tables "${cid}")"
  if [ "${system_tables_after_sanitization}" != "${system_tables_before_import}" ]; then
    fail "The database dump or the sanitization queries change accounts, grants or other tables in the 'mysql' system database, which the sanitized export does not carry into the image; remove those statements."
    exit 1
  fi

  task "Export sanitized database to the ${TMP_SANITIZED_DB_FILE} file."
  database_names="$(docker exec "${cid}" /usr/bin/mysql --skip-column-names --batch --raw -e "SELECT schema_name FROM information_schema.schemata WHERE schema_name NOT IN ('information_schema', 'mysql', 'performance_schema', 'sys');")"

  databases=()
  while IFS= read -r database; do
    databases+=("${database}")
  done <<<"${database_names}"

  # The export holds database contents, so it is created with owner-only
  # permissions.
  if ! (umask 077 && docker exec "${cid}" /usr/bin/mysqldump --routines --events --hex-blob --databases "${databases[@]}" >"${TMP_SANITIZED_DB_FILE}"); then
    fail "Unable to export sanitized database to the ${TMP_SANITIZED_DB_FILE} file."
    exit 1
  fi
  pass "Exported sanitized database to the ${TMP_SANITIZED_DB_FILE} file."

  stop_container "${cid}"
  import_file="${TMP_SANITIZED_DB_FILE}"
fi

start_container "${BASE_IMAGE}"
import_db "${cid}" "${import_file}"

if [ "${SANITIZE_PROCEED}" = "1" ]; then
  rm -f "${TMP_SANITIZED_DB_FILE}"
fi

task "Update permissions on the seeded database files."
docker exec "${cid}" bash -c "chown -R mysql:mysql /home/db-data && /bin/fix-permissions /home/db-data" || true
pass "Updated permissions on the seeded database files."

# A clean shutdown writes all changes to the data files, so the copy does not
# rely on crash recovery. Flushing a large buffer pool outlasts the default
# 10-second timeout.
task "Stop the database server."
docker stop -t 600 "${cid}" >/dev/null
pass "Stopped the database server."

task "Copy expanded database files to host"
docker cp "${cid}":/home/db-data/. "${TMP_STRUCTURE_DIR}/layer-1/" >/dev/null
[ ! -d "${TMP_STRUCTURE_DIR}/layer-1/mysql" ] && fail "Unable to copy expanded database files to host" && ls -al "${TMP_STRUCTURE_DIR}/layer-1" && exit 1
pass "Copied expanded database files to host"

stop_container "${cid}"

info "Stage 2: Build image"

task "Spread database files across image layers."

# Lines of '<size> ./<path>', largest first and then by path, so the same
# files always give the same layers. The 'total' lines of 'wc' are skipped.
file_sizes="$(cd "${TMP_STRUCTURE_DIR}/layer-1" && find . -type f -exec wc -c {} + | LC_ALL=C sort -k1,1nr -k2)"

total_bytes=0
while read -r size file; do
  [[ ${file} != ./* ]] && continue
  total_bytes=$((total_bytes + size))
done <<<"${file_sizes}"

if [ "${DB_LAYERS}" = "auto" ]; then
  layer_count=$(((total_bytes + DB_LAYER_SIZE - 1) / DB_LAYER_SIZE))
  if ((layer_count < 1)); then
    layer_count=1
  fi
  if ((layer_count > 8)); then
    layer_count=8
  fi
else
  layer_count="${DB_LAYERS}"
fi

layer_bytes=()
layer_files=()
for ((layer = 1; layer <= layer_count; layer++)); do
  layer_bytes[layer]=0
  layer_files[layer]=0
done

# Each file goes to the layer with the fewest bytes so far. Directories and
# other entries stay in layer 1, which keeps empty directories. Directories
# created for the other layers get the 770 mode the database directories have.
original_umask="$(umask)"
umask 007
while read -r size file; do
  [[ ${file} != ./* ]] && continue

  target=1
  for ((layer = 2; layer <= layer_count; layer++)); do
    if ((layer_bytes[layer] < layer_bytes[target])); then
      target="${layer}"
    fi
  done

  layer_bytes[target]=$((layer_bytes[target] + size))
  layer_files[target]=$((layer_files[target] + 1))

  if ((target > 1)); then
    mkdir -p "${TMP_STRUCTURE_DIR}/layer-${target}/${file%/*}"
    mv "${TMP_STRUCTURE_DIR}/layer-1/${file}" "${TMP_STRUCTURE_DIR}/layer-${target}/${file}"
  fi
done <<<"${file_sizes}"
umask "${original_umask}"

# Changing permissions in the image would store every file a second time, so
# the permissions '/bin/fix-permissions' sets are set before the copy.
chmod -R g+rwX "${TMP_STRUCTURE_DIR}"

dockerfile="ARG BASE_IMAGE
FROM ${BASE_IMAGE}"
used_layers=0
for ((layer = 1; layer <= layer_count; layer++)); do
  # Layer 1 holds the directories, so it is copied even without files.
  if ((layer > 1 && layer_files[layer] == 0)); then
    continue
  fi

  dockerfile+=$'\n'"COPY --chown=mysql:0 ${TMP_STRUCTURE_DIR}/layer-${layer}/ /home/db-data/"
  used_layers=$((used_layers + 1))
  note "Layer ${used_layers}: ${layer_bytes[layer]} bytes in ${layer_files[layer]} files."
done
pass "Spread ${total_bytes} bytes of database files across ${used_layers} image layer(s)."

task "Build image ${DESTINATION_IMAGE} for ${DESTINATION_PLATFORMS} platform(s) from ${BASE_IMAGE}."
printf '%s\n' "${dockerfile}" | docker buildx build --no-cache --build-arg="BASE_IMAGE=${BASE_IMAGE}" --platform "${DESTINATION_PLATFORMS}" --tag "${DESTINATION_IMAGE}" --push -f - .
pass "Built image ${DESTINATION_IMAGE} for ${DESTINATION_PLATFORMS} platform(s) from ${BASE_IMAGE}."

info "Stage 3: Test image"

start_container "${DESTINATION_IMAGE}" 1000
assert_db_was_imported "${cid}" 1000
stop_container "${cid}"

restore_dockerignore

info "Finished database seeding."

destination_repository="${DESTINATION_IMAGE%:*}"

# The first path component is a registry host when it has a '.', a ':' or an
# uppercase letter, or is 'localhost'. Registries other than Docker Hub have
# no common tags page URL, so the reference is printed for them.
# @see https://github.com/distribution/reference/blob/main/normalize.go
case "${destination_repository%%/*}" in
  docker.io | index.docker.io) note "https://hub.docker.com/r/${destination_repository#*/}/tags" ;;
  localhost | *.* | *:* | *[[:upper:]]*) note "${DESTINATION_IMAGE}" ;;
  *) note "https://hub.docker.com/r/${destination_repository}/tags" ;;
esac
