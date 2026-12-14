#!/usr/bin/env bats
##
# Unit tests for the 'vortex-update' script.
#
# shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

# Test helper functions - do not mock output formatters as they are defined in the script

# Checksum of the 'installer' line that the mocked download writes.
INSTALLER_SUM="82a8f86fce67941686c364ddfa56423b39422a87e1336aa8d7d1ef18f4eca1c4"
WRONG_SUM="0000000000000000000000000000000000000000000000000000000000000000"
FINGERPRINT="BE1972E4A3147C3DC47CA41910EA19916EE32196"
OTHER_FINGERPRINT="0123456789ABCDEF0123456789ABCDEF01234567"
RELEASE_URL="https://github.com/drevops/vortex/releases/latest/download"
VERIFY_DIR=".vortex-installer-verify"

STEP_DOWNLOAD_INSTALLER="@curl -fsSL https://www.vortextemplate.com/v1/install?1234567890 -o installer.php # 0 #  # echo installer >installer.php"
STEP_DOWNLOAD_SUMS="@curl -fsSL ${RELEASE_URL}/SHA256SUMS -o ${VERIFY_DIR}/SHA256SUMS # 0 #  # printf '%s  installer.php\n' ${INSTALLER_SUM} >${VERIFY_DIR}/SHA256SUMS"
STEP_DOWNLOAD_SUMS_WRONG="@curl -fsSL ${RELEASE_URL}/SHA256SUMS -o ${VERIFY_DIR}/SHA256SUMS # 0 #  # printf '%s  installer.php\n' ${WRONG_SUM} >${VERIFY_DIR}/SHA256SUMS"
STEP_DOWNLOAD_SIGNATURE="@curl -fsSL ${RELEASE_URL}/SHA256SUMS.asc -o ${VERIFY_DIR}/SHA256SUMS.asc # 0 #  # echo signature >${VERIFY_DIR}/SHA256SUMS.asc"
STEP_DOWNLOAD_KEY="@curl -fsSL https://keys.openpgp.org/vks/v1/by-fingerprint/${FINGERPRINT} -o ${VERIFY_DIR}/signing-key.asc # 0"
STEP_DEARMOR_KEY="@gpg --homedir ${VERIFY_DIR}/gnupg --batch --yes --output ${VERIFY_DIR}/signing-key.gpg --dearmor ${VERIFY_DIR}/signing-key.asc # 0"
GPGV_ARGS="--homedir ${VERIFY_DIR}/gnupg --status-fd 1 --keyring ./${VERIFY_DIR}/signing-key.gpg ${VERIFY_DIR}/SHA256SUMS.asc ${VERIFY_DIR}/SHA256SUMS"

@test "Installer from the default URL is verified with checksum and signature" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "${STEP_DOWNLOAD_INSTALLER}"
    "${STEP_DOWNLOAD_SUMS}"
    "${STEP_DOWNLOAD_SIGNATURE}"
    "${STEP_DOWNLOAD_KEY}"
    "${STEP_DEARMOR_KEY}"
    "@gpgv ${GPGV_ARGS} # 0 # [GNUPG:] GOODSIG 10EA19916EE32196 Vortex\n[GNUPG:] VALIDSIG ${FINGERPRINT} 2026-11-09 1794263822 0 4 0 1 8 00 ${FINGERPRINT}"
    "@php installer.php --no-interaction --uri=https://github.com/drevops/vortex.git\#stable # 0"
    "Using installer script from URL: https://www.vortextemplate.com/v1/install"
    "Downloading installer to installer.php"
    "[TASK] Verifying installer checksum."
    "Downloading SHA256SUMS from ${RELEASE_URL}"
    "Downloading SHA256SUMS.asc from ${RELEASE_URL}"
    "[ OK ] Verified installer checksum."
    "[TASK] Verifying SHA256SUMS signature."
    "Downloading signing key ${FINGERPRINT} from keys.openpgp.org"
    "[ OK ] Verified SHA256SUMS signature."
    "- Installer checksum does not match SHA256SUMS."
    "- Skipped"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_success
  assert_dir_not_exists "${LOCAL_REPO_DIR}/${VERIFY_DIR}"

  popd >/dev/null || exit 1
}

