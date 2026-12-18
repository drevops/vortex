#!/usr/bin/env bats
##
# Unit tests for the 'vortex-export-stack-images' script.
#
# shellcheck disable=SC2030,SC2031

load ../_helper.bash

# Write a Docker Compose configuration with 2 built services and 1 pulled
# service, and print its path.
fixture_compose_config() {
  local file="${BUILD_DIR}/compose-config.json"
  echo '{"name":"star_wars","services":{"cli":{"image":"star_wars","build":{"context":"."}},"nginx":{"build":{"context":"."}},"redis":{"image":"uselagoon/valkey-8"}}}' >"${file}"
  echo "${file}"
}

@test "export-stack-images: Saves the built images to an archive with the cache transport" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  config="$(fixture_compose_config)"
  mock_docker=$(mock_command "docker")
  mock_set_side_effect "${mock_docker}" "cat ${config}" 1
  mock_set_side_effect "${mock_docker}" "echo 'saved'" 2

  export VORTEX_CI_IMAGE_TRANSPORT="cache"
  export VORTEX_CI_IMAGE_DIR="${BUILD_DIR}/images"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_success
  assert_output_contains "[INFO] Started stack images export."
  assert_output_contains "Found 2 built services: cli nginx."
  assert_output_contains "Saved 2 images to ${BUILD_DIR}/images/stack.tar."
  assert_output_contains "[INFO] Finished stack images export."

  assert_string_contains "$(mock_get_call_args "${mock_docker}" 1)" "compose config --format json"
  assert_string_contains "$(mock_get_call_args "${mock_docker}" 2)" "save --output ${BUILD_DIR}/images/stack.tar star_wars star_wars-nginx"
  assert_equal "2" "$(mock_get_call_num "${mock_docker}")"
  assert_dir_exists "${BUILD_DIR}/images"

  popd >/dev/null
}

@test "export-stack-images: Uses the cache transport by default" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  config="$(fixture_compose_config)"
  mock_docker=$(mock_command "docker")
  mock_set_side_effect "${mock_docker}" "cat ${config}" 1
  mock_set_side_effect "${mock_docker}" "echo 'saved'" 2

  unset VORTEX_CI_IMAGE_TRANSPORT
  export VORTEX_CI_IMAGE_DIR="${BUILD_DIR}/images"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_success
  assert_output_contains "Saved 2 images to ${BUILD_DIR}/images/stack.tar."
  assert_string_contains "$(mock_get_call_args "${mock_docker}" 2)" "save --output ${BUILD_DIR}/images/stack.tar star_wars star_wars-nginx"

  popd >/dev/null
}

@test "export-stack-images: Pushes the built images with the registry transport" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  config="$(fixture_compose_config)"
  mock_docker=$(mock_command "docker")
  mock_set_side_effect "${mock_docker}" "cat ${config}" 1
  # The login script is invoked by its own path, so it runs for real and its
  # own 'docker login' is call 2.
  mock_set_side_effect "${mock_docker}" "echo 'logged in'" 2
  mock_set_side_effect "${mock_docker}" "echo 'tagged'" 3
  mock_set_side_effect "${mock_docker}" "echo 'pushed'" 4
  mock_set_side_effect "${mock_docker}" "echo 'tagged'" 5
  mock_set_side_effect "${mock_docker}" "echo 'pushed'" 6

  export VORTEX_CI_IMAGE_TRANSPORT="registry"
  export VORTEX_CI_IMAGE_DIR="${BUILD_DIR}/images"
  export VORTEX_CI_IMAGE_REPOSITORY="ghcr.io/yourorg/your-site"
  export VORTEX_CI_IMAGE_TAG="stack-images-123"
  export VORTEX_CI_IMAGE_REGISTRY_USER="ciuser"
  export VORTEX_CI_IMAGE_REGISTRY_PASS="cipass"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_success
  assert_output_contains "Found 2 built services: cli nginx."
  assert_output_contains "Pushed star_wars as ghcr.io/yourorg/your-site-cli:stack-images-123."
  assert_output_contains "Pushed star_wars-nginx as ghcr.io/yourorg/your-site-nginx:stack-images-123."
  assert_output_contains "[INFO] Finished stack images export."

  assert_string_contains "$(mock_get_call_args "${mock_docker}" 2)" "login --username ciuser --password-stdin ghcr.io"
  assert_string_contains "$(mock_get_call_args "${mock_docker}" 3)" "tag star_wars ghcr.io/yourorg/your-site-cli:stack-images-123"
  assert_string_contains "$(mock_get_call_args "${mock_docker}" 4)" "push --quiet ghcr.io/yourorg/your-site-cli:stack-images-123"
  assert_string_contains "$(mock_get_call_args "${mock_docker}" 5)" "tag star_wars-nginx ghcr.io/yourorg/your-site-nginx:stack-images-123"
  assert_string_contains "$(mock_get_call_args "${mock_docker}" 6)" "push --quiet ghcr.io/yourorg/your-site-nginx:stack-images-123"
  assert_equal "6" "$(mock_get_call_num "${mock_docker}")"
  # The directory exists for a CI cache step that saves it unconditionally.
  assert_dir_exists "${BUILD_DIR}/images"

  popd >/dev/null
}

