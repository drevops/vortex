#!/usr/bin/env bats
##
# Unit tests for the 'vortex-remove-environment-lagoon' script.
#
#shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

setup_payload() {
  export VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN="test-token"
  export VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_ENDPOINT="https://webhook.example.com/"
  export VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE="${BUILD_DIR}/event.json"
  export VORTEX_REMOVE_ENVIRONMENT_LAGOON_DELIVERY_ID="test-delivery"
  unset VORTEX_REMOVE_ENVIRONMENT_LAGOON_EVENT
  unset GITHUB_EVENT_NAME
  echo '{"action":"closed","number":123}' >"${VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE}"
}

setup_delete_payload() {
  setup_payload
  export VORTEX_REMOVE_ENVIRONMENT_LAGOON_EVENT="delete"
  echo "{\"ref\":\"${1}\",\"ref_type\":\"${2:-branch}\",\"pusher_type\":\"user\",\"repository\":{\"ssh_url\":\"git@github.com:example/site.git\",\"clone_url\":\"https://github.com/example/site.git\"},\"sender\":{\"login\":\"example-user\"}}" >"${VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE}"
}

@test "Remove environment Lagoon: missing token" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_payload
  unset VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_failure
  assert_output_contains "Missing required value for VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN."

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: missing payload file value" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_payload
  unset VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE
  unset GITHUB_EVENT_PATH

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_failure
  assert_output_contains "Missing required value for VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE."

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: payload file does not exist" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_payload
  export VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE="${BUILD_DIR}/missing.json"

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_failure
  assert_output_contains "Payload file ${BUILD_DIR}/missing.json does not exist."

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: environment removed" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_payload
  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" '{"message":"removing pr-123"}'

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_success
  assert_output_contains "Started Lagoon environment removal."
  assert_output_contains 'Lagoon response: {"message":"removing pr-123"}'
  assert_output_contains "Called Lagoon webhook to remove the environment."
  assert_output_contains "Finished Lagoon environment removal."

  assert_equal "1" "$(mock_get_call_num "${mock_curl}")"
  curl_args="$(mock_get_call_args "${mock_curl}" 1)"
  assert_string_contains "${curl_args}" "X-GitHub-Delivery: test-delivery"
  assert_string_contains "${curl_args}" "X-GitHub-Event: pull_request"
  assert_string_contains "${curl_args}" "@${VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE}"
  # HMACs of the payload file with 'test-token' as the key.
  assert_string_contains "${curl_args}" "X-Hub-Signature-256: sha256=55d787b85849d4d892e7d35bc93cb6df3f3aeb1746f2a3b17024e87a6d63a85e"
  assert_string_contains "${curl_args}" "X-Hub-Signature: sha1=21e69908079e36feceac86770ade9eb51d5a1c64"
  assert_string_contains "${curl_args}" "https://webhook.example.com/"
  assert_string_not_contains "${curl_args}" "test-token"

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: signing failed" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_payload
  mock_php=$(mock_command "php")
  mock_set_status "${mock_php}" 1
  mock_curl=$(mock_command "curl")

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_failure
  assert_output_contains "Unable to sign the webhook payload."
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  # The token reaches PHP in the environment, never as an argument.
  assert_string_not_contains "$(mock_get_call_args "${mock_php}" 1)" "test-token"

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: payload file from GITHUB_EVENT_PATH and default endpoint" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_payload
  export GITHUB_EVENT_PATH="${VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE}"
  unset VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE
  unset VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_ENDPOINT
  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" '{"message":"removing pr-123"}'

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_success
  assert_output_contains "Called Lagoon webhook to remove the environment."

  curl_args="$(mock_get_call_args "${mock_curl}" 1)"
  assert_string_contains "${curl_args}" "@${GITHUB_EVENT_PATH}"
  assert_string_contains "${curl_args}" "https://webhook.amazeeio.cloud/"

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: no environment to remove" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_payload
  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" '{"error":"invalid resquest payload"}'

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_success
  assert_output_contains "Lagoon removed no environment."
  assert_output_contains "Finished Lagoon environment removal."
  assert_output_not_contains "Called Lagoon webhook to remove the environment."

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: webhook rejected" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_payload
  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" '{"error":"signature mismatch"}'

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_failure
  assert_output_contains 'Lagoon response: {"error":"signature mismatch"}'
  assert_output_contains "Lagoon rejected the environment removal."
  assert_output_not_contains "Finished Lagoon environment removal."

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: webhook call failed" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_payload
  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" "Internal Server Error"
  mock_set_status "${mock_curl}" 22

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_failure
  assert_output_contains "Lagoon response: Internal Server Error"
  assert_output_contains "Unable to call Lagoon webhook."
  assert_output_not_contains "Finished Lagoon environment removal."

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: unsupported event" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_payload
  export VORTEX_REMOVE_ENVIRONMENT_LAGOON_EVENT="push"
  mock_curl=$(mock_command "curl")

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_failure
  assert_output_contains 'Unsupported event "push". Use one of: pull_request, delete.'
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: deleted branch sent as a push event" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_delete_payload "release/1.2.3"
  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" '{"response":[{"project":"example"}]}'
  # The converted payload is a temporary file removed on exit, so copy it out.
  mock_set_side_effect "${mock_curl}" "for a in \"\$@\"; do case \"\${a}\" in @*) cp \"\${a#@}\" \"${BUILD_DIR}/sent.json\" ;; esac; done"

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_success
  assert_output_contains "Converting the branch deletion into a push event."
  assert_output_contains "Branch: release/1.2.3"
  assert_output_contains "Converted the branch deletion into a push event."
  assert_output_contains "Called Lagoon webhook to remove the environment."
  assert_output_contains "Finished Lagoon environment removal."

  curl_args="$(mock_get_call_args "${mock_curl}" 1)"
  assert_string_contains "${curl_args}" "X-GitHub-Event: push"
  assert_string_not_contains "${curl_args}" "@${VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE}"

  assert_file_exists "${BUILD_DIR}/sent.json"
  assert_equal "refs/heads/release/1.2.3" "$(jq -r '.ref' "${BUILD_DIR}/sent.json")"
  assert_equal "0000000000000000000000000000000000000000" "$(jq -r '.after' "${BUILD_DIR}/sent.json")"
  assert_equal "true" "$(jq -r '.deleted' "${BUILD_DIR}/sent.json")"
  assert_equal "git@github.com:example/site.git" "$(jq -r '.repository.ssh_url' "${BUILD_DIR}/sent.json")"
  assert_equal "https://github.com/example/site.git" "$(jq -r '.repository.clone_url' "${BUILD_DIR}/sent.json")"
  assert_equal "example-user" "$(jq -r '.sender.login' "${BUILD_DIR}/sent.json")"
  assert_equal "null" "$(jq -r '.ref_type' "${BUILD_DIR}/sent.json")"

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: event from GITHUB_EVENT_NAME" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_delete_payload "feature/abc-123"
  unset VORTEX_REMOVE_ENVIRONMENT_LAGOON_EVENT
  export GITHUB_EVENT_NAME="delete"
  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" '{"response":[{"project":"example"}]}'

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_success
  assert_output_contains "Branch: feature/abc-123"
  assert_string_contains "$(mock_get_call_args "${mock_curl}" 1)" "X-GitHub-Event: push"

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: deleted branch without an environment" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_delete_payload "main"
  mock_curl=$(mock_command "curl")
  mock_set_output "${mock_curl}" '{"error":"invalid resquest payload"}'

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_success
  assert_output_contains "Lagoon removed no environment."
  assert_output_contains "Finished Lagoon environment removal."

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: deleted tag skipped" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_delete_payload "1.2.3" "tag"
  mock_curl=$(mock_command "curl")

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_success
  assert_output_contains "Skipped environment removal for a deleted tag reference."
  assert_output_contains "Finished Lagoon environment removal."
  assert_output_not_contains "Converting the branch deletion into a push event."
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null || exit 1
}

@test "Remove environment Lagoon: unreadable delete payload" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_delete_payload "release/1.2.3"
  echo "not json" >"${VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE}"
  mock_curl=$(mock_command "curl")

  run .vortex/tooling/src/vortex-remove-environment-lagoon
  assert_failure
  assert_output_contains "Unable to read the payload file ${VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE}."
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null || exit 1
}
