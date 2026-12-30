#!/usr/bin/env bats
##
# Unit tests for the 'vortex-push-db-ftp' script.
#
# shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

# Exports the FTP values the database is fetched with.
setup_ftp_fetch_values() {
  export VORTEX_FETCH_DB_FTP_USER="fetch-user"
  export VORTEX_FETCH_DB_FTP_PASS="fetch-pass"
  export VORTEX_FETCH_DB_FTP_HOST="ftp.example.com"
  export VORTEX_FETCH_DB_FTP_PORT="21"
  export VORTEX_FETCH_DB_FTP_FILE="db.sql"
  export VORTEX_FETCH_DB_FTP_TLS=0
  unset VORTEX_PUSH_DB_FTP_USER VORTEX_PUSH_DB_FTP_PASS VORTEX_PUSH_DB_FTP_HOST VORTEX_PUSH_DB_FTP_PORT VORTEX_PUSH_DB_FTP_FILE VORTEX_PUSH_DB_FTP_DIR VORTEX_PUSH_DB_FTP_TLS VORTEX_FETCH_DB_FTP_DIR VORTEX_PUSH_DB_FILE_SUFFIX VORTEX_PUSH_DB_TIMESTAMPED_COPY
}

@test "push-db-ftp: Upload only the latest dump by default" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "CREATE TABLE test (id INT);" >.data/db.sql

  setup_ftp_fetch_values

  mock_curl=$(mock_command "curl")
  mock_set_side_effect "${mock_curl}" "cat >${BUILD_DIR}/curl-config" 1

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_output_contains "[INFO] Started database dump push to FTP."
  assert_output_contains "Local file:  ./.data/db.sql"
  assert_output_contains "Remote file: db.sql"
  assert_output_contains "FTP host:    ftp.example.com:21"
  assert_output_contains "TLS:         not required"
  assert_output_contains "[ OK ] Uploaded the database dump file."
  assert_output_not_contains "timestamped copy"
  assert_output_contains "[ OK ] Finished database dump push to FTP."
  assert_output_not_contains "fetch-pass"

  assert_equal "1" "$(mock_get_call_num "${mock_curl}")"

  args="$(mock_get_call_args "${mock_curl}" 1)"
  assert_string_contains "${args}" "--config - --show-error --ftp-create-dirs --upload-file ./.data/db.sql"
  # The upload takes a temporary name and replaces the latest dump only after
  # it succeeds, keeping the latest dump under a backup name until then.
  [[ ${args} =~ --quote\ -\*RNFR\ db\.sql\ --quote\ -\*RNTO\ db\.sql\.([0-9]{8}-[0-9]{6})\.previous\ --quote\ -RNFR\ db\.sql\.uploading\ --quote\ -RNTO\ db\.sql\ --quote\ -\*DELE\ db\.sql\.([0-9]{8}-[0-9]{6})\.previous ]]
  assert_equal "${BASH_REMATCH[1]}" "${BASH_REMATCH[2]}"
  assert_string_not_contains "${args}" "DELE db.sql "
  assert_string_contains "${args}" "ftp://ftp.example.com:21/db.sql.uploading"
  # The credentials reach curl on stdin, never as arguments.
  assert_string_not_contains "${args}" "fetch-pass"
  assert_file_contains "${BUILD_DIR}/curl-config" 'user = "fetch-user:fetch-pass"'

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Upload a timestamped copy when enabled" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values
  export VORTEX_PUSH_DB_TIMESTAMPED_COPY=1

  mock_curl=$(mock_command "curl")

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_output_contains "[ OK ] Uploaded the database dump file."
  assert_output_contains "[ OK ] Uploaded the timestamped copy db_"
  assert_output_contains "[ OK ] Finished database dump push to FTP."

  assert_equal "2" "$(mock_get_call_num "${mock_curl}")"

  # The latest dump is uploaded first, then the copy under its own name.
  assert_string_contains "$(mock_get_call_args "${mock_curl}" 1)" "ftp://ftp.example.com:21/db.sql.uploading"
  copy_args="$(mock_get_call_args "${mock_curl}" 2)"
  assert_string_contains "${copy_args}" "--upload-file ./.data/db.sql"
  [[ ${copy_args} =~ --quote\ -RNTO\ db_[0-9]{8}-[0-9]{6}\.sql ]]
  [[ ${copy_args} =~ ftp://ftp\.example\.com:21/db_[0-9]{8}-[0-9]{6}\.sql\.uploading ]]

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Push to a remote directory with a file name suffix" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values
  export VORTEX_PUSH_DB_FTP_HOST="push.example.com"
  export VORTEX_PUSH_DB_FTP_PORT="2121"
  export VORTEX_PUSH_DB_FTP_FILE="backups/site/db.sql"
  export VORTEX_PUSH_DB_FILE_SUFFIX="_gha"
  export VORTEX_PUSH_DB_TIMESTAMPED_COPY=1

  mock_curl=$(mock_command "curl")

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_output_contains "Remote file: backups/site/db_gha.sql"
  assert_output_contains "FTP host:    push.example.com:2121"
  assert_output_contains "[ OK ] Uploaded the timestamped copy backups/site/db_gha_"

  # The rename commands run in the remote directory, so they use bare names.
  args="$(mock_get_call_args "${mock_curl}" 1)"
  assert_string_contains "${args}" "--quote -*RNFR db_gha.sql --quote -*RNTO db_gha.sql."
  assert_string_contains "${args}" "--quote -RNFR db_gha.sql.uploading --quote -RNTO db_gha.sql --quote -*DELE db_gha.sql."
  assert_string_contains "${args}" "ftp://push.example.com:2121/backups/site/db_gha.sql.uploading"
  [[ $(mock_get_call_args "${mock_curl}" 2) =~ ftp://push\.example\.com:2121/backups/site/db_gha_[0-9]{8}-[0-9]{6}\.sql\.uploading ]]

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Push an indexed database with its own variables and file" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "migration content" >.data/db2.sql

  setup_ftp_fetch_values
  export VORTEX_DB_INDEX=2
  export VORTEX_FETCH_DB2_FTP_USER="db2-user"
  export VORTEX_FETCH_DB2_FTP_PASS="db2-pass"
  export VORTEX_FETCH_DB2_FTP_HOST="ftp2.example.com"
  export VORTEX_FETCH_DB2_FTP_PORT="21"
  export VORTEX_FETCH_DB2_FTP_FILE="db2.sql"
  export VORTEX_FETCH_DB2_FILE="db2.sql"

  mock_curl=$(mock_command "curl")
  mock_set_side_effect "${mock_curl}" "cat >${BUILD_DIR}/curl-config" 1

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_output_contains "[INFO] Started database 2 dump push to FTP."
  assert_output_contains "Local file:  ./.data/db2.sql"
  assert_output_contains "Remote file: db2.sql"
  assert_output_contains "[ OK ] Finished database 2 dump push to FTP."

  assert_string_contains "$(mock_get_call_args "${mock_curl}" 1)" "ftp://ftp2.example.com:21/db2.sql.uploading"
  assert_file_contains "${BUILD_DIR}/curl-config" 'user = "db2-user:db2-pass"'

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Push an indexed database to the primary push server" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "migration content" >.data/db2.sql

  setup_ftp_fetch_values
  export VORTEX_PUSH_DB_FTP_USER="push-user"
  export VORTEX_PUSH_DB_FTP_PASS="push-pass"
  export VORTEX_PUSH_DB_FTP_HOST="push.example.com"
  export VORTEX_PUSH_DB_FTP_PORT="2121"
  export VORTEX_PUSH_DB_FTP_DIR="gha"
  export VORTEX_PUSH_DB_FTP_FILE="db.sql"
  export VORTEX_DB_INDEX=2
  export VORTEX_FETCH_DB2_FTP_USER=""
  export VORTEX_FETCH_DB2_FTP_PASS=""
  export VORTEX_FETCH_DB2_FTP_HOST=""
  export VORTEX_FETCH_DB2_FTP_PORT=""
  export VORTEX_FETCH_DB2_FTP_DIR=""
  export VORTEX_FETCH_DB2_FTP_FILE="db2.sql"
  export VORTEX_FETCH_DB2_FILE="db2.sql"

  mock_curl=$(mock_command "curl")
  mock_set_side_effect "${mock_curl}" "cat >${BUILD_DIR}/curl-config" 1

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  # The server and the directory are shared, while the file stays the
  # indexed database's own.
  assert_output_contains "Local file:  ./.data/db2.sql"
  assert_output_contains "Remote file: gha/db2.sql"
  assert_output_contains "FTP host:    push.example.com:2121"
  assert_output_contains "[ OK ] Finished database 2 dump push to FTP."

  assert_string_contains "$(mock_get_call_args "${mock_curl}" 1)" "ftp://push.example.com:2121/gha/db2.sql.uploading"
  assert_file_contains "${BUILD_DIR}/curl-config" 'user = "push-user:push-pass"'

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Require TLS from the push or the fetch value" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values

  mock_curl=$(mock_command "curl")

  # The push falls back to the fetch value.
  export VORTEX_FETCH_DB_FTP_TLS=1
  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_output_contains "TLS:         required"
  assert_string_contains "$(mock_get_call_args "${mock_curl}" 1)" "--config - --ssl-reqd --show-error --ftp-create-dirs"

  # The push value overrides the fetch value.
  export VORTEX_PUSH_DB_FTP_TLS=0
  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_output_contains "TLS:         not required"
  assert_string_not_contains "$(mock_get_call_args "${mock_curl}" 2)" "--ssl-reqd"

  export VORTEX_FETCH_DB_FTP_TLS=0
  export VORTEX_PUSH_DB_FTP_TLS=1
  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_string_contains "$(mock_get_call_args "${mock_curl}" 3)" "--config - --ssl-reqd --show-error --ftp-create-dirs"

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Escape quotes and backslashes in the credentials" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values
  export VORTEX_FETCH_DB_FTP_PASS='pa"ss\word'

  mock_curl=$(mock_command "curl")
  mock_set_side_effect "${mock_curl}" "cat >${BUILD_DIR}/curl-config" 1

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success

  assert_file_contains "${BUILD_DIR}/curl-config" 'user = "fetch-user:pa\"ss\\word"'

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Fail when a required value is missing" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  mock_curl=$(mock_command "curl")

  for name in USER PASS HOST FILE; do
    setup_ftp_fetch_values
    export "VORTEX_FETCH_DB_FTP_${name}="

    run .vortex/tooling/src/vortex-push-db-ftp
    assert_failure
    assert_output_contains "[FAIL] Missing required value for VORTEX_PUSH_DB_FTP_${name} or VORTEX_FETCH_DB_FTP_${name}."
  done

  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Fail when the database dump file does not exist" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm -rf .data

  setup_ftp_fetch_values

  mock_curl=$(mock_command "curl")

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_failure
  assert_output_contains "[FAIL] Database dump file ./.data/db.sql does not exist."
  assert_output_not_contains "Started database dump push to FTP."
  assert_equal "0" "$(mock_get_call_num "${mock_curl}")"

  popd >/dev/null
}

@test "push-db-ftp: Fail when the upload fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values
  export VORTEX_PUSH_DB_TIMESTAMPED_COPY=1

  mock_curl=$(mock_command "curl")
  mock_set_status "${mock_curl}" 21 1
  mock_set_status "${mock_curl}" 21 2

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_failure
  assert_output_contains "No backup db.sql."
  assert_output_contains ".previous was restored."
  assert_output_contains "[FAIL] Unable to push the database dump file to FTP."
  assert_output_not_contains "Uploaded the timestamped copy"
  assert_equal "2" "$(mock_get_call_num "${mock_curl}")"

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Restore the backup when the upload fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values
  export VORTEX_FETCH_DB_FTP_TLS=1
  export VORTEX_PUSH_DB_FTP_DIR="nightly/gha"

  mock_curl=$(mock_command "curl")
  mock_set_status "${mock_curl}" 21 1
  mock_set_side_effect "${mock_curl}" "cat >${BUILD_DIR}/curl-config" 2

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_failure
  assert_output_contains "Restored nightly/gha/db.sql from nightly/gha/db.sql."
  assert_output_contains "[FAIL] Unable to push the database dump file to FTP."
  assert_equal "2" "$(mock_get_call_num "${mock_curl}")"

  # The restore renames the upload's backup back, with paths relative to the
  # login directory.
  [[ $(mock_get_call_args "${mock_curl}" 1) =~ --quote\ -\*RNTO\ db\.sql\.([0-9]{8}-[0-9]{6})\.previous ]]
  backup_name="db.sql.${BASH_REMATCH[1]}.previous"
  restore_args="$(mock_get_call_args "${mock_curl}" 2)"
  assert_string_contains "${restore_args}" "--silent --config - --ssl-reqd --head --output /dev/null"
  assert_string_contains "${restore_args}" "--quote RNFR nightly/gha/${backup_name} --quote RNTO nightly/gha/db.sql ftp://ftp.example.com:21/"
  assert_string_not_contains "${restore_args}" "--show-error"
  assert_string_not_contains "${restore_args}" "fetch-pass"
  assert_file_contains "${BUILD_DIR}/curl-config" 'user = "fetch-user:fetch-pass"'

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Restore the backup from a percent-encoded directory" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values

  mock_curl=$(mock_command "curl")
  mock_set_status "${mock_curl}" 21 1
  mock_set_status "${mock_curl}" 0 2
  mock_set_status "${mock_curl}" 21 3
  mock_set_status "${mock_curl}" 21 4
  mock_set_status "${mock_curl}" 21 5

  # curl decodes the directory in the upload URL, so the restore paths use
  # the decoded directory. An invalid escape stays as it is.
  export VORTEX_PUSH_DB_FTP_DIR="nightly%20backups/50%off/caf%C3%A9"
  run .vortex/tooling/src/vortex-push-db-ftp
  assert_failure
  assert_output_contains "Restored nightly%20backups/50%off/caf%C3%A9/db.sql from nightly%20backups/50%off/caf%C3%A9/db.sql."
  assert_string_contains "$(mock_get_call_args "${mock_curl}" 1)" "ftp://ftp.example.com:21/nightly%20backups/50%off/caf%C3%A9/db.sql.uploading"
  restore_args="$(mock_get_call_args "${mock_curl}" 2)"
  [[ ${restore_args} =~ --quote\ RNFR\ nightly\ backups/50%off/café/db\.sql\.[0-9]{8}-[0-9]{6}\.previous\ --quote\ RNTO\ nightly\ backups/50%off/café/db\.sql\ ftp://ftp\.example\.com:21/ ]]

  # A directory that decodes to a control character gets no restore request.
  for dir in "bad%0Adir" "bad%0ddir" "bad%00dir"; do
    export VORTEX_PUSH_DB_FTP_DIR="${dir}"
    run .vortex/tooling/src/vortex-push-db-ftp
    assert_failure
    assert_output_contains "No backup ${dir}/db.sql."
    assert_output_contains "[FAIL] Unable to push the database dump file to FTP."
  done
  assert_equal "5" "$(mock_get_call_num "${mock_curl}")"

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Keep the leading slash of an absolute file name" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values

  mock_curl=$(mock_command "curl")
  mock_set_status "${mock_curl}" 0 1
  mock_set_status "${mock_curl}" 0 2
  mock_set_status "${mock_curl}" 21 3
  mock_set_status "${mock_curl}" 0 4
  mock_set_status "${mock_curl}" 0 5

  # Without a directory, the absolute path matches the path the fetch reads.
  export VORTEX_FETCH_DB_FTP_FILE="/backups/db.sql"
  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_output_contains "Remote file: /backups/db.sql"
  args="$(mock_get_call_args "${mock_curl}" 1)"
  assert_string_contains "${args}" "--quote -RNFR db.sql.uploading --quote -RNTO db.sql"
  assert_string_contains "${args}" "ftp://ftp.example.com:21//backups/db.sql.uploading"

  # A file in the root directory stays absolute too.
  export VORTEX_FETCH_DB_FTP_FILE="/db.sql"
  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_output_contains "Remote file: /db.sql"
  assert_string_contains "$(mock_get_call_args "${mock_curl}" 2)" "ftp://ftp.example.com:21//db.sql.uploading"

  # The restore uses the absolute directory as well.
  export VORTEX_FETCH_DB_FTP_FILE="/backups/db.sql"
  run .vortex/tooling/src/vortex-push-db-ftp
  assert_failure
  assert_output_contains "Restored /backups/db.sql from /backups/db.sql."
  assert_string_contains "$(mock_get_call_args "${mock_curl}" 4)" "--quote RNTO /backups/db.sql ftp://ftp.example.com:21/"

  # A directory goes in front of the file name without its leading slash.
  export VORTEX_PUSH_DB_FTP_DIR="gha"
  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_output_contains "Remote file: gha/backups/db.sql"
  assert_string_contains "$(mock_get_call_args "${mock_curl}" 5)" "ftp://ftp.example.com:21/gha/backups/db.sql.uploading"

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Fail when the timestamped copy upload fails" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values
  export VORTEX_PUSH_DB_TIMESTAMPED_COPY=1

  mock_curl=$(mock_command "curl")
  mock_set_status "${mock_curl}" 0 1
  mock_set_status "${mock_curl}" 25 2
  mock_set_status "${mock_curl}" 21 3

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_failure
  assert_output_contains "[ OK ] Uploaded the database dump file."
  assert_output_contains "[FAIL] Unable to push the timestamped copy of the database dump file to FTP."
  assert_equal "3" "$(mock_get_call_num "${mock_curl}")"
  [[ $(mock_get_call_args "${mock_curl}" 3) =~ --quote\ RNTO\ db_[0-9]{8}-[0-9]{6}\.sql\ ftp://ftp\.example\.com:21/ ]]

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Push to the remote directory with any slashes" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values

  mock_curl=$(mock_command "curl")

  call=0
  for dir in "nightly/gha" "/nightly/gha" "nightly/gha/" "/nightly/gha/" "//nightly/gha//"; do
    export VORTEX_PUSH_DB_FTP_DIR="${dir}"
    call=$((call + 1))

    run .vortex/tooling/src/vortex-push-db-ftp
    assert_success
    assert_output_contains "Remote file: nightly/gha/db.sql"

    # The rename commands run in the remote directory, so they use bare names.
    args="$(mock_get_call_args "${mock_curl}" "${call}")"
    assert_string_contains "${args}" "--quote -RNTO db.sql"
    assert_string_contains "${args}" "ftp://ftp.example.com:21/nightly/gha/db.sql.uploading"
  done

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Push to the directory the database is fetched from" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values
  export VORTEX_FETCH_DB_FTP_DIR="/shared/"
  export VORTEX_FETCH_DB_FTP_FILE="site/db.sql"

  mock_curl=$(mock_command "curl")

  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  # The directory goes in front of any directories in the file name.
  assert_output_contains "Remote file: shared/site/db.sql"
  assert_string_contains "$(mock_get_call_args "${mock_curl}" 1)" "ftp://ftp.example.com:21/shared/site/db.sql.uploading"

  # A push directory overrides the fetch directory.
  export VORTEX_PUSH_DB_FTP_DIR="circleci"
  run .vortex/tooling/src/vortex-push-db-ftp
  assert_success
  assert_output_contains "Remote file: circleci/site/db.sql"
  assert_string_contains "$(mock_get_call_args "${mock_curl}" 2)" "ftp://ftp.example.com:21/circleci/site/db.sql.uploading"

  rm -rf .data

  popd >/dev/null
}

@test "push-db-ftp: Push to the root directory without a remote directory" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  mkdir -p .data
  echo "database content" >.data/db.sql

  setup_ftp_fetch_values

  mock_curl=$(mock_command "curl")

  call=0
  for dir in "" "/" "//"; do
    export VORTEX_PUSH_DB_FTP_DIR="${dir}"
    call=$((call + 1))

    run .vortex/tooling/src/vortex-push-db-ftp
    assert_success
    assert_output_contains "Remote file: db.sql"
    assert_string_contains "$(mock_get_call_args "${mock_curl}" "${call}")" "ftp://ftp.example.com:21/db.sql.uploading"
  done

  rm -rf .data

  popd >/dev/null
}
