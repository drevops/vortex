#!/usr/bin/env bats
#
# Unit tests for the 'vortex-setup-ssh' script.
#
# IMPORTANT! This test uses mocks for ssd-add, so do not try to assert
# the actual key presence in the agent.
#
# shellcheck disable=SC2030,SC2031,SC2034,SC2129,SC2155

load ../_helper.bash

@test "No VORTEX_SSH_PREFIX => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare

  run .vortex/tooling/src/vortex-setup-ssh
  assert_failure
  assert_output_contains "Missing the required VORTEX_SSH_PREFIX environment variable"

  popd >/dev/null
}

@test "SSH setup in not required => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_TEST_SSH_FILE=false

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  assert_output_contains "Found variable VORTEX_TEST_SSH_FILE with value false."

  popd >/dev/null
}

@test "Default SSH Key, SSH Key missing => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  export VORTEX_SSH_PREFIX="TEST"
  local file=${HOME}/.ssh/id_ed25519

  run .vortex/tooling/src/vortex-setup-ssh
  assert_failure

  assert_output_contains "Did not find fingerprint variable VORTEX_TEST_SSH_FINGERPRINT."
  assert_output_contains "Did not find a variable VORTEX_TEST_SSH_FILE. Using default value ${file}."
  assert_output_contains "SSH key file ${file} does not exist."

  popd >/dev/null
}

@test "Default SSH Key, SSH Key exists => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  local file=${HOME}/.ssh/id_rsa

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="0"

  declare -a STEPS=(
    "Did not find fingerprint variable VORTEX_TEST_SSH_FINGERPRINT."
    "Did not find a variable VORTEX_TEST_SSH_FILE. Using default value ${file}."
    "@ssh-add -l # ${file}"
    "SSH agent already has ${file} key loaded."
    "- Removing all keys from the SSH agent."
    "- Removed all keys from the SSH agent."
    "- Disabling strict host key checking."
    "- Disabled strict host key checking."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Use SSH Prefix, SSH Key with suffix, SSH Key exists => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  local suffix="TEST"
  fixture_ssh_key_with_suffix "${suffix}"
  export VORTEX_SSH_PREFIX="KEY_IDENTIFIER"
  export VORTEX_KEY_IDENTIFIER_SSH_FILE="${SSH_KEY_FIXTURE_DIR}/id_rsa_${suffix}"

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="0"

  declare -a STEPS=(
    "Started SSH setup"
    "Found variable VORTEX_KEY_IDENTIFIER_SSH_FILE with value ${VORTEX_KEY_IDENTIFIER_SSH_FILE}."
    "Using SSH key file ${VORTEX_KEY_IDENTIFIER_SSH_FILE}."
    "@ssh-add -l # ${VORTEX_KEY_IDENTIFIER_SSH_FILE}"
    "SSH agent already has ${VORTEX_KEY_IDENTIFIER_SSH_FILE} key loaded."
    "- Removing all keys from the SSH agent."
    "- Removed all keys from the SSH agent."
    "- Disabling strict host key checking."
    "- Disabled strict host key checking."
    "Finished SSH setup"
  )
  mocks="$(steps_run "setup")"
  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Use SSH Fingerprint, No matching SSH Key, Cannot load to agent => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_TEST_SSH_FINGERPRINT="DOES_NOT_EXIST"

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="0"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_failure
  assert_output_contains "Found fingerprint variable VORTEX_TEST_SSH_FINGERPRINT with value ${VORTEX_TEST_SSH_FINGERPRINT}."
  assert_output_contains "Using fingerprint-based deploy key because fingerprint was provided."
  assert_output_contains "SSH key file ${HOME}/.ssh/id_rsa_${VORTEX_TEST_SSH_FINGERPRINT} does not exist."

  popd >/dev/null
}

