#!/usr/bin/env bats
##
# Unit tests for the 'vortex-provision-sanitize-db' script.
#
# The full sanitization flow is covered by 'provision.bats'; this file covers
# how the replacement password is chosen.
#
#shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

# Drops the sanitization variables inherited from the shell running the suite,
# pins the email over the fixture '.env' value, and points the additional SQL
# file at a path that does not exist, so each test lists every 'drush' call
# the script makes.
isolate_sanitize_vars() {
  unset VORTEX_PROVISION_SANITIZE_DB_PASSWORD
  export VORTEX_PROVISION_SANITIZE_DB_EMAIL="user+%uid@localhost"
  unset VORTEX_PROVISION_SANITIZE_DB_REPLACE_USERNAME_WITH_EMAIL
  unset DRUPAL_ADMIN_EMAIL
  export VORTEX_PROVISION_SANITIZE_DB_ADDITIONAL_FILE="./scripts/sanitize-missing.sql"
  # Avoid 'tput' in the output helpers, which the sandbox does not allow.
  export TERM="dumb"
}

@test "provision-sanitize-db: Generates the password with openssl when none is set" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  isolate_sanitize_vars
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@openssl rand -hex 16 # 0 # 0123456789abcdef0123456789abcdef"
    "@drush -y sql:sanitize --sanitize-password=0123456789abcdef0123456789abcdef --sanitize-email=user+%uid@localhost"
    "@drush -y sql:query UPDATE \`users_field_data\` SET mail = '', name = '' WHERE uid = '0';"
    "@drush -y sql:query UPDATE \`users_field_data\` SET name = '' WHERE uid = '0';"
    "Sanitized database using drush sql:sanitize."
    "Reset user 0 username and email."
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-provision-sanitize-db"
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "provision-sanitize-db: Uses the provided password without calling openssl" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  isolate_sanitize_vars
  export VORTEX_PROVISION_SANITIZE_DB_PASSWORD="provided-password"
  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y sql:sanitize --sanitize-password=provided-password --sanitize-email=user+%uid@localhost"
    "@drush -y sql:query UPDATE \`users_field_data\` SET mail = '', name = '' WHERE uid = '0';"
    "@drush -y sql:query UPDATE \`users_field_data\` SET name = '' WHERE uid = '0';"
    "Sanitized database using drush sql:sanitize."
  )

  mocks="$(steps_run "setup")"
  mock_openssl="$(mock_command "openssl")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-provision-sanitize-db"
  assert_success
  steps_run "assert" "${mocks[@]}"

  assert_equal "0" "$(mock_get_call_num "${mock_openssl}")"

  popd >/dev/null || exit 1
}

@test "provision-sanitize-db: Fails when openssl is not available and no password is set" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  isolate_sanitize_vars
  create_global_command_wrapper "vendor/bin/drush"
  mock_drush="$(mock_command "drush")"

  # The sandbox hides every command that is neither mocked nor allowed,
  # 'openssl' included.
  mock_sandbox_enable
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-provision-sanitize-db"
  mock_sandbox_disable

  assert_failure
  assert_output_contains "Command openssl is not available. Set VORTEX_PROVISION_SANITIZE_DB_PASSWORD to skip generating a password."
  assert_equal "0" "$(mock_get_call_num "${mock_drush}")"

  popd >/dev/null || exit 1
}