@test "Script fails before downloading the installer when gpg is not available" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_command "curl" >/dev/null
  mock_command "php" >/dev/null

  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"
  # Avoid 'tput' in the output helpers, which the sandbox does not allow.
  export TERM="dumb"

  # The sandbox hides every command that is neither mocked nor allowed, 'gpg'
  # included.
  local checksum_cmd="shasum"
  command -v sha256sum >/dev/null && checksum_cmd="sha256sum"
  mock_sandbox_enable "date" "${checksum_cmd}"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  mock_sandbox_disable

  assert_failure
  assert_output_contains "[FAIL] Command gpg or gpgv is not available. Install GnuPG to verify the installer signature, for example with 'brew install gnupg' on macOS or 'apt-get install gnupg' on Debian and Ubuntu. To skip the signature verification, set VORTEX_INSTALLER_SKIP_SIGNATURE=1."
  assert_output_not_contains "Downloading installer"
  mock_assert_not_called "curl"
  mock_assert_not_called "php"
  assert_file_not_exists "${LOCAL_REPO_DIR}/installer.php"
  assert_dir_not_exists "${LOCAL_REPO_DIR}/${VERIFY_DIR}"

  popd >/dev/null || exit 1
}

@test "Signature verification is skipped with a warning when VORTEX_INSTALLER_SKIP_SIGNATURE is set and gpg is not available" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_INSTALLER_SKIP_SIGNATURE=1
  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"
  # Avoid 'tput' in the output helpers, which the sandbox does not allow.
  export TERM="dumb"

  declare -a STEPS=(
    "${STEP_DOWNLOAD_INSTALLER}"
    "${STEP_DOWNLOAD_SUMS}"
    "${STEP_DOWNLOAD_SIGNATURE}"
    "@php installer.php --no-interaction --uri=https://github.com/drevops/vortex.git\#stable # 0"
    "[ OK ] Verified installer checksum."
    "WARNING: Skipped SHA256SUMS signature verification because VORTEX_INSTALLER_SKIP_SIGNATURE is set. The installer was checked only against checksums from the same origin."
    "- [TASK] Verifying SHA256SUMS signature."
    "- Command gpg or gpgv is not available."
  )

  mocks="$(steps_run "setup")"

  # The sandbox hides every command that is neither mocked nor allowed, 'gpg'
  # included.
  local checksum_cmd="shasum"
  command -v sha256sum >/dev/null && checksum_cmd="sha256sum"
  mock_sandbox_enable "date" "${checksum_cmd}"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  mock_sandbox_disable

  steps_run "assert" "${mocks[@]}"

  assert_success
  assert_dir_not_exists "${LOCAL_REPO_DIR}/${VERIFY_DIR}"

  popd >/dev/null || exit 1
}

@test "Signature verification is skipped with a warning when VORTEX_INSTALLER_SKIP_SIGNATURE is set and gpg is available" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  mock_command "gpg" >/dev/null
  mock_command "gpgv" >/dev/null

  export VORTEX_INSTALLER_SKIP_SIGNATURE=1
  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "${STEP_DOWNLOAD_INSTALLER}"
    "${STEP_DOWNLOAD_SUMS}"
    "${STEP_DOWNLOAD_SIGNATURE}"
    "@php installer.php --no-interaction --uri=https://github.com/drevops/vortex.git\#stable # 0"
    "[ OK ] Verified installer checksum."
    "WARNING: Skipped SHA256SUMS signature verification because VORTEX_INSTALLER_SKIP_SIGNATURE is set. The installer was checked only against checksums from the same origin."
    "- [TASK] Verifying SHA256SUMS signature."
    "- Downloading signing key"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_success
  mock_assert_not_called "gpg"
  mock_assert_not_called "gpgv"
  assert_dir_not_exists "${LOCAL_REPO_DIR}/${VERIFY_DIR}"

  popd >/dev/null || exit 1
}

@test "Installer and checksums are downloaded again when the checksum does not match" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "${STEP_DOWNLOAD_INSTALLER}"
    "${STEP_DOWNLOAD_SUMS_WRONG}"
    "${STEP_DOWNLOAD_SIGNATURE}"
    "${STEP_DOWNLOAD_INSTALLER}"
    "${STEP_DOWNLOAD_SUMS}"
    "${STEP_DOWNLOAD_SIGNATURE}"
    "${STEP_DOWNLOAD_KEY}"
    "${STEP_DEARMOR_KEY}"
    "@gpgv ${GPGV_ARGS} # 0 # [GNUPG:] VALIDSIG ${FINGERPRINT} 2026-11-09 1794263822 0 4 0 1 8 00 ${FINGERPRINT}"
    "@php installer.php --no-interaction --uri=https://github.com/drevops/vortex.git\#stable # 0"
    "Installer checksum does not match SHA256SUMS. Downloading the release files again."
    "[ OK ] Verified installer checksum."
    "[ OK ] Verified SHA256SUMS signature."
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_success
  assert_dir_not_exists "${LOCAL_REPO_DIR}/${VERIFY_DIR}"

  popd >/dev/null || exit 1
}