@test "Use SSH Fingerprint, SSH Key provided => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  # Assert using fingerprint with ssh key
  export VORTEX_TEST_SSH_FINGERPRINT="TEST"
  fixture_ssh_key_with_suffix ${VORTEX_TEST_SSH_FINGERPRINT}
  export VORTEX_SSH_PREFIX="TEST"
  local file="${SSH_KEY_FIXTURE_DIR}/id_rsa_${VORTEX_TEST_SSH_FINGERPRINT}"

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="0"

  declare -a STEPS=(
    "Found fingerprint variable VORTEX_TEST_SSH_FINGERPRINT with value ${VORTEX_TEST_SSH_FINGERPRINT}."
    "Using fingerprint-based deploy key because fingerprint was provided."
    "Using SSH key file ${file}."
    "@ssh-add -l # ${file}"
    "SSH agent already has ${file} key loaded."
    "- Removing all keys from the SSH agent."
    "- Removed all keys from the SSH agent."
    "- Disabling strict host key checking."
    "- Disabled strict host key checking."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Loading SSH key to SSH Agent, Key exists, No strict host checking => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare

  # Assert does not have key loaded
  export VORTEX_SSH_PREFIX="IDENTIFIER"
  export VORTEX_IDENTIFIER_SSH_FINGERPRINT="TEST"
  fixture_ssh_key_with_suffix ${VORTEX_IDENTIFIER_SSH_FINGERPRINT}
  local file="${SSH_KEY_FIXTURE_DIR}/id_rsa_${VORTEX_IDENTIFIER_SSH_FINGERPRINT}"

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  # Disable strict host key checking.
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="1"

  declare -a STEPS=(
    "Found fingerprint variable VORTEX_${VORTEX_SSH_PREFIX}_SSH_FINGERPRINT with value ${VORTEX_IDENTIFIER_SSH_FINGERPRINT}."
    "Using fingerprint-based deploy key because fingerprint was provided."
    "Using SSH key file ${file}."
    "@ssh-add -l # The agent has no identities."
    "SSH agent does not have a required key loaded. Trying to load."
    "- SSH agent already has ${file} key loaded."
    "- Removing all keys from the SSH agent."
    "- Removed all keys from the SSH agent."
    "@ssh-add ${file}"
    "@ssh-add -l # ${file}"
    "Disabling strict host key checking."
    "Disabled strict host key checking."
    "Finished SSH setup."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Loading SSH key to SSH Agent, Key exists, Pin host keys => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  fixture_ssh_key
  # The script appends to "${HOME}/.ssh/known_hosts". Force HOME into the test
  # sandbox before running it so it can never touch the real "~/.ssh/known_hosts".
  export HOME="${BUILD_DIR}"
  export VORTEX_SSH_PREFIX="TEST"
  local file=${HOME}/.ssh/id_rsa

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="0"
  # Pin host keys instead of disabling strict host key checking.
  export VORTEX_SSH_KNOWN_HOSTS="example.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAITESTKEY"

  declare -a STEPS=(
    "@ssh-add -l # ${file}"
    "SSH agent already has ${file} key loaded."
    "Pinning SSH host keys to known_hosts."
    "Pinned SSH host keys to known_hosts."
    "- Disabling strict host key checking."
    "- Disabled strict host key checking."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  run cat "${HOME}/.ssh/known_hosts"
  assert_output_contains "example.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAITESTKEY"

  popd >/dev/null
}

@test "Loading SSH key to SSH Agent, Key exists, Pin host keys takes precedence over disable => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  fixture_ssh_key
  # The script appends to "${HOME}/.ssh/known_hosts". Force HOME into the test
  # sandbox before running it so it can never touch the real "~/.ssh/known_hosts".
  export HOME="${BUILD_DIR}"
  export VORTEX_SSH_PREFIX="TEST"
  local file=${HOME}/.ssh/id_rsa

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  # Both pinning and the disable flag are set; pinning must take precedence.
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="1"
  export VORTEX_SSH_KNOWN_HOSTS="example.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAITESTKEY"

  declare -a STEPS=(
    "@ssh-add -l # ${file}"
    "SSH agent already has ${file} key loaded."
    "pinning takes precedence"
    "Pinning SSH host keys to known_hosts."
    "Pinned SSH host keys to known_hosts."
    "- Disabling strict host key checking."
    "- Disabled strict host key checking."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Loading SSH key to SSH Agent, Key exists, Pin host keys clears stale insecure config => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  fixture_ssh_key
  # The script appends to "${HOME}/.ssh/known_hosts". Force HOME into the test
  # sandbox before running it so it can never touch the real "~/.ssh/known_hosts".
  export HOME="${BUILD_DIR}"
  export VORTEX_SSH_PREFIX="TEST"
  local file=${HOME}/.ssh/id_rsa

  # Simulate a previous run that disabled strict host key checking, leaving an
  # insecure config behind on a reused runner.
  mkdir -p "${HOME}/.ssh"
  printf '\nHost *\n\tStrictHostKeyChecking no\n\tUserKnownHostsFile /dev/null\n' >"${HOME}/.ssh/config"

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="0"
  export VORTEX_SSH_KNOWN_HOSTS="example.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAITESTKEY"

  declare -a STEPS=(
    "@ssh-add -l # ${file}"
    "SSH agent already has ${file} key loaded."
    "Pinning SSH host keys to known_hosts."
    "Pinned SSH host keys to known_hosts."
    "- Disabling strict host key checking."
    "- Disabled strict host key checking."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  run cat "${HOME}/.ssh/known_hosts"
  assert_output_contains "example.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAITESTKEY"

  run cat "${HOME}/.ssh/config"
  assert_output_not_contains "StrictHostKeyChecking no"
  assert_output_not_contains "UserKnownHostsFile /dev/null"

  popd >/dev/null
}

@test "Loading SSH key to SSH Agent, Key exists, Remove existing keys => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare

  # Assert does not have key loaded
  export VORTEX_SSH_PREFIX="IDENTIFIER"
  export VORTEX_IDENTIFIER_SSH_FINGERPRINT="TEST"
  fixture_ssh_key_with_suffix ${VORTEX_IDENTIFIER_SSH_FINGERPRINT}
  local file="${SSH_KEY_FIXTURE_DIR}/id_rsa_${VORTEX_IDENTIFIER_SSH_FINGERPRINT}"

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="0"
  # Remove all keys from the SSH agent.
  export VORTEX_SSH_REMOVE_ALL_KEYS="1"

  declare -a STEPS=(
    "Found fingerprint variable VORTEX_${VORTEX_SSH_PREFIX}_SSH_FINGERPRINT with value ${VORTEX_IDENTIFIER_SSH_FINGERPRINT}."
    "Using fingerprint-based deploy key because fingerprint was provided."
    "Using SSH key file ${file}."
    "@ssh-add -l # The agent has no identities."
    "SSH agent does not have a required key loaded. Trying to load."
    "- SSH agent already has ${file} key loaded."
    "Removing all keys from the SSH agent."
    "Removed all keys from the SSH agent."
    "@ssh-add -D"
    "@ssh-add ${file}"
    "@ssh-add -l # ${file}"
    "- Disabling strict host key checking."
    "- Disabled strict host key checking."
    "Finished SSH setup."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Key provided, MD5 Fingerprint, Key not found => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  local suffix="TEST"
  fixture_ssh_key_with_suffix "${suffix}"
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_TEST_SSH_FINGERPRINT="$(ssh-keygen -l -E md5 -f "${SSH_KEY_FIXTURE_DIR}/id_rsa_${suffix}" | awk '{print $2}')"
  export VORTEX_TEST_SSH_FILE="${SSH_KEY_FIXTURE_DIR}/id_rsa_${suffix}"

  local ssh_key_file="${VORTEX_TEST_SSH_FINGERPRINT//:/}"
  ssh_key_file="${HOME}/.ssh/id_rsa_${ssh_key_file//\"/}"

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="0"

  declare -a STEPS=(
    "Found fingerprint variable VORTEX_TEST_SSH_FINGERPRINT with value ${VORTEX_TEST_SSH_FINGERPRINT}."
    "Found variable VORTEX_TEST_SSH_FILE with value ${VORTEX_TEST_SSH_FILE}."
    "Using fingerprint-based deploy key because fingerprint was provided."
    "SSH key file ${ssh_key_file} does not exist."
    "- Removing all keys from the SSH agent."
    "- Removed all keys from the SSH agent."
    "- Disabling strict host key checking."
    "- Disabled strict host key checking."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Key provided, SHA256 fingerprint => matching key file used" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  fixture_ssh_key_of_type ed25519 id_ed25519
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_TEST_SSH_FINGERPRINT="$(ssh-keygen -l -E sha256 -f "${SSH_KEY_FIXTURE_DIR}/id_ed25519" | awk '{print $2}')"
  local file="${SSH_KEY_FIXTURE_DIR}/id_ed25519"

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="0"

  declare -a STEPS=(
    "Found fingerprint variable VORTEX_TEST_SSH_FINGERPRINT with value ${VORTEX_TEST_SSH_FINGERPRINT}."
    "Using fingerprint-based deploy key because fingerprint was provided."
    "Searching for MD5 hash as fingerprint starts with SHA256."
    "Found matching existing key file ${file}."
    "Using SSH key file ${file}."
    "- does not exist."
    "Finished SSH setup."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Key provided, SHA256 fingerprint, No matching key file => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_TEST_SSH_FINGERPRINT="SHA256:NOTAREALFINGERPRINT"

  # Override the values that could be coming from the environment with defaults.
  export VORTEX_SSH_REMOVE_ALL_KEYS="0"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING="0"

  # shellcheck disable=SC2034
  declare -a STEPS=(
    "Using fingerprint-based deploy key because fingerprint was provided."
    "Searching for MD5 hash as fingerprint starts with SHA256."
    "Did not find a matching existing key file."
    "- Found matching existing key file"
    "SSH key file ${HOME}/.ssh/id_rsa_SHA256NOTAREALFINGERPRINT does not exist."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Post-quantum key exchange supported => restricted to post-quantum algorithms" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"

  declare -a STEPS=(
    "@ssh -V # OpenSSH_9.2p1"
    "@ssh -Q kex # curve25519-sha256\nsntrup761x25519-sha512@openssh.com\nmlkem768x25519-sha256"
    "Using OpenSSH_9.2p1."
    "Restricted the SSH key exchange to post-quantum algorithms: mlkem768x25519-sha256,sntrup761x25519-sha512@openssh.com."
    "Finished SSH setup."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Post-quantum key exchange not supported => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"

  declare -a STEPS=(
    "@ssh -V # OpenSSH_8.4p1"
    "@ssh -Q kex # curve25519-sha256\ndiffie-hellman-group14-sha256"
    "The local SSH client does not support a post-quantum key exchange. Upgrade OpenSSH to 8.5 or later, or set VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE=1 to allow a classical handshake."
    "- Finished SSH setup."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Post-quantum key exchange not supported, classical handshake allowed => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE=1

  declare -a STEPS=(
    "@ssh -V # OpenSSH_8.4p1"
    "@ssh -Q kex # curve25519-sha256\ndiffie-hellman-group14-sha256"
    "[WARN] Allowing a classical SSH handshake because VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE is set. A recorded session can be decrypted later by a quantum computer."
    "- Restricted the SSH key exchange to post-quantum algorithms"
    "Finished SSH setup."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "Default SSH key, Ed25519 key preferred over RSA key => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_DEBUG=1

  fixture_ssh_key_prepare
  fixture_ssh_key_of_type rsa id_rsa
  fixture_ssh_key_of_type ed25519 id_ed25519
  export VORTEX_SSH_PREFIX="TEST"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  assert_output_contains "Did not find a variable VORTEX_TEST_SSH_FILE. Using default value ${HOME}/.ssh/id_ed25519."
  assert_output_contains "is a ED25519 key."

  popd >/dev/null
}

@test "Default SSH key, ECDSA key => warning" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key_of_type ecdsa id_ecdsa
  export VORTEX_SSH_PREFIX="TEST"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  assert_output_contains "Using SSH key file ${HOME}/.ssh/id_ecdsa."
  assert_output_contains "[WARN] SSH key SHA256:"
  assert_output_contains "is a ECDSA key. Rotate it to an Ed25519 key with: ssh-keygen -t ed25519 -N '' -C 'deploy@example.com' -f ~/.ssh/id_ed25519"

  popd >/dev/null
}

@test "RSA SSH key => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key_of_type rsa id_rsa
  export VORTEX_SSH_PREFIX="TEST"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_failure
  assert_output_contains "RSA and DSA SSH keys are not accepted. Rotate the key to an Ed25519 key:"
  assert_output_contains "1. Generate the key: ssh-keygen -t ed25519 -N '' -C 'deploy@example.com' -f ~/.ssh/id_ed25519"
  assert_output_contains "2. Add the public key to the hosting provider and replace the deploy key with the private key."
  assert_output_contains "3. Remove the old public key from the hosting provider."
  assert_output_contains "is a RSA key. Rotate it, or set VORTEX_SSH_ALLOW_LEGACY_KEY=1 to continue with this key until it is rotated."
  assert_output_not_contains "Loading key"
  assert_output_not_contains "Finished SSH setup."

  popd >/dev/null
}

@test "RSA SSH key, legacy key allowed => success with warning" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key_of_type rsa id_rsa
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_SSH_ALLOW_LEGACY_KEY=1

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  assert_output_contains "RSA and DSA SSH keys are not accepted. Rotate the key to an Ed25519 key:"
  assert_output_contains "[WARN] SSH key SHA256:"
  assert_output_contains "is a RSA key. Continuing because VORTEX_SSH_ALLOW_LEGACY_KEY is set."
  assert_output_contains "Finished SSH setup."

  popd >/dev/null
}

@test "Unreadable SSH key type => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_TEST_SSH_FILE="${SSH_KEY_FIXTURE_DIR}/not_a_key"
  echo "not a key" >"${VORTEX_TEST_SSH_FILE}"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_failure
  assert_output_contains "Add the public key file ${VORTEX_TEST_SSH_FILE}.pub next to the key so its type can be checked."
  assert_output_contains "Unable to determine the type of SSH key ${VORTEX_TEST_SSH_FILE}. Add its public key file, or set VORTEX_SSH_ALLOW_LEGACY_KEY=1 to continue with this key."
  assert_output_not_contains "Loading key"

  popd >/dev/null
}

@test "Unreadable SSH key type, legacy key allowed => success with warning" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_TEST_SSH_FILE="${SSH_KEY_FIXTURE_DIR}/not_a_key"
  export VORTEX_SSH_ALLOW_LEGACY_KEY=1
  echo "not a key" >"${VORTEX_TEST_SSH_FILE}"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  assert_output_contains "[WARN] Unable to determine the type of SSH key ${VORTEX_TEST_SSH_FILE}. Continuing because VORTEX_SSH_ALLOW_LEGACY_KEY is set."

  popd >/dev/null
}

@test "No pinned host keys outside of CI => trust on first use" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  assert_output_contains "Using host keys from known_hosts. New host keys are added on first connection and changed host keys are rejected."
  assert_output_not_contains "Disabled strict host key checking."
  assert_file_not_exists "${HOME}/.ssh/config"

  popd >/dev/null
}

@test "No pinned host keys outside of CI => stale insecure config removed" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"

  # Simulate an earlier run that disabled strict host key checking.
  printf '\nHost *\n\tStrictHostKeyChecking no\n\tUserKnownHostsFile /dev/null\n' >"${HOME}/.ssh/config"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  assert_output_contains "Using host keys from known_hosts."

  run cat "${HOME}/.ssh/config"
  assert_output_not_contains "StrictHostKeyChecking no"
  assert_output_not_contains "UserKnownHostsFile /dev/null"

  popd >/dev/null
}

@test "No pinned host keys in CI => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export CI=true

  run .vortex/tooling/src/vortex-setup-ssh
  assert_failure
  assert_output_contains "SSH host keys are not pinned. Set VORTEX_SSH_KNOWN_HOSTS to the 'known_hosts' entries of the SSH hosts, or set VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1 to connect without host key verification."
  assert_output_not_contains "Finished SSH setup."

  popd >/dev/null
}

@test "No pinned host keys in CI, classical handshake allowed => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export CI=true
  export VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE=1

  run .vortex/tooling/src/vortex-setup-ssh
  assert_failure
  assert_output_contains "Allowing a classical SSH handshake because VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE is set."
  assert_output_contains "Run './vendor/bin/vortex-ssh-known-hosts' locally to get the value for VORTEX_SSH_KNOWN_HOSTS."
  assert_output_contains "SSH host keys are not pinned."
  assert_output_not_contains "Disabled strict host key checking."

  popd >/dev/null
}

