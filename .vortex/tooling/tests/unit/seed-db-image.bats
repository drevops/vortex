#!/usr/bin/env bats
##
# Unit tests for the 'vortex-seed-db-image' script.
#
# shellcheck disable=SC2030,SC2031

load ../_helper.bash

# Replaces a seed script with a stub that prints a marker, its arguments and
# the variables it receives, writes a file to its structure directory, then
# exits with the given code.
stub_seed_script() {
  local file="${1}"
  local marker="${2}"
  local code="${3:-0}"

  mkdir -p "$(dirname "${file}")"
  cat >"${file}" <<EOF
echo "${marker} \${*} BASE_IMAGE=\${BASE_IMAGE:-}"
echo "LOG_DIR=\${LOG_DIR} TMP_STRUCTURE_DIR=\${TMP_STRUCTURE_DIR} TMP_SANITIZED_DB_FILE=\${TMP_SANITIZED_DB_FILE}"
mkdir -p "\${TMP_STRUCTURE_DIR}"
touch "\${TMP_STRUCTURE_DIR}/ibdata1"
exit ${code}
EOF
}

stub_vendored_seed_scripts() {
  stub_seed_script ".vortex/tooling/vendored/database-data-images/seed.mysql.sh" "SEED_MYSQL"
  stub_seed_script ".vortex/tooling/vendored/database-data-images/seed.mariadb.sh" "SEED_MARIADB"
}

@test "seed-db-image: Seeds with the vendored MySQL script for the database image in the Dockerfile" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_vendored_seed_scripts
  export BASE_IMAGE="ghcr.io/drevops/db-data-mysql-8.4:latest"

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_success
  assert_output_contains "[INFO] Started database image seeding."
  assert_output_contains "Using the vendored seed script seed.mysql.sh for the database image uselagoon/mysql-8.4:"
  assert_output_contains "SEED_MYSQL .data/db.sql myorg/db:latest BASE_IMAGE=ghcr.io/drevops/db-data-mysql-8.4:latest"
  assert_output_contains "LOG_DIR=./.artifacts/seed-db-image/logs TMP_STRUCTURE_DIR=./.artifacts/seed-db-image/structure TMP_SANITIZED_DB_FILE=./.artifacts/seed-db-image/sanitized.sql"
  assert_output_not_contains "SEED_MARIADB"
  assert_output_contains "[ OK ] Finished database image seeding."
  assert_dir_not_exists ".artifacts/seed-db-image/structure"

  popd >/dev/null
}

@test "seed-db-image: Passes the working directory and the seed script variables through" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_vendored_seed_scripts
  export VORTEX_SEED_DB_IMAGE_DIR="./.data/seed"
  export LOG_DIR="./.logs/seed"

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_success
  assert_output_contains "LOG_DIR=./.logs/seed TMP_STRUCTURE_DIR=./.data/seed/structure TMP_SANITIZED_DB_FILE=./.data/seed/sanitized.sql"
  assert_dir_not_exists ".data/seed/structure"

  popd >/dev/null
}

@test "seed-db-image: Seeds with the vendored MariaDB script for a MariaDB image in the Dockerfile" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_vendored_seed_scripts
  sed -i.bak -e 's|^ARG IMAGE=.*|ARG IMAGE=uselagoon/mariadb-10.11:26.12.1|' .docker/database.dockerfile

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_success
  assert_output_contains "Using the vendored seed script seed.mariadb.sh for the database image uselagoon/mariadb-10.11:26.12.1."
  assert_output_contains "SEED_MARIADB .data/db.sql myorg/db:latest"
  assert_output_not_contains "SEED_MYSQL"
  assert_output_contains "[ OK ] Finished database image seeding."

  popd >/dev/null
}

