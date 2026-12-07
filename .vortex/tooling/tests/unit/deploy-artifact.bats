#!/usr/bin/env bats
#
# Unit tests for the 'vortex-deploy-artifact' script.
#
# shellcheck disable=SC2030,SC2031,SC2129,SC2155,SC2034

load ../_helper.bash

@test "Deployment is skipped when VORTEX_DEPLOY_SKIP=1" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEPLOY_SKIP="1"
  export VORTEX_DEPLOY_TYPES="artifact"

  run .vortex/tooling/src/vortex-deploy

  assert_success

  assert_output_contains "Found flag to skip all deployments."
  assert_output_contains "Skipped deployment"

  popd >/dev/null
}

@test "Missing or Invalid VORTEX_DEPLOY_TYPES" {
  echo "Move to ${LOCAL_REPO_DIR}"
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEPLOY_TYPES=""
  run ahoy deploy
  assert_failure

  assert_output_contains "Missing required value for VORTEX_DEPLOY_TYPES. Must be a combination of comma-separated values (to support multiple deployments): artifact, webhook, lagoon."

  popd >/dev/null
}

@test "Check setting and default values for required variables" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Note the following variables have default values
  # so the check for empty string is redundant:
  #  - VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME
  #  - VORTEX_DEPLOY_ARTIFACT_ROOT
  #  - VORTEX_DEPLOY_ARTIFACT_LOG

  unset VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE
  unset VORTEX_DEPLOY_ARTIFACT_DST_BRANCH
  unset VORTEX_DEPLOY_ARTIFACT_SRC
  unset VORTEX_DEPLOY_ARTIFACT_ROOT
  unset VORTEX_DEPLOY_ARTIFACT_LOG

  run .vortex/tooling/src/vortex-deploy-artifact
  assert_failure
  assert_output_contains "Missing required value for VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE."

  export VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE="git@github.com:yourorg/your-repo-destination.git"

  run .vortex/tooling/src/vortex-deploy-artifact
  assert_failure
  assert_output_contains "Missing required value for VORTEX_DEPLOY_ARTIFACT_SRC."

  export VORTEX_DEPLOY_ARTIFACT_SRC="dist"

  run .vortex/tooling/src/vortex-deploy-artifact
  assert_failure
  assert_output_contains "Missing required value for VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL."

  popd >/dev/null
}