@test "Pinned host keys with '\\n' separators => each entry written on its own line" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export CI=true
  export VORTEX_SSH_KNOWN_HOSTS='example.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIKEYONE\nexample.org ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIKEYTWO'

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  assert_output_contains "Pinned SSH host keys to known_hosts."

  assert_file_contains "${HOME}/.ssh/known_hosts" "example.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIKEYONE"
  assert_file_contains "${HOME}/.ssh/known_hosts" "example.org ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIKEYTWO"
  assert_file_not_contains "${HOME}/.ssh/known_hosts" '\n'

  popd >/dev/null
}

@test "Disabled strict host key checking in CI => success" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export CI=true
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  assert_output_contains "Disabled strict host key checking."
  assert_output_not_contains "[WARN] Disabling strict host key checking"
  assert_file_not_exists "${HOME}/.ssh/config"

  popd >/dev/null
}

@test "Disabled strict host key checking => stale insecure config removed" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1

  # Simulate an earlier run that wrote the opt-out into the global config.
  printf 'Host example.com\n\tUser deploy\n\nHost *\n\tStrictHostKeyChecking no\n\tUserKnownHostsFile /dev/null\n' >"${HOME}/.ssh/config"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success
  assert_output_contains "Disabled strict host key checking."

  run cat "${HOME}/.ssh/config"
  assert_output_contains "User deploy"
  assert_output_not_contains "StrictHostKeyChecking no"
  assert_output_not_contains "UserKnownHostsFile /dev/null"

  popd >/dev/null
}

