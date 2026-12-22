#!/usr/bin/env bats
##
# Unit tests for the 'vortex-prepare-ci' script.
#
# shellcheck disable=SC2030,SC2031

load ../_helper.bash

# Prints a resolved stack as 'docker compose config --format json' does. Takes
# the command of the 'wait-for-dependencies' service.
fixture_stack() {
  local command='["clamav:3310", "database:3306", "database2:3306", "solr:8983", "curl -s \"http://solr:8983/solr/drupal/select\" | grep response"]'

  jq -n --argjson command "${1:-${command}}" '{
    services: {
      cli: {depends_on: {"wait-for-dependencies": {condition: "service_completed_successfully", required: true}}},
      clamav: {},
      database: {},
      database2: {},
      dbui: {depends_on: {database: {condition: "service_started", required: true}, database2: {condition: "service_healthy", required: true}}},
      solr: {},
      "wait-for-dependencies": {
        command: $command,
        depends_on: {
          clamav: {condition: "service_started", required: true},
          database: {condition: "service_started", required: true},
          database2: {condition: "service_started", required: true},
          solr: {condition: "service_started", required: true}
        }
      }
    }
  }'
}

# Reads a value out of the generated override file.
override() {
  jq -c "${1}" docker-compose.override.yml
}

@test "prepare-ci: Processes the markers in every Docker Compose file" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p nested
  printf '%s\n' 'services:' '  cli:' '    volumes:' '      - .:/app ### Removed in CI.' '      ##- app:/app # Uncommented in CI.' '    # A regular comment.' >docker-compose.yml
  cp docker-compose.yml nested/docker-compose.yml
  cp docker-compose.yml nested/other.yml

  run .vortex/tooling/src/vortex-prepare-ci
  assert_success
  assert_output_contains "[ OK ] Processed Docker Compose files."
  assert_output_contains "[ OK ] Finished preparing the codebase to run in CI."

  expected="$(printf '%s\n' 'services:' '  cli:' '    volumes:' '      - app:/app # Uncommented in CI.' '    # A regular comment.')"
  assert_equal "${expected}" "$(cat docker-compose.yml)"
  assert_equal "${expected}" "$(cat nested/docker-compose.yml)"
  assert_file_contains nested/other.yml "### Removed in CI."
  assert_file_not_exists docker-compose.yml.bak

  popd >/dev/null || exit 1
}

@test "prepare-ci: Creates the workspace directory on CircleCI only" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_WORKSPACE_DIR="${LOCAL_REPO_DIR}/workspace/code"

  run env -u CIRCLECI -u GITHUB_ACTIONS .vortex/tooling/src/vortex-prepare-ci
  assert_success
  assert_output_contains "CI provider: Unknown"
  assert_dir_not_exists "${VORTEX_CI_WORKSPACE_DIR}"

  run env -u CIRCLECI GITHUB_ACTIONS=true .vortex/tooling/src/vortex-prepare-ci
  assert_success
  assert_output_contains "CI provider: GitHub Actions"
  assert_dir_not_exists "${VORTEX_CI_WORKSPACE_DIR}"

  run env -u GITHUB_ACTIONS CIRCLECI=true .vortex/tooling/src/vortex-prepare-ci
  assert_success
  assert_output_contains "CI provider: CircleCI"
  assert_output_contains "[ OK ] Created the workspace directory ${VORTEX_CI_WORKSPACE_DIR}."
  assert_dir_exists "${VORTEX_CI_WORKSPACE_DIR}"

  popd >/dev/null || exit 1
}

@test "prepare-ci: Excludes nothing when no services are listed" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_docker=$(mock_command "docker")

  for value in "" " , "; do
    export VORTEX_CI_EXCLUDED_SERVICES="${value}"

    run .vortex/tooling/src/vortex-prepare-ci
    assert_success
    assert_output_contains "[ OK ] Finished preparing the codebase to run in CI."
    assert_file_not_exists docker-compose.override.yml
  done

  assert_equal "0" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null || exit 1
}

@test "prepare-ci: Excludes the listed services" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="solr, clamav"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\ndatabase\ndatabase2\ndbui\nwait-for-dependencies')" 2

  run .vortex/tooling/src/vortex-prepare-ci
  assert_success
  assert_output_contains "[ OK ] Excluded services from the stack: solr clamav."
  assert_output_contains "[ OK ] Finished preparing the codebase to run in CI."

  assert_equal "compose config --format json" "$(mock_get_call_args "${mock_docker}" 1)"
  assert_equal "compose config --services" "$(mock_get_call_args "${mock_docker}" 2)"

  assert_equal '["clamav","solr","wait-for-dependencies"]' "$(override '.services | keys')"
  assert_equal '{"profiles":["ci-excluded"]}' "$(override '.services.solr')"
  assert_equal '{"profiles":["ci-excluded"]}' "$(override '.services.clamav')"
  assert_equal '["database:3306","database2:3306"]' "$(override '.services["wait-for-dependencies"].command')"
  assert_equal '["clamav","solr"]' "$(override '.services["wait-for-dependencies"].depends_on | keys')"
  assert_equal '{"condition":"service_started","required":false}' "$(override '.services["wait-for-dependencies"].depends_on.solr')"

  popd >/dev/null || exit 1
}

