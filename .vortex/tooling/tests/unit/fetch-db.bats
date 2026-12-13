#!/usr/bin/env bats
##
# Unit tests for the 'vortex-fetch-db' script.
#
# shellcheck disable=SC2030,SC2031,SC2016

load ../_helper.bash

# Replaces each fetch script with a stub that names the source it serves.
stub_fetch_scripts() {
  stub_sibling "vortex-fetch-db-url" "Fetched from url."
  stub_sibling "vortex-fetch-db-ftp" "Fetched from ftp."
  stub_sibling "vortex-fetch-db-acquia" "Fetched from acquia."
  stub_sibling "vortex-fetch-db-lagoon" "Fetched from lagoon."
  stub_sibling "vortex-fetch-db-quant-hosting" "Fetched from quant_hosting."
  stub_sibling "vortex-fetch-db-container-registry" "Fetched from container_registry."
  stub_sibling "vortex-fetch-db-s3" "Fetched from s3."
}

@test "fetch-db: Fetch with URL source" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Mock the fetch-db-url.sh script by creating it
  mkdir -p .vortex/tooling/src
  cat >.vortex/tooling/src/vortex-fetch-db-url <<'EOF'
#!/usr/bin/env bash
echo "Started database dump fetch from URL."
echo "Fetching database dump file."
echo "Finished database dump fetch from URL."
EOF
  chmod +x .vortex/tooling/src/vortex-fetch-db-url

  # Mock ls command for final directory listing
  mock_ls=$(mock_command "ls")
  mock_set_output "${mock_ls}" "total 1024 -rw-r--r-- 1 user user 1048576 Jan 01 12:00 db.sql" 1

  # Mock touch command for semaphore file test
  mock_touch=$(mock_command "touch")
  mock_set_output "${mock_touch}" "" 1

  export VORTEX_FETCH_DB_SOURCE="url"
  export VORTEX_FETCH_DB_PROCEED="1"
  export VORTEX_FETCH_DB_DIR=".data"
  export VORTEX_FETCH_DB_FILE="db.sql"
  export VORTEX_FETCH_DB_SEMAPHORE=".data/.db-downloaded"

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Started database fetch."
  assert_output_contains "Started database dump fetch from URL."
  assert_output_contains "Fetching database dump file."
  assert_output_contains "Finished database dump fetch from URL."
  assert_output_contains "Finished database fetch."

  popd >/dev/null
}

@test "fetch-db: Skip when disabled and use default source" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Test skipping when VORTEX_FETCH_DB_PROCEED is not 1
  export VORTEX_FETCH_DB_PROCEED="0"
  export VORTEX_FETCH_DB_DIR=".data"
  export VORTEX_FETCH_DB_FILE="db.sql"

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Started database fetch."
  assert_output_contains "Skipped database fetch as VORTEX_FETCH_DB_PROCEED is not set to 1."

  # Test default source (should default to url/curl)
  mkdir -p .vortex/tooling/src
  cat >.vortex/tooling/src/vortex-fetch-db-url <<'EOF'
#!/usr/bin/env bash
echo "Started database dump fetch from URL."
echo "Finished database dump fetch from URL."
EOF
  chmod +x .vortex/tooling/src/vortex-fetch-db-url

  mock_ls=$(mock_command "ls")
  mock_set_output "${mock_ls}" "total 1024 -rw-r--r-- 1 user user 1048576 Jan 01 12:00 db.sql" 1

  # Unset VORTEX_FETCH_DB_SOURCE to test default
  unset VORTEX_FETCH_DB_SOURCE
  export VORTEX_FETCH_DB_PROCEED="1"

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Started database fetch."
  assert_output_contains "Started database dump fetch from URL."
  assert_output_contains "Finished database fetch."

  popd >/dev/null
}

@test "fetch-db: Container registry source skips file existence check" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Create existing database files that would normally trigger the cache check.
  mkdir -p .data
  touch .data/db.sql
  touch .data/db.tar

  # Mock the container registry sub-script.
  mkdir -p .vortex/tooling/src
  cat >.vortex/tooling/src/vortex-fetch-db-container-registry <<'EOF'