@test "Script fails when the checksum does not match after downloading again" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"

  mock_command "php" >/dev/null
  mock_command "gpg" >/dev/null
  mock_command "gpgv" >/dev/null

  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "${STEP_DOWNLOAD_INSTALLER}"
    "${STEP_DOWNLOAD_SUMS_WRONG}"
    "${STEP_DOWNLOAD_SIGNATURE}"
    "${STEP_DOWNLOAD_INSTALLER}"
    "${STEP_DOWNLOAD_SUMS_WRONG}"
    "${STEP_DOWNLOAD_SIGNATURE}"
    "Installer checksum does not match SHA256SUMS. Downloading the release files again."
    "[FAIL] Installer checksum does not match SHA256SUMS."
    "- [ OK ] Verified installer checksum."
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_failure
  mock_assert_not_called "php"
  assert_dir_not_exists "${LOCAL_REPO_DIR}/${VERIFY_DIR}"

  popd >/dev/null || exit 1
}

@test "Script fails when the SHA256SUMS signature is not valid" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"

  mock_command "php" >/dev/null

  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "${STEP_DOWNLOAD_INSTALLER}"
    "${STEP_DOWNLOAD_SUMS}"
    "${STEP_DOWNLOAD_SIGNATURE}"
    "${STEP_DOWNLOAD_KEY}"
    "${STEP_DEARMOR_KEY}"
    "@gpgv ${GPGV_ARGS} # 1 # [GNUPG:] BADSIG 10EA19916EE32196 Vortex"
    "[ OK ] Verified installer checksum."
    "[TASK] Verifying SHA256SUMS signature."
    "[FAIL] SHA256SUMS signature is not valid."
    "- [ OK ] Verified SHA256SUMS signature."
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_failure
  mock_assert_not_called "php"
  assert_dir_not_exists "${LOCAL_REPO_DIR}/${VERIFY_DIR}"

  popd >/dev/null || exit 1
}

@test "Script fails when SHA256SUMS is signed by a key other than the pinned one" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"

  mock_command "php" >/dev/null

  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "${STEP_DOWNLOAD_INSTALLER}"
    "${STEP_DOWNLOAD_SUMS}"
    "${STEP_DOWNLOAD_SIGNATURE}"
    "${STEP_DOWNLOAD_KEY}"
    "${STEP_DEARMOR_KEY}"
    "@gpgv ${GPGV_ARGS} # 0 # [GNUPG:] VALIDSIG ${OTHER_FINGERPRINT} 2026-11-09 1794263822 0 4 0 1 8 00 ${OTHER_FINGERPRINT}"
    "[FAIL] SHA256SUMS is not signed by key ${FINGERPRINT}."
    "- [ OK ] Verified SHA256SUMS signature."
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_failure
  mock_assert_not_called "php"
  assert_dir_not_exists "${LOCAL_REPO_DIR}/${VERIFY_DIR}"

  popd >/dev/null || exit 1
}

@test "Script fails when the signing key is revoked" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"

  mock_command "php" >/dev/null

  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "${STEP_DOWNLOAD_INSTALLER}"
    "${STEP_DOWNLOAD_SUMS}"
    "${STEP_DOWNLOAD_SIGNATURE}"
    "${STEP_DOWNLOAD_KEY}"
    "${STEP_DEARMOR_KEY}"
    "@gpgv ${GPGV_ARGS} # 0 # [GNUPG:] REVKEYSIG 10EA19916EE32196 Vortex\n[GNUPG:] VALIDSIG ${FINGERPRINT} 2026-11-09 1794263822 0 4 0 1 8 00 ${FINGERPRINT}"
    "[FAIL] SHA256SUMS is not signed by key ${FINGERPRINT}."
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_failure
  mock_assert_not_called "php"

  popd >/dev/null || exit 1
}

@test "Installer from a custom URL is not verified" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_URL="https://example.com/install"
  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "@curl -fsSL https://example.com/install?1234567890 -o installer.php # 0"
    "@php installer.php --no-interaction --uri=https://github.com/drevops/vortex.git\#stable # 0"
    "Using installer script from URL: https://example.com/install"
    "Downloading installer to installer.php"
    "Skipped installer verification for an installer script from a custom URL."
    "- [TASK] Verifying installer checksum."
    "- SHA256SUMS"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_success

  popd >/dev/null || exit 1
}

@test "Custom template repository URI is used when provided as argument" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_URL="https://example.com/install"
  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "@curl -fsSL https://example.com/install?1234567890 -o installer.php # 0"
    "@php installer.php --no-interaction --uri=https://github.com/custom/repo.git\#main # 0"
    "Using installer script from URL: https://example.com/install"
    "Downloading installer to installer.php"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update" "https://github.com/custom/repo.git#main"
  steps_run "assert" "${mocks[@]}"

  assert_success

  popd >/dev/null || exit 1
}

