#!/usr/bin/env bats
##
# Unit tests for the 'vortex-provision-quant-hosting' script.
#
# shellcheck disable=SC2030,SC2031,SC2034,SC2016

load ../_helper.bash

# Prepares a stand-in for the database client. It answers the statements the
# script sends through the long-lived session from the files in FAKE_SQL_DIR.
fixture_sql_client() {
  export FAKE_SQL_DIR="${BUILD_DIR}/fake-sql"
  mkdir -p "${FAKE_SQL_DIR}"
  echo "${1:-1}" >"${FAKE_SQL_DIR}/lock"
  if [ -n "${2:-}" ]; then
    echo "${2}" >"${FAKE_SQL_DIR}/marker"
  fi

  cat <<'EOT' >"${FAKE_SQL_DIR}/client"
#!/usr/bin/env bash
while IFS= read -r line; do
  case "${line}" in
    *GET_LOCK*) cat "${FAKE_SQL_DIR}/lock" ;;
    *IS_USED_LOCK*) if [ -f "${FAKE_SQL_DIR}/owner" ]; then cat "${FAKE_SQL_DIR}/owner"; else echo "1"; fi ;;
    *information_schema.tables*) if [ -f "${FAKE_SQL_DIR}/tables" ]; then cat "${FAKE_SQL_DIR}/tables"; else echo "0"; fi ;;
    "SELECT marker"*) if [ -f "${FAKE_SQL_DIR}/marker" ]; then cat "${FAKE_SQL_DIR}/marker"; fi ;;
    "REPLACE INTO"*) echo "${line}" >"${FAKE_SQL_DIR}/replace" ;;
    "SELECT '__VORTEX_DONE__'"*) echo "__VORTEX_DONE__" ;;
  esac
done
EOT
  chmod +x "${FAKE_SQL_DIR}/client"
}

fixture_build_id() {
  export VORTEX_PROVISION_QUANT_HOSTING_BUILD_ID_FILE="${BUILD_DIR}/build-id"
  echo "${1:-build-2}" >"${VORTEX_PROVISION_QUANT_HOSTING_BUILD_ID_FILE}"
  export VORTEX_PROVISION_QUANT_HOSTING_DB_DIR="${BUILD_DIR}/data"
}

# Replaces the provisioning script with a stub that prints the guards it got.
stub_provision() {
  cat <<'EOT' >.vortex/tooling/src/vortex-provision
#!/usr/bin/env bash
echo "provision-stub override=${VORTEX_PROVISION_OVERRIDE_DB:-unset} unblock=${VORTEX_UNBLOCK_ADMIN:-unset} sanitize_skip=${VORTEX_PROVISION_SANITIZE_DB_SKIP:-unset} db_dir=${VORTEX_DB_DIR:-unset}"
exit "${STUB_PROVISION_EXIT:-0}"
EOT
  chmod +x .vortex/tooling/src/vortex-provision
}

