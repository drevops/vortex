#!/usr/bin/env bats
##
# Unit tests for the 'vortex-skip-services' script.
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

@test "skip-services: Does nothing when no services are listed" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mock_docker=$(mock_command "docker")

  for value in "" " , "; do
    export VORTEX_CI_SERVICES_SKIP="${value}"

    run .vortex/tooling/src/vortex-skip-services
    assert_success
    assert_output_contains "[ OK ] No services to skip."
    assert_file_not_exists docker-compose.override.yml
  done

  assert_equal "0" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null || exit 1
}

@test "skip-services: Excludes the listed services on every container" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="solr, clamav"
  export VORTEX_CI_RUNNER_INDEX=0

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\ndatabase\ndatabase2\ndbui\nwait-for-dependencies')" 2

  run .vortex/tooling/src/vortex-skip-services
  assert_success
  assert_output_contains "[ OK ] Excluded services from the stack: solr clamav."
  assert_output_contains "[ OK ] Finished skipping of services."

  assert_equal "compose config --format json" "$(mock_get_call_args "${mock_docker}" 1)"
  assert_equal "compose config --services" "$(mock_get_call_args "${mock_docker}" 2)"

  assert_equal '["clamav","solr","wait-for-dependencies"]' "$(override '.services | keys')"
  assert_equal '{"profiles":["ci-skipped"]}' "$(override '.services.solr')"
  assert_equal '{"profiles":["ci-skipped"]}' "$(override '.services.clamav')"
  assert_equal '["database:3306","database2:3306"]' "$(override '.services["wait-for-dependencies"].command')"
  assert_equal '["clamav","solr"]' "$(override '.services["wait-for-dependencies"].depends_on | keys')"
  assert_equal '{"condition":"service_started","required":false}' "$(override '.services["wait-for-dependencies"].depends_on.solr')"

  popd >/dev/null || exit 1
}

@test "skip-services: Tells apart services whose names share a prefix" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="database"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack '["database:3306", "database2:3306", "my-database:3306", "curl http://web/database", "curl http://database/", "curl http://database.example/"]')" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\ndatabase2')" 2

  run .vortex/tooling/src/vortex-skip-services
  assert_success

  assert_equal '["database2:3306","my-database:3306","curl http://web/database","curl http://database.example/"]' "$(override '.services["wait-for-dependencies"].command')"

  popd >/dev/null || exit 1
}

@test "skip-services: Makes dependencies of other services optional and keeps their condition" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="database2"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\ndatabase')" 2

  run .vortex/tooling/src/vortex-skip-services
  assert_success

  assert_equal '{"depends_on":{"database2":{"condition":"service_healthy","required":false}}}' "$(override '.services.dbui')"

  popd >/dev/null || exit 1
}

@test "skip-services: Waits for nothing when every target is skipped" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="solr"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack '["solr:8983"]')" 1
  mock_set_output "${mock_docker}" "cli" 2

  run .vortex/tooling/src/vortex-skip-services
  assert_success

  assert_equal '["true"]' "$(override '.services["wait-for-dependencies"].command')"

  popd >/dev/null || exit 1
}

@test "skip-services: Works without the wait-for-dependencies service" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="solr"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" '{"services": {"cli": {}, "solr": {}}}' 1
  mock_set_output "${mock_docker}" "cli" 2

  run .vortex/tooling/src/vortex-skip-services
  assert_success

  assert_equal '{"solr":{"profiles":["ci-skipped"]}}' "$(override '.services')"

  popd >/dev/null || exit 1
}

@test "skip-services: Keeps a service on the excepted container" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="solr,clamav:except-0"
  export VORTEX_CI_RUNNER_INDEX=0

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\nclamav')" 2

  run .vortex/tooling/src/vortex-skip-services
  assert_success
  assert_output_contains "Keeping the clamav service on container 0."
  assert_output_contains "[ OK ] Excluded services from the stack: solr."
  assert_equal '["solr","wait-for-dependencies"]' "$(override '.services | keys')"

  popd >/dev/null || exit 1
}

@test "skip-services: Does nothing on the container that keeps every listed service" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="clamav:except-1"
  export VORTEX_CI_RUNNER_INDEX=1

  mock_docker=$(mock_command "docker")

  run .vortex/tooling/src/vortex-skip-services
  assert_success
  assert_output_contains "Keeping the clamav service on container 1."
  assert_output_contains "[ OK ] No services to skip."
  assert_file_not_exists docker-compose.override.yml
  assert_equal "0" "$(mock_get_call_num "${mock_docker}")"

  popd >/dev/null || exit 1
}