#!/usr/bin/env bash
echo "Started database data container image fetch."
echo "Finished database data container image fetch."
EOF
  chmod +x .vortex/tooling/src/vortex-fetch-db-container-registry

  mock_ls=$(mock_command "ls")
  mock_set_output "${mock_ls}" "total 0" 1

  export VORTEX_FETCH_DB_SOURCE="container_registry"
  export VORTEX_FETCH_DB_PROCEED="1"
  export VORTEX_FETCH_DB_DIR=".data"
  export VORTEX_FETCH_DB_FILE="db.sql"
  export VORTEX_FETCH_DB_FORCE=""

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Started database fetch."
  assert_output_contains "Started database data container image fetch."
  assert_output_contains "Finished database data container image fetch."
  assert_output_contains "Finished database fetch."
  assert_output_not_contains "Found existing database dump file(s)."
  assert_output_not_contains "Using existing database dump file(s)."
  assert_output_not_contains "Fetch will not proceed."

  popd >/dev/null
}

@test "fetch-db: Resolve indexed long-form variables with VORTEX_DB_INDEX" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Mock the URL sub-script.
  mkdir -p .vortex/tooling/src
  cat >.vortex/tooling/src/vortex-fetch-db-url <<'EOF'
#!/usr/bin/env bash
echo "Started database dump fetch from URL."
echo "Finished database dump fetch from URL."
EOF
  chmod +x .vortex/tooling/src/vortex-fetch-db-url

  mock_ls=$(mock_command "ls")
  mock_set_output "${mock_ls}" "total 0" 1

  # Set database index to pick up long-form indexed variables.
  export VORTEX_DB_INDEX="2"
  export VORTEX_FETCH_DB2_SOURCE="url"
  export VORTEX_FETCH_DB2_PROCEED="1"
  export VORTEX_FETCH_DB2_DIR=".data"
  export VORTEX_FETCH_DB2_FILE="db2.sql"

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Started database 2 fetch."
  assert_output_contains "Started database dump fetch from URL."
  assert_output_contains "Finished database 2 fetch."

  popd >/dev/null
}

@test "fetch-db: Resolve indexed shorthand variables with VORTEX_DB_INDEX" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Mock the URL sub-script.
  mkdir -p .vortex/tooling/src
  cat >.vortex/tooling/src/vortex-fetch-db-url <<'EOF'
#!/usr/bin/env bash
echo "Started database dump fetch from URL."
echo "Finished database dump fetch from URL."
EOF
  chmod +x .vortex/tooling/src/vortex-fetch-db-url

  mock_ls=$(mock_command "ls")
  mock_set_output "${mock_ls}" "total 0" 1

  # Set database index to pick up shorthand indexed variables.
  export VORTEX_DB_INDEX="2"
  export VORTEX_FETCH_DB2_SOURCE="url"
  export VORTEX_FETCH_DB2_PROCEED="1"
  # Use shorthand forms for DIR and FILE.
  export VORTEX_DB2_DIR=".data"
  export VORTEX_DB2_FILE="db2.sql"

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Started database 2 fetch."
  assert_output_contains "Started database dump fetch from URL."
  assert_output_contains "Finished database 2 fetch."

  popd >/dev/null
}

@test "fetch-db: Resolve indexed dir from plain VORTEX_DB_DIR fallback" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # The migration DB (index 2) has a per-index file name (db2.sql) but no
  # per-index directory, so the non-indexed VORTEX_DB_DIR must act as the base
  # directory. An existing dump placed there should be discovered.
  mkdir -p custom_data
  touch custom_data/db2.sql

  mock_ls=$(mock_command "ls")
  mock_set_output "${mock_ls}" "total 0" 1

  export VORTEX_DB_INDEX="2"
  export VORTEX_FETCH_DB2_SOURCE="url"
  export VORTEX_FETCH_DB2_PROCEED="1"
  # Set the per-index file name explicitly so the fixture name matches the
  # resolved dump file rather than relying on the fixture .env default.
  export VORTEX_FETCH_DB2_FILE="db2.sql"
  export VORTEX_DB_DIR="custom_data"

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  # The router resolved the indexed dump directory to custom_data via the
  # plain VORTEX_DB_DIR fallback and found the existing dump there.
  assert_output_contains "Found existing database dump file(s)."
  assert_output_contains "Using existing database dump file(s)."
  # The force hint must name the indexed variable that controls this fetch
  # (VORTEX_FETCH_DB2_FORCE), not the non-indexed VORTEX_FETCH_DB_FORCE.
  assert_output_contains "Remove existing database file or set VORTEX_FETCH_DB2_FORCE value to 1 to force fetch."

  popd >/dev/null
}

