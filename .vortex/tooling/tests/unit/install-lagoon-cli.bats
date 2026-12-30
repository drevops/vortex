#!/usr/bin/env bats
##
# Unit tests for the 'vortex-install-lagoon-cli' script.
#
# shellcheck disable=SC2016,SC2030,SC2031,SC2034

load ../_helper.bash

EMPTY_SHA256="e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855"

setup_lagoon_cli() {
  unset VORTEX_LAGOONCLI_PATH VORTEX_LAGOONCLI_FORCE_INSTALL VORTEX_LAGOONCLI_VERSION VORTEX_LAGOONCLI_SHA256

  platform=$(uname -s | tr '[:upper:]' '[:lower:]')
  arch_suffix=$(uname -m | sed 's/x86_64/amd64/;s/aarch64/arm64/')

  # Source the script the way the calling scripts do, then run the CLI.
  cat >"${BUILD_DIR}/caller" <<'EOF'
[ "${VORTEX_DEBUG-}" = "1" ] && set -x
. .vortex/tooling/src/vortex-install-lagoon-cli
lagoon --version
EOF
}

@test "install-lagoon-cli: skips the installation when the CLI is available" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_lagoon_cli

  mock_curl=$(mock_command "curl")

  declare -a STEPS=(
    "@lagoon --version # 0 # EXISTING_LAGOON"
    "EXISTING_LAGOON"
    "- Installing Lagoon CLI."
  )

  mocks="$(steps_run "setup")"
  run bash "${BUILD_DIR}/caller"
  assert_success
  steps_run "assert" "${mocks[@]}"
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null || exit 1
}

@test "install-lagoon-cli: installs the set version ahead of an existing CLI when forced" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_lagoon_cli

  cli_sha256="$(fixture_lagoon_cli "${BUILD_DIR}/lagoon-fixture")"
  export VORTEX_LAGOONCLI_FORCE_INSTALL="1"
  export VORTEX_LAGOONCLI_PATH="${BUILD_DIR}"
  export VORTEX_LAGOONCLI_VERSION="v1.2.3"
  export VORTEX_LAGOONCLI_SHA256="other-platform:0000 ${platform}-${arch_suffix}:${cli_sha256}"

  download_url="https://github.com/uselagoon/lagoon-cli/releases/download/v1.2.3/lagoon-cli-v1.2.3-${platform}-${arch_suffix}"

  # An older CLI earlier on the path must not shadow the verified install.
  mock_command "lagoon" >/dev/null

  declare -a STEPS=(
    "Installing Lagoon CLI."
    "Downloading Lagoon CLI from ${download_url}."
    "@curl -fSLs -o ${BUILD_DIR}/lagoon ${download_url} # 0 # # cp ${BUILD_DIR}/lagoon-fixture ${BUILD_DIR}/lagoon"
    "Verifying Lagoon CLI checksum."
    "Installing Lagoon CLI to ${BUILD_DIR}/lagoon."
    "[ OK ] Installed Lagoon CLI."
    "INSTALLED_LAGOON --version"
  )

  mocks="$(steps_run "setup")"
  run bash "${BUILD_DIR}/caller"
  assert_success
  steps_run "assert" "${mocks[@]}"
  assert_file_exists "${BUILD_DIR}/lagoon"

  popd >/dev/null || exit 1
}

@test "install-lagoon-cli: installs into a private temporary directory by default" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_lagoon_cli

  cli_sha256="$(fixture_lagoon_cli "${BUILD_DIR}/lagoon-fixture")"
  export VORTEX_LAGOONCLI_FORCE_INSTALL="1"
  export VORTEX_LAGOONCLI_SHA256="${platform}-${arch_suffix}:${cli_sha256}"

  declare -a STEPS=(
    "@curl * # 0 # # cp ${BUILD_DIR}/lagoon-fixture \"\${3}\""
    "[ OK ] Installed Lagoon CLI."
    "- Installing Lagoon CLI to /tmp/lagoon."
    "INSTALLED_LAGOON --version"
    "INSTALLED_LAGOON_DIR_PRIVATE"
  )

  mocks="$(steps_run "setup")"
  run bash "${BUILD_DIR}/caller"
  assert_success
  steps_run "assert" "${mocks[@]}"

  # The directory the script created is removed when the calling script exits.
  cli_dir="$(printf '%s\n' "${output}" | sed -n 's/.*Installing Lagoon CLI to \(.*\)\/lagoon\.$/\1/p')"
  assert_not_empty "${cli_dir}"
  assert_dir_not_exists "${cli_dir}"

  popd >/dev/null || exit 1
}

@test "install-lagoon-cli: fails and removes the CLI when the default checksum does not match" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_lagoon_cli

  export VORTEX_LAGOONCLI_FORCE_INSTALL="1"
  export VORTEX_LAGOONCLI_PATH="${BUILD_DIR}"

  declare -a STEPS=(
    "Downloading Lagoon CLI from https://github.com/uselagoon/lagoon-cli/releases/download/v0.33.0/lagoon-cli-v0.33.0-${platform}-${arch_suffix}."
    "@curl * # 0 # # touch ${BUILD_DIR}/lagoon"
    "Verifying Lagoon CLI checksum."
    "[FAIL] Lagoon CLI checksum does not match VORTEX_LAGOONCLI_SHA256."
    "- Installed Lagoon CLI."
  )

  mocks="$(steps_run "setup")"
  run bash "${BUILD_DIR}/caller"
  assert_failure
  steps_run "assert" "${mocks[@]}"
  assert_file_not_exists "${BUILD_DIR}/lagoon"

  popd >/dev/null || exit 1
}

@test "install-lagoon-cli: fails when no checksum is set for the platform" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_lagoon_cli

  export VORTEX_LAGOONCLI_FORCE_INSTALL="1"
  export VORTEX_LAGOONCLI_PATH="${BUILD_DIR}"
  export VORTEX_LAGOONCLI_SHA256="other-platform:${EMPTY_SHA256}"

  mock_curl=$(mock_command "curl")

  run bash "${BUILD_DIR}/caller"
  assert_failure
  assert_output_contains "[FAIL] Missing Lagoon CLI checksum for ${platform}-${arch_suffix} in VORTEX_LAGOONCLI_SHA256."
  assert_output_not_contains "Downloading Lagoon CLI from"
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null || exit 1
}

@test "install-lagoon-cli: fails when the download fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_lagoon_cli

  export VORTEX_LAGOONCLI_FORCE_INSTALL="1"
  export VORTEX_LAGOONCLI_PATH="${BUILD_DIR}"

  declare -a STEPS=(
    "@curl * # 22"
    "- Verifying Lagoon CLI checksum."
    "- Installed Lagoon CLI."
  )

  mocks="$(steps_run "setup")"
  run bash "${BUILD_DIR}/caller"
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "install-lagoon-cli: does not trace exported values when the calling script has tracing on" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  setup_lagoon_cli

  export VORTEX_DEBUG="1"
  export TEST_TOKEN="test-token-value"

  declare -a STEPS=(
    "@lagoon --version # 0 # EXISTING_LAGOON"
    "+ command -v lagoon"
    "EXISTING_LAGOON"
    "- test-token-value"
  )

  mocks="$(steps_run "setup")"
  # kcov collects coverage through BASH_ENV and BASH_XTRACEFD, which sends
  # the trace away from the asserted output.
  run env -u BASH_ENV -u BASH_XTRACEFD -u PS4 bash "${BUILD_DIR}/caller"
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}