@test "export-stack-images: Logs in with the container registry credentials when the CI image registry credentials are not set" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  config="$(fixture_compose_config)"
  mock_docker=$(mock_command "docker")
  mock_set_side_effect "${mock_docker}" "cat ${config}" 1
  mock_set_side_effect "${mock_docker}" "echo 'logged in'" 2
  mock_set_side_effect "${mock_docker}" "echo 'tagged'" 3
  mock_set_side_effect "${mock_docker}" "echo 'pushed'" 4
  mock_set_side_effect "${mock_docker}" "echo 'tagged'" 5
  mock_set_side_effect "${mock_docker}" "echo 'pushed'" 6

  export VORTEX_CI_IMAGE_TRANSPORT="registry"
  export VORTEX_CI_IMAGE_DIR="${BUILD_DIR}/images"
  export VORTEX_CI_IMAGE_REPOSITORY="registry.example.com:5000/yourorg/your-site"
  export VORTEX_CI_IMAGE_TAG="stack-images-123"
  unset VORTEX_CI_IMAGE_REGISTRY_USER VORTEX_CI_IMAGE_REGISTRY_PASS
  export VORTEX_CONTAINER_REGISTRY_USER="registryuser"
  export VORTEX_CONTAINER_REGISTRY_PASS="registrypass"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_success
  assert_string_contains "$(mock_get_call_args "${mock_docker}" 2)" "login --username registryuser --password-stdin registry.example.com:5000"
  assert_string_contains "$(mock_get_call_args "${mock_docker}" 3)" "tag star_wars registry.example.com:5000/yourorg/your-site-cli:stack-images-123"

  popd >/dev/null
}

@test "export-stack-images: Fails with an unsupported transport" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_docker=$(mock_command "docker")

  export VORTEX_CI_IMAGE_TRANSPORT="workspace"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_failure
  assert_output_contains 'Unsupported value "workspace" for VORTEX_CI_IMAGE_TRANSPORT. Use "cache" or "registry".'
  assert_equal "0" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null
}

@test "export-stack-images: Fails when the repository is not set with the registry transport" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_docker=$(mock_command "docker")

  export VORTEX_CI_IMAGE_TRANSPORT="registry"
  unset VORTEX_CI_IMAGE_REPOSITORY
  export VORTEX_CI_IMAGE_TAG="stack-images-123"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_failure
  assert_output_contains "Missing required value for VORTEX_CI_IMAGE_REPOSITORY."
  assert_equal "0" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null
}

@test "export-stack-images: Fails when the tag is not set with the registry transport" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_docker=$(mock_command "docker")

  export VORTEX_CI_IMAGE_TRANSPORT="registry"
  export VORTEX_CI_IMAGE_REPOSITORY="ghcr.io/yourorg/your-site"
  unset VORTEX_CI_IMAGE_TAG

  run .vortex/tooling/src/vortex-export-stack-images
  assert_failure
  assert_output_contains "Missing required value for VORTEX_CI_IMAGE_TAG."
  assert_equal "0" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null
}

@test "export-stack-images: Fails when the repository does not start with a registry host" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_docker=$(mock_command "docker")

  export VORTEX_CI_IMAGE_TRANSPORT="registry"
  export VORTEX_CI_IMAGE_REPOSITORY="yourorg/your-site"
  export VORTEX_CI_IMAGE_TAG="stack-images-123"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_failure
  assert_output_contains 'VORTEX_CI_IMAGE_REPOSITORY must start with the registry host, for example "ghcr.io/yourorg/your-site".'
  assert_equal "0" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null
}

@test "export-stack-images: Fails when the repository is only a registry host" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_docker=$(mock_command "docker")

  export VORTEX_CI_IMAGE_TRANSPORT="registry"
  export VORTEX_CI_IMAGE_REPOSITORY="ghcr.io"
  export VORTEX_CI_IMAGE_TAG="stack-images-123"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_failure
  assert_output_contains 'VORTEX_CI_IMAGE_REPOSITORY must start with the registry host, for example "ghcr.io/yourorg/your-site".'
  assert_equal "0" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null
}

