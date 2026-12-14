#!/usr/bin/env bats
#
# Unit tests for the 'vortex-fetch-db-lagoon' script.
#
# shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

@test "fetch-db-lagoon: Fetch database successfully" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Clean up any existing test files first to force full download workflow
  rm -rf .data
  mkdir -p .data

  declare -a STEPS=(
    # Assert initial message
    "[INFO] Started database dump fetch from Lagoon."

    # Mock SSH setup script call
    "[INFO] Started SSH setup."

    "- Database dump refresh requested. Will create a new dump."

    # Mock SSH command to create/check database dump on remote
    "@ssh -V # OpenSSH_10.2p1"
    "@ssh -Q kex # curve25519-sha256\nmlkem768x25519-sha256"
    "@ssh * # 0 # > Creating a database dump /tmp/db_$(date +%Y%m%d).sql."
    "[ OK ] Discovered or created a database dump on Lagoon."

    # Mock rsync download command with side effect to create database file
    "Fetching a database dump."
    '@rsync * # 0 #  # echo "CREATE TABLE test (id INT);" > .data/db.sql'
    "[ OK ] Fetched a database dump."

    # Assert final success message
    "[ OK ] Finished database dump fetch from Lagoon."
  )

  export VORTEX_FETCH_DB_LAGOON_PROJECT="testproject"
  export VORTEX_FETCH_DB_ENVIRONMENT="main"
  export VORTEX_FETCH_DB_LAGOON_DB_DIR=".data"
  export VORTEX_FETCH_DB_LAGOON_DB_FILE="db.sql"

  fixture_ssh_key_prepare
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_FETCH_DB_SSH_FILE=false

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-fetch-db-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_success

  # Verify the final database file exists and has content
  assert_file_exists ".data/db.sql"
  assert_file_contains ".data/db.sql" "CREATE TABLE test"

  # Clean up
  rm -rf .data

  popd >/dev/null
}

@test "fetch-db-lagoon: Use existing dump when available" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Clean up any existing test files first
  rm -rf .data
  mkdir -p .data

  declare -a STEPS=(
    # Assert initial message
    "[INFO] Started database dump fetch from Lagoon."

    # Mock SSH setup script call
    "[INFO] Started SSH setup."

    "- Database dump refresh requested. Will create a new dump."

    # Mock SSH command that finds existing dump
    "@ssh -V # OpenSSH_10.2p1"
    "@ssh -Q kex # curve25519-sha256\nmlkem768x25519-sha256"
    "@ssh * # 0 # > Using existing dump /tmp/db_$(date +%Y%m%d).sql."

    # Mock rsync download command with side effect to create database file
    "Fetching a database dump."
    '@rsync * # 0 #  # echo "existing database content" > .data/db.sql'

    # Assert final success message
    "[ OK ] Finished database dump fetch from Lagoon."
  )

  export VORTEX_FETCH_DB_LAGOON_PROJECT="testproject"
  export VORTEX_FETCH_DB_ENVIRONMENT="main"
  export VORTEX_FETCH_DB_LAGOON_DB_DIR=".data"
  export VORTEX_FETCH_DB_LAGOON_DB_FILE="db.sql"

  fixture_ssh_key_prepare
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_FETCH_DB_SSH_FILE=false

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_success

  # Verify the final database file exists and has content
  assert_file_exists ".data/db.sql"
  assert_file_contains ".data/db.sql" "existing database content"

  # Clean up
  rm -rf .data

  popd >/dev/null
}