@test "seed-db-image: Seeds with the vendored script for the database image in the variable" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_vendored_seed_scripts
  export VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE="registry.example.com/myorg/mariadb-11.4:1.0.0"

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_success
  assert_output_contains "Using the vendored seed script seed.mariadb.sh for the database image registry.example.com/myorg/mariadb-11.4:1.0.0."
  assert_output_contains "SEED_MARIADB .data/db.sql myorg/db:latest"
  assert_output_not_contains "SEED_MYSQL"

  popd >/dev/null
}

@test "seed-db-image: Runs the project seed script instead of the vendored one" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_vendored_seed_scripts
  stub_seed_script "scripts/seed-db-image.sh" "SEED_PROJECT"
  # The project script runs without the database image being resolved.
  export VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE="postgres:16"
  export BASE_IMAGE="myorg/base:1.0.0"

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_success
  assert_output_contains "Using the project seed script ./scripts/seed-db-image.sh."
  assert_output_contains "SEED_PROJECT .data/db.sql myorg/db:latest BASE_IMAGE=myorg/base:1.0.0"
  assert_output_not_contains "SEED_MYSQL"
  assert_output_not_contains "SEED_MARIADB"
  assert_output_contains "[ OK ] Finished database image seeding."

  popd >/dev/null
}

@test "seed-db-image: Runs the project seed script from the variable" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_vendored_seed_scripts
  stub_seed_script "scripts/custom-seed.sh" "SEED_CUSTOM"
  export VORTEX_SEED_DB_IMAGE_SCRIPT="./scripts/custom-seed.sh"

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_success
  assert_output_contains "Using the project seed script ./scripts/custom-seed.sh."
  assert_output_contains "SEED_CUSTOM .data/db.sql myorg/db:latest"
  assert_output_not_contains "SEED_MYSQL"

  popd >/dev/null
}

@test "seed-db-image: Fails for a database image that is not MySQL or MariaDB" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_vendored_seed_scripts
  export VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE="postgres:16"

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_failure
  assert_output_contains "[FAIL] Unable to choose a seed script for the database image postgres:16. Use a 'mysql' or 'mariadb' image, or add ./scripts/seed-db-image.sh."
  assert_output_not_contains "SEED_MYSQL"
  assert_output_not_contains "SEED_MARIADB"

  popd >/dev/null
}

@test "seed-db-image: Matches the image name and not the registry host" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_vendored_seed_scripts
  export VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE="mysql.example.com/myorg/postgres:16"

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_failure
  assert_output_contains "[FAIL] Unable to choose a seed script for the database image mysql.example.com/myorg/postgres:16."
  assert_output_not_contains "SEED_MYSQL"

  popd >/dev/null
}

@test "seed-db-image: Fails without a database image" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_vendored_seed_scripts
  rm -f .docker/database.dockerfile

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_failure
  assert_output_contains "[FAIL] Unable to find the database image. Set VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE to the image of the database service."
  assert_output_not_contains "SEED_MYSQL"

  popd >/dev/null
}

@test "seed-db-image: Fails when the vendored seed script is missing" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm -f .vortex/tooling/vendored/database-data-images/seed.mysql.sh

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_failure
  assert_output_contains "[FAIL] The vendored seed script .vortex/tooling/src/../vendored/database-data-images/seed.mysql.sh does not exist."

  popd >/dev/null
}

@test "seed-db-image: Fails when the seed script fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_seed_script ".vortex/tooling/vendored/database-data-images/seed.mysql.sh" "SEED_MYSQL" 3

  run .vortex/tooling/src/vortex-seed-db-image .data/db.sql myorg/db:latest
  assert_failure_status 3
  assert_output_contains "SEED_MYSQL .data/db.sql myorg/db:latest"
  assert_output_contains "[FAIL] The seed script .vortex/tooling/src/../vendored/database-data-images/seed.mysql.sh failed."
  assert_output_not_contains "Finished database image seeding."
  assert_dir_not_exists ".artifacts/seed-db-image/structure"

  popd >/dev/null
}
