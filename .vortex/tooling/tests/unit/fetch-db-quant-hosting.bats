#!/usr/bin/env bats
#
# Unit tests for the 'vortex-fetch-db-quant-hosting' script.
#
# shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

export_quant_hosting_vars() {
  export VORTEX_FETCH_DB_QUANT_HOSTING_API_KEY="test-key"
  export VORTEX_FETCH_DB_QUANT_HOSTING_ORGANIZATION="testorg"
  export VORTEX_FETCH_DB_QUANT_HOSTING_APPLICATION="testapp"
  export VORTEX_FETCH_DB_QUANT_HOSTING_BASE_URL="https://dashboard.quantcdn.io/api/v3"
  export VORTEX_FETCH_DB_ENVIRONMENT="production"
  export VORTEX_FETCH_DB_QUANT_HOSTING_DB_DIR=".data"
  export VORTEX_FETCH_DB_QUANT_HOSTING_DB_FILE="db.sql"
}

@test "fetch-db-quant-hosting: Fetch database successfully" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm -rf .data
  mkdir -p .data

  declare -a STEPS=(
    "[INFO] Started database dump fetch from Quant Hosting."

    # The newest completed backup is used, whatever the order of the list.
    "[TASK] Discovering latest backup ID for production environment."
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"backups":[{"backupId":"backup-running","status":"running","createdAt":"2024-01-03T00:00:00Z"},{"backupId":"backup-old","status":"completed","createdAt":"2024-01-01T00:00:00Z"},{"backupId":"backup-new","status":"completed","createdAt":"2024-01-02T00:00:00Z"}]}'
    "[ OK ] Discovered latest backup ID backup-new for production environment."

    "[TASK] Discovering backup URL."
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database/backup-new/download # {"downloadUrl":"https://backup.example.com/db.sql.gz","expiresAt":"2024-01-02T01:00:00Z"}'
    "[ OK ] Discovered backup URL."

    "[TASK] Fetching database dump into file .data/production_backup_backup-new.sql.download."
    '@curl --progress-bar -L https://backup.example.com/db.sql.gz -o .data/production_backup_backup-new.sql.download # 0 #  # echo "CREATE TABLE test (id INT);" | gzip > .data/production_backup_backup-new.sql.download'
    "[ OK ] Fetched database dump into file .data/production_backup_backup-new.sql.download."

    "[TASK] Expanding database file .data/production_backup_backup-new.sql.download into .data/production_backup_backup-new.sql."
    "@gunzip -t .data/production_backup_backup-new.sql.download # 0"
    "@gunzip -c .data/production_backup_backup-new.sql.download # 0 # CREATE TABLE test (id INT);"
    "[ OK ] Expanded database file .data/production_backup_backup-new.sql.download into .data/production_backup_backup-new.sql."

    '[TASK] Renaming file ".data/production_backup_backup-new.sql" to ".data/db.sql".'
    '[ OK ] Renamed file ".data/production_backup_backup-new.sql" to ".data/db.sql".'

    "[ OK ] Finished database dump fetch from Quant Hosting."

    # The pre-signed URL is not printed.
    "- https://backup.example.com"
  )

  export_quant_hosting_vars

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_success

  assert_file_exists ".data/db.sql"
  assert_file_contains ".data/db.sql" "CREATE TABLE test"
  assert_file_not_exists ".data/production_backup_backup-new.sql.download"

  rm -rf .data

  popd >/dev/null
}

@test "fetch-db-quant-hosting: Use a fetched file that is not a gzip archive as a plain dump" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm -rf .data
  mkdir -p .data

  declare -a STEPS=(
    "[INFO] Started database dump fetch from Quant Hosting."

    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"backups":[{"backupId":"backup-1","status":"completed","createdAt":"2024-01-01T00:00:00Z"}]}'
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database/backup-1/download # {"downloadUrl":"https://backup.example.com/db.sql"}'
    '@curl --progress-bar -L https://backup.example.com/db.sql -o .data/production_backup_backup-1.sql.download # 0 #  # echo "CREATE TABLE plain (id INT);" > .data/production_backup_backup-1.sql.download'

    "@gunzip -t .data/production_backup_backup-1.sql.download # 1"
    "       Fetched file is not a gzip archive. Using it as a plain database dump."
    "- Expanding database file"

    "[ OK ] Finished database dump fetch from Quant Hosting."
  )

  export_quant_hosting_vars

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_success

  assert_file_exists ".data/db.sql"
  assert_file_contains ".data/db.sql" "CREATE TABLE plain"

  rm -rf .data

  popd >/dev/null
}

