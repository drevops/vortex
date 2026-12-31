#!/usr/bin/env bats
##
# Unit tests for the 'vortex-notify-github' script.
#
#shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

@test "Notify: github, pre_deployment" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  app_id="123456789"

  declare -a STEPS=(
    "Started dispatching notifications."
    "Started GitHub notification for pre_deployment event."
    "@curl -X POST -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments -d {\"ref\":\"existingbranch\",\"environment\":\"existingbranch\",\"auto_merge\":false,\"required_contexts\":[]} # {\"id\": \"${app_id}\", \"othervar\": \"54321\"}"
    "Marked deployment as started."
    "Finished GitHub notification for pre_deployment event."
    "Finished dispatching notifications."
  )

  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="pre_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="existingbranch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="existingbranch"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: github, pre_deployment, PR" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  app_id="123456789"

  declare -a STEPS=(
    "Started dispatching notifications."
    "Started GitHub notification for pre_deployment event."
    "@curl -X POST -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments -d {\"ref\":\"feature/my-pr-branch\",\"environment\":\"PR-123\",\"auto_merge\":false,\"required_contexts\":[]} # {\"id\": \"${app_id}\", \"othervar\": \"54321\"}"
    "Marked deployment as started."
    "Finished GitHub notification for pre_deployment event."
    "Finished dispatching notifications."
  )

  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="pre_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="feature/my-pr-branch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_PR_NUMBER="123"
  export VORTEX_NOTIFY_LABEL="PR-123"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: github, pre_deployment, longer ID" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  app_id="12345678987"

  declare -a STEPS=(
    "Started dispatching notifications."
    "Started GitHub notification for pre_deployment event."
    "@curl -X POST -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments -d {\"ref\":\"existingbranch\",\"environment\":\"existingbranch\",\"auto_merge\":false,\"required_contexts\":[]} # {\"id\": \"${app_id}\", \"othervar\": \"54321\"}"
    "Marked deployment as started."
    "Finished GitHub notification for pre_deployment event."
    "Finished dispatching notifications."
  )

  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="pre_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="existingbranch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="existingbranch"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: github, pre_deployment, failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  declare -a STEPS=(
    "Started dispatching notifications."
    "Started GitHub notification for pre_deployment event."
    '@curl -X POST -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments -d {"ref":"nonexistingbranch","environment":"nonexistingbranch","auto_merge":false,"required_contexts":[]} # {"message": "No ref found for: nonexistingbranch","documentation_url": "https://docs.github.com/rest/deployments/deployments#create-a-deployment","status": "422"}'
    "Unable to get a deployment ID for a pre_deployment operation. Payload:"
    "Wait for GitHub checks to finish and try again."
    "- Marked deployment as finished."
  )

  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="pre_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="nonexistingbranch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="nonexistingbranch"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_failure

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: github, post_deployment" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  app_id="123456789"
  mock_curl=$(mock_command "curl")

  declare -a STEPS=(
    "Started dispatching notifications."
    "Started GitHub notification for post_deployment event."
    "@curl -X GET -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments?ref=existingbranch # [{\"id\": \"${app_id}\", \"othervar\": \"54321\"},{\"id\": \"98765432101\", \"othervar\": \"12345\"}]"
    "@curl -X POST -H Accept: application/vnd.github.v3+json -H Authorization: token token12345 https://api.github.com/repos/myorg/myrepo/deployments/${app_id}/statuses -s -d {\"state\":\"success\",\"environment_url\":\"https://develop.testproject.com\"} # {\"state\": \"success\", \"othervar\": \"54321\"}"
    "Marked deployment as finished."
    "Finished GitHub notification for post_deployment event."
    "Finished dispatching notifications."
  )
  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="post_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="existingbranch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="existingbranch"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: github, post_deployment, branch with query characters" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  app_id="123456789"
  mock_curl=$(mock_command "curl")

  declare -a STEPS=(
    "Started dispatching notifications."
    "Started GitHub notification for post_deployment event."
    "@curl -X GET -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments?ref=feature%2Fa%26environment%3Dprod%23x # [{\"id\": \"${app_id}\", \"othervar\": \"54321\"}]"
    "@curl -X POST -H Accept: application/vnd.github.v3+json -H Authorization: token token12345 https://api.github.com/repos/myorg/myrepo/deployments/${app_id}/statuses -s -d {\"state\":\"success\",\"environment_url\":\"https://develop.testproject.com\"} # {\"state\": \"success\", \"othervar\": \"54321\"}"
    "Marked deployment as finished."
    "Finished GitHub notification for post_deployment event."
    "Finished dispatching notifications."
  )
  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="post_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="feature/a&environment=prod#x"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/a&environment=prod#x"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: github, post_deployment, longer ID" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  app_id="12345678987"
  mock_curl=$(mock_command "curl")

  declare -a STEPS=(
    "Started dispatching notifications."
    "Started GitHub notification for post_deployment event."
    "@curl -X GET -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments?ref=existingbranch # [{\"id\": \"${app_id}\", \"othervar\": \"54321\"},{\"id\": \"98765432101\", \"othervar\": \"12345\"}]"
    "@curl -X POST -H Accept: application/vnd.github.v3+json -H Authorization: token token12345 https://api.github.com/repos/myorg/myrepo/deployments/${app_id}/statuses -s -d {\"state\":\"success\",\"environment_url\":\"https://develop.testproject.com\"} # {\"state\": \"success\", \"othervar\": \"54321\"}"
    "Marked deployment as finished."
    "Finished GitHub notification for post_deployment event."
    "Finished dispatching notifications."
  )
  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="post_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="existingbranch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="existingbranch"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: github, post_deployment, failure to get id" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")

  declare -a STEPS=(
    "Started dispatching notifications."
    "Started GitHub notification for post_deployment event."
    "@curl -X GET -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments?ref=nonexistingbranch # []"
    "Unable to get a deployment ID for a post_deployment operation. Payload:"
    "Check that a pre_deployment notification was dispatched."
    "- Marked deployment as finished."
  )
  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="post_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="nonexistingbranch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="nonexistingbranch"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_failure

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: github, branch filter skip" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="pre_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="feature/test"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="feature/test"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  export VORTEX_NOTIFY_GITHUB_BRANCHES="main,develop"

  run .vortex/tooling/src/vortex-notify
  assert_success

  assert_output_contains "Started dispatching notifications."
  assert_output_contains 'Skipped GitHub notification for branch "feature/test".'
  assert_output_not_contains "Started GitHub notification"
  assert_output_contains "Finished dispatching notifications."

  popd >/dev/null || exit 1
}

