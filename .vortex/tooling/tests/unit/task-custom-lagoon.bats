#!/usr/bin/env bats
##
# Unit tests for the 'vortex-task-custom-lagoon' script.
#
# shellcheck disable=SC2016,SC2030,SC2031,SC2034,SC2155

load ../_helper.bash

EMPTY_SHA256="e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855"

@test "task-custom-lagoon: runs the task against the configured instance" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_TASK_CUSTOM_LAGOON_NAME="Test task"
  export VORTEX_TASK_CUSTOM_LAGOON_BRANCH="test-branch"
  export VORTEX_TASK_CUSTOM_LAGOON_COMMAND="drush status"

  declare -a STEPS=(
    "[INFO] Started Lagoon task Test task."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"

    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "[ OK ] Configured Lagoon instance."

    "Creating Test task task: project: test_project, branch: test-branch."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project run custom --environment test-branch --name Test task --command drush status"
    "[ OK ] Created Test task task: project: test_project, branch: test-branch."

    "[ OK ] Finished Lagoon task Test task."

    "- Installing Lagoon CLI."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-task-custom-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_success

  popd >/dev/null || exit 1
}

@test "task-custom-lagoon: overridden instance is used and a failed login prints the reason" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_TASK_CUSTOM_LAGOON_NAME="Test task"
  export VORTEX_TASK_CUSTOM_LAGOON_BRANCH="test-branch"
  export VORTEX_TASK_CUSTOM_LAGOON_COMMAND="drush status"
  export VORTEX_TASK_CUSTOM_LAGOON_INSTANCE_GRAPHQL="https://api.example.com/graphql"
  export VORTEX_TASK_CUSTOM_LAGOON_INSTANCE_HOSTNAME="ssh.example.com"
  export VORTEX_TASK_CUSTOM_LAGOON_INSTANCE_PORT="2222"

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.example.com/graphql --hostname ssh.example.com --port 2222"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project run custom --environment test-branch --name Test task --command drush status # 1 # couldn't refresh token: unable to authenticate or connect to host ssh.example.com:2222"
    "couldn't refresh token: unable to authenticate or connect to host ssh.example.com:2222"
    "[FAIL] Failed to create Test task task: project: test_project, branch: test-branch."
    "- Finished Lagoon task Test task."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-task-custom-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_failure

  popd >/dev/null || exit 1
}

@test "task-custom-lagoon: runs the task when the login host is pinned" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_TASK_CUSTOM_LAGOON_NAME="Test task"
  export VORTEX_TASK_CUSTOM_LAGOON_BRANCH="test-branch"
  export VORTEX_TASK_CUSTOM_LAGOON_COMMAND="drush status"
  ssh-keygen -q -t ed25519 -N "" -C "" -f "${BUILD_DIR}/host_key"
  export VORTEX_SSH_KNOWN_HOSTS="token.amazeeio.cloud $(cut -d' ' -f1-2 "${BUILD_DIR}/host_key.pub")"

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project run custom --environment test-branch --name Test task --command drush status"
    "[ OK ] Finished Lagoon task Test task."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-task-custom-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_success

  popd >/dev/null || exit 1
}

@test "task-custom-lagoon: fails when only another host is pinned" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_TASK_CUSTOM_LAGOON_BRANCH="test-branch"
  export VORTEX_TASK_CUSTOM_LAGOON_COMMAND="drush status"
  export VORTEX_TASK_CUSTOM_LAGOON_INSTANCE_HOSTNAME="ssh.example.com"
  export VORTEX_TASK_CUSTOM_LAGOON_INSTANCE_PORT="2222"
  ssh-keygen -q -t ed25519 -N "" -C "" -f "${BUILD_DIR}/host_key"
  export VORTEX_SSH_KNOWN_HOSTS="ssh.example.com $(cut -d' ' -f1-2 "${BUILD_DIR}/host_key.pub")"

  mock_lagoon=$(mock_command "lagoon")

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "[FAIL] SSH host key of the Lagoon CLI login host [ssh.example.com]:2222 is not pinned. Run 'ahoy ssh-known-hosts ssh.example.com:2222' locally and update VORTEX_SSH_KNOWN_HOSTS."
    "- Configuring Lagoon instance."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-task-custom-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_failure
  assert_equal "0" "$(mock_get_call_num "${mock_lagoon}")"

  popd >/dev/null || exit 1
}

