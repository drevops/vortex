#!/usr/bin/env bats
#
# Unit tests for the 'vortex-deploy-lagoon' script.
#
# shellcheck disable=SC2016,SC2030,SC2031,SC2129,SC2155

load ../_helper.bash

EMPTY_SHA256="e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855"

@test "Tag deployment mode skips Lagoon deployment" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_MODE="tag"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  assert_output_contains "Started Lagoon deployment."
  assert_output_contains "Lagoon does not support tag deployments. Skipped."
  assert_output_contains "Finished Lagoon deployment."

  popd >/dev/null
}

@test "Deploy fails when LAGOON_PROJECT variable is missing" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Remove any .env file to ensure clean state
  [ -f .env ] && rm .env
  [ -f .env.local ] && rm .env.local

  # Create minimal .env without LAGOON_PROJECT
  echo "# Test env" >.env

  unset LAGOON_PROJECT
  export VORTEX_DEPLOY_BRANCH="test-branch"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  assert_output_contains "Missing required value for VORTEX_DEPLOY_LAGOON_PROJECT or LAGOON_PROJECT."

  popd >/dev/null
}

@test "Deploy fails when both VORTEX_DEPLOY_BRANCH and VORTEX_DEPLOY_PR are missing" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export LAGOON_PROJECT="test_project"
  unset VORTEX_DEPLOY_BRANCH
  unset VORTEX_DEPLOY_PR

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  assert_output_contains "Missing required value for VORTEX_DEPLOY_LAGOON_BRANCH or VORTEX_DEPLOY_BRANCH or VORTEX_DEPLOY_LAGOON_PR or VORTEX_DEPLOY_PR."

  popd >/dev/null
}

@test "Install: Lagoon CLI is verified against its checksum when the installation is forced" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_LAGOONCLI_FORCE_INSTALL="1"
  export VORTEX_DEPLOY_LAGOON_LAGOONCLI_PATH="${BUILD_DIR}"

  platform=$(uname -s | tr '[:upper:]' '[:lower:]')
  arch_suffix=$(uname -m | sed 's/x86_64/amd64/;s/aarch64/arm64/')
  download_url="https://github.com/uselagoon/lagoon-cli/releases/download/v0.32.0/lagoon-cli-v0.32.0-${platform}-${arch_suffix}"

  cli_sha256="$(fixture_lagoon_cli "${BUILD_DIR}/lagoon-fixture")"
  export VORTEX_DEPLOY_LAGOON_LAGOONCLI_SHA256="other-platform:0000 ${platform}-${arch_suffix}:${cli_sha256}"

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
    "Requested deployment of environment: project: test_project, branch: test-branch."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"
  assert_file_exists "${BUILD_DIR}/lagoon"

  popd >/dev/null
}

@test "Install: Lagoon CLI is installed into a private temporary directory by default" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_LAGOONCLI_FORCE_INSTALL="1"
  unset VORTEX_DEPLOY_LAGOON_LAGOONCLI_PATH
  unset VORTEX_LAGOONCLI_PATH

  platform=$(uname -s | tr '[:upper:]' '[:lower:]')
  arch_suffix=$(uname -m | sed 's/x86_64/amd64/;s/aarch64/arm64/')
  cli_sha256="$(fixture_lagoon_cli "${BUILD_DIR}/lagoon-fixture")"
  export VORTEX_DEPLOY_LAGOON_LAGOONCLI_SHA256="${platform}-${arch_suffix}:${cli_sha256}"

  declare -a STEPS=(
    "Installing Lagoon CLI."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@curl * # 0 # # cp ${BUILD_DIR}/lagoon-fixture \"\${3}\""
    "Verifying Lagoon CLI checksum."
    "[ OK ] Installed Lagoon CLI."
    "- Installing Lagoon CLI to /tmp/lagoon."
    "INSTALLED_LAGOON config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "INSTALLED_LAGOON_DIR_PRIVATE"
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  # The directory the script created is removed when the script exits.
  cli_dir="$(printf '%s\n' "${output}" | sed -n 's/.*Installing Lagoon CLI to \(.*\)\/lagoon\.$/\1/p')"
  assert_not_empty "${cli_dir}"
  assert_dir_not_exists "${cli_dir}"

  popd >/dev/null
}