@test "Sourced setup with disabled strict host key checking exports the Git SSH command" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1
  unset GIT_SSH_COMMAND

  local wrapper="${BUILD_DIR}/source-setup-ssh.sh"
  # shellcheck disable=SC2016
  printf '%s\n' '#!/usr/bin/env bash' '. .vortex/tooling/src/vortex-setup-ssh >/dev/null' 'echo "STRICT=${VORTEX_SSH_STRICT_HOST_KEY_CHECKING}"' 'echo "GIT_SSH_COMMAND=${GIT_SSH_COMMAND}"' >"${wrapper}"
  chmod +x "${wrapper}"

  run "${wrapper}"
  assert_success
  assert_output_contains "STRICT=no"
  assert_output_contains "GIT_SSH_COMMAND=ssh -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null"
  assert_file_not_exists "${HOME}/.ssh/config"

  popd >/dev/null
}

@test "Sourced setup with disabled strict host key checking keeps an existing Git SSH command" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1
  export GIT_SSH_COMMAND="ssh -o ConnectTimeout=7"

  local wrapper="${BUILD_DIR}/source-setup-ssh.sh"
  # shellcheck disable=SC2016
  printf '%s\n' '#!/usr/bin/env bash' '. .vortex/tooling/src/vortex-setup-ssh >/dev/null' 'echo "GIT_SSH_COMMAND=${GIT_SSH_COMMAND}"' >"${wrapper}"
  chmod +x "${wrapper}"

  run "${wrapper}"
  assert_success
  assert_output_contains "GIT_SSH_COMMAND=ssh -o ConnectTimeout=7 -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null"

  popd >/dev/null
}