@test "task-custom-lagoon: installs the CLI when the installation is forced" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_TASK_CUSTOM_LAGOON_NAME="Test task"
  export VORTEX_TASK_CUSTOM_LAGOON_BRANCH="test-branch"
  export VORTEX_TASK_CUSTOM_LAGOON_COMMAND="drush status"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_FORCE_INSTALL="1"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_PATH="${BUILD_DIR}"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_VERSION="v0.33.0"

  # The release asset name carries the running platform and architecture, so
  # the expected URL is resolved the same way the script resolves it.
  platform=$(uname -s | tr '[:upper:]' '[:lower:]')
  arch_suffix=$(uname -m | sed 's/x86_64/amd64/;s/aarch64/arm64/')
  download_url="https://github.com/uselagoon/lagoon-cli/releases/download/v0.33.0/lagoon-cli-v0.33.0-${platform}-${arch_suffix}"

  cli_sha256="$(fixture_lagoon_cli "${BUILD_DIR}/lagoon-fixture")"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_SHA256="other-platform:0000 ${platform}-${arch_suffix}:${cli_sha256}"

  # An older CLI earlier on the path must not shadow the verified install.
  mock_command "lagoon" >/dev/null

  declare -a STEPS=(
    "Installing Lagoon CLI."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"

    "Downloading Lagoon CLI from ${download_url}."
    "@curl -fSLs -o ${BUILD_DIR}/lagoon ${download_url} # 0 # # cp ${BUILD_DIR}/lagoon-fixture ${BUILD_DIR}/lagoon"
    "Verifying Lagoon CLI checksum."
    "Installing Lagoon CLI to ${BUILD_DIR}/lagoon."
    "[ OK ] Installed Lagoon CLI."

    "INSTALLED_LAGOON config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "INSTALLED_LAGOON --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project run custom --environment test-branch --name Test task --command drush status"

    "[ OK ] Finished Lagoon task Test task."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-task-custom-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_success
  assert_file_exists "${BUILD_DIR}/lagoon"

  popd >/dev/null || exit 1
}

@test "task-custom-lagoon: installs the CLI into a private temporary directory by default" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_TASK_CUSTOM_LAGOON_NAME="Test task"
  export VORTEX_TASK_CUSTOM_LAGOON_BRANCH="test-branch"
  export VORTEX_TASK_CUSTOM_LAGOON_COMMAND="drush status"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_FORCE_INSTALL="1"
  unset VORTEX_TASK_CUSTOM_LAGOON_CLI_PATH

  platform=$(uname -s | tr '[:upper:]' '[:lower:]')
  arch_suffix=$(uname -m | sed 's/x86_64/amd64/;s/aarch64/arm64/')
  cli_sha256="$(fixture_lagoon_cli "${BUILD_DIR}/lagoon-fixture")"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_SHA256="${platform}-${arch_suffix}:${cli_sha256}"

  declare -a STEPS=(
    "Installing Lagoon CLI."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"

    "@curl * # 0 # # cp ${BUILD_DIR}/lagoon-fixture \"\${3}\""
    "Verifying Lagoon CLI checksum."
    "[ OK ] Installed Lagoon CLI."
    "- Installing Lagoon CLI to /tmp/lagoon."

    "INSTALLED_LAGOON config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "INSTALLED_LAGOON_DIR_PRIVATE"

    "[ OK ] Finished Lagoon task Test task."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-task-custom-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_success

  # The directory the script created is removed when the script exits.
  cli_dir="$(printf '%s\n' "${output}" | sed -n 's/.*Installing Lagoon CLI to \(.*\)\/lagoon\.$/\1/p')"
  assert_not_empty "${cli_dir}"
  assert_dir_not_exists "${cli_dir}"

  popd >/dev/null || exit 1
}

