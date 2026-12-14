#!/usr/bin/env bats
##
# Unit tests for the 'vortex-push-db-image' script.
#
# The stub map markers use single quotes on purpose: the `${...}` must reach the
# generated stub literally and expand when the stub runs, not when the test
# calls stub_sibling - so SC2016 is suppressed here.
#
# shellcheck disable=SC2016,SC2030,SC2031

load ../_helper.bash

@test "push-db-image: Skips the push when it is not requested" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  unset VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED
  export VORTEX_EXPORT_DB_IMAGE="myorg/myapp"

  stub_sibling "vortex-push-container-registry" "Pushed the container image."

  run .vortex/tooling/src/vortex-push-db-image
  assert_success
  assert_output_contains "Skipped database container image push as VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED is not set to 1."
  assert_output_not_contains "Pushed the container image."

  popd >/dev/null
}

@test "push-db-image: Pushes the image when requested" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED=1
  export VORTEX_EXPORT_DB_IMAGE="myorg/myapp"

  stub_sibling "vortex-push-container-registry" 'Pushed with map: ${VORTEX_PUSH_CONTAINER_REGISTRY_MAP}'

  run .vortex/tooling/src/vortex-push-db-image
  assert_success
  assert_output_contains "Started database container image push."
  assert_output_contains "Pushed with map: database=myorg/myapp"
  assert_output_contains "Finished database container image push."

  popd >/dev/null
}

@test "push-db-image: Resolves the image from VORTEX_DB_IMAGE when VORTEX_EXPORT_DB_IMAGE is not set" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED=1
  unset VORTEX_EXPORT_DB_IMAGE
  export VORTEX_DB_IMAGE="myorg/fallback"

  stub_sibling "vortex-push-container-registry" 'Pushed with map: ${VORTEX_PUSH_CONTAINER_REGISTRY_MAP}'

  run .vortex/tooling/src/vortex-push-db-image
  assert_success
  assert_output_contains "Pushed with map: database=myorg/fallback"

  popd >/dev/null
}

@test "push-db-image: Pushes the indexed database service as the indexed image" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED=1
  export VORTEX_DB_INDEX="2"
  export VORTEX_DB_IMAGE="myorg/primary"
  export VORTEX_DB2_IMAGE="myorg/migration"
  unset VORTEX_EXPORT_DB_IMAGE VORTEX_EXPORT_DB2_IMAGE

  stub_sibling "vortex-push-container-registry" 'Pushed with map: ${VORTEX_PUSH_CONTAINER_REGISTRY_MAP}'

  run .vortex/tooling/src/vortex-push-db-image
  assert_success
  assert_output_contains "Pushed with map: database2=myorg/migration"

  popd >/dev/null
}

@test "push-db-image: Warns and pushes the image when the sanitization is skipped" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED=1
  export VORTEX_EXPORT_DB_IMAGE="myorg/myapp"
  export VORTEX_PROVISION_SANITIZE_DB_SKIP=1

  stub_sibling "vortex-push-container-registry" "Pushed the container image."

  run .vortex/tooling/src/vortex-push-db-image
  assert_success
  assert_output_contains "[WARN] Pushing a database container image that is not sanitized as VORTEX_PROVISION_SANITIZE_DB_SKIP is set to 1."
  assert_output_contains "Pushed the container image."
  assert_output_contains "Finished database container image push."

  popd >/dev/null
}

@test "push-db-image: Pushes the indexed database image without a warning when the sanitization is skipped" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED=1
  export VORTEX_DB_INDEX="2"
  export VORTEX_DB2_IMAGE="myorg/migration"
  export VORTEX_PROVISION_SANITIZE_DB_SKIP=1
  unset VORTEX_EXPORT_DB_IMAGE VORTEX_EXPORT_DB2_IMAGE

  stub_sibling "vortex-push-container-registry" 'Pushed with map: ${VORTEX_PUSH_CONTAINER_REGISTRY_MAP}'

  run .vortex/tooling/src/vortex-push-db-image
  assert_success
  assert_output_not_contains "[WARN]"
  assert_output_contains "Pushed with map: database2=myorg/migration"

  popd >/dev/null
}

@test "push-db-image: Fails when the image name is not specified" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED=1
  unset VORTEX_EXPORT_DB_IMAGE
  unset VORTEX_DB_IMAGE

  run .vortex/tooling/src/vortex-push-db-image
  assert_failure
  assert_output_contains "Container image name is not specified."

  popd >/dev/null
}

@test "push-db-image: Fails when the container registry push fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED=1
  export VORTEX_EXPORT_DB_IMAGE="myorg/myapp"

  mkdir -p .vortex/tooling/src
  printf '#!/usr/bin/env bash\nexit 1\n' >.vortex/tooling/src/vortex-push-container-registry
  chmod +x .vortex/tooling/src/vortex-push-container-registry

  run .vortex/tooling/src/vortex-push-db-image
  assert_failure
  assert_output_contains "Started database container image push."
  assert_output_not_contains "Finished database container image push."

  popd >/dev/null
}