@test "Artifact deployment fails when SHA256 checksum does not match" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  fixture_robo
  export VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE="git@github.com:yourorg/your-repo-destination.git"
  export VORTEX_DEPLOY_ARTIFACT_DST_BRANCH="main"
  export VORTEX_DEPLOY_ARTIFACT_SRC="dist"
  export VORTEX_DEPLOY_ARTIFACT_ROOT="."
  export VORTEX_DEPLOY_ARTIFACT_LOG="deploy-report.txt"
  export VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME="test_user"
  export VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL="test_user@example.com"
  local file=${HOME}/.ssh/id_rsa

  declare -a STEPS=(
    "@git config --global user.name #"
    "@git config --global user.name ${VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME} # 0 #"
    "@git config --global user.email #"
    "@git config --global user.email ${VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL} # 0 #"
    "@ssh-add -l # ${file}"
    "@curl -sS -L https://github.com/drevops/git-artifact/releases/download/1.11.1/git-artifact -o ${TMPDIR:-/tmp}/git-artifact"
    "@sha256sum -c # 1"
    "SHA256 checksum verification failed for git-artifact binary."
    "- Finished artifact deployment."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-artifact
  assert_failure

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Artifact deployment, global git username and email configured, default SSH Key" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  fixture_robo
  export VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE="git@github.com:yourorg/your-repo-destination.git"
  export VORTEX_DEPLOY_ARTIFACT_DST_BRANCH="main"
  export VORTEX_DEPLOY_ARTIFACT_SRC="dist"
  export VORTEX_DEPLOY_ARTIFACT_ROOT="."
  export VORTEX_DEPLOY_ARTIFACT_LOG="deploy-report.txt"
  export VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME="test_user"
  export VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL="test_user@example.com"
  local file=${HOME}/.ssh/id_rsa

  # Ensure cleanup stays disabled regardless of any inherited environment.
  unset VORTEX_DEPLOY_ARTIFACT_CLEANUP_PATTERN
  unset VORTEX_DEPLOY_ARTIFACT_CLEANUP_AGE

  # Echo git-artifact's arguments so the absence of cleanup flags can be
  # asserted when no cleanup pattern is set.
  printf '#!/usr/bin/env bash\necho "ARTIFACT_ARGS: $*"\n' >"${TMPDIR:-/tmp}/git-artifact"
  chmod +x "${TMPDIR:-/tmp}/git-artifact"

  mock_realpath=$(mock_command "realpath")
  mock_set_output "${mock_realpath}" "${BUILD_DIR}/deploy_root" 1
  mock_set_output "${mock_realpath}" "${BUILD_DIR}/deploy_src" 2

  declare -a STEPS=(
    "- Missing required value for VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE."
    "- Missing required value for VORTEX_DEPLOY_ARTIFACT_SRC."
    "- Missing required value for VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL."
    "@git config --global user.name #"
    "Configuring global git user name."
    "@git config --global user.name ${VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME} # 0 #"
    "Configured global git user name."
    "@git config --global user.email #"
    "Configuring global git user email."
    "@git config --global user.email ${VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL} # 0 #"
    "Configured global git user email."
    "Using SSH key file ${file}."
    "@ssh-add -l # ${file}"
    "SSH agent already has ${file} key loaded."
    "Installing artifact builder."
    "@curl -sS -L https://github.com/drevops/git-artifact/releases/download/1.11.1/git-artifact -o ${TMPDIR:-/tmp}/git-artifact"
    "@sha256sum -c"
    "@chmod +x ${TMPDIR:-/tmp}/git-artifact"
    "Installed artifact builder."
    "Copying git repo files meta file to the deploy code repo."
    "Copied git repo files meta file to the deploy code repo."
    "Copying deployment .gitignore as it may not exist in deploy code source files."
    "Copied deployment .gitignore."
    "Running artifact builder."
    "Ran artifact builder."
    "Finished artifact deployment."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-artifact
  assert_success

  assert_output_contains "ARTIFACT_ARGS: git@github.com:yourorg/your-repo-destination.git --root=${BUILD_DIR}/deploy_root --source=${BUILD_DIR}/deploy_src --branch=main --gitignore=${BUILD_DIR}/deploy_src/.gitignore.artifact --log=deploy-report.txt -vvv"

  steps_run "assert" "${mocks[@]}"
  assert_equal "2" "$(mock_get_call_num "${mock_realpath}" 1)"

  popd >/dev/null
}

@test "Artifact deployment passes stale branch cleanup flags when a cleanup pattern is set" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  fixture_robo

  # Echo git-artifact's arguments so the cleanup flags can be asserted.
  printf '#!/usr/bin/env bash\necho "ARTIFACT_ARGS: $*"\n' >"${TMPDIR:-/tmp}/git-artifact"
  chmod +x "${TMPDIR:-/tmp}/git-artifact"

  export VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE="git@github.com:yourorg/your-repo-destination.git"
  export VORTEX_DEPLOY_ARTIFACT_DST_BRANCH="main"
  export VORTEX_DEPLOY_ARTIFACT_SRC="dist"
  export VORTEX_DEPLOY_ARTIFACT_ROOT="."
  export VORTEX_DEPLOY_ARTIFACT_LOG="deploy-report.txt"
  export VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME="test_user"
  export VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL="test_user@example.com"
  export VORTEX_DEPLOY_ARTIFACT_CLEANUP_PATTERN="feature/*,bugfix/*"
  export VORTEX_DEPLOY_ARTIFACT_CLEANUP_AGE="3"
  local file=${HOME}/.ssh/id_rsa

  mock_realpath=$(mock_command "realpath")
  mock_set_output "${mock_realpath}" "${BUILD_DIR}/deploy_root" 1
  mock_set_output "${mock_realpath}" "${BUILD_DIR}/deploy_src" 2

  declare -a STEPS=(
    "@git config --global user.name #"
    "@git config --global user.name ${VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME} # 0 #"
    "@git config --global user.email #"
    "@git config --global user.email ${VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL} # 0 #"
    "@ssh-add -l # ${file}"
    "@curl -sS -L https://github.com/drevops/git-artifact/releases/download/1.11.1/git-artifact -o ${TMPDIR:-/tmp}/git-artifact"
    "@sha256sum -c"
    "@chmod +x ${TMPDIR:-/tmp}/git-artifact"
    "Running artifact builder."
    "Ran artifact builder."
    "Finished artifact deployment."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-artifact
  assert_success

  assert_output_contains "ARTIFACT_ARGS: git@github.com:yourorg/your-repo-destination.git --root=${BUILD_DIR}/deploy_root --source=${BUILD_DIR}/deploy_src --branch=main --gitignore=${BUILD_DIR}/deploy_src/.gitignore.artifact --log=deploy-report.txt --cleanup-stale --cleanup-pattern=feature/*,bugfix/* --cleanup-age=3 -vvv"

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Artifact deployment allows a classical SSH handshake when VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE is set" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  fixture_robo

  # Echo git-artifact's arguments so the key exchange flag can be asserted.
  printf '#!/usr/bin/env bash\necho "ARTIFACT_ARGS: $*"\n' >"${TMPDIR:-/tmp}/git-artifact"
  chmod +x "${TMPDIR:-/tmp}/git-artifact"

  export VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE="git@github.com:yourorg/your-repo-destination.git"
  export VORTEX_DEPLOY_ARTIFACT_DST_BRANCH="main"
  export VORTEX_DEPLOY_ARTIFACT_SRC="dist"
  export VORTEX_DEPLOY_ARTIFACT_ROOT="."
  export VORTEX_DEPLOY_ARTIFACT_LOG="deploy-report.txt"
  export VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME="test_user"
  export VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL="test_user@example.com"
  export VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE=1
  unset VORTEX_DEPLOY_ARTIFACT_CLEANUP_PATTERN
  local file=${HOME}/.ssh/id_rsa

  mock_realpath=$(mock_command "realpath")
  mock_set_output "${mock_realpath}" "${BUILD_DIR}/deploy_root" 1
  mock_set_output "${mock_realpath}" "${BUILD_DIR}/deploy_src" 2

  declare -a STEPS=(
    "@git config --global user.name #"
    "@git config --global user.name ${VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME} # 0 #"
    "@git config --global user.email #"
    "@git config --global user.email ${VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL} # 0 #"
    "Allowing a classical SSH handshake because VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE is set."
    "@ssh-add -l # ${file}"
    "@curl -sS -L https://github.com/drevops/git-artifact/releases/download/1.11.1/git-artifact -o ${TMPDIR:-/tmp}/git-artifact"
    "@sha256sum -c"
    "@chmod +x ${TMPDIR:-/tmp}/git-artifact"
    "Ran artifact builder."
    "Finished artifact deployment."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-deploy-artifact
  assert_success

  assert_output_contains "ARTIFACT_ARGS: git@github.com:yourorg/your-repo-destination.git --root=${BUILD_DIR}/deploy_root --source=${BUILD_DIR}/deploy_src --branch=main --gitignore=${BUILD_DIR}/deploy_src/.gitignore.artifact --log=deploy-report.txt --allow-classical-kex -vvv"

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}
