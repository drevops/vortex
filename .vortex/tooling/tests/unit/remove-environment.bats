#!/usr/bin/env bats
##
# Unit tests for the 'vortex-remove-environment' script.
#
# The router resolves the hosting platform to the
# 'remove-environment-<platform>' sibling that implements the removal; these
# tests cover platform resolution, branch skip lists and dispatch. The removal
# logic is owned by the sibling scripts.
#
#shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

@test "Remove environment: missing platform" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  unset VORTEX_REMOVE_ENVIRONMENT_PLATFORM
  unset VORTEX_PLATFORM
  run .vortex/tooling/src/vortex-remove-environment
  assert_failure
  assert_output_contains "Missing hosting platform. Set VORTEX_PLATFORM or VORTEX_REMOVE_ENVIRONMENT_PLATFORM."

  popd >/dev/null || exit 1
}

@test "Remove environment: unsupported platform" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  unset VORTEX_REMOVE_ENVIRONMENT_PLATFORM
  export VORTEX_PLATFORM=acquia
  run .vortex/tooling/src/vortex-remove-environment
  assert_failure
  assert_output_contains 'Unsupported hosting platform "acquia". Use one of: lagoon.'

  popd >/dev/null || exit 1
}

@test "Remove environment: platform from VORTEX_PLATFORM dispatches to Lagoon" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_sibling "vortex-remove-environment-lagoon" "Stub remove-environment-lagoon called."

  unset VORTEX_REMOVE_ENVIRONMENT_PLATFORM
  export VORTEX_PLATFORM=lagoon
  run .vortex/tooling/src/vortex-remove-environment
  assert_success
  assert_output_contains "Stub remove-environment-lagoon called."

  popd >/dev/null || exit 1
}

@test "Remove environment: VORTEX_REMOVE_ENVIRONMENT_PLATFORM overrides VORTEX_PLATFORM" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_sibling "vortex-remove-environment-lagoon" "Stub remove-environment-lagoon called."

  export VORTEX_PLATFORM=acquia
  export VORTEX_REMOVE_ENVIRONMENT_PLATFORM=lagoon
  run .vortex/tooling/src/vortex-remove-environment
  assert_success
  assert_output_contains "Stub remove-environment-lagoon called."

  popd >/dev/null || exit 1
}

@test "Remove environment: branch skip lists" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  # Format: branch|skip branches|deploy skip branches|expected skip (1/0).
  cases=(
    "main|||1"
    "master|||1"
    "develop|||1"
    "production|||1"
    "release/1.2.3|||0"
    "feature/main|||0"
    "release/1.2.3|release/1.2.3,hotfix/1.2.4||1"
    "hotfix/1.2.4|release/1.2.3,hotfix/1.2.4||1"
    "main|release/1.2.3||0"
    "release/1.2.3|release/1.2||0"
    "project/alpha||project/alpha|1"
    "project/beta||project/alpha,project/beta|1"
    "project/gamma||project/alpha|0"
  )

  stub_sibling "vortex-remove-environment-lagoon" "Stub remove-environment-lagoon called."
  export VORTEX_PLATFORM=lagoon
  unset VORTEX_REMOVE_ENVIRONMENT_PLATFORM
  unset VORTEX_DEPLOY_SKIP

  for case in "${cases[@]}"; do
    IFS='|' read -r branch skip_branches deploy_skip_branches expected <<<"${case}"

    export VORTEX_REMOVE_ENVIRONMENT_BRANCH="${branch}"
    export VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES="${skip_branches}"
    export VORTEX_DEPLOY_SKIP_BRANCHES="${deploy_skip_branches}"

    run .vortex/tooling/src/vortex-remove-environment
    assert_success

    if [ "${expected}" = "1" ]; then
      assert_output_contains "Found branch ${branch} in skip list."
      assert_output_contains "Skipped environment removal for branch ${branch}."
      assert_output_not_contains "Stub remove-environment-lagoon called."
    else
      assert_output_not_contains "in skip list."
      assert_output_contains "Stub remove-environment-lagoon called."
    fi
  done

  popd >/dev/null || exit 1
}

@test "Remove environment: deployment skip flag skips branch removal" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_sibling "vortex-remove-environment-lagoon" "Stub remove-environment-lagoon called."

  export VORTEX_PLATFORM=lagoon
  unset VORTEX_REMOVE_ENVIRONMENT_PLATFORM
  export VORTEX_REMOVE_ENVIRONMENT_BRANCH="release/1.2.3"
  export VORTEX_DEPLOY_SKIP=1
  run .vortex/tooling/src/vortex-remove-environment
  assert_success
  assert_output_contains "Found flag to skip all deployments."
  assert_output_contains "Skipped environment removal for branch release/1.2.3."
  assert_output_not_contains "Stub remove-environment-lagoon called."

  # A closed pull request is removed regardless of the flag.
  unset VORTEX_REMOVE_ENVIRONMENT_BRANCH
  run .vortex/tooling/src/vortex-remove-environment
  assert_success
  assert_output_not_contains "Found flag to skip all deployments."
  assert_output_contains "Stub remove-environment-lagoon called."

  popd >/dev/null || exit 1
}

@test "Remove environment: no branch is not gated" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  stub_sibling "vortex-remove-environment-lagoon" "Stub remove-environment-lagoon called."

  export VORTEX_PLATFORM=lagoon
  unset VORTEX_REMOVE_ENVIRONMENT_PLATFORM
  unset VORTEX_REMOVE_ENVIRONMENT_BRANCH
  export VORTEX_DEPLOY_SKIP_BRANCHES="main"
  run .vortex/tooling/src/vortex-remove-environment
  assert_success
  assert_output_not_contains "in skip list."
  assert_output_contains "Stub remove-environment-lagoon called."

  popd >/dev/null || exit 1
}