@test "fetch-db: Resolve indexed file name from plain VORTEX_DB_FILE fallback" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # An index with no per-index file override (unlike index 2, which the fixture
  # sets to db2.sql) must fall back to the non-indexed VORTEX_DB_FILE for the
  # dump file name. An existing dump with that name should be discovered.
  mkdir -p .data
  touch .data/custom.sql

  mock_ls=$(mock_command "ls")
  mock_set_output "${mock_ls}" "total 0" 1

  export VORTEX_DB_INDEX="3"
  export VORTEX_FETCH_DB3_SOURCE="url"
  export VORTEX_FETCH_DB3_PROCEED="1"
  export VORTEX_DB_FILE="custom.sql"

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  # The router resolved the indexed dump file name to custom.sql via the
  # plain VORTEX_DB_FILE fallback and found the existing dump.
  assert_output_contains "Found existing database dump file(s)."

  popd >/dev/null
}

@test "fetch-db: Existing database file handling" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Create actual directory and file structure to simulate existing DB
  mkdir -p .data
  touch .data/db.sql

  # Mock ls command for listing existing files
  mock_ls=$(mock_command "ls")
  mock_set_output "${mock_ls}" "total 1024 -rw-r--r-- 1 user user 1048576 Jan 01 12:00 db.sql" 2

  export VORTEX_FETCH_DB_SOURCE="url"
  export VORTEX_FETCH_DB_PROCEED="1"
  export VORTEX_FETCH_DB_DIR=".data"
  export VORTEX_FETCH_DB_FILE="db.sql"

  # Test using existing file when force is not set
  export VORTEX_FETCH_DB_FORCE=""
  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Started database fetch."
  assert_output_contains "Found existing database dump file(s)."
  assert_output_contains "Using existing database dump file(s)."
  assert_output_contains "Fetch will not proceed."
  assert_output_contains "Remove existing database file or set VORTEX_FETCH_DB_FORCE value to 1 to force fetch."

  # Test forcing download when existing file found
  mkdir -p .vortex/tooling/src
  cat >.vortex/tooling/src/vortex-fetch-db-url <<'EOF'
#!/usr/bin/env bash
echo "Started database dump fetch from URL."
echo "Finished database dump fetch from URL."
EOF
  chmod +x .vortex/tooling/src/vortex-fetch-db-url

  export VORTEX_FETCH_DB_FORCE="1"
  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Started database fetch."
  assert_output_contains "Found existing database dump file(s)."
  assert_output_contains "Will fetch a fresh copy of the database."
  assert_output_contains "Started database dump fetch from URL."
  assert_output_contains "Finished database fetch."

  popd >/dev/null
}

@test "fetch-db: Route each source to its fetch script" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_fetch_scripts

  export VORTEX_FETCH_DB_PROCEED="1"

  for db_source in url ftp acquia lagoon quant_hosting container_registry s3; do
    export VORTEX_FETCH_DB_SOURCE="${db_source}"

    run .vortex/tooling/src/vortex-fetch-db
    assert_success
    assert_output_contains "Fetched from ${db_source}."
    assert_output_contains "Finished database fetch."

    for other_source in url ftp acquia lagoon quant_hosting container_registry s3; do
      if [ "${other_source}" != "${db_source}" ]; then
        assert_output_not_contains "Fetched from ${other_source}."
      fi
    done
  done

  popd >/dev/null
}

