#!/usr/bin/env bats
##
# Unit tests for the 'vortex-notify-webhook' script.
#
#shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

@test "Notify: webhook" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" "200" 1

  export VORTEX_NOTIFY_CHANNELS="webhook"
  export VORTEX_NOTIFY_PROJECT="testproject"
  export VORTEX_NOTIFY_BRANCH="develop"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="develop"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"

  export VORTEX_NOTIFY_WEBHOOK_URL="https://example-webhook-url.com"
  export VORTEX_NOTIFY_WEBHOOK_METHOD="POST"
  export VORTEX_NOTIFY_WEBHOOK_HEADERS="Content-type: application/json|Authorization: Bearer API_KEY"
  export VORTEX_NOTIFY_WEBHOOK_PAYLOAD='{"channel": "Test channel 1", "message": "Test channel 1 message"}'

  run .vortex/tooling/src/vortex-notify
  assert_success

  assert_output_contains "Started dispatching notifications."

  assert_output_contains "Started webhook notification."
  assert_output_contains "Headers            : Content-type, Authorization"
  assert_output_not_contains "API_KEY"

  assert_output_contains "Finished webhook notification."

  assert_output_contains "Finished dispatching notifications."

  popd >/dev/null || exit 1
}

@test "Notify: webhook, failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" "400" 1

  export VORTEX_NOTIFY_CHANNELS="webhook"
  export VORTEX_NOTIFY_PROJECT="testproject"
  export VORTEX_NOTIFY_BRANCH="develop"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="develop"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"

  export VORTEX_NOTIFY_WEBHOOK_URL="https://user:SECRET_PASS@example-webhook-url.com/hooks/SECRET_PATH?token=SECRET_QUERY"
  export VORTEX_NOTIFY_WEBHOOK_METHOD="POST"
  export VORTEX_NOTIFY_WEBHOOK_HEADERS="Content-type: application/json|Authorization: Bearer API_KEY"
  export VORTEX_NOTIFY_WEBHOOK_PAYLOAD='{"channel": "Test channel 1", "message": "Test channel 1 message"}'

  run .vortex/tooling/src/vortex-notify
  assert_failure
  assert_output_contains "Unable to send notification to webhook https://example-webhook-url.com/***."
  assert_output_not_contains "SECRET_PATH"
  assert_output_not_contains "SECRET_PASS"
  assert_output_not_contains "SECRET_QUERY"
  assert_output_not_contains "API_KEY"

  popd >/dev/null || exit 1
}

@test "Notify: webhook, failure with a URL without a scheme" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" "400" 1

  export VORTEX_NOTIFY_CHANNELS="webhook"
  export VORTEX_NOTIFY_PROJECT="testproject"
  export VORTEX_NOTIFY_BRANCH="develop"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="develop"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"

  export VORTEX_NOTIFY_WEBHOOK_URL="example-webhook-url.com/hooks/SECRET_PATH?token=SECRET_QUERY"
  export VORTEX_NOTIFY_WEBHOOK_METHOD="POST"
  export VORTEX_NOTIFY_WEBHOOK_PAYLOAD='{"channel": "Test channel 1", "message": "Test channel 1 message"}'

  run .vortex/tooling/src/vortex-notify
  assert_failure
  assert_output_contains "Webhook URL        : ***/***"
  assert_output_contains "Unable to send notification to webhook ***/***."
  assert_output_not_contains "SECRET_PATH"
  assert_output_not_contains "SECRET_QUERY"

  popd >/dev/null || exit 1
}

@test "Notify: webhook, failure with a URL without a host" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" "400" 1

  export VORTEX_NOTIFY_CHANNELS="webhook"
  export VORTEX_NOTIFY_PROJECT="testproject"
  export VORTEX_NOTIFY_BRANCH="develop"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="develop"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"

  export VORTEX_NOTIFY_WEBHOOK_URL="https://alice:SECRET_PASS@/hooks/SECRET_PATH"
  export VORTEX_NOTIFY_WEBHOOK_METHOD="POST"
  export VORTEX_NOTIFY_WEBHOOK_PAYLOAD='{"channel": "Test channel 1", "message": "Test channel 1 message"}'

  run .vortex/tooling/src/vortex-notify
  assert_failure
  assert_output_contains "Unable to send notification to webhook ***/***."
  assert_output_not_contains "SECRET_PASS"
  assert_output_not_contains "SECRET_PATH"

  popd >/dev/null || exit 1
}

@test "Notify: webhook, failure with a slash in the URL userinfo" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" "400" 1

  export VORTEX_NOTIFY_CHANNELS="webhook"
  export VORTEX_NOTIFY_PROJECT="testproject"
  export VORTEX_NOTIFY_BRANCH="develop"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="develop"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"

  export VORTEX_NOTIFY_WEBHOOK_URL="https://alice:SECRET_PASS/rest@example.com/hooks/SECRET_PATH"
  export VORTEX_NOTIFY_WEBHOOK_METHOD="POST"
  export VORTEX_NOTIFY_WEBHOOK_PAYLOAD='{"channel": "Test channel 1", "message": "Test channel 1 message"}'

  run .vortex/tooling/src/vortex-notify
  assert_failure
  assert_output_contains "Unable to send notification to webhook ***/***."
  assert_output_not_contains "SECRET_PASS"
  assert_output_not_contains "SECRET_PATH"

  popd >/dev/null || exit 1
}