@test "prepare-ci: Tells apart services whose names share a prefix" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="database"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack '["database:3306", "database2:3306", "my-database:3306", "curl http://web/database", "curl http://database/", "curl http://database.example/"]')" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\ndatabase2')" 2

  run .vortex/tooling/src/vortex-prepare-ci
  assert_success

  assert_equal '["database2:3306","my-database:3306","curl http://web/database","curl http://database.example/"]' "$(override '.services["wait-for-dependencies"].command')"

  popd >/dev/null || exit 1
}

@test "prepare-ci: Makes dependencies of other services optional and keeps their condition" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="database2"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\ndatabase')" 2

  run .vortex/tooling/src/vortex-prepare-ci
  assert_success

  assert_equal '{"depends_on":{"database2":{"condition":"service_healthy","required":false}}}' "$(override '.services.dbui')"

  popd >/dev/null || exit 1
}

@test "prepare-ci: Waits for nothing when every target is excluded" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="solr"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack '["solr:8983"]')" 1
  mock_set_output "${mock_docker}" "cli" 2

  run .vortex/tooling/src/vortex-prepare-ci
  assert_success

  assert_equal '["true"]' "$(override '.services["wait-for-dependencies"].command')"

  popd >/dev/null || exit 1
}

@test "prepare-ci: Works without the wait-for-dependencies service" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="solr"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" '{"services": {"cli": {}, "solr": {}}}' 1
  mock_set_output "${mock_docker}" "cli" 2

  run .vortex/tooling/src/vortex-prepare-ci
  assert_success

  assert_equal '{"solr":{"profiles":["ci-excluded"]}}' "$(override '.services')"

  popd >/dev/null || exit 1
}

@test "prepare-ci: Fails on an invalid service name" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  for value in "solr:0" "so/lr" "solr;clamav"; do
    export VORTEX_CI_EXCLUDED_SERVICES="${value}"

    run .vortex/tooling/src/vortex-prepare-ci
    assert_failure
    assert_output_contains "[FAIL] Invalid service name \"${value}\" in VORTEX_CI_EXCLUDED_SERVICES."
    assert_file_not_exists docker-compose.override.yml
  done

  popd >/dev/null || exit 1
}

@test "prepare-ci: Fails on a service that is not in the stack" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="solr,elastic"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1

  run .vortex/tooling/src/vortex-prepare-ci
  assert_failure
  assert_output_contains '[FAIL] Service "elastic" from VORTEX_CI_EXCLUDED_SERVICES is not in the stack.'
  assert_file_not_exists docker-compose.override.yml

  popd >/dev/null || exit 1
}

@test "prepare-ci: Fails when an override file exists and leaves it unchanged" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="solr"
  echo "existing" >docker-compose.override.yml

  mock_command "docker" >/dev/null

  run .vortex/tooling/src/vortex-prepare-ci
  assert_failure
  assert_output_contains "[FAIL] Unable to exclude services as docker-compose.override.yml already exists."
  assert_equal "existing" "$(cat docker-compose.override.yml)"

  popd >/dev/null || exit 1
}

@test "prepare-ci: Fails when the configuration cannot be read" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="solr"

  mock_docker=$(mock_command "docker")
  mock_set_status "${mock_docker}" 1

  run .vortex/tooling/src/vortex-prepare-ci
  assert_failure
  assert_output_contains "[FAIL] Unable to read the Docker Compose configuration."
  assert_file_not_exists docker-compose.override.yml

  popd >/dev/null || exit 1
}

@test "prepare-ci: Fails when Docker Compose rejects the override" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="solr"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1
  mock_set_status "${mock_docker}" 1 2

  run .vortex/tooling/src/vortex-prepare-ci
  assert_failure
  assert_output_contains "[FAIL] Unable to apply the Docker Compose override."

  popd >/dev/null || exit 1
}

@test "prepare-ci: Fails when the override has no effect" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="solr"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\nsolr')" 2

  run .vortex/tooling/src/vortex-prepare-ci
  assert_failure
  assert_output_contains '[FAIL] Service "solr" is still in the stack. Check that COMPOSE_FILE is not set and that no profile of the service is active.'

  popd >/dev/null || exit 1
}

@test "prepare-ci: Does not print the resolved configuration in debug mode" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_EXCLUDED_SERVICES="solr"
  export VORTEX_DEBUG=1

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack | jq '.services.cli.environment.DRUPAL_SHIELD_PASS = "supersecretpass"')" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\ndatabase')" 2

  # kcov collects coverage through BASH_ENV and BASH_XTRACEFD, which sends
  # the trace away from the output.
  run env -u BASH_ENV -u BASH_XTRACEFD -u PS4 .vortex/tooling/src/vortex-prepare-ci
  assert_success
  assert_output_contains "+ services+=("
  assert_output_contains "[ OK ] Excluded services from the stack: solr."
  assert_output_not_contains "supersecretpass"

  popd >/dev/null || exit 1
}