@test "Notify: github, branch filter with unset branch skips gracefully" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Direct invocation with branch filtering on but VORTEX_NOTIFY_BRANCH unset
  # must not trip 'set -u'. The empty branch is not in the allowlist, so the
  # notification is skipped gracefully instead of aborting.
  unset VORTEX_NOTIFY_BRANCH
  export VORTEX_NOTIFY_GITHUB_BRANCHES="main,develop"

  run .vortex/tooling/src/vortex-notify-github
  assert_success

  assert_output_contains 'Skipped GitHub notification for branch "".'
  assert_output_not_contains "unbound variable"

  popd >/dev/null || exit 1
}

@test "Notify: github, missing token" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_curl=$(mock_command "curl")

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="pre_deployment"
  unset VORTEX_NOTIFY_GITHUB_TOKEN
  export GITHUB_TOKEN="generic12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="existingbranch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="existingbranch"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"

  run .vortex/tooling/src/vortex-notify
  assert_failure

  assert_output_contains "Missing required value for VORTEX_NOTIFY_GITHUB_TOKEN"

  # Assert the guard stops the run before the deployment call. Without this, a
  # token reaching the script from any source turns the test into a live,
  # authenticated request to GitHub instead of a failed assertion.
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null || exit 1
}

@test "Notify: github, post_deployment, failure to set status" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  app_id="12345678987"
  mock_curl=$(mock_command "curl")

  declare -a STEPS=(
    "Started dispatching notifications."
    "Started GitHub notification for post_deployment event."
    "@curl -X GET -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments?ref=existingbranch # [{\"id\": \"${app_id}\", \"othervar\": \"54321\"},{\"id\": \"98765432101\", \"othervar\": \"12345\"}]"
    "@curl -X POST -H Accept: application/vnd.github.v3+json -H Authorization: token token12345 https://api.github.com/repos/myorg/myrepo/deployments/${app_id}/statuses -s -d {\"state\":\"success\",\"environment_url\":\"https://develop.testproject.com\"} # {\"state\": \"notsuccess\", \"othervar\": \"54321\"}"
    "Previous deployment was found, but was unable to update the deployment status. Payload:"
    "- Marked deployment as finished."
  )
  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="post_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="existingbranch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="existingbranch"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_failure

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: github, post_deployment, failure to get id from a non-JSON response" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  declare -a STEPS=(
    "Started GitHub notification for post_deployment event."
    "@curl -X GET -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments?ref=existingbranch # Bad Gateway"
    "Unable to get a deployment ID for a post_deployment operation. Payload: Bad Gateway"
    "- Fatal error"
    "- Marked deployment as finished."
  )
  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="post_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="existingbranch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="existingbranch"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_failure

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Notify: github, post_deployment, failure to set status with an error response" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  app_id="12345678987"

  declare -a STEPS=(
    "Started GitHub notification for post_deployment event."
    "@curl -X GET -H Authorization: token token12345 -H Accept: application/vnd.github.v3+json -s https://api.github.com/repos/myorg/myrepo/deployments?ref=existingbranch # [{\"id\": \"${app_id}\"}]"
    "@curl -X POST -H Accept: application/vnd.github.v3+json -H Authorization: token token12345 https://api.github.com/repos/myorg/myrepo/deployments/${app_id}/statuses -s -d {\"state\":\"success\",\"environment_url\":\"https://develop.testproject.com\"} # {\"message\": \"Validation Failed\"}"
    'Previous deployment was found, but was unable to update the deployment status. Payload: {"message": "Validation Failed"}'
    "- Marked deployment as finished."
  )
  mocks="$(steps_run "setup")"

  export VORTEX_NOTIFY_CHANNELS="github"
  export VORTEX_NOTIFY_EVENT="post_deployment"
  export VORTEX_NOTIFY_GITHUB_TOKEN="token12345"
  export VORTEX_NOTIFY_GITHUB_REPOSITORY="myorg/myrepo"
  export VORTEX_NOTIFY_BRANCH="existingbranch"
  export VORTEX_NOTIFY_SHA="abc123def456"
  export VORTEX_NOTIFY_LABEL="existingbranch"
  export VORTEX_NOTIFY_ENVIRONMENT_URL="https://develop.testproject.com"
  run .vortex/tooling/src/vortex-notify
  assert_failure

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}