@test "provision-quant-hosting: fails when the environment type is missing" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE=""
  fixture_build_id

  run .vortex/tooling/src/vortex-provision-quant-hosting
  assert_failure
  assert_output_contains "Missing required value for QUANT_ENV_TYPE."

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: fails when the build ID file is missing" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="development"
  export VORTEX_PROVISION_QUANT_HOSTING_BUILD_ID_FILE="${BUILD_DIR}/absent"

  run .vortex/tooling/src/vortex-provision-quant-hosting
  assert_failure
  assert_output_contains "The build ID file ${BUILD_DIR}/absent does not exist."

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: skips a build that is already provisioned" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="development"
  fixture_build_id "build-2"
  fixture_sql_client 1 "development:build-2"
  stub_provision
  stub_sibling "vortex-fetch-db" "fetch-stub"
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "Started Quant Hosting provisioning."
    "@drush -y sql:query SELECT 1"
    "Database is available."
    "@drush -y sql:connect # ${FAKE_SQL_DIR}/client"
    "Acquired the provisioning lock."
    "Skipped provisioning as this build is already provisioned in this environment."
    "- provision-stub"
    "- fetch-stub"
    "- Finished Quant Hosting provisioning."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-provision-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_success
  assert_file_not_exists "${FAKE_SQL_DIR}/replace"

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: provisions a new build of an existing site" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="development"
  fixture_build_id "build-2"
  fixture_sql_client 1 "development:build-1"
  stub_provision
  stub_sibling "vortex-fetch-db" "fetch-stub"
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y sql:query SELECT 1"
    "@drush -y sql:connect # ${FAKE_SQL_DIR}/client"
    "Last provisioned build: development:build-1"
    "- Production environment: the database is never overwritten or sanitized."
    "@drush -y status --fields=bootstrap # Successful"
    "- fetch-stub"
    # The values of the shipped '.env' reach the provisioning unchanged.
    "provision-stub override=0 unblock=unset sanitize_skip=0 db_dir=${BUILD_DIR}/data"
    "Recorded the provisioned build."
    "Finished Quant Hosting provisioning."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-provision-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_success
  assert_file_contains "${FAKE_SQL_DIR}/replace" "VALUES (1, 'development:build-2')"

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: fetches the database when there is no site" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="development"
  fixture_build_id "build-1"
  fixture_sql_client 1
  stub_provision
  stub_sibling "vortex-fetch-db" "fetch-stub"
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y sql:query SELECT 1"
    "@drush -y sql:connect # ${FAKE_SQL_DIR}/client"
    "Last provisioned build: none"
    "@drush -y status --fields=bootstrap # fail"
    "No site found: fetching the database dump file."
    "fetch-stub"
    "provision-stub"
    "Recorded the provisioned build."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-provision-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_success
  assert_file_contains "${FAKE_SQL_DIR}/replace" "VALUES (1, 'development:build-1')"

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: guards the production database" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="production"
  # A developer value must not weaken the guards.
  export VORTEX_PROVISION_OVERRIDE_DB="1"
  fixture_build_id "build-2"
  fixture_sql_client 1 "production:build-1"
  stub_provision
  stub_sibling "vortex-fetch-db" "fetch-stub"
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y sql:query SELECT 1"
    "@drush -y sql:connect # ${FAKE_SQL_DIR}/client"
    "Production environment: the database is never overwritten or sanitized."
    "@drush -y status --fields=bootstrap # Successful"
    "provision-stub override=0 unblock=0 sanitize_skip=1 db_dir=${BUILD_DIR}/data"
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-provision-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_success
  assert_file_contains "${FAKE_SQL_DIR}/replace" "VALUES (1, 'production:build-2')"

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: keeps a production database of a site that does not bootstrap" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="production"
  fixture_build_id "build-2"
  fixture_sql_client 1 "production:build-1"
  echo "42" >"${FAKE_SQL_DIR}/tables"
  stub_provision
  stub_sibling "vortex-fetch-db" "fetch-stub"
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y sql:query SELECT 1"
    "@drush -y sql:connect # ${FAKE_SQL_DIR}/client"
    "@drush -y status --fields=bootstrap # fail"
    "The site does not bootstrap, but the production database has 42 tables. Provisioning was stopped to keep the database."
    "- fetch-stub"
    "- provision-stub"
    "- Recorded the provisioned build."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-provision-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_failure
  assert_file_not_exists "${FAKE_SQL_DIR}/replace"

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: never fetches a database into an empty production database" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="production"
  fixture_build_id "build-1"
  fixture_sql_client 1
  stub_provision
  stub_sibling "vortex-fetch-db" "fetch-stub"
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y sql:query SELECT 1"
    "@drush -y sql:connect # ${FAKE_SQL_DIR}/client"
    "@drush -y status --fields=bootstrap # fail"
    "The production database is empty and is never fetched."
    "Skipped provisioning as the production database is empty."
    "- fetch-stub"
    "- provision-stub"
    "- Recorded the provisioned build."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-provision-quant-hosting
  steps_run "assert" "${mocks[@]}"

  # The script succeeds, so that the container starts and the database can be
  # imported into it. The build is not recorded, so the next start provisions.
  assert_success
  assert_file_not_exists "${FAKE_SQL_DIR}/replace"

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: installs a profile into an empty production database" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="production"
  export VORTEX_PROVISION_TYPE="profile"
  fixture_build_id "build-1"
  fixture_sql_client 1
  stub_provision
  stub_sibling "vortex-fetch-db" "fetch-stub"
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y sql:query SELECT 1"
    "@drush -y sql:connect # ${FAKE_SQL_DIR}/client"
    "@drush -y status --fields=bootstrap # fail"
    "- fetch-stub"
    "provision-stub override=0 unblock=0 sanitize_skip=1 db_dir=${BUILD_DIR}/data"
    "Recorded the provisioned build."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-provision-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_success
  assert_file_contains "${FAKE_SQL_DIR}/replace" "VALUES (1, 'production:build-1')"

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: does not record a build when the lock was lost" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="development"
  fixture_build_id "build-2"
  fixture_sql_client 1 "development:build-1"
  echo "0" >"${FAKE_SQL_DIR}/owner"
  stub_provision
  stub_sibling "vortex-fetch-db" "fetch-stub"
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y sql:query SELECT 1"
    "@drush -y sql:connect # ${FAKE_SQL_DIR}/client"
    "@drush -y status --fields=bootstrap # Successful"
    "provision-stub"
    "The provisioning lock was lost while the provisioning was running."
    "- Recorded the provisioned build."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-provision-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_failure
  assert_file_not_exists "${FAKE_SQL_DIR}/replace"

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: does not record a build when the provisioning fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="development"
  export STUB_PROVISION_EXIT=1
  fixture_build_id "build-2"
  fixture_sql_client 1 "development:build-1"
  stub_provision
  stub_sibling "vortex-fetch-db" "fetch-stub"
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y sql:query SELECT 1"
    "@drush -y sql:connect # ${FAKE_SQL_DIR}/client"
    "@drush -y status --fields=bootstrap # Successful"
    "provision-stub"
    "- Recorded the provisioned build."
    "- Finished Quant Hosting provisioning."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-provision-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_failure
  assert_file_not_exists "${FAKE_SQL_DIR}/replace"

  popd >/dev/null || exit 1
}

@test "provision-quant-hosting: fails when the lock is not acquired" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export QUANT_ENV_TYPE="development"
  export VORTEX_PROVISION_QUANT_HOSTING_LOCK_TIMEOUT=1
  fixture_build_id "build-2"
  fixture_sql_client 0 "development:build-1"
  stub_provision
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y sql:query SELECT 1"
    "@drush -y sql:connect # ${FAKE_SQL_DIR}/client"
    "Unable to acquire the provisioning lock in 1 seconds."
    "- provision-stub"
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-provision-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_failure
  assert_file_not_exists "${FAKE_SQL_DIR}/replace"

  popd >/dev/null || exit 1
}
