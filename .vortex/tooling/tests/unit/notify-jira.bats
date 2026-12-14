#!/usr/bin/env bats
##
# Unit tests for the 'vortex-notify-jira' script.
#
#shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

@test "Notify: jira" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  account_id="123456789020165700ede21g"
  assignee_account_id="987654321c20165700ede21g"
  comment_id="1234"

  # shellcheck disable=SC2034
  declare -a STEPS=(
    "Started dispatching notifications."
    "Started JIRA notification."
    "Extracting issue"
    "Found issue proj-1234."
    "Extracted issue proj-1234."
    "- Branch feature/proj-1234-some-description does not contain issue number."
    "Checking API access."
    "Creating API token"
    "@curl -s -X GET -H Authorization: Basic am9obi5kb2VAZXhhbXBsZS5jb206dG9rZW4xMjM0NQ== -H Content-Type: application/json https://example.atlassian.net/rest/api/3/myself # {\"accountId\": \"${account_id}\", \"othervar\": \"54321\"}"
    "Created API token."
    "Posting a comment."
    "@curl * # {\"id\": \"${comment_id}\", \"othervar\": \"54321\"}"
    "Posted comment with ID ${comment_id}."
    "Transitioning issue to QA"
    "Discovering transition ID for QA"
    '@curl -s -X GET -H Authorization: Basic am9obi5kb2VAZXhhbXBsZS5jb206dG9rZW4xMjM0NQ== -H Content-Type: application/json --url https://example.atlassian.net/rest/api/3/issue/proj-1234/transitions # {"expand":"transitions","transitions":[{"id":"123","name":"QA"},{"id":"456","name":"Closed"}]}'
    '@curl -s -X POST -H Authorization: Basic am9obi5kb2VAZXhhbXBsZS5jb206dG9rZW4xMjM0NQ== -H Content-Type: application/json --url https://example.atlassian.net/rest/api/3/issue/proj-1234/transitions --data { "transition": {"id": "123"}} # '
    "Transitioned issue to QA"
    "Assigning issue to jane.doe@example.com"
    "Discovering user ID for jane.doe@example.com"
    "@curl -s -X GET -H Authorization: Basic am9obi5kb2VAZXhhbXBsZS5jb206dG9rZW4xMjM0NQ== -H Content-Type: application/json --url https://example.atlassian.net/rest/api/3/user/assignable/search?query=jane.doe@example.com&issueKey=proj-1234 # [{\"accountId\": \"${assignee_account_id}\", \"othervar\": \"54321\"}, {\"accountId\": \"01987654321c20165700edeg\", \"othervar\": \"54321\"}]"
    '@curl -s -X PUT -H Authorization: Basic am9obi5kb2VAZXhhbXBsZS5jb206dG9rZW4xMjM0NQ== -H Content-Type: application/json --url https://example.atlassian.net/rest/api/3/issue/proj-1234/assignee --data { "accountId": "987654321c20165700ede21g"} # '
  )

  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="jira"
  export VORTEX_NOTIFY_JIRA_USER_EMAIL="john.doe@example.com"
  export VORTEX_NOTIFY_JIRA_ENDPOINT="https://example.atlassian.net"
  export VORTEX_NOTIFY_JIRA_TOKEN="token12345"
  export VORTEX_NOTIFY_JIRA_PROJECT="PROJ"
  export VORTEX_NOTIFY_BRANCH="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_LOGIN_URL="https://develop.testproject.com/user/login"
  export VORTEX_NOTIFY_JIRA_TRANSITION="QA"
  export VORTEX_NOTIFY_JIRA_ASSIGNEE_EMAIL="jane.doe@example.com"
  run .vortex/tooling/src/vortex-notify
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: jira, pre_deployment skip" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_NOTIFY_CHANNELS="jira"
  export VORTEX_NOTIFY_EVENT="pre_deployment"
  export VORTEX_NOTIFY_JIRA_USER_EMAIL="john.doe@example.com"
  export VORTEX_NOTIFY_JIRA_ENDPOINT="https://example.atlassian.net"
  export VORTEX_NOTIFY_JIRA_TOKEN="token12345"
  export VORTEX_NOTIFY_JIRA_PROJECT="PROJ"
  export VORTEX_NOTIFY_BRANCH="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_success

  assert_output_contains "Started dispatching notifications."
  assert_output_contains "Started JIRA notification."
  assert_output_contains "Skipped JIRA notification for pre_deployment event."
  assert_output_not_contains "Extracting issue"
  assert_output_contains "Finished dispatching notifications."

  popd >/dev/null || exit 1
}

@test "Notify: jira, missing endpoint fails before any request" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")

  export VORTEX_NOTIFY_JIRA_USER_EMAIL="john.doe@example.com"
  export VORTEX_NOTIFY_JIRA_TOKEN="token12345"
  export VORTEX_NOTIFY_JIRA_PROJECT="PROJ"
  export VORTEX_NOTIFY_JIRA_LABEL="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_JIRA_BRANCH="feature/proj-1234-some-description"
  unset VORTEX_NOTIFY_JIRA_ENDPOINT

  run .vortex/tooling/src/vortex-notify-jira
  assert_failure

  assert_output_contains "[FAIL] Missing required value for VORTEX_NOTIFY_JIRA_ENDPOINT."
  assert_output_not_contains "Started JIRA notification."
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null || exit 1
}