@test "fetch-db: Fetch from the store without a push requested" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_fetch_scripts

  export VORTEX_FETCH_DB_SOURCE="lagoon"
  export VORTEX_FETCH_DB_PROCEED="1"
  unset VORTEX_PUSH_DB_PROCEED

  for db_store in ftp s3; do
    export VORTEX_FETCH_DB_STORE="${db_store}"

    run .vortex/tooling/src/vortex-fetch-db
    assert_success
    assert_output_contains "Fetching from the ${db_store} store in VORTEX_FETCH_DB_STORE."
    assert_output_contains "Fetched from ${db_store}."
    assert_output_not_contains "Fetched from lagoon."
    assert_output_not_contains "last refresh"
    assert_output_contains "Finished database fetch."
  done

  popd >/dev/null
}

@test "fetch-db: Fetch from the source to refresh the store with a push requested" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_fetch_scripts

  export VORTEX_FETCH_DB_SOURCE="lagoon"
  export VORTEX_FETCH_DB_PROCEED="1"
  export VORTEX_PUSH_DB_PROCEED="1"

  for db_store in ftp s3; do
    export VORTEX_FETCH_DB_STORE="${db_store}"

    run .vortex/tooling/src/vortex-fetch-db
    assert_success
    assert_output_contains "Fetching from the lagoon source to refresh the ${db_store} store as VORTEX_PUSH_DB_PROCEED is set to 1."
    assert_output_contains "Fetched from lagoon."
    assert_output_not_contains "Fetched from ${db_store}."
    assert_output_contains "Finished database fetch."
  done

  popd >/dev/null
}

@test "fetch-db: Fetch an indexed database from its own store" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_fetch_scripts

  export VORTEX_DB_INDEX=3
  export VORTEX_FETCH_DB3_SOURCE="url"
  export VORTEX_FETCH_DB3_STORE="s3"
  export VORTEX_FETCH_DB3_PROCEED="1"
  export VORTEX_FETCH_DB3_DIR="${BUILD_DIR}/db3"
  export VORTEX_FETCH_DB_STORE="ftp"
  unset VORTEX_PUSH_DB_PROCEED

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Fetching from the s3 store in VORTEX_FETCH_DB3_STORE."
  assert_output_contains "Fetched from s3."
  assert_output_not_contains "Fetched from ftp."
  assert_output_not_contains "Fetched from url."

  popd >/dev/null
}

@test "fetch-db: Point a fresh fetch from the store to the refresh in CI" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_fetch_scripts

  export VORTEX_FETCH_DB_SOURCE="lagoon"
  export VORTEX_FETCH_DB_STORE="ftp"
  export VORTEX_FETCH_DB_PROCEED="1"
  export VORTEX_FETCH_DB_FRESH="1"
  unset VORTEX_PUSH_DB_PROCEED

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "The ftp store holds the database from its last refresh. Run the database refresh in CI to store a fresh database first."
  assert_output_contains "Fetched from ftp."

  popd >/dev/null
}

@test "fetch-db: Fetch from the source without a store" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_fetch_scripts

  export VORTEX_FETCH_DB_SOURCE="ftp"
  export VORTEX_FETCH_DB_PROCEED="1"
  export VORTEX_PUSH_DB_PROCEED="1"
  export VORTEX_FETCH_DB_STORE=""

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_not_contains "Fetching from the"
  assert_output_contains "Fetched from ftp."

  popd >/dev/null
}

@test "fetch-db: Fail with an unsupported store" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_fetch_scripts

  export VORTEX_FETCH_DB_SOURCE="lagoon"
  export VORTEX_FETCH_DB_STORE="gdrive"
  export VORTEX_FETCH_DB_PROCEED="1"

  run .vortex/tooling/src/vortex-fetch-db
  assert_failure
  assert_output_contains '[FAIL] Unsupported database store "gdrive" in VORTEX_FETCH_DB_STORE. Use one of: ftp, s3.'
  assert_output_not_contains "Fetched from"

  popd >/dev/null
}

@test "fetch-db: Fail when the store cannot be refreshed from the source" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_fetch_scripts

  export VORTEX_FETCH_DB_STORE="ftp"
  export VORTEX_FETCH_DB_PROCEED="1"
  export VORTEX_FETCH_DB_SEMAPHORE="${BUILD_DIR}/fetch-db-fresh"

  for db_source in ftp container_registry none; do
    export VORTEX_FETCH_DB_SOURCE="${db_source}"

    run .vortex/tooling/src/vortex-fetch-db
    assert_failure
    assert_output_contains "[FAIL] The database store in VORTEX_FETCH_DB_STORE is refreshed from a database dump file, but VORTEX_FETCH_DB_SOURCE is \"${db_source}\". Set the source to another source of the dump file: url, ftp, acquia, lagoon, quant_hosting or s3."
    assert_output_not_contains "Fetched from"
    assert_output_not_contains "Finished database fetch."
    assert_file_not_exists "${BUILD_DIR}/fetch-db-fresh"
  done

  popd >/dev/null
}