@test "Notify: webhook, pre_deployment skip" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_NOTIFY_CHANNELS="webhook"
  export VORTEX_NOTIFY_EVENT="pre_deployment"
  export VORTEX_NOTIFY_PROJECT="testproject"
  export VORTEX_NOTIFY_BRANCH="develop"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="develop"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_WEBHOOK_URL="https://example-webhook-url.com"
  export VORTEX_NOTIFY_WEBHOOK_METHOD="POST"
  export VORTEX_NOTIFY_WEBHOOK_HEADERS="Content-type: application/json|Authorization: Bearer API_KEY"
  export VORTEX_NOTIFY_WEBHOOK_PAYLOAD='{"channel": "Test channel 1", "message": "Test channel 1 message"}'
  run .vortex/tooling/src/vortex-notify
  assert_success

  assert_output_contains "Started dispatching notifications."
  assert_output_contains "Started webhook notification."
  assert_output_contains "Skipped webhook notification for pre_deployment event."
  assert_output_contains "Finished dispatching notifications."

  popd >/dev/null || exit 1
}

@test "Notify: webhook, branch filter skip" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_NOTIFY_CHANNELS="webhook"
  export VORTEX_NOTIFY_PROJECT="testproject"
  export VORTEX_NOTIFY_BRANCH="feature/test"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/test"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_WEBHOOK_URL="https://example-webhook-url.com"
  export VORTEX_NOTIFY_WEBHOOK_METHOD="POST"
  export VORTEX_NOTIFY_WEBHOOK_HEADERS="Content-type: application/json"
  export VORTEX_NOTIFY_WEBHOOK_BRANCHES="main,develop"

  run .vortex/tooling/src/vortex-notify
  assert_success

  assert_output_contains "Started dispatching notifications."
  assert_output_contains 'Skipped webhook notification for branch "feature/test".'
  assert_output_not_contains "Started webhook notification."
  assert_output_contains "Finished dispatching notifications."

  popd >/dev/null || exit 1
}

@test "Notify: webhook, branch filter with unset branch skips gracefully" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Direct invocation with branch filtering on but VORTEX_NOTIFY_BRANCH unset
  # must not trip 'set -u'. The empty branch is not in the allowlist, so the
  # notification is skipped gracefully instead of aborting.
  unset VORTEX_NOTIFY_BRANCH
  export VORTEX_NOTIFY_WEBHOOK_BRANCHES="main,develop"

  run .vortex/tooling/src/vortex-notify-webhook
  assert_success

  assert_output_contains 'Skipped webhook notification for branch "".'
  assert_output_not_contains "unbound variable"

  popd >/dev/null || exit 1
}

@test "Notify: webhook, shell injection protection" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" "200" 1

  # Attempt shell injection through project name with PHP code that would create a file
  export VORTEX_NOTIFY_CHANNELS="webhook"
  export VORTEX_NOTIFY_WEBHOOK_URL="https://example.com/webhook"
  export VORTEX_NOTIFY_PROJECT="test'); file_put_contents('/tmp/injected_webhook_test', 'HACKED'); //"
  export VORTEX_NOTIFY_BRANCH="develop"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="develop"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://example.com"

  # Ensure test file doesn't exist before
  rm -f /tmp/injected_webhook_test

  run .vortex/tooling/src/vortex-notify
  assert_success

  # Verify the injection file was NOT created (injection did not execute)
  assert_file_not_exists "/tmp/injected_webhook_test"

  # Verify the malicious string is treated as literal text in the payload
  assert_output_contains "test'); file_put_contents('/tmp/injected_webhook_test', 'HACKED'); //"

  popd >/dev/null || exit 1
}

@test "Notify: webhook, deployment log included in payload" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" "200" 1

  mkdir -p "${BATS_TEST_TMPDIR}/logs"
  printf 'WEBHOOK log line one\nWEBHOOK log line two\n' >"${BATS_TEST_TMPDIR}/logs/provision.log"

  export VORTEX_NOTIFY_CHANNELS="webhook"
  export VORTEX_NOTIFY_PROJECT="testproject"
  export VORTEX_NOTIFY_BRANCH="develop"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="develop"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_WEBHOOK_URL="https://example-webhook-url.com"
  export VORTEX_NOTIFY_LOG=1
  export VORTEX_NOTIFY_WEBHOOK_LOG=1
  export VORTEX_NOTIFY_LOG_DIR="${BATS_TEST_TMPDIR}/logs"

  run .vortex/tooling/src/vortex-notify
  assert_success

  # The whole log is JSON-escaped into the default payload's message.
  run mock_get_call_args "${mock_curl}" 1
  assert_output_contains "WEBHOOK log line one"
  assert_output_contains "WEBHOOK log line two"

  popd >/dev/null || exit 1
}

@test "Notify: webhook, deployment log token in custom payload" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" "200" 1

  mkdir -p "${BATS_TEST_TMPDIR}/logs"
  printf 'CUSTOM webhook log line one\nCUSTOM webhook log line two\n' >"${BATS_TEST_TMPDIR}/logs/provision.log"

  export VORTEX_NOTIFY_CHANNELS="webhook"
  export VORTEX_NOTIFY_PROJECT="testproject"
  export VORTEX_NOTIFY_BRANCH="develop"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="develop"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_WEBHOOK_URL="https://example-webhook-url.com"
  export VORTEX_NOTIFY_WEBHOOK_PAYLOAD='{"log": "%deployment_log%"}'
  export VORTEX_NOTIFY_LOG=1
  export VORTEX_NOTIFY_WEBHOOK_LOG=1
  export VORTEX_NOTIFY_LOG_DIR="${BATS_TEST_TMPDIR}/logs"

  run .vortex/tooling/src/vortex-notify
  assert_success

  run mock_get_call_args "${mock_curl}" 1
  # Both log lines are substituted into the custom payload...
  assert_output_contains "CUSTOM webhook log line one"
  assert_output_contains "CUSTOM webhook log line two"
  # ...and the token is fully replaced, not left literal.
  assert_output_not_contains "%deployment_log%"

  popd >/dev/null || exit 1
}