@test "Notify: jira, branch filter skip" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_NOTIFY_CHANNELS="jira"
  export VORTEX_NOTIFY_JIRA_USER_EMAIL="john.doe@example.com"
  export VORTEX_NOTIFY_JIRA_ENDPOINT="https://example.atlassian.net"
  export VORTEX_NOTIFY_JIRA_TOKEN="token12345"
  export VORTEX_NOTIFY_JIRA_PROJECT="PROJ"
  export VORTEX_NOTIFY_BRANCH="feature/proj-1234-test"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/proj-1234-test"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_JIRA_BRANCHES="main,develop"

  run .vortex/tooling/src/vortex-notify
  assert_success

  assert_output_contains "Started dispatching notifications."
  assert_output_contains 'Skipped JIRA notification for branch "feature/proj-1234-test".'
  assert_output_not_contains "Started JIRA notification."
  assert_output_contains "Finished dispatching notifications."

  popd >/dev/null || exit 1
}

@test "Notify: jira, branch filter with unset branch skips gracefully" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Direct invocation with branch filtering on but VORTEX_NOTIFY_BRANCH unset
  # must not trip 'set -u'. The empty branch is not in the allowlist, so the
  # notification is skipped gracefully instead of aborting.
  unset VORTEX_NOTIFY_BRANCH
  export VORTEX_NOTIFY_JIRA_BRANCHES="main,develop"

  run .vortex/tooling/src/vortex-notify-jira
  assert_success

  assert_output_contains 'Skipped JIRA notification for branch "".'
  assert_output_not_contains "unbound variable"

  popd >/dev/null || exit 1
}

@test "Notify: jira, shell injection protection" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  account_id="123456789020165700ede21g"
  comment_id="1234"

  # shellcheck disable=SC2034
  declare -a STEPS=(
    "Started dispatching notifications."
    "Started JIRA notification."
    "Extracting issue"
    "Found issue proj-1234."
    "@curl -s -X GET -H Authorization: Basic am9obi5kb2VAZXhhbXBsZS5jb206dG9rZW4xMjM0NQ== -H Content-Type: application/json https://example.atlassian.net/rest/api/3/myself # {\"accountId\": \"${account_id}\", \"othervar\": \"54321\"}"
    "@curl * # {\"id\": \"${comment_id}\", \"othervar\": \"54321\"}"
  )

  mocks="$(steps_run "setup")"

  # Attempt shell injection through project name with PHP code that would create a file
  export VORTEX_NOTIFY_CHANNELS="jira"
  export VORTEX_NOTIFY_JIRA_USER_EMAIL="john.doe@example.com"
  export VORTEX_NOTIFY_JIRA_ENDPOINT="https://example.atlassian.net"
  export VORTEX_NOTIFY_JIRA_TOKEN="token12345"
  export VORTEX_NOTIFY_JIRA_PROJECT="test'); file_put_contents('/tmp/injected_jira_test', 'HACKED'); //"
  export VORTEX_NOTIFY_BRANCH="feature/proj-1234-test"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/proj-1234-test"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://example.com"

  # Ensure test file doesn't exist before
  rm -f /tmp/injected_jira_test

  run .vortex/tooling/src/vortex-notify
  assert_success

  # Verify the injection file was NOT created (injection did not execute)
  assert_file_not_exists "/tmp/injected_jira_test"

  # Verify the malicious string is treated as literal text
  assert_output_contains "test'); file_put_contents('/tmp/injected_jira_test', 'HACKED'); //"

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: jira, custom message template replaces the default comment" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  # Call 1: authentication check returns an account ID of the expected length.
  mock_set_output "${mock_curl}" '{"accountId": "123456789020165700ede21g"}' 1
  # Call 2: comment creation returns a numeric comment ID.
  mock_set_output "${mock_curl}" '{"id": "1234"}' 2

  export VORTEX_NOTIFY_CHANNELS="jira"
  export VORTEX_NOTIFY_JIRA_USER_EMAIL="john.doe@example.com"
  export VORTEX_NOTIFY_JIRA_ENDPOINT="https://example.atlassian.net"
  export VORTEX_NOTIFY_JIRA_TOKEN="token12345"
  export VORTEX_NOTIFY_JIRA_PROJECT="PROJ"
  export VORTEX_NOTIFY_BRANCH="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_LOGIN_URL="https://develop.testproject.com/user/login"
  export VORTEX_NOTIFY_JIRA_MESSAGE="Deployed %project% %label%
