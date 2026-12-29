#!/usr/bin/env bats
#
# Unit tests for the 'vortex-ssh-known-hosts' script.
#
# shellcheck disable=SC2030,SC2031,SC2034,SC2155

load ../_helper.bash

# Prints a 'known_hosts' entry for a freshly generated Ed25519 key.
fixture_host_key_line() {
  local host="${1}"
  local key_file="${BUILD_DIR}/host_key_${RANDOM}"
  ssh-keygen -q -t ed25519 -N "" -C "" -f "${key_file}"
  echo "${host} $(cut -d' ' -f1-2 "${key_file}.pub")"
}

@test "ssh-known-hosts: Lagoon database source scans the Lagoon SSH host" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_FETCH_DB_SOURCE="lagoon"
  unset VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE
  local line="$(fixture_host_key_line "[ssh.lagoon.amazeeio.cloud]:32222")"

  declare -a STEPS=(
    "@ssh-keyscan -p 32222 ssh.lagoon.amazeeio.cloud # ${line}"
    "Scanning SSH host keys of ssh.lagoon.amazeeio.cloud on port 32222."
    "Scanned SSH host keys of ssh.lagoon.amazeeio.cloud on port 32222."
    "Then set this value as VORTEX_SSH_KNOWN_HOSTS in CI:"
    "Finished SSH host key scan."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-ssh-known-hosts
  assert_success
  steps_run "assert" "${mocks[@]}"

  assert_output_contains "256 SHA256:"
  assert_output_contains "[ssh.lagoon.amazeeio.cloud]:32222 (ED25519)"
  assert_output_contains "${line}"

  popd >/dev/null
}

@test "ssh-known-hosts: Lagoon deployment scans the Lagoon CLI login host" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_FETCH_DB_SOURCE="lagoon"
  export VORTEX_DEPLOY_TYPES="webhook,lagoon"
  unset VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE
  local line_ssh="$(fixture_host_key_line "[ssh.lagoon.amazeeio.cloud]:32222")"
  local line_login="$(fixture_host_key_line "token.amazeeio.cloud")"

  declare -a STEPS=(
    "@ssh-keyscan -p 32222 ssh.lagoon.amazeeio.cloud # ${line_ssh}"
    "@ssh-keyscan -p 22 token.amazeeio.cloud # ${line_login}"
    "Scanned SSH host keys of ssh.lagoon.amazeeio.cloud on port 32222."
    "Scanned SSH host keys of token.amazeeio.cloud on port 22."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-ssh-known-hosts
  assert_success
  steps_run "assert" "${mocks[@]}"

  assert_output_contains "${line_ssh}\\n${line_login}"

  popd >/dev/null
}

@test "ssh-known-hosts: Lagoon deployment scans an overridden login host" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_FETCH_DB_SOURCE="url"
  export VORTEX_DEPLOY_TYPES="lagoon"
  export VORTEX_DEPLOY_LAGOON_INSTANCE_HOSTNAME="ssh.example.com"
  export VORTEX_DEPLOY_LAGOON_INSTANCE_PORT="2222"
  unset VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE
  local line="$(fixture_host_key_line "[ssh.example.com]:2222")"

  declare -a STEPS=(
    "@ssh-keyscan -p 2222 ssh.example.com # ${line}"
    "Scanned SSH host keys of ssh.example.com on port 2222."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-ssh-known-hosts
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "ssh-known-hosts: Artifact remote and arguments are scanned once each and joined on 1 line" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_FETCH_DB_SOURCE="url"
  export VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE="git@github.com:example/destination.git"
  local line_github="$(fixture_host_key_line "github.com")"
  local line_custom="$(fixture_host_key_line "[ssh.example.com]:2222")"

  declare -a STEPS=(
    "@ssh-keyscan -p 22 github.com # ${line_github}"
    "@ssh-keyscan -p 2222 ssh.example.com # ${line_custom}"
    "Scanned SSH host keys of github.com on port 22."
    "Scanned SSH host keys of ssh.example.com on port 2222."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-ssh-known-hosts ssh.example.com:2222 github.com
  assert_success
  steps_run "assert" "${mocks[@]}"

  assert_output_contains "${line_github}\\n${line_custom}"

  popd >/dev/null
}

@test "ssh-known-hosts: SSH URL artifact remote with a port is scanned on that port" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_FETCH_DB_SOURCE="url"
  export VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE="ssh://git@git.example.com:2022/example/destination.git"
  local line="$(fixture_host_key_line "[git.example.com]:2022")"

  declare -a STEPS=(
    "@ssh-keyscan -p 2022 git.example.com # ${line}"
    "Scanned SSH host keys of git.example.com on port 2022."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-ssh-known-hosts
  assert_success
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}

@test "ssh-known-hosts: No hosts to scan => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_FETCH_DB_SOURCE="url"
  export VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE="https://github.com/example/destination.git"

  run .vortex/tooling/src/vortex-ssh-known-hosts
  assert_failure
  assert_output_contains "No SSH hosts to scan. Pass them as arguments: vortex-ssh-known-hosts host[:port] ..."

  popd >/dev/null
}

@test "ssh-known-hosts: Host without readable keys => failure" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_FETCH_DB_SOURCE="url"
  unset VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE

  declare -a STEPS=(
    "@ssh-keyscan -p 22 unreachable.example.com # 1 # "
    "Unable to read SSH host keys of unreachable.example.com on port 22."
    "- Finished SSH host key scan."
  )
  mocks="$(steps_run "setup")"

  run .vortex/tooling/src/vortex-ssh-known-hosts unreachable.example.com
  assert_failure
  steps_run "assert" "${mocks[@]}"

  popd >/dev/null
}