@test "export-stack-images: Fails when no service has a build section" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  echo '{"name":"star_wars","services":{"redis":{"image":"uselagoon/valkey-8"}}}' >"${BUILD_DIR}/compose-config.json"
  mock_docker=$(mock_command "docker")
  mock_set_side_effect "${mock_docker}" "cat ${BUILD_DIR}/compose-config.json" 1

  export VORTEX_CI_IMAGE_DIR="${BUILD_DIR}/images"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_failure
  assert_output_contains "No service in the Docker Compose configuration has a 'build' section."
  assert_equal "1" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null
}

@test "export-stack-images: Fails when saving the images fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  config="$(fixture_compose_config)"
  mock_docker=$(mock_command "docker")
  mock_set_side_effect "${mock_docker}" "cat ${config}" 1
  mock_set_side_effect "${mock_docker}" "exit 1" 2

  export VORTEX_CI_IMAGE_DIR="${BUILD_DIR}/images"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_failure
  assert_output_contains "Saving 2 images to ${BUILD_DIR}/images/stack.tar."
  assert_output_not_contains "Finished stack images export."

  popd >/dev/null
}

@test "export-stack-images: Fails when pushing an image fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  config="$(fixture_compose_config)"
  mock_docker=$(mock_command "docker")
  mock_set_side_effect "${mock_docker}" "cat ${config}" 1
  mock_set_side_effect "${mock_docker}" "echo 'logged in'" 2
  mock_set_side_effect "${mock_docker}" "echo 'tagged'" 3
  mock_set_side_effect "${mock_docker}" "exit 1" 4

  export VORTEX_CI_IMAGE_TRANSPORT="registry"
  export VORTEX_CI_IMAGE_DIR="${BUILD_DIR}/images"
  export VORTEX_CI_IMAGE_REPOSITORY="ghcr.io/yourorg/your-site"
  export VORTEX_CI_IMAGE_TAG="stack-images-123"
  export VORTEX_CI_IMAGE_REGISTRY_USER="ciuser"
  export VORTEX_CI_IMAGE_REGISTRY_PASS="cipass"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_failure
  assert_output_contains "Pushing star_wars as ghcr.io/yourorg/your-site-cli:stack-images-123."
  assert_output_not_contains "Pushed star_wars as ghcr.io/yourorg/your-site-cli:stack-images-123."
  assert_output_not_contains "Finished stack images export."
  assert_equal "4" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null
}

@test "export-stack-images: Pushes a mixed-case service to a lowercase repository with the registry transport" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  echo '{"name":"star_wars","services":{"Worker":{"image":"local-worker:ci","build":{"context":"."}}}}' >"${BUILD_DIR}/compose-config.json"
  mock_docker=$(mock_command "docker")
  mock_set_side_effect "${mock_docker}" "cat ${BUILD_DIR}/compose-config.json" 1
  mock_set_side_effect "${mock_docker}" "echo 'logged in'" 2
  mock_set_side_effect "${mock_docker}" "echo 'tagged'" 3
  mock_set_side_effect "${mock_docker}" "echo 'pushed'" 4

  export VORTEX_CI_IMAGE_TRANSPORT="registry"
  export VORTEX_CI_IMAGE_DIR="${BUILD_DIR}/images"
  export VORTEX_CI_IMAGE_REPOSITORY="ghcr.io/yourorg/your-site"
  export VORTEX_CI_IMAGE_TAG="stack-images-123"
  export VORTEX_CI_IMAGE_REGISTRY_USER="ciuser"
  export VORTEX_CI_IMAGE_REGISTRY_PASS="cipass"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_success
  assert_output_contains "Pushed local-worker:ci as ghcr.io/yourorg/your-site-worker:stack-images-123."
  assert_string_contains "$(mock_get_call_args "${mock_docker}" 3)" "tag local-worker:ci ghcr.io/yourorg/your-site-worker:stack-images-123"
  assert_equal "4" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null
}

@test "export-stack-images: Fails when service names differ only by case with the registry transport" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  echo '{"name":"star_wars","services":{"Worker":{"build":{"context":"."}},"worker":{"build":{"context":"."}}}}' >"${BUILD_DIR}/compose-config.json"
  mock_docker=$(mock_command "docker")
  mock_set_side_effect "${mock_docker}" "cat ${BUILD_DIR}/compose-config.json" 1

  export VORTEX_CI_IMAGE_TRANSPORT="registry"
  export VORTEX_CI_IMAGE_DIR="${BUILD_DIR}/images"
  export VORTEX_CI_IMAGE_REPOSITORY="ghcr.io/yourorg/your-site"
  export VORTEX_CI_IMAGE_TAG="stack-images-123"

  run .vortex/tooling/src/vortex-export-stack-images
  assert_failure
  assert_output_contains "Service names differ only by case, so they map to the same registry repository."
  assert_equal "1" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null
}