@test "fetch-db-quant-hosting: Use cached file when available" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm -rf .data
  mkdir -p .data
  echo "cached database content" >.data/production_backup_backup-1.sql

  declare -a STEPS=(
    "[INFO] Started database dump fetch from Quant Hosting."

    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"backups":[{"backupId":"backup-1","status":"completed","createdAt":"2024-01-01T00:00:00Z"}]}'

    '       Found existing cached database file ".data/production_backup_backup-1.sql".'
    "- Discovering backup URL."

    "[ OK ] Finished database dump fetch from Quant Hosting."
  )

  export_quant_hosting_vars

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_success

  assert_file_exists ".data/db.sql"
  assert_file_contains ".data/db.sql" "cached database content"

  rm -rf .data

  popd >/dev/null
}

@test "fetch-db-quant-hosting: Use the platform variables and a base URL without the API path" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm -rf .data
  mkdir -p .data
  echo "cached database content" >.data/staging_backup_backup-1.sql

  declare -a STEPS=(
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer platform-key https://dash.example.com/api/v3/organizations/platformorg/applications/platformapp/environments/staging/backups/database?order=desc # {"backups":[{"backupId":"backup-1","status":"completed","createdAt":"2024-01-01T00:00:00Z"}]}'
    "[ OK ] Finished database dump fetch from Quant Hosting."
  )

  export QUANT_API_KEY="platform-key"
  export QUANT_ORGANIZATION="platformorg"
  export QUANT_APPLICATION="platformapp"
  export QUANT_BASE_URL="https://dash.example.com/"
  export VORTEX_FETCH_DB_ENVIRONMENT="staging"
  export VORTEX_FETCH_DB_QUANT_HOSTING_DB_DIR=".data"
  export VORTEX_FETCH_DB_QUANT_HOSTING_DB_FILE="db.sql"

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_success

  rm -rf .data

  popd >/dev/null
}

@test "fetch-db-quant-hosting: Fail on missing required values" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  unset QUANT_API_KEY QUANT_ORGANIZATION QUANT_APPLICATION

  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  assert_failure
  assert_output_contains "[FAIL] Missing required value for VORTEX_FETCH_DB_QUANT_HOSTING_API_KEY or QUANT_API_KEY."

  export VORTEX_FETCH_DB_QUANT_HOSTING_API_KEY="test-key"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  assert_failure
  assert_output_contains "[FAIL] Missing required value for VORTEX_FETCH_DB_QUANT_HOSTING_ORGANIZATION or QUANT_ORGANIZATION."

  export VORTEX_FETCH_DB_QUANT_HOSTING_ORGANIZATION="testorg"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  assert_failure
  assert_output_contains "[FAIL] Missing required value for VORTEX_FETCH_DB_QUANT_HOSTING_APPLICATION or QUANT_APPLICATION."

  popd >/dev/null
}

@test "fetch-db-quant-hosting: Fail when the backups request returns an API error" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  declare -a STEPS=(
    "[TASK] Discovering latest backup ID for production environment."
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"error":true,"message":"Unauthenticated."}'
    '[FAIL] Unable to discover latest backup ID in environment "production" of application "testapp". Check the organization, application and environment names. Quant API error: Unauthenticated.'
    "- Discovering backup URL."
  )

  export_quant_hosting_vars

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_failure

  popd >/dev/null
}

@test "fetch-db-quant-hosting: Fail when no completed backup exists" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  declare -a STEPS=(
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"backups":[{"backupId":"backup-running","status":"running","createdAt":"2024-01-03T00:00:00Z"}]}'
    '[FAIL] No completed database backups found in environment "production". Create a backup first or run with the "--fresh" option.'
  )

  export_quant_hosting_vars

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_failure

  popd >/dev/null
}