@test "Sourced setup with disabled strict host key checking keeps the configured Git SSH transport" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1
  unset GIT_SSH_COMMAND
  # HOME points to the test sandbox, so the global Git config stays local.
  git config --global core.sshCommand "ssh -i /keys/deploy"

  local wrapper="${BUILD_DIR}/source-setup-ssh.sh"
  # shellcheck disable=SC2016
  printf '%s\n' '#!/usr/bin/env bash' '. .vortex/tooling/src/vortex-setup-ssh >/dev/null' 'echo "GIT_SSH_COMMAND=${GIT_SSH_COMMAND}"' >"${wrapper}"
  chmod +x "${wrapper}"

  run "${wrapper}"
  assert_success
  assert_output_contains "GIT_SSH_COMMAND=ssh -i /keys/deploy -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null"

  popd >/dev/null
}

@test "Sourced setup with disabled strict host key checking keeps the Git SSH program" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1
  unset GIT_SSH_COMMAND
  export GIT_SSH="/opt/ssh wrapper/ssh"

  local wrapper="${BUILD_DIR}/source-setup-ssh.sh"
  # shellcheck disable=SC2016
  printf '%s\n' '#!/usr/bin/env bash' '. .vortex/tooling/src/vortex-setup-ssh >/dev/null' 'echo "GIT_SSH_COMMAND=${GIT_SSH_COMMAND}"' >"${wrapper}"
  chmod +x "${wrapper}"

  run "${wrapper}"
  assert_success
  assert_output_contains 'GIT_SSH_COMMAND=/opt/ssh\ wrapper/ssh -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null'

  popd >/dev/null
}

