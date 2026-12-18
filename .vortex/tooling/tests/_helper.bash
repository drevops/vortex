#!/usr/bin/env bash
#
# Helpers related to Vortex common testing functionality.
#
# In some cases, shell may report platform incorrectly. Run with forced platform:
# DOCKER_DEFAULT_PLATFORM=linux/amd64 bats --tap tests/unit/test.bats
#
# shellcheck disable=SC2155,SC2119,SC2120,SC2044,SC2294
#

################################################################################
#                       BATS HOOK IMPLEMENTATIONS                              #
################################################################################

setup() {
  # The root directory of the project. BATS_TEST_DIRNAME is
  # .vortex/tooling/tests/unit; go up four levels to reach the repo root.
  export ROOT_DIR="$(cd "${BATS_TEST_DIRNAME}/../../../.." && pwd)"

  [ ! -d "${ROOT_DIR}/.vortex" ] && echo 'ERROR: The test should be run from the ".vortex" directory.' && exit 1

  ##
  ## Phase 1: Framework setup.
  ##

  # NOTE: If Docker tests fail, re-run with custom temporary directory
  # (must be pre-created): TMPDIR=${HOME}/.bats-tmp bats <testfile>'

  # LCOV_EXCL_START
  if [ -n "${DOCKER_DEFAULT_PLATFORM:-}" ]; then
    if [ "${BATS_VERBOSE_RUN:-}" = "1" ] || [ "${TEST_VORTEX_DEBUG:-}" = "1" ]; then
      echo "Using ${DOCKER_DEFAULT_PLATFORM} platform architecture."
    fi
  fi
  # LCOV_EXCL_STOP

  # Register a path to libraries.
  export BATS_LIB_PATH="${ROOT_DIR}/.vortex/tooling/node_modules"

  # Load 'bats-helpers' library.
  BATS_HELPERS_ASSERT_DIR_EXCLUDE=("vortex" ".data")
  export BATS_HELPERS_ASSERT_DIR_EXCLUDE
  bats_load_library bats-helpers

  # Setup command mocking.
  mock_setup

  # Isolate the SSH agent from tests. Scripts under test call `ssh-add`, which
  # reaches the agent via the inherited SSH_AUTH_SOCK - a socket the HOME
  # override does not sandbox. Stub `ssh-add` (the only agent-mutating command)
  # so a test can never read, pollute or, with VORTEX_SSH_REMOVE_ALL_KEYS=1,
  # wipe the real agent of the developer running the suite. Tests that assert
  # specific `ssh-add` calls override this with their own mock via steps_run.
  mock_command "ssh-add" >/dev/null

  ##
  ## Phase 2: Pre-flight checks.
  ##

  # Override real secrets with test secrets.
  # For the development of the tests locally, export `TEST_` variables in your
  # shell before running the tests.
  export VORTEX_CONTAINER_REGISTRY_USER="${TEST_VORTEX_CONTAINER_REGISTRY_USER:-}"
  export VORTEX_CONTAINER_REGISTRY_PASS="${TEST_VORTEX_CONTAINER_REGISTRY_PASS:-}"

  # The installer reference to use for tests.
  export TEST_INSTALLER_REF="${TEST_INSTALLER_REF:-main}"

  # Preflight checks.
  # @formatter:off
  command -v curl >/dev/null || (echo "[ERROR] curl command is not available." && exit 1)
  command -v composer >/dev/null || (echo "[ERROR] composer command is not available." && exit 1)
  command -v docker >/dev/null || (echo "[ERROR] docker command is not available." && exit 1)
  command -v ahoy >/dev/null || (echo "[ERROR] ahoy command is not available." && exit 1)
  command -v jq >/dev/null || (echo "[ERROR] jq command is not available." && exit 1)
  # @formatter:on

  ##
  ## Phase 3: Application test directories structure setup.
  ##

  # To run installation tests, several fixture directories are required.
  # They are defined and created in setup() test method.
  #
  # Root build directory where the rest of fixture directories located.
  # The "build" in this context is a place to store assets produced by the
  # installer script during the test.
  export BUILD_DIR="${BUILD_DIR:-"${BATS_TEST_TMPDIR//\/\//\/}/vortex-$(date +%s)"}"

  # Directory where the installer script is executed.
  # May have existing project files (e.g. from previous installations) or be
  # empty (to facilitate brand-new install).
  export CURRENT_PROJECT_DIR="${BUILD_DIR}/star_wars"

  # Directory where Vortex may be installed into.
  # By default, install uses ${CURRENT_PROJECT_DIR} as a destination, but we use
  # ${DST_PROJECT_DIR} to test a scenario where different destination is provided.
  export DST_PROJECT_DIR="${BUILD_DIR}/dst"

  # Directory where the installer script will be sourcing the instance of Vortex.
  # As a part of test setup, the local copy of Vortex at the last commit is
  # copied to this location. This means that during development of tests local
  # changes need to be committed.
  export LOCAL_REPO_DIR="${BUILD_DIR}/local_repo"

  # Directory where the application may store it's temporary files.
  export APP_TMP_DIR="${BUILD_DIR}/tmp"

  fixture_prepare_dir "${BUILD_DIR}"
  fixture_prepare_dir "${CURRENT_PROJECT_DIR}"
  fixture_prepare_dir "${DST_PROJECT_DIR}"
  fixture_prepare_dir "${LOCAL_REPO_DIR}"
  fixture_prepare_dir "${APP_TMP_DIR}"

  ##
  ## Phase 4: Application variables setup.
  ##

  # Isolate variables set in CI.
  unset VORTEX_FETCH_DB_SOURCE
  unset VORTEX_DB_IMAGE
  unset VORTEX_FETCH_DB_FORCE
  unset VORTEX_FETCH_DB_FRESH
  unset VORTEX_FETCH_DB_STORE
  unset VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED
  unset VORTEX_PUSH_DB_PROCEED
  unset VORTEX_PUSH_DB_DESTINATIONS
  unset VORTEX_PUSH_DB_FILE_SUFFIX
  unset VORTEX_PUSH_DB_TIMESTAMPED_COPY
  unset VORTEX_SSH_KNOWN_HOSTS
  unset VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE
  unset VORTEX_SSH_ALLOW_LEGACY_KEY
  unset VORTEX_CI_IMAGE_TRANSPORT
  unset VORTEX_CI_IMAGE_REPOSITORY
  unset VORTEX_CI_IMAGE_TAG
  unset VORTEX_CI_IMAGE_DIR
  unset VORTEX_CI_IMAGE_REGISTRY_USER
  unset VORTEX_CI_IMAGE_REGISTRY_PASS

  # The SSH setup requires pinned host keys when CI is 'true'. Tests that cover
  # that path export it themselves.
  unset CI

  # Isolate ambient credentials from the scripts under test. Scripts fall back
  # to these unprefixed values whenever their own variable is unset or empty,
  # and their `.env` loader restores the saved environment last - so a value
  # exported by the developer's shell wins over `.env` and reaches the script.
  # Left in place, a script would authenticate against a real service instead
  # of stopping at the guard a test asserts. Tests that need a credential
  # export an explicit literal of their own.
  unset GITHUB_TOKEN
  unset VORTEX_NOTIFY_GITHUB_TOKEN
  unset NEWRELIC_USER_KEY
  unset S3_ACCESS_KEY
  unset S3_SECRET_KEY

  # Point the container registry credential store at the per-test build
  # directory. Unsetting is not enough here: the consuming default resolves to
  # "${HOME}/.docker", so an unset value reads the real credential store of the
  # developer running the suite instead of an empty one.
  export DOCKER_CONFIG="${BUILD_DIR}/.docker"

  # Disable interactive prompts during tests.
  export AHOY_CONFIRM_RESPONSE=y
  # Disable waiting when interactive prompts are disabled durin tests.
  export AHOY_CONFIRM_WAIT_SKIP=1

  # Disable Doctor checks used on host machine.
  export VORTEX_DOCTOR_CHECK_TOOLS=0
  export VORTEX_DOCTOR_CHECK_PYGMY=0
  export VORTEX_DOCTOR_CHECK_PORT=0
  export VORTEX_DOCTOR_CHECK_SSH=0
  export VORTEX_DOCTOR_CHECK_WEBSERVER=0
  export VORTEX_DOCTOR_CHECK_BOOTSTRAP=0

  # Allow to override debug variables from environment when developing tests.
  export VORTEX_DEBUG="${TEST_VORTEX_DEBUG:-}"

  ##
  ## Phase 5: SUT files setup.
  ##

  # Copy Vortex at the last commit.
  fixture_local_repo "${LOCAL_REPO_DIR}" >/dev/null

  # Prepare global git config and ignore files required for testing cleanup scenarios.
  fixture_global_gitconfig
  fixture_global_gitignore

  ##
  ## Phase 6: Setting debug mode.
  ##

  # Print debug if "--verbose-run" is passed or TEST_VORTEX_DEBUG is set to "1".
  if [ "${BATS_VERBOSE_RUN:-}" = "1" ] || [ "${TEST_VORTEX_DEBUG:-}" = "1" ]; then
    echo "Verbose run enabled." >&3
    echo "BUILD_DIR: ${BUILD_DIR}" >&3
    export BATS_HELPERS_STEPS_DEBUG=1
  fi

  # Change directory to the current project directory for each test. Tests
  # requiring to operate outside of CURRENT_PROJECT_DIR (like deployment tests)
  # should change directory explicitly within their tests.
  pushd "${CURRENT_PROJECT_DIR}" >/dev/null || exit 1
}

teardown() {
  fixture_global_gitignore_restore
  popd >/dev/null || cd "${ROOT_DIR}" || exit 1
}

################################################################################
#                               FIXTURES                                       #
################################################################################

# Prepare local repository from the current codebase.
fixture_local_repo() {
  local dir="${1:-$(pwd)}"
  local do_copy_code="${2:-1}"
  local commit

  if [ "${do_copy_code:-}" -eq 1 ]; then
    fixture_prepare_dir "${dir}"
    export BATS_HELPERS_FIXTURE_EXPORT_CODEBASE_ENABLED=1
    fixture_export_codebase "${dir}" "${ROOT_DIR}"
  fi

  git_init 0 "${dir}"
  [ "$(git config --global user.name)" = "" ] && echo "Configuring global test git user name." && git config --global user.name "Some User"
  [ "$(git config --global user.email)" = "" ] && echo "Configuring global test git user email." && git config --global user.email "some.user@example.com"
  commit=$(git_add_all_commit "Initial commit" "${dir}")

  echo "${commit}"
}

fixture_global_gitconfig() {
  git config --global init.defaultBranch >/dev/null || git config --global init.defaultBranch "main"
}

fixture_global_gitignore() {
  # Get current git global core.excludesfile setting.
  current_excludes_file="$(git config --global core.excludesfile 2>/dev/null || echo '')"

  # Save original excludesfile config for restore.
  echo "${current_excludes_file}" >/tmp/git_config_global_exclude

  # If no excludesfile is configured, use default location.
  if [ -z "${current_excludes_file}" ]; then
    filename="${HOME}/.gitignore"
  else
    filename="${current_excludes_file}"
  fi

  # Save the resolved path for restore.
  echo "${filename}" >/tmp/git_config_global_exclude_path

  # Back up existing file.
  if [ -f "${filename}" ]; then
    cp "${filename}" "${filename}.bak"
    echo "Global excludes file already exists: ${filename}"
    return
  fi

  # Create new global .gitignore with standard OS and IDE temporary files.
  cat <<EOT >"${filename}"
##
## Temporary files generated by various OSs and IDEs
##
Thumbs.db
._*
.DS_Store
.idea
.idea/*
*.sublime*
.project
.netbeans
.vscode
.vscode/*
nbproject
nbproject/*
.claude
.artifacts
EOT

  # Set the global git excludes file only if it wasn't already configured.
  if [ -z "${current_excludes_file}" ]; then
    git config --global core.excludesfile "${filename}"
    echo "Configured git to use global excludes file: ${filename}"
  fi

  echo "Created global excludes file: ${filename}"
}

fixture_global_gitignore_restore() {
  # Restore the gitignore file from backup using the path saved during setup,
  # not ${HOME} which may have been changed during the test.
  if [ -f "/tmp/git_config_global_exclude_path" ]; then
    filename="$(cat /tmp/git_config_global_exclude_path)"
  else
    filename="${HOME}/.gitignore"
  fi
  filename_backup="${filename}.bak"
  [ -f "${filename_backup}" ] && cp "${filename_backup}" "${filename}" && rm "${filename_backup}"

  # Restore the original core.excludesfile config.
  if [ -f "/tmp/git_config_global_exclude" ]; then
    original="$(cat /tmp/git_config_global_exclude)"
    if [ -n "${original}" ]; then
      git config --global core.excludesfile "${original}"
    fi
    rm -f /tmp/git_config_global_exclude /tmp/git_config_global_exclude_path
  fi
}

fixture_ssh_key_prepare() {
  export HOME="${BUILD_DIR}"
  export SSH_KEY_FIXTURE_DIR="${BUILD_DIR}/.ssh"
  fixture_prepare_dir "${SSH_KEY_FIXTURE_DIR}"
}

# Ed25519 keys under the 'id_rsa' names, as CircleCI writes 'id_rsa_<fingerprint>'
# whatever the key type.
fixture_ssh_key() {
  ssh-keygen -t ed25519 -C "" -N "" -f "${SSH_KEY_FIXTURE_DIR}/id_rsa" >/dev/null
  ssh-keygen -t ed25519 -C "" -N "" -f "${SSH_KEY_FIXTURE_DIR}/id_rsa_TEST" >/dev/null
}

fixture_ssh_key_with_suffix() {
  local suffix="${1:-TEST}"
  ssh-keygen -t ed25519 -C "" -N "" -f "${SSH_KEY_FIXTURE_DIR}/id_rsa_${suffix}" >/dev/null
}

fixture_ssh_key_of_type() {
  local type="${1}"
  local name="${2}"
  ssh-keygen -t "${type}" -C "" -N "" -f "${SSH_KEY_FIXTURE_DIR}/${name}" >/dev/null
}

fixture_docker_config_file() {
  fixture_prepare_dir "${BUILD_DIR}/.docker"
  touch "${BUILD_DIR}/.docker/config.json"
  echo "{\"auths\": {\"${1:-docker.io}\": {\"auth\": \"bXl1c2VybmFtZTpteXBhc3N3b123\"}}}" >"${BUILD_DIR}/.docker/config.json"
}

fixture_robo() {
  export HOME="${BUILD_DIR}"
  fixture_prepare_dir "${HOME}/.composer/vendor/bin"
  touch "${HOME}/.composer/vendor/bin/robo"
  chmod +x "${HOME}/.composer/vendor/bin/robo"

  # Also create a mock for git-artifact.
  touch "${TMPDIR:-/tmp}"/git-artifact
  chmod +x "${TMPDIR:-/tmp}"/git-artifact
}

# Write a stand-in Lagoon CLI binary to the given path and print its SHA256
# checksum. The binary echoes its arguments after 'INSTALLED_LAGOON' and
# prints 'INSTALLED_LAGOON_DIR_PRIVATE' when its directory has mode 0700.
fixture_lagoon_cli() {
  local file="${1}"

  cat >"${file}" <<'EOF'
#!/usr/bin/env bash
echo "INSTALLED_LAGOON ${*}"
find "$(dirname "${0}")" -maxdepth 0 -perm 0700 -exec echo "INSTALLED_LAGOON_DIR_PRIVATE" \;
EOF

  local checksum
  checksum="$(sha256sum "${file}")"
  echo "${checksum%% *}"
}

################################################################################
#                               UTILITIES                                      #
################################################################################

git_init() {
  local allow_receive_update="${1:-0}"
  local dir="${2:-$(pwd)}"

  assert_git_not_repo "${dir}"
  git --work-tree="${dir}" --git-dir="${dir}/.git" init >/dev/null

  if [ "${allow_receive_update:-}" -eq 1 ]; then
    git --work-tree="${dir}" --git-dir="${dir}/.git" config receive.denyCurrentBranch updateInstead >/dev/null
  fi
}

git_add() {
  local file="${1}"
  local dir="${2:-$(pwd)}"
  git --work-tree="${dir}" --git-dir="${dir}/.git" add "${dir}/${file}" >/dev/null
}

git_add_force() {
  local file="${1}"
  local dir="${2:-$(pwd)}"
  git --work-tree="${dir}" --git-dir="${dir}/.git" add -f "${dir}/${file}" >/dev/null
}

git_commit() {
  local message="${1}"
  local dir="${2:-$(pwd)}"

  assert_git_repo "${dir}"

  git --work-tree="${dir}" --git-dir="${dir}/.git" commit -m "${message}" >/dev/null
  commit=$(git --work-tree="${dir}" --git-dir="${dir}/.git" rev-parse HEAD)
  echo "${commit}"
}

git_add_all_commit() {
  local message="${1}"
  local dir="${2:-$(pwd)}"

  assert_git_repo "${dir}"

  git --work-tree="${dir}" --git-dir="${dir}/.git" add -A
  git --work-tree="${dir}" --git-dir="${dir}/.git" commit -m "${message}" >/dev/null
  commit=$(git --work-tree="${dir}" --git-dir="${dir}/.git" rev-parse HEAD)
  echo "${commit}"
}

##
# Creates a wrapper script for a globally available binary.
#
# Creates a wrapper script for a globally available binary in a specified
# directory and filename.
# This allows scripts that reference binaries in the specified directory to use
# the global command.
#
# Parameters:
#   - path_with_bin
#     The full path where the wrapper should be created
#     (e.g., "vendor/bin/custom_drush").
#   - global_bin (optional)
#     The name of the global binary for which the wrapper is being created.
#     Defaults to the bin name from path_with_bin if not provided.
#
# Usage:
#   create_global_command_wrapper "vendor/bin/custom_drush"  # uses "custom_drush" as global_bin
#   create_global_command_wrapper "vendor/bin/custom_drush" "drush"  # uses "drush" as global_bin
create_global_command_wrapper() {
  local path_with_bin="${1}"
  local global_bin="${2:-$(basename "${path_with_bin}")}"
  mkdir -p "$(dirname "${path_with_bin}")"
  cat <<EOL >"${path_with_bin}"
#!/bin/bash
${global_bin} "\$@"
EOL
  chmod +x "${path_with_bin}"
}

# Replaces a sibling tooling script with a stub that prints a marker. The script
# dispatches to siblings by explicit path, so a PATH-based mock cannot intercept
# them - the file itself must be replaced.
stub_sibling() {
  mkdir -p .vortex/tooling/src
  printf '#!/usr/bin/env bash\necho "%s"\n' "${2}" >".vortex/tooling/src/${1}"
  chmod +x ".vortex/tooling/src/${1}"
}