@test "Install: Lagoon CLI is removed and the deployment fails when the checksum does not match" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_LAGOONCLI_FORCE_INSTALL="1"
  export VORTEX_DEPLOY_LAGOON_LAGOONCLI_PATH="${BUILD_DIR}"
  unset VORTEX_DEPLOY_LAGOON_LAGOONCLI_SHA256
  unset VORTEX_LAGOONCLI_SHA256

  declare -a STEPS=(
    "Installing Lagoon CLI."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@curl * # 0 # # touch ${BUILD_DIR}/lagoon"
    "Verifying Lagoon CLI checksum."
    "[FAIL] Lagoon CLI checksum does not match VORTEX_DEPLOY_LAGOON_LAGOONCLI_SHA256."
    "- Installed Lagoon CLI."
    "- Configuring Lagoon instance."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"
  assert_file_not_exists "${BUILD_DIR}/lagoon"

  popd >/dev/null
}

@test "Install: deployment fails when no Lagoon CLI checksum is set for the platform" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_LAGOONCLI_FORCE_INSTALL="1"
  export VORTEX_DEPLOY_LAGOON_LAGOONCLI_PATH="${BUILD_DIR}"
  export VORTEX_DEPLOY_LAGOON_LAGOONCLI_SHA256="other-platform:${EMPTY_SHA256}"

  platform=$(uname -s | tr '[:upper:]' '[:lower:]')
  arch_suffix=$(uname -m | sed 's/x86_64/amd64/;s/aarch64/arm64/')

  mock_curl=$(mock_command "curl")

  declare -a STEPS=(
    "Installing Lagoon CLI."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "[FAIL] Missing Lagoon CLI checksum for ${platform}-${arch_suffix} in VORTEX_DEPLOY_LAGOON_LAGOONCLI_SHA256."
    "- Downloading Lagoon CLI from"
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null
}

@test "Branch: Deploy fresh environment no existing environment" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"
  export VORTEX_DEPLOY_LAGOON_INSTANCE_GRAPHQL="https://api.example.com/graphql"
  export VORTEX_DEPLOY_LAGOON_INSTANCE_HOSTNAME="ssh.example.com"
  export VORTEX_DEPLOY_LAGOON_INSTANCE_PORT="2222"

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.example.com/graphql --hostname ssh.example.com --port 2222"
    "Configured Lagoon instance."
    "Discovering existing environments for branch deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    'No existing environment found for branch "test-branch".'
    "Completed environment discovery."
    "Deploying environment: project: test_project, branch: test-branch."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy branch --branch test-branch"
    "Requested deployment of environment: project: test_project, branch: test-branch."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Host keys: deployment proceeds when the login host is pinned on the default port" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  ssh-keygen -q -t ed25519 -N "" -C "" -f "${BUILD_DIR}/host_key"
  export VORTEX_SSH_KNOWN_HOSTS="token.amazeeio.cloud $(cut -d' ' -f1-2 "${BUILD_DIR}/host_key.pub")"

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Pinned SSH host keys to known_hosts."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy branch --branch test-branch"
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Host keys: deployment proceeds when the login host is pinned on a custom port" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE_HOSTNAME="ssh.example.com"
  export VORTEX_DEPLOY_LAGOON_INSTANCE_PORT="2222"
  ssh-keygen -q -t ed25519 -N "" -C "" -f "${BUILD_DIR}/host_key"
  export VORTEX_SSH_KNOWN_HOSTS="[ssh.example.com]:2222 $(cut -d' ' -f1-2 "${BUILD_DIR}/host_key.pub")"

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname ssh.example.com --port 2222"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy branch --branch test-branch"
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Host keys: deployment fails when only another host is pinned" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  ssh-keygen -q -t ed25519 -N "" -C "" -f "${BUILD_DIR}/host_key"
  export VORTEX_SSH_KNOWN_HOSTS="[ssh.lagoon.amazeeio.cloud]:32222 $(cut -d' ' -f1-2 "${BUILD_DIR}/host_key.pub")"

  mock_lagoon=$(mock_command "lagoon")

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "[FAIL] SSH host key of the Lagoon CLI login host token.amazeeio.cloud is not pinned. Run 'ahoy ssh-known-hosts token.amazeeio.cloud:22' locally and update VORTEX_SSH_KNOWN_HOSTS."
    "- Configuring Lagoon instance."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"
  assert_equal "0" "$(mock_get_call_num "${mock_lagoon}")"

  popd >/dev/null
}