@test "fetch-db-quant-hosting: Create a fresh backup and fetch it" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm -rf .data
  mkdir -p .data

  declare -a STEPS=(
    "[INFO] Started database dump fetch from Quant Hosting."

    "[TASK] Creating new database backup for production environment."
    '@curl -s -L -X POST -H Accept: application/json -H Content-Type: application/json -H Authorization: Bearer test-key --data {"description":"vortex-fetch-db"} https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database # {"backupId":"backup-fresh","status":"running"}'
    "[ OK ] Requested a new database backup for production environment."

    "[TASK] Waiting for backup to complete."
    '@sleep 5 # 0'
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"backups":[{"backupId":"backup-fresh","status":"running","createdAt":"2024-01-03T00:00:00Z"}]}'
    "       Backup in progress (5s elapsed)..."
    '@sleep 5 # 0'
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"backups":[{"backupId":"backup-fresh","status":"completed","createdAt":"2024-01-03T00:00:00Z"}]}'
    "[ OK ] Backup completed successfully."
    "       Fresh backup will be fetched."

    "[TASK] Discovering latest backup ID for production environment."
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"backups":[{"backupId":"backup-fresh","status":"completed","createdAt":"2024-01-03T00:00:00Z"},{"backupId":"backup-old","status":"completed","createdAt":"2024-01-01T00:00:00Z"}]}'
    "[ OK ] Discovered latest backup ID backup-fresh for production environment."

    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database/backup-fresh/download # {"downloadUrl":"https://backup.example.com/fresh.sql.gz"}'
    '@curl --progress-bar -L https://backup.example.com/fresh.sql.gz -o .data/production_backup_backup-fresh.sql.download # 0 #  # echo "CREATE TABLE fresh (id INT);" | gzip > .data/production_backup_backup-fresh.sql.download'
    "@gunzip -t .data/production_backup_backup-fresh.sql.download # 0"
    "@gunzip -c .data/production_backup_backup-fresh.sql.download # 0 # CREATE TABLE fresh (id INT);"

    "[ OK ] Finished database dump fetch from Quant Hosting."
  )

  export_quant_hosting_vars
  export VORTEX_FETCH_DB_FRESH="1"
  export VORTEX_FETCH_DB_QUANT_HOSTING_BACKUP_WAIT_INTERVAL="5"
  export VORTEX_FETCH_DB_QUANT_HOSTING_BACKUP_MAX_WAIT="15"

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_success

  assert_file_exists ".data/db.sql"
  assert_file_contains ".data/db.sql" "CREATE TABLE fresh"

  rm -rf .data

  popd >/dev/null
}

@test "fetch-db-quant-hosting: Fail when the fresh backup fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  declare -a STEPS=(
    '@curl -s -L -X POST -H Accept: application/json -H Content-Type: application/json -H Authorization: Bearer test-key --data {"description":"vortex-fetch-db"} https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database # {"backupId":"backup-fresh","status":"running"}'
    "[TASK] Waiting for backup to complete."
    '@sleep 5 # 0'
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"backups":[{"backupId":"backup-fresh","status":"failed","createdAt":"2024-01-03T00:00:00Z"}]}'
    "[FAIL] Backup creation failed."
    "- Discovering latest backup ID"
  )

  export_quant_hosting_vars
  export VORTEX_FETCH_DB_FRESH="1"
  export VORTEX_FETCH_DB_QUANT_HOSTING_BACKUP_WAIT_INTERVAL="5"
  export VORTEX_FETCH_DB_QUANT_HOSTING_BACKUP_MAX_WAIT="15"

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_failure

  popd >/dev/null
}

@test "fetch-db-quant-hosting: Fail when the fresh backup times out" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  declare -a STEPS=(
    '@curl -s -L -X POST -H Accept: application/json -H Content-Type: application/json -H Authorization: Bearer test-key --data {"description":"vortex-fetch-db"} https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database # {"backupId":"backup-fresh","status":"running"}'
    '@sleep 5 # 0'
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"backups":[]}'
    "       Backup in progress (5s elapsed)..."
    '@sleep 5 # 0'
    '@curl -s -L -H Accept: application/json -H Authorization: Bearer test-key https://dashboard.quantcdn.io/api/v3/organizations/testorg/applications/testapp/environments/production/backups/database?order=desc # {"backups":[{"backupId":"backup-fresh","status":"running","createdAt":"2024-01-03T00:00:00Z"}]}'
    "       Backup in progress (10s elapsed)..."
    "[FAIL] Backup creation timed out after 10 seconds."
  )

  export_quant_hosting_vars
  export VORTEX_FETCH_DB_FRESH="1"
  export VORTEX_FETCH_DB_QUANT_HOSTING_BACKUP_WAIT_INTERVAL="5"
  export VORTEX_FETCH_DB_QUANT_HOSTING_BACKUP_MAX_WAIT="10"

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-quant-hosting
  steps_run "assert" "${mocks[@]}"

  assert_failure

  popd >/dev/null
}