@test "skip-services: Excludes an excepted service on other containers and without an index" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="clamav:except-1"

  for index in "" 0 11; do
    export VORTEX_CI_RUNNER_INDEX="${index}"
    rm -f docker-compose.override.yml

    mock_docker=$(mock_command "docker")
    mock_set_output "${mock_docker}" "$(fixture_stack)" 1
    mock_set_output "${mock_docker}" "cli" 2

    run .vortex/tooling/src/vortex-skip-services
    assert_success
    assert_output_contains "[ OK ] Excluded services from the stack: clamav."
    assert_equal '{"profiles":["ci-skipped"]}' "$(override '.services.clamav')"
  done

  popd >/dev/null || exit 1
}

@test "skip-services: Fails on a malformed entry" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  for value in "solr:0" "solr:except-" "solr:except-a" "so/lr" "solr;clamav"; do
    export VORTEX_CI_SERVICES_SKIP="${value}"

    run .vortex/tooling/src/vortex-skip-services
    assert_failure
    assert_output_contains "[FAIL] Invalid entry \"${value}\" in VORTEX_CI_SERVICES_SKIP."
    assert_file_not_exists docker-compose.override.yml
  done

  popd >/dev/null || exit 1
}

@test "skip-services: Fails on a service that is not in the stack" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="solr,elastic"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1

  run .vortex/tooling/src/vortex-skip-services
  assert_failure
  assert_output_contains '[FAIL] Service "elastic" from VORTEX_CI_SERVICES_SKIP is not in the stack.'
  assert_file_not_exists docker-compose.override.yml

  popd >/dev/null || exit 1
}

@test "skip-services: Fails when an override file exists and leaves it unchanged" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="solr"
  echo "existing" >docker-compose.override.yml

  mock_command "docker" >/dev/null

  run .vortex/tooling/src/vortex-skip-services
  assert_failure
  assert_output_contains "[FAIL] Unable to skip services as docker-compose.override.yml already exists."
  assert_equal "existing" "$(cat docker-compose.override.yml)"

  popd >/dev/null || exit 1
}

@test "skip-services: Fails when the configuration cannot be read" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="solr"

  mock_docker=$(mock_command "docker")
  mock_set_status "${mock_docker}" 1

  run .vortex/tooling/src/vortex-skip-services
  assert_failure
  assert_output_contains "[FAIL] Unable to read the Docker Compose configuration."
  assert_file_not_exists docker-compose.override.yml

  popd >/dev/null || exit 1
}

@test "skip-services: Fails when Docker Compose rejects the override" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="solr"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1
  mock_set_status "${mock_docker}" 1 2

  run .vortex/tooling/src/vortex-skip-services
  assert_failure
  assert_output_contains "[FAIL] Unable to apply the Docker Compose override."

  popd >/dev/null || exit 1
}

@test "skip-services: Fails when the override has no effect" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="solr"

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack)" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\nsolr')" 2

  run .vortex/tooling/src/vortex-skip-services
  assert_failure
  assert_output_contains '[FAIL] Service "solr" is still in the stack. Check that COMPOSE_FILE is not set.'

  popd >/dev/null || exit 1
}

@test "skip-services: Does not print the resolved configuration in debug mode" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  export VORTEX_CI_SERVICES_SKIP="solr"
  export VORTEX_DEBUG=1

  mock_docker=$(mock_command "docker")
  mock_set_output "${mock_docker}" "$(fixture_stack | jq '.services.cli.environment.DRUPAL_SHIELD_PASS = "supersecretpass"')" 1
  mock_set_output "${mock_docker}" "$(printf 'cli\ndatabase')" 2

  # kcov collects coverage through BASH_ENV and BASH_XTRACEFD, which sends
  # the trace away from the output.
  run env -u BASH_ENV -u BASH_XTRACEFD -u PS4 .vortex/tooling/src/vortex-skip-services
  assert_success
  assert_output_contains "+ services+=("
  assert_output_contains "[ OK ] Excluded services from the stack: solr."
  assert_output_not_contains "supersecretpass"

  popd >/dev/null || exit 1
}