@test "Branch: Failed login prints the reason" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Discovering existing environments for branch deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # 1 # couldn't refresh token: unable to authenticate or connect to host token.amazeeio.cloud:22"
    "couldn't refresh token: unable to authenticate or connect to host token.amazeeio.cloud:22"
    "[FAIL] Unable to list Lagoon environments."
    "- Completed environment discovery."
    "- Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "PR: Failed login prints the reason" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="feature-branch"
  export VORTEX_DEPLOY_PR="123"
  export VORTEX_DEPLOY_PR_HEAD="abc123"

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Discovering existing environments for PR deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # 1 # couldn't refresh token: unable to authenticate or connect to host token.amazeeio.cloud:22"
    "couldn't refresh token: unable to authenticate or connect to host token.amazeeio.cloud:22"
    "[FAIL] Unable to list Lagoon environments."
    "- Completed environment discovery."
    "- Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Branch: Redeploy existing environment preserve database" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  # Mock existing environment
  local existing_env_json='{"data":[{"name":"test-branch","deploytype":"branch"}]}'
  # Mock an existing flag that the deployment must restore afterwards.
  local existing_vars_json='{"data":[{"scope":"GLOBAL","name":"VORTEX_PROVISION_OVERRIDE_DB","value":"0"}]}'

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Configured Lagoon instance."
    "Discovering existing environments for branch deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_env_json}"
    'Found already deployed environment for branch "test-branch".'
    "Completed environment discovery."
    "Discovering a database import override flag."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment test-branch --reveal --output-json # ${existing_vars_json}"
    'Found an existing database import override flag with value "0" and scope "GLOBAL".'
    "Completed database import override flag discovery."
    "Updating a database import override flag to 0."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment test-branch --name VORTEX_PROVISION_OVERRIDE_DB --value 0 --scope GLOBAL"
    "Updated a database import override flag to 0."
    "Redeploying environment: project: test_project, branch: test-branch."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy latest --environment test-branch"
    "Waiting for deployment to be queued."
    "@sleep 10"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment test-branch --name VORTEX_PROVISION_OVERRIDE_DB --value 0 --scope GLOBAL"
    "Restored a database import override flag to 0."
    "Requested redeployment of environment: project: test_project, branch: test-branch."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Branch: Redeploy existing environment with database override" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_ACTION="deploy_override_db"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  # Mock existing environment
  local existing_env_json='{"data":[{"name":"test-branch","deploytype":"branch"}]}'
  local existing_vars_json='{"data":[{"scope":"GLOBAL","name":"VORTEX_PROVISION_OVERRIDE_DB","value":"0"}]}'

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Configured Lagoon instance."
    "Discovering existing environments for branch deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_env_json}"
    'Found already deployed environment for branch "test-branch".'
    "Completed environment discovery."
    "Discovering a database import override flag."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment test-branch --reveal --output-json # ${existing_vars_json}"
    "Completed database import override flag discovery."
    "Updating a database import override flag to 1."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment test-branch --name VORTEX_PROVISION_OVERRIDE_DB --value 1 --scope GLOBAL"
    "Updated a database import override flag to 1."
    "Redeploying environment: project: test_project, branch: test-branch."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy latest --environment test-branch"
    "Waiting for deployment to be queued."
    "@sleep 10"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment test-branch --name VORTEX_PROVISION_OVERRIDE_DB --value 0 --scope GLOBAL"
    "Restored a database import override flag to 0."
    "Requested redeployment of environment: project: test_project, branch: test-branch."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  # Mock commands are handled by the steps

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Branch: Redeploy adds and removes a flag that did not exist" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_ACTION="deploy_override_db"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  local existing_env_json='{"data":[{"name":"test-branch","deploytype":"branch"}]}'
  # Mock an environment carrying other variables but no override flag.
  local existing_vars_json='{"data":[{"scope":"GLOBAL","name":"SOME_OTHER_VAR","value":"keep"}]}'

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_env_json}"
    "Discovering a database import override flag."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment test-branch --reveal --output-json # ${existing_vars_json}"
    "No existing database import override flag found."
    "Completed database import override flag discovery."
    "Adding a database import override flag with value 1."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project add variable --environment test-branch --name VORTEX_PROVISION_OVERRIDE_DB --value 1 --scope global"
    "Added a database import override flag with value 1."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy latest --environment test-branch"
    "@sleep 10"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project delete variable --environment test-branch --name VORTEX_PROVISION_OVERRIDE_DB"
    "Removed a database import override flag."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Branch: Redeploy restores a pre-existing flag value rather than resetting it to 0" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  local existing_env_json='{"data":[{"name":"test-branch","deploytype":"branch"}]}'
  # Mock a flag left at 1 with a non-default scope by an operator.
  local existing_vars_json='{"data":[{"scope":"BUILD","name":"VORTEX_PROVISION_OVERRIDE_DB","value":"1"}]}'

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_env_json}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment test-branch --reveal --output-json # ${existing_vars_json}"
    'Found an existing database import override flag with value "1" and scope "BUILD".'
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment test-branch --name VORTEX_PROVISION_OVERRIDE_DB --value 0 --scope BUILD"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy latest --environment test-branch"
    "@sleep 10"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment test-branch --name VORTEX_PROVISION_OVERRIDE_DB --value 1 --scope BUILD"
    "Restored a database import override flag to 1."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Branch: Redeploy leaves the flag untouched when the variables cannot be read" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_ACTION="deploy_override_db"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  local existing_env_json='{"data":[{"name":"test-branch","deploytype":"branch"}]}'

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_env_json}"
    "Discovering a database import override flag."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment test-branch --reveal --output-json # 1"
    "WARNING: Could not read environment variables. A database import override flag was left unchanged and may not match the requested deployment action."
    "Completed database import override flag discovery."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy latest --environment test-branch"
    "@sleep 10"
    # An unreadable list must never be treated as an absent flag, since adding
    # and then deleting one would destroy a flag that already exists.
    "- Adding a database import override flag"
    "- Updating a database import override flag"
    "- Removing a database import override flag"
    "- Restoring a database import override flag"
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "PR: Deploy fresh environment no existing environment" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_PR="123"
  export VORTEX_DEPLOY_BRANCH="feature-branch"
  export VORTEX_DEPLOY_PR_HEAD="origin/feature-branch"
  export VORTEX_DEPLOY_PR_BASE_BRANCH="develop"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Configured Lagoon instance."
    "Discovering existing environments for PR deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    'No existing environment found for PR "123".'
    "Completed environment discovery."
    "Deploying environment: project: test_project, PR: 123."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy pullrequest --number 123 --base-branch-name develop --base-branch-ref origin/develop --head-branch-name feature-branch --head-branch-ref origin/feature-branch --title pr-123"
    "Requested deployment of environment: project: test_project, PR: 123."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  # Mock commands are handled by the steps

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "PR: Redeploy existing environment preserve database" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_PR="123"
  export VORTEX_DEPLOY_BRANCH="feature-branch"
  export VORTEX_DEPLOY_PR_HEAD="origin/feature-branch"
  export VORTEX_DEPLOY_PR_BASE_BRANCH="develop"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  # Mock existing PR environment
  local existing_pr_env_json='{"data":[{"name":"pr-123","deploytype":"pullrequest"}]}'

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Configured Lagoon instance."
    "Discovering existing environments for PR deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_pr_env_json}"
    'Found already deployed environment for PR "123".'
    "Completed environment discovery."
    "Discovering a database import override flag."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment pr-123 --reveal --output-json # {\"data\":[{\"scope\":\"GLOBAL\",\"name\":\"VORTEX_PROVISION_OVERRIDE_DB\",\"value\":\"0\"}]}"
    "Completed database import override flag discovery."
    "Updating a database import override flag to 0."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment pr-123 --name VORTEX_PROVISION_OVERRIDE_DB --value 0 --scope GLOBAL"
    "Updated a database import override flag to 0."
    "Redeploying environment: project: test_project, PR: 123."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy pullrequest --number 123 --base-branch-name develop --base-branch-ref origin/develop --head-branch-name feature-branch --head-branch-ref origin/feature-branch --title pr-123"
    "Waiting for deployment to be queued."
    "@sleep 10"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment pr-123 --name VORTEX_PROVISION_OVERRIDE_DB --value 0 --scope GLOBAL"
    "Restored a database import override flag to 0."
    "Requested redeployment of environment: project: test_project, PR: 123."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  # Mock commands are handled by the steps

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "PR: Redeploy existing environment with database override" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_PR="456"
  export VORTEX_DEPLOY_BRANCH="feature-branch"
  export VORTEX_DEPLOY_PR_HEAD="origin/feature-branch"
  export VORTEX_DEPLOY_PR_BASE_BRANCH="develop"
  export VORTEX_DEPLOY_ACTION="deploy_override_db"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  # Mock existing PR environment
  local existing_pr_env_json='{"data":[{"name":"pr-456","deploytype":"pullrequest"}]}'

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Configured Lagoon instance."
    "Discovering existing environments for PR deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_pr_env_json}"
    'Found already deployed environment for PR "456".'
    "Completed environment discovery."
    "Discovering a database import override flag."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment pr-456 --reveal --output-json # {\"data\":[{\"scope\":\"GLOBAL\",\"name\":\"VORTEX_PROVISION_OVERRIDE_DB\",\"value\":\"0\"}]}"
    "Completed database import override flag discovery."
    "Updating a database import override flag to 1."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment pr-456 --name VORTEX_PROVISION_OVERRIDE_DB --value 1 --scope GLOBAL"
    "Updated a database import override flag to 1."
    "Redeploying environment: project: test_project, PR: 456."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy pullrequest --number 456 --base-branch-name develop --base-branch-ref origin/develop --head-branch-name feature-branch --head-branch-ref origin/feature-branch --title pr-456"
    "Waiting for deployment to be queued."
    "@sleep 10"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment pr-456 --name VORTEX_PROVISION_OVERRIDE_DB --value 0 --scope GLOBAL"
    "Restored a database import override flag to 0."
    "Requested redeployment of environment: project: test_project, PR: 456."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  # Mock commands are handled by the steps
  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "PR: Redeploy adds and removes a flag that did not exist" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_PR="456"
  export VORTEX_DEPLOY_BRANCH="feature-branch"
  export VORTEX_DEPLOY_PR_HEAD="origin/feature-branch"
  export VORTEX_DEPLOY_PR_BASE_BRANCH="develop"
  export VORTEX_DEPLOY_ACTION="deploy_override_db"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  local existing_pr_env_json='{"data":[{"name":"pr-456","deploytype":"pullrequest"}]}'

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_pr_env_json}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment pr-456 --reveal --output-json # {\"data\":[]}"
    "No existing database import override flag found."
    "Adding a database import override flag with value 1."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project add variable --environment pr-456 --name VORTEX_PROVISION_OVERRIDE_DB --value 1 --scope global"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy pullrequest --number 456 --base-branch-name develop --base-branch-ref origin/develop --head-branch-name feature-branch --head-branch-ref origin/feature-branch --title pr-456"
    "@sleep 10"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project delete variable --environment pr-456 --name VORTEX_PROVISION_OVERRIDE_DB"
    "Removed a database import override flag."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "PR: Redeploy restores a pre-existing flag value rather than resetting it to 0" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_PR="456"
  export VORTEX_DEPLOY_BRANCH="feature-branch"
  export VORTEX_DEPLOY_PR_HEAD="origin/feature-branch"
  export VORTEX_DEPLOY_PR_BASE_BRANCH="develop"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  local existing_pr_env_json='{"data":[{"name":"pr-456","deploytype":"pullrequest"}]}'
  # Mock a flag left at 1 with a non-default scope by an operator.
  local existing_vars_json='{"data":[{"scope":"BUILD","name":"VORTEX_PROVISION_OVERRIDE_DB","value":"1"}]}'

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_pr_env_json}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment pr-456 --reveal --output-json # ${existing_vars_json}"
    'Found an existing database import override flag with value "1" and scope "BUILD".'
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment pr-456 --name VORTEX_PROVISION_OVERRIDE_DB --value 0 --scope BUILD"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy pullrequest --number 456 --base-branch-name develop --base-branch-ref origin/develop --head-branch-name feature-branch --head-branch-ref origin/feature-branch --title pr-456"
    "@sleep 10"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment pr-456 --name VORTEX_PROVISION_OVERRIDE_DB --value 1 --scope BUILD"
    "Restored a database import override flag to 1."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "PR: Redeploy leaves the flag untouched when the variables cannot be read" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_PR="456"
  export VORTEX_DEPLOY_BRANCH="feature-branch"
  export VORTEX_DEPLOY_PR_HEAD="origin/feature-branch"
  export VORTEX_DEPLOY_PR_BASE_BRANCH="develop"
  export VORTEX_DEPLOY_ACTION="deploy_override_db"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  local existing_pr_env_json='{"data":[{"name":"pr-456","deploytype":"pullrequest"}]}'

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_pr_env_json}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment pr-456 --reveal --output-json # 1"
    "WARNING: Could not read environment variables. A database import override flag was left unchanged and may not match the requested deployment action."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy pullrequest --number 456 --base-branch-name develop --base-branch-ref origin/develop --head-branch-name feature-branch --head-branch-ref origin/feature-branch --title pr-456"
    "@sleep 10"
    "- Adding a database import override flag"
    "- Updating a database import override flag"
    "- Removing a database import override flag"
    "- Restoring a database import override flag"
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Environment: Destroy existing environment" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_ACTION="destroy"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Configured Lagoon instance."
    "Destroying environment: project: test_project, branch: test-branch."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project delete environment --environment test-branch"
    "Destroyed environment: project: test_project, branch: test-branch."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  # Mock commands are handled by the steps

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Branch: Environment limit exceeded with FAIL flag set to 0 (continue successfully)" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"
  export VORTEX_DEPLOY_LAGOON_FAIL_ENV_LIMIT_EXCEEDED="0"

  # Mock lagoon command to return environment limit exceeded error
  local limit_error="Error: graphql: 'test-branch' would exceed the configured limit of 5 development environments for project test_project"

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Configured Lagoon instance."
    "Discovering existing environments for branch deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    'No existing environment found for branch "test-branch".'
    "Completed environment discovery."
    "Deploying environment: project: test_project, branch: test-branch."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy branch --branch test-branch # 1 # ${limit_error}"
    "Requested deployment of environment: project: test_project, branch: test-branch."
    "- would exceed the configured limit"
    "Lagoon environment limit exceeded."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Branch: Environment limit exceeded with FAIL flag set to 1 (fail deployment)" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"
  export VORTEX_DEPLOY_LAGOON_FAIL_ENV_LIMIT_EXCEEDED="1"

  # Mock lagoon command to return environment limit exceeded error
  local limit_error="Error: graphql: 'test-branch' would exceed the configured limit of 5 development environments for project test_project"

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Configured Lagoon instance."
    "Discovering existing environments for branch deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    'No existing environment found for branch "test-branch".'
    "Completed environment discovery."
    "Deploying environment: project: test_project, branch: test-branch."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy branch --branch test-branch # 1 # ${limit_error}"
    "- Requested deployment of environment: project: test_project, branch: test-branch."
    "Lagoon environment limit exceeded."
    "[FAIL] Failed to request deployment of environment: project: test_project, branch: test-branch."
    "would exceed the configured limit"
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "PR: Environment limit exceeded with FAIL flag set to 0 (continue successfully)" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_PR="133"
  export VORTEX_DEPLOY_BRANCH="feature-branch"
  export VORTEX_DEPLOY_PR_HEAD="origin/feature-branch"
  export VORTEX_DEPLOY_PR_BASE_BRANCH="develop"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"
  export VORTEX_DEPLOY_LAGOON_FAIL_ENV_LIMIT_EXCEEDED="0"

  # Mock lagoon command to return environment limit exceeded error
  local limit_error="Error: graphql: 'pr-133' would exceed the configured limit of 5 development environments for project website"

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "Configuring Lagoon instance."
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "Configured Lagoon instance."
    "Discovering existing environments for PR deployments."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    'No existing environment found for PR "133".'
    "Completed environment discovery."
    "Deploying environment: project: test_project, PR: 133."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy pullrequest --number 133 --base-branch-name develop --base-branch-ref origin/develop --head-branch-name feature-branch --head-branch-ref origin/feature-branch --title pr-133 # 1 # ${limit_error}"
    "Requested deployment of environment: project: test_project, PR: 133."
    "- would exceed the configured limit"
    "Lagoon environment limit exceeded."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Debug: deploy output is surfaced when VORTEX_DEBUG is enabled" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"
  export VORTEX_DEBUG=1

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy branch --branch test-branch # 0 # Deployment of branch test-branch triggered."
    "Deployment of branch test-branch triggered."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Debug: failed deploy surfaces its error when VORTEX_DEBUG is enabled" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"
  export VORTEX_DEBUG=1

  # Mock a deploy failure unrelated to environment limits.
  local deploy_error="Error: deployment rejected by policy."

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy branch --branch test-branch # 1 # ${deploy_error}"
    "Error: deployment rejected by policy."
    "[FAIL] Failed to request deployment of environment: project: test_project, branch: test-branch."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Failure: failed deploy surfaces its error without debug mode" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  # Mock a deploy failure unrelated to environment limits.
  local deploy_error="Error: deployment rejected by policy."

  declare -a STEPS=(
    "Started Lagoon deployment."
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    "Deploying environment: project: test_project, branch: test-branch."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy branch --branch test-branch # 1 # ${deploy_error}"
    "- Requested deployment of environment: project: test_project, branch: test-branch."
    "[FAIL] Failed to request deployment of environment: project: test_project, branch: test-branch."
    "Error: deployment rejected by policy."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Failure: failed branch redeploy restores the override flag before reporting the failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_ACTION="deploy_override_db"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  local existing_env_json='{"data":[{"name":"test-branch","deploytype":"branch"}]}'

  # Mock a deploy failure unrelated to environment limits.
  local deploy_error="Error: deployment rejected by policy."

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_env_json}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment test-branch --reveal --output-json # {\"data\":[{\"scope\":\"GLOBAL\",\"name\":\"VORTEX_PROVISION_OVERRIDE_DB\",\"value\":\"0\"}]}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment test-branch --name VORTEX_PROVISION_OVERRIDE_DB --value 1 --scope GLOBAL"
    "Redeploying environment: project: test_project, branch: test-branch."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy latest --environment test-branch # 1 # ${deploy_error}"
    "- Requested redeployment of environment: project: test_project, branch: test-branch."
    "@sleep 10"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment test-branch --name VORTEX_PROVISION_OVERRIDE_DB --value 0 --scope GLOBAL"
    "Restored a database import override flag to 0."
    "[FAIL] Failed to request redeployment of environment: project: test_project, branch: test-branch."
    "Error: deployment rejected by policy."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Failure: failed PR redeploy restores the override flag before reporting the failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_PR="456"
  export VORTEX_DEPLOY_BRANCH="feature-branch"
  export VORTEX_DEPLOY_PR_HEAD="origin/feature-branch"
  export VORTEX_DEPLOY_PR_BASE_BRANCH="develop"
  export VORTEX_DEPLOY_ACTION="deploy_override_db"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  local existing_pr_env_json='{"data":[{"name":"pr-456","deploytype":"pullrequest"}]}'

  # Mock a deploy failure unrelated to environment limits.
  local deploy_error="Error: deployment rejected by policy."

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # ${existing_pr_env_json}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list variables --environment pr-456 --reveal --output-json # {\"data\":[{\"scope\":\"GLOBAL\",\"name\":\"VORTEX_PROVISION_OVERRIDE_DB\",\"value\":\"0\"}]}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment pr-456 --name VORTEX_PROVISION_OVERRIDE_DB --value 1 --scope GLOBAL"
    "Redeploying environment: project: test_project, PR: 456."
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy pullrequest --number 456 --base-branch-name develop --base-branch-ref origin/develop --head-branch-name feature-branch --head-branch-ref origin/feature-branch --title pr-456 # 1 # ${deploy_error}"
    "- Requested redeployment of environment: project: test_project, PR: 456."
    "@sleep 10"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project update variable --environment pr-456 --name VORTEX_PROVISION_OVERRIDE_DB --value 0 --scope GLOBAL"
    "Restored a database import override flag to 0."
    "[FAIL] Failed to request redeployment of environment: project: test_project, PR: 456."
    "Error: deployment rejected by policy."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Failure: deploy that fails without any output still reports the failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy branch --branch test-branch # 1"
    "[FAIL] Failed to request deployment of environment: project: test_project, branch: test-branch."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Successful deploy does not surface its output without debug mode" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key

  export LAGOON_PROJECT="test_project"
  export VORTEX_DEPLOY_BRANCH="test-branch"
  export VORTEX_DEPLOY_LAGOON_INSTANCE="amazeeio"

  # shellcheck disable=SC2034
  declare -a STEPS=(
    "@ssh-add -l # ${HOME}/.ssh/id_rsa"
    "@lagoon config add --force --lagoon amazeeio --graphql https://api.amazeeio.cloud/graphql --hostname token.amazeeio.cloud --port 22"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project list environments --output-json --pretty # {\"data\":[]}"
    "@lagoon --force --skip-update-check --ssh-key ${HOME}/.ssh/id_rsa --lagoon amazeeio --project test_project deploy branch --branch test-branch # 0 # Deployment of branch test-branch triggered."
    "- Deployment of branch test-branch triggered."
    "Finished Lagoon deployment."
  )

  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-lagoon
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}