@test "Sourced setup with pinned host keys leaves the Git SSH command unset" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_SSH_KNOWN_HOSTS="example.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAITESTKEY"
  unset GIT_SSH_COMMAND

  local wrapper="${BUILD_DIR}/source-setup-ssh.sh"
  # shellcheck disable=SC2016
  printf '%s\n' '#!/usr/bin/env bash' '. .vortex/tooling/src/vortex-setup-ssh >/dev/null' 'echo "GIT_SSH_COMMAND=${GIT_SSH_COMMAND:-unset}"' >"${wrapper}"
  chmod +x "${wrapper}"

  run "${wrapper}"
  assert_success
  assert_output_contains "GIT_SSH_COMMAND=unset"

  popd >/dev/null
}

@test "Sourced setup exports the key exchange list and host key checking mode" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"
  export VORTEX_SSH_KNOWN_HOSTS="example.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAITESTKEY"

  declare -a STEPS=(
    "@ssh -V # OpenSSH_10.2p1"
    "@ssh -Q kex # mlkem768x25519-sha256\nsntrup761x25519-sha512\nsntrup761x25519-sha512@openssh.com\ncurve25519-sha256"
  )
  mocks="$(steps_run "setup")"

  local wrapper="${BUILD_DIR}/source-setup-ssh.sh"
  # shellcheck disable=SC2016
  printf '%s\n' '#!/usr/bin/env bash' '. .vortex/tooling/src/vortex-setup-ssh >/dev/null' 'echo "KEX=${VORTEX_SSH_KEX_ALGORITHMS}"' 'echo "STRICT=${VORTEX_SSH_STRICT_HOST_KEY_CHECKING}"' 'echo "FILE=${VORTEX_TEST_SSH_FILE}"' >"${wrapper}"
  chmod +x "${wrapper}"

  run "${wrapper}"
  assert_success
  assert_output_contains "KEX=mlkem768x25519-sha256,sntrup761x25519-sha512,sntrup761x25519-sha512@openssh.com"
  assert_output_contains "STRICT=yes"
  assert_output_contains "FILE=${HOME}/.ssh/id_rsa"
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "No pinned host keys outside of CI => symlinked config keeps its link" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  fixture_ssh_key_prepare
  fixture_ssh_key
  export VORTEX_SSH_PREFIX="TEST"

  # Simulate a config managed in a dotfiles directory and linked into place.
  mkdir -p "${BUILD_DIR}/dotfiles"
  printf 'Host example.com\n\tUser deploy\n\nHost *\n\tStrictHostKeyChecking no\n\tUserKnownHostsFile /dev/null\n' >"${BUILD_DIR}/dotfiles/ssh_config"
  ln -s "${BUILD_DIR}/dotfiles/ssh_config" "${HOME}/.ssh/config"

  run .vortex/tooling/src/vortex-setup-ssh
  assert_success

  assert_symlink_exists "${HOME}/.ssh/config"

  run cat "${BUILD_DIR}/dotfiles/ssh_config"
  assert_output_contains "User deploy"
  assert_output_not_contains "StrictHostKeyChecking no"
  assert_output_not_contains "UserKnownHostsFile /dev/null"

  popd >/dev/null
}