at %timestamp% to %environment_url%
Login: %login_url%"

  run .vortex/tooling/src/vortex-notify
  assert_success

  run mock_get_call_args "${mock_curl}" 2

  # Every token is replaced with its value.
  assert_output_contains "Deployed PROJ feature/proj-1234-some-description"
  assert_output_contains "https://develop.testproject.com"
  assert_output_contains "https://develop.testproject.com/user/login"
  assert_output_not_contains "%project%"
  assert_output_not_contains "%label%"
  assert_output_not_contains "%environment_url%"
  assert_output_not_contains "%login_url%"

  # The timestamp token is replaced with a rendered date rather than dropped.
  assert_output_matches "at [0-9]{2}/[0-9]{2}/[0-9]{4} [0-9]{2}:[0-9]{2}:[0-9]{2} "
  assert_output_not_contains "%timestamp%"

  # Each newline becomes an ADF hardBreak node.
  assert_output_contains "hardBreak"

  # The default body is not used when a template is configured.
  assert_output_not_contains "This is an automated message"

  popd >/dev/null || exit 1
}

@test "Notify: jira, deployment log included in comment" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  # Call 1: authentication check returns an account ID of the expected length.
  mock_set_output "${mock_curl}" '{"accountId": "123456789020165700ede21g"}' 1
  # Call 2: comment creation returns a numeric comment ID.
  mock_set_output "${mock_curl}" '{"id": "1234"}' 2

  mkdir -p "${BATS_TEST_TMPDIR}/logs"
  printf 'JIRA log line one\nJIRA log line two\n' >"${BATS_TEST_TMPDIR}/logs/provision.log"

  export VORTEX_NOTIFY_CHANNELS="jira"
  export VORTEX_NOTIFY_JIRA_USER_EMAIL="john.doe@example.com"
  export VORTEX_NOTIFY_JIRA_ENDPOINT="https://example.atlassian.net"
  export VORTEX_NOTIFY_JIRA_TOKEN="token12345"
  export VORTEX_NOTIFY_JIRA_PROJECT="PROJ"
  export VORTEX_NOTIFY_BRANCH="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_LOGIN_URL="https://develop.testproject.com/user/login"
  export VORTEX_NOTIFY_LOG=1
  export VORTEX_NOTIFY_JIRA_LOG=1
  export VORTEX_NOTIFY_LOG_DIR="${BATS_TEST_TMPDIR}/logs"

  run .vortex/tooling/src/vortex-notify
  assert_success

  # The whole log is added to the comment as an ADF code block.
  run mock_get_call_args "${mock_curl}" 2
  assert_output_contains "JIRA log line one"
  assert_output_contains "JIRA log line two"

  popd >/dev/null || exit 1
}

@test "Notify: jira, transition lookup with a non-JSON response" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" '{"accountId": "123456789020165700ede21g"}' 1
  mock_set_output "${mock_curl}" '{"id": "1234"}' 2
  mock_set_output "${mock_curl}" 'Bad Gateway' 3

  export VORTEX_NOTIFY_CHANNELS="jira"
  export VORTEX_NOTIFY_JIRA_USER_EMAIL="john.doe@example.com"
  export VORTEX_NOTIFY_JIRA_ENDPOINT="https://example.atlassian.net"
  export VORTEX_NOTIFY_JIRA_TOKEN="token12345"
  export VORTEX_NOTIFY_JIRA_PROJECT="PROJ"
  export VORTEX_NOTIFY_BRANCH="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_LOGIN_URL="https://develop.testproject.com/user/login"
  export VORTEX_NOTIFY_JIRA_TRANSITION="QA"
  export VORTEX_NOTIFY_JIRA_ASSIGNEE_EMAIL=""

  run .vortex/tooling/src/vortex-notify
  assert_failure

  assert_output_contains "Unable to retrieve transition ID."
  assert_output_not_contains "Fatal error"
  assert_output_not_contains "Transitioned issue to QA"
  assert_equal "3" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null || exit 1
}

@test "Notify: jira, assignee lookup with a non-JSON response" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" '{"accountId": "123456789020165700ede21g"}' 1
  mock_set_output "${mock_curl}" '{"id": "1234"}' 2
  mock_set_output "${mock_curl}" 'Bad Gateway' 3

  export VORTEX_NOTIFY_CHANNELS="jira"
  export VORTEX_NOTIFY_JIRA_USER_EMAIL="john.doe@example.com"
  export VORTEX_NOTIFY_JIRA_ENDPOINT="https://example.atlassian.net"
  export VORTEX_NOTIFY_JIRA_TOKEN="token12345"
  export VORTEX_NOTIFY_JIRA_PROJECT="PROJ"
  export VORTEX_NOTIFY_BRANCH="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/proj-1234-some-description"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_LOGIN_URL="https://develop.testproject.com/user/login"
  export VORTEX_NOTIFY_JIRA_TRANSITION=""
  export VORTEX_NOTIFY_JIRA_ASSIGNEE_EMAIL="jane.doe@example.com"

  run .vortex/tooling/src/vortex-notify
  assert_failure

  assert_output_contains "Unable to retrieve assignee account ID."
  assert_output_not_contains "Fatal error"
  assert_output_not_contains "Assigned issue to jane.doe@example.com"

  # The assignee update must not be sent with an invalid account ID.
  assert_equal "3" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null || exit 1
}