@test "task-custom-lagoon: fails and removes the CLI when the checksum does not match" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_TASK_CUSTOM_LAGOON_NAME="Test task"
  export VORTEX_TASK_CUSTOM_LAGOON_BRANCH="test-branch"
  export VORTEX_TASK_CUSTOM_LAGOON_COMMAND="drush status"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_FORCE_INSTALL="1"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_PATH="${BUILD_DIR}"
  unset VORTEX_TASK_CUSTOM_LAGOON_CLI_SHA256

  declare -a STEPS=(
    "Installing Lagoon CLI."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"

    "@curl * # 0 # # touch ${BUILD_DIR}/lagoon"
    "Verifying Lagoon CLI checksum."
    "[FAIL] Lagoon CLI checksum does not match VORTEX_TASK_CUSTOM_LAGOON_CLI_SHA256."
    "- Installed Lagoon CLI."
    "- Configuring Lagoon instance."
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-task-custom-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_failure
  assert_file_not_exists "${BUILD_DIR}/lagoon"

  popd >/dev/null || exit 1
}

@test "task-custom-lagoon: fails when no checksum is set for the platform" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_TASK_CUSTOM_LAGOON_NAME="Test task"
  export VORTEX_TASK_CUSTOM_LAGOON_BRANCH="test-branch"
  export VORTEX_TASK_CUSTOM_LAGOON_COMMAND="drush status"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_FORCE_INSTALL="1"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_PATH="${BUILD_DIR}"
  export VORTEX_TASK_CUSTOM_LAGOON_CLI_SHA256="other-platform:${EMPTY_SHA256}"

  platform=$(uname -s | tr '[:upper:]' '[:lower:]')
  arch_suffix=$(uname -m | sed 's/x86_64/amd64/;s/aarch64/arm64/')

  mock_curl=$(mock_command "curl")

  declare -a STEPS=(
    "Installing Lagoon CLI."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"

    "[FAIL] Missing Lagoon CLI checksum for ${platform}-${arch_suffix} in VORTEX_TASK_CUSTOM_LAGOON_CLI_SHA256."
    "- Downloading Lagoon CLI from"
  )

  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-task-custom-lagoon
  steps_run "assert" "${mocks[@]}"

  assert_failure
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null || exit 1
}

@test "task-custom-lagoon: fails when the project is missing" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_lagoon=$(mock_command "lagoon")

  # The shipped '.env' carries a project name, and the script's own loader
  # restores the exported environment over it, so both variables are emptied.
  export LAGOON_PROJECT=""
  export VORTEX_TASK_CUSTOM_LAGOON_PROJECT=""
  export VORTEX_TASK_CUSTOM_LAGOON_BRANCH="test-branch"
  export VORTEX_TASK_CUSTOM_LAGOON_COMMAND="drush status"

  run .vortex/tooling/src/vortex-task-custom-lagoon
  assert_failure

  assert_output_contains "Missing required value for VORTEX_TASK_CUSTOM_LAGOON_PROJECT."

  # Assert the guard stops the run before the CLI is reached. Without this, a
  # project name reaching the script from any source turns the test into a
  # live, authenticated request to Lagoon instead of a failed assertion.
  assert_equal "0" "$(mock_get_call_num "${mock_lagoon}")"

  popd >/dev/null || exit 1
}

@test "task-custom-lagoon: fails when the branch is missing" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_lagoon=$(mock_command "lagoon")

  export LAGOON_PROJECT="test_project"
  unset VORTEX_TASK_CUSTOM_LAGOON_BRANCH
  export VORTEX_TASK_CUSTOM_LAGOON_COMMAND="drush status"

  run .vortex/tooling/src/vortex-task-custom-lagoon
  assert_failure

  assert_output_contains "Missing required value for VORTEX_TASK_CUSTOM_LAGOON_BRANCH."
  assert_equal "0" "$(mock_get_call_num "${mock_lagoon}")"

  popd >/dev/null || exit 1
}

@test "task-custom-lagoon: fails when the command is missing" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_lagoon=$(mock_command "lagoon")

  export LAGOON_PROJECT="test_project"
  export VORTEX_TASK_CUSTOM_LAGOON_BRANCH="test-branch"
  unset VORTEX_TASK_CUSTOM_LAGOON_COMMAND

  run .vortex/tooling/src/vortex-task-custom-lagoon
  assert_failure

  assert_output_contains "Missing required value for VORTEX_TASK_CUSTOM_LAGOON_COMMAND."
  assert_equal "0" "$(mock_get_call_num "${mock_lagoon}")"

  popd >/dev/null || exit 1
}
