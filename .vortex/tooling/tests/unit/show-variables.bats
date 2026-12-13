#!/usr/bin/env bats
##
# Unit tests for the 'vortex-show-variables' script.
#
# shellcheck disable=SC2030,SC2031

load ../_helper.bash

@test "show-variables: shows exported Vortex variables" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_TEST_PLAIN="plain value"
  export OTHER_TEST_PLAIN="other value"

  run .vortex/tooling/src/vortex-show-variables
  assert_success
  assert_output_contains "Vortex variables:"
  assert_output_contains "VORTEX_TEST_PLAIN=plain value"
  assert_output_not_contains "OTHER_TEST_PLAIN"

  popd >/dev/null
}

@test "show-variables: shows variables loaded from .env" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  echo "VORTEX_TEST_FROM_DOTENV='from dotenv'" >>.env

  run .vortex/tooling/src/vortex-show-variables
  assert_success
  assert_output_contains "VORTEX_TEST_FROM_DOTENV=from dotenv"

  popd >/dev/null
}

@test "show-variables: sorts variables by name" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_TEST_ZZZ="last"
  export VORTEX_TEST_AAA="first"

  run .vortex/tooling/src/vortex-show-variables
  assert_success
  [[ ${output} == *"VORTEX_TEST_AAA=first"*"VORTEX_TEST_ZZZ=last"* ]]

  popd >/dev/null
}

@test "show-variables: redacts values of variables with secret names" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_TEST_DB_PASS="secret-pass"
  export VORTEX_TEST_PASSWORD="secret-password"
  export VORTEX_TEST_SECRET="secret-secret"
  export VORTEX_TEST_API_TOKEN="secret-token"
  export VORTEX_TEST_KEY="secret-key"
  export VORTEX_TEST_SSH_KEY_FILE="secret-key-file"
  export VORTEX_TEST_AUTH="secret-auth"
  export VORTEX_TEST_WEBHOOK_URL="secret-webhook"
  export VORTEX_FETCH_DB_TEST_URL="secret-fetch-url"

  run .vortex/tooling/src/vortex-show-variables
  assert_success
  assert_output_contains "VORTEX_TEST_DB_PASS=[redacted]"
  assert_output_contains "VORTEX_TEST_PASSWORD=[redacted]"
  assert_output_contains "VORTEX_TEST_SECRET=[redacted]"
  assert_output_contains "VORTEX_TEST_API_TOKEN=[redacted]"
  assert_output_contains "VORTEX_TEST_KEY=[redacted]"
  assert_output_contains "VORTEX_TEST_SSH_KEY_FILE=[redacted]"
  assert_output_contains "VORTEX_TEST_AUTH=[redacted]"
  assert_output_contains "VORTEX_TEST_WEBHOOK_URL=[redacted]"
  assert_output_contains "VORTEX_FETCH_DB_TEST_URL=[redacted]"
  assert_output_not_contains "secret-"

  popd >/dev/null
}

@test "show-variables: redacts credentials in URLs" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_TEST_SINGLE_URL="https://user:secret-url@example.com/path"
  export VORTEX_TEST_MULTIPLE_URLS="ftp://user:secret-first@one.example.com,sftp://secret-second@two.example.com/file"
  export VORTEX_TEST_SCHEME_RELATIVE_URL="//user:secret-relative@example.com/path"
  export VORTEX_TEST_PLAIN_URL="https://example.com/user@domain"
  export VORTEX_TEST_QUERY_URL="https://example.com?contact=user@example.org"
  export VORTEX_TEST_FRAGMENT_URL="https://example.com#user@example.org"

  run .vortex/tooling/src/vortex-show-variables
  assert_success
  assert_output_contains "VORTEX_TEST_SINGLE_URL=https://[redacted]@example.com/path"
  assert_output_contains "VORTEX_TEST_SCHEME_RELATIVE_URL=//[redacted]@example.com/path"
  assert_output_contains "VORTEX_TEST_MULTIPLE_URLS=ftp://[redacted]@one.example.com,sftp://[redacted]@two.example.com/file"
  assert_output_contains "VORTEX_TEST_PLAIN_URL=https://example.com/user@domain"
  assert_output_contains "VORTEX_TEST_QUERY_URL=https://example.com?contact=user@example.org"
  assert_output_contains "VORTEX_TEST_FRAGMENT_URL=https://example.com#user@example.org"
  assert_output_not_contains "secret-"

  popd >/dev/null
}

@test "show-variables: redacts every line of a multi-line secret" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_TEST_PRIVATE_KEY="secret-line-1
VORTEX_TEST_INJECTED=secret-line-2"

  run .vortex/tooling/src/vortex-show-variables
  assert_success
  assert_output_contains "VORTEX_TEST_PRIVATE_KEY=[redacted]"
  assert_output_not_contains "VORTEX_TEST_INJECTED"
  assert_output_not_contains "secret-"

  popd >/dev/null
}

@test "show-variables: does not trace secret values in debug mode" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1
  export VORTEX_TEST_DB_PASS="secret-pass"
  export VORTEX_TEST_URL="https://user:secret-url@example.com"

  run .vortex/tooling/src/vortex-show-variables
  assert_success
  assert_output_contains "VORTEX_TEST_DB_PASS=[redacted]"
  assert_output_contains "VORTEX_TEST_URL=https://[redacted]@example.com"
  assert_output_not_contains "secret-"

  popd >/dev/null
}