@test "Local installer path is used when VORTEX_INSTALLER_PATH is set and file exists" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  # Create temporary installer file.
  local test_installer="${LOCAL_REPO_DIR}/test-installer.php"
  echo "<?php echo 'test installer';" >"${test_installer}"

  export VORTEX_INSTALLER_PATH="${test_installer}"

  declare -a STEPS=(
    "@php ${test_installer} --no-interaction --uri=https://github.com/drevops/vortex.git\#stable # 0"
    "Using installer script from local path: ${test_installer}"
    "Skipped installer verification for an installer script from a local path."
    "- [TASK] Verifying installer checksum."
    "- SHA256SUMS"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_success

  # Clean up.
  rm -f "${test_installer}"

  popd >/dev/null || exit 1
}

@test "Script fails when local installer path is set but file does not exist" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_PATH="/nonexistent/path/installer.php"

  declare -a STEPS=(
    "Using installer script from local path: /nonexistent/path/installer.php"
    "[FAIL] Installer script not found at /nonexistent/path/installer.php"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_failure

  popd >/dev/null || exit 1
}

@test "Script works with file:// URL for template repository" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_URL="https://example.com/install"
  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "@curl -fsSL https://example.com/install?1234567890 -o installer.php # 0"
    "@php installer.php --no-interaction --uri=file:///local/path/to/vortex # 0"
    "Using installer script from URL: https://example.com/install"
    "Downloading installer to installer.php"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update" "file:///local/path/to/vortex"
  steps_run "assert" "${mocks[@]}"

  assert_success

  popd >/dev/null || exit 1
}

@test "Script works with local path for template repository" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_URL="https://example.com/install"
  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "@curl -fsSL https://example.com/install?1234567890 -o installer.php # 0"
    "@php installer.php --no-interaction --uri=/local/path/to/vortex\#stable # 0"
    "Using installer script from URL: https://example.com/install"
    "Downloading installer to installer.php"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update" "/local/path/to/vortex#stable"
  steps_run "assert" "${mocks[@]}"

  assert_success

  popd >/dev/null || exit 1
}

@test "Script works with git SSH URL for template repository" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_URL="https://example.com/install"
  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "@curl -fsSL https://example.com/install?1234567890 -o installer.php # 0"
    "@php installer.php --no-interaction --uri=git@github.com:drevops/vortex.git\#v1.2.3 # 0"
    "Using installer script from URL: https://example.com/install"
    "Downloading installer to installer.php"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update" "git@github.com:drevops/vortex.git#v1.2.3"
  steps_run "assert" "${mocks[@]}"

  assert_success

  popd >/dev/null || exit 1
}

@test "Script fails gracefully when PHP installer execution fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_URL="https://example.com/install"
  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "@curl -fsSL https://example.com/install?1234567890 -o installer.php # 0"
    "@php installer.php --no-interaction --uri=https://github.com/drevops/vortex.git\#stable # 1"
    "Using installer script from URL: https://example.com/install"
    "Downloading installer to installer.php"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update"
  steps_run "assert" "${mocks[@]}"

  assert_failure

  popd >/dev/null || exit 1
}

@test "Script runs in interactive mode when --interactive flag is provided" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_URL="https://example.com/install"
  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "@curl -fsSL https://example.com/install?1234567890 -o installer.php # 0"
    "@php installer.php --uri=https://github.com/drevops/vortex.git\#stable # 0"
    "Using installer script from URL: https://example.com/install"
    "Downloading installer to installer.php"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update" --interactive
  steps_run "assert" "${mocks[@]}"

  assert_success

  popd >/dev/null || exit 1
}

@test "Script runs in interactive mode with custom template repository" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  create_global_command_wrapper "curl"
  create_global_command_wrapper "php"

  export VORTEX_INSTALLER_URL="https://example.com/install"
  export VORTEX_INSTALLER_URL_CACHE_BUST="1234567890"

  declare -a STEPS=(
    "@curl -fsSL https://example.com/install?1234567890 -o installer.php # 0"
    "@php installer.php --uri=https://github.com/custom/repo.git\#main # 0"
    "Using installer script from URL: https://example.com/install"
    "Downloading installer to installer.php"
  )

  mocks="$(steps_run "setup")"
  run "${ROOT_DIR}/.vortex/tooling/src/vortex-update" --interactive https://github.com/custom/repo.git#main
  steps_run "assert" "${mocks[@]}"

  assert_success

  popd >/dev/null || exit 1
}