@test "fetch-db: Fetch nothing with the none source" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_fetch_scripts

  export VORTEX_FETCH_DB_SOURCE="none"
  export VORTEX_FETCH_DB_PROCEED="1"
  export VORTEX_FETCH_DB_SEMAPHORE="${BUILD_DIR}/fetch-db-fresh"

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Started database fetch."
  assert_output_contains 'Skipped fetching as VORTEX_FETCH_DB_SOURCE is set to "none".'
  assert_output_not_contains "Fetched from"
  assert_output_contains "Finished database fetch."
  assert_file_exists "${BUILD_DIR}/fetch-db-fresh"

  popd >/dev/null
}

@test "fetch-db: Fail with an unsupported source" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_fetch_scripts

  export VORTEX_FETCH_DB_SOURCE="VORTEX_CONTAINER_REGISTRY"
  export VORTEX_FETCH_DB_PROCEED="1"
  export VORTEX_FETCH_DB_SEMAPHORE="${BUILD_DIR}/fetch-db-fresh"

  run .vortex/tooling/src/vortex-fetch-db
  assert_failure_status 1
  assert_output_contains "Started database fetch."
  assert_output_contains 'Unsupported database source "VORTEX_CONTAINER_REGISTRY" in VORTEX_FETCH_DB_SOURCE. Use one of: url, ftp, acquia, lagoon, quant_hosting, container_registry, s3, none.'
  assert_output_not_contains "Fetched from"
  assert_output_not_contains "Finished database fetch."
  assert_file_not_exists "${BUILD_DIR}/fetch-db-fresh"

  popd >/dev/null
}

@test "fetch-db: Fail with an unsupported source when a cached dump exists" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # An existing dump that a supported source would reuse without fetching.
  mkdir -p .data
  touch .data/db.sql

  export VORTEX_FETCH_DB_SOURCE="VORTEX_CONTAINER_REGISTRY"
  export VORTEX_FETCH_DB_PROCEED="1"
  export VORTEX_FETCH_DB_DIR=".data"
  export VORTEX_FETCH_DB_FILE="db.sql"
  export VORTEX_FETCH_DB_FORCE=""

  run .vortex/tooling/src/vortex-fetch-db
  assert_failure_status 1
  assert_output_contains 'Unsupported database source "VORTEX_CONTAINER_REGISTRY" in VORTEX_FETCH_DB_SOURCE.'
  assert_output_not_contains "Found existing database dump file(s)."
  assert_output_not_contains "Using existing database dump file(s)."

  popd >/dev/null
}

@test "fetch-db: Fail with an unsupported indexed source with VORTEX_DB_INDEX" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DB_INDEX="2"
  export VORTEX_FETCH_DB2_SOURCE="sftp"
  export VORTEX_FETCH_DB2_PROCEED="1"

  run .vortex/tooling/src/vortex-fetch-db
  assert_failure_status 1
  assert_output_contains "Started database 2 fetch."
  assert_output_contains 'Unsupported database source "sftp" in VORTEX_FETCH_DB2_SOURCE. Use one of: url, ftp, acquia, lagoon, quant_hosting, container_registry, s3, none.'
  assert_output_not_contains "Finished database 2 fetch."

  popd >/dev/null
}

@test "fetch-db: Skip when disabled without checking the source" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_FETCH_DB_SOURCE="VORTEX_CONTAINER_REGISTRY"
  export VORTEX_FETCH_DB_PROCEED="0"

  run .vortex/tooling/src/vortex-fetch-db
  assert_success
  assert_output_contains "Skipped database fetch as VORTEX_FETCH_DB_PROCEED is not set to 1."
  assert_output_not_contains "Unsupported database source"

  popd >/dev/null
}