@test "fetch-db-lagoon: Refresh existing dump when requested" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Clean up any existing test files first
  rm -rf .data
  mkdir -p .data

  declare -a STEPS=(
    # Assert initial message
    "[INFO] Started database dump fetch from Lagoon."

    # Mock SSH setup script call
    "[INFO] Started SSH setup."

    "Database dump refresh requested. Will create a new dump."

    # Mock SSH command that refreshes dump (removes old, creates new)
    "@ssh -V # OpenSSH_10.2p1"
    "@ssh -Q kex # curve25519-sha256\nmlkem768x25519-sha256"
    "@ssh * # 0 # Removed previously created DB dumps.\\n      > Creating a database dump /tmp/db_$(date +%Y%m%d).sql."

    # Mock rsync download command with side effect to create database file
    "Fetching a database dump."
    '@rsync * # 0 #  # echo "refreshed database content" > .data/db.sql'

    # Assert final success message
    "[ OK ] Finished database dump fetch from Lagoon."
  )

  export VORTEX_FETCH_DB_LAGOON_PROJECT="testproject"
  export VORTEX_FETCH_DB_ENVIRONMENT="main"
  export VORTEX_FETCH_DB_FRESH="1"
  export VORTEX_FETCH_DB_LAGOON_DB_DIR=".data"
  export VORTEX_FETCH_DB_LAGOON_DB_FILE="db.sql"

  fixture_ssh_key_prepare
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_FETCH_DB_SSH_FILE=false

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-fetch-db-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_success

  # Verify the final database file exists and has content
  assert_file_exists ".data/db.sql"
  assert_file_contains ".data/db.sql" "refreshed database content"

  # Clean up
  rm -rf .data

  popd >/dev/null
}

@test "fetch-db-lagoon: Disabled strict host key checking skips known_hosts" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm -rf .data
  mkdir -p .data

  declare -a STEPS=(
    "@ssh -V # OpenSSH_10.2p1"
    "@ssh -Q kex # curve25519-sha256\nmlkem768x25519-sha256"
    "@ssh * # 0 # > Creating a database dump /tmp/db_$(date +%Y%m%d).sql."
    "@rsync -e ssh -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null -o KexAlgorithms=mlkem768x25519-sha256 -o LogLevel=error -o IdentitiesOnly=yes -p 32222 testproject-main@ssh.lagoon.amazeeio.cloud:/tmp/db_$(date +%Y%m%d).sql .data/db.sql # 0 #  # echo \"CREATE TABLE test (id INT);\" > .data/db.sql"
    "[ OK ] Finished database dump fetch from Lagoon."
  )

  export VORTEX_FETCH_DB_LAGOON_PROJECT="testproject"
  export VORTEX_FETCH_DB_ENVIRONMENT="main"
  export VORTEX_FETCH_DB_LAGOON_DB_DIR=".data"
  export VORTEX_FETCH_DB_LAGOON_DB_FILE="db.sql"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1

  fixture_ssh_key_prepare
  export VORTEX_FETCH_DB_SSH_FILE=false

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-fetch-db-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_success
  assert_file_not_exists "${HOME}/.ssh/config"

  rm -rf .data

  popd >/dev/null
}

@test "fetch-db-lagoon: Failed connection explains the post-quantum key exchange requirement" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm -rf .data
  mkdir -p .data

  declare -a STEPS=(
    "@ssh -V # OpenSSH_10.2p1"
    "@ssh -Q kex # curve25519-sha256\nmlkem768x25519-sha256"
    "@ssh * # 255 # Unable to negotiate with 192.0.2.1 port 32222: no matching key exchange method found."
    "A 'no matching key exchange method found' error means that ssh.lagoon.amazeeio.cloud does not offer a post-quantum key exchange. Set VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE=1 to allow a classical handshake."
    "Unable to discover or create a database dump on Lagoon."
    "- Fetching a database dump."
    "- Finished database dump fetch from Lagoon."
  )

  export VORTEX_FETCH_DB_LAGOON_PROJECT="testproject"
  export VORTEX_FETCH_DB_ENVIRONMENT="main"
  export VORTEX_FETCH_DB_LAGOON_DB_DIR=".data"
  export VORTEX_FETCH_DB_LAGOON_DB_FILE="db.sql"

  fixture_ssh_key_prepare
  export VORTEX_FETCH_DB_SSH_FILE=false

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-fetch-db-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"

  rm -rf .data

  popd >/dev/null
}
