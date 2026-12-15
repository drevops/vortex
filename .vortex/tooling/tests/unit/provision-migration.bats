#!/usr/bin/env bats
##
# Unit tests for the 'scripts/provision-20-migration.sh' script.
#
#shellcheck disable=SC2030,SC2031,SC2034

load ../_helper.bash

@test "Provision migration: default flow with import" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  mkdir -p "./.data"
  touch "./.data/db2.sql"

  create_global_command_wrapper "vendor/bin/drush"

  export DRUPAL_MIGRATION_SOURCE_DB_IMPORT=1

  declare -a STEPS=(
    # Get environment.
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    # Import: drop and connect.
    "@drush -y sql:drop --database=migrate"
    "@drush -y sql:connect --database=migrate"

    # Verification after import.
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"

    # Enable migration module.
    "@drush -y pm:install ys_migrate"

    # Search server is disabled for the duration of the migration.
    "@drush -y search-api:server-disable solr"

    # Migration: reset, import, status.
    "@drush -y migrate:reset-status ys_migrate_categories"
    "@drush -y migrate:import --feedback=50 --limit=50 ys_migrate_categories"
    "@drush -y search-api:server-enable solr"
    "@drush -y search-api:enable-all"
    "@drush -y migrate:status"

    # Expected output.
    "Started migration operations."
    "Environment: local"
    "Migration skip:          0"
    "Migration limit:         50"
    "Source DB import:        1"
    "Search disable:          1"
    "Importing migration source database."
    "Imported migration source database."
    "Verifying migration source database."
    "Enabling migration modules."
    "Starting migrations."
    "Disabling Search API Solr server."
    "Disabled Search API Solr server."
    "Skipped rollback of all migrations."
    "Running migration: ys_migrate_categories"
    "Finished migrations."
    "Enabling Search API Solr server."
    "Enabled Search API Solr server."
    "Finished migration operations."

    # Not expected.
    "- Skipped migrations. DRUPAL_MIGRATION_SKIP is set to 1."
    "- Using existing migration source database."
    "- Migration source database is corrupted."
    "- Rolling back all migrations."
    "- Migration source database file not found."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: search server is left enabled when opted out" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  mkdir -p "./.data"
  touch "./.data/db2.sql"

  create_global_command_wrapper "vendor/bin/drush"

  export DRUPAL_MIGRATION_SOURCE_DB_IMPORT=1
  export DRUPAL_MIGRATION_SEARCH_DISABLE=0

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    "@drush -y sql:drop --database=migrate"
    "@drush -y sql:connect --database=migrate"
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"
    "@drush -y pm:install ys_migrate"

    # No search server calls are made.
    "@drush -y migrate:reset-status ys_migrate_categories"
    "@drush -y migrate:import --feedback=50 --limit=50 ys_migrate_categories"
    "@drush -y migrate:status"

    "Search disable:          0"
    "Running migration: ys_migrate_categories"
    "Finished migration operations."

    "- Disabling Search API Solr server."
    "- Disabled Search API Solr server."
    "- Enabling Search API Solr server."
    "- Enabled Search API Solr server."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: skip all migrations" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  create_global_command_wrapper "vendor/bin/drush"

  export DRUPAL_MIGRATION_SKIP=1

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    "Started migration operations."
    "Migration skip:          1"
    "Skipped migrations. DRUPAL_MIGRATION_SKIP is set to 1."

    "- Importing migration source database."
    "- Starting migrations."
    "- Running migration:"
    "- Finished migrations."
    "- Finished migration operations."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: production environment auto-skip" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  create_global_command_wrapper "vendor/bin/drush"

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # prod"

    "Started migration operations."
    "Environment: prod"
    "Migration skip:          1"
    "Skipped migrations. DRUPAL_MIGRATION_SKIP is set to 1."

    "- Importing migration source database."
    "- Starting migrations."
    "- Finished migration operations."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: skip import with existing good DB" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  create_global_command_wrapper "vendor/bin/drush"

  export DRUPAL_MIGRATION_SOURCE_DB_IMPORT=0

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    # Probe existing DB - succeeds.
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"

    # Post-verify - succeeds.
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"

    # Enable migration module.
    "@drush -y pm:install ys_migrate"

    # Search server is disabled for the duration of the migration.
    "@drush -y search-api:server-disable solr"

    # Migration.
    "@drush -y migrate:reset-status ys_migrate_categories"
    "@drush -y migrate:import --feedback=50 --limit=50 ys_migrate_categories"
    "@drush -y search-api:server-enable solr"
    "@drush -y search-api:enable-all"
    "@drush -y migrate:status"

    "Source database import is set to be skipped. Checking existing database."
    "Using existing migration source database."
    "Verifying migration source database."
    "Starting migrations."

    "- Importing migration source database."
    "- Migration source database is corrupted or empty."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: corrupted DB triggers reimport" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  mkdir -p "./.data"
  touch "./.data/db2.sql"

  create_global_command_wrapper "vendor/bin/drush"

  export DRUPAL_MIGRATION_SOURCE_DB_IMPORT=0

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    # Probe existing DB - fails (corrupted).
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories # 1"

    # Reimport: drop and connect.
    "@drush -y sql:drop --database=migrate"
    "@drush -y sql:connect --database=migrate"

    # Post-verify - succeeds.
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"

    # Enable migration module.
    "@drush -y pm:install ys_migrate"

    # Search server is disabled for the duration of the migration.
    "@drush -y search-api:server-disable solr"

    # Migration.
    "@drush -y migrate:reset-status ys_migrate_categories"
    "@drush -y migrate:import --feedback=50 --limit=50 ys_migrate_categories"
    "@drush -y search-api:server-enable solr"
    "@drush -y search-api:enable-all"
    "@drush -y migrate:status"

    "Source database import is set to be skipped. Checking existing database."
    "Migration source database is corrupted or empty. Re-importing."
    "Marked the source database for re-import."
    "Importing migration source database."
    "Imported migration source database."
    "Verifying migration source database."

    "- Using existing migration source database."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: fresh database imports the source dump" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  mkdir -p "./.data"
  touch "./.data/db2.sql"

  create_global_command_wrapper "vendor/bin/drush"

  unset DRUPAL_MIGRATION_SOURCE_DB_IMPORT VORTEX_DB2_IMAGE
  export VORTEX_PROVISION_OVERRIDE_DB=1

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    "@drush -y sql:drop --database=migrate"
    "@drush -y sql:connect --database=migrate"
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"
    "@drush -y pm:install ys_migrate"
    "@drush -y search-api:server-disable solr"
    "@drush -y migrate:reset-status ys_migrate_categories"
    "@drush -y migrate:import --feedback=50 --limit=50 ys_migrate_categories"
    "@drush -y search-api:server-enable solr"
    "@drush -y search-api:enable-all"
    "@drush -y migrate:status"

    "Source DB import:        1"
    "Importing migration source database."
    "Imported migration source database."
    "Finished migration operations."

    "- Source database import is set to be skipped. Checking existing database."
    "- Using existing migration source database."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: source database in image skips the import on a fresh database" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  # The dump file is absent because the source data comes with the image.

  create_global_command_wrapper "vendor/bin/drush"

  unset DRUPAL_MIGRATION_SOURCE_DB_IMPORT
  export VORTEX_PROVISION_OVERRIDE_DB=1
  export VORTEX_DB2_IMAGE="myorg/migration-db"

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    # Probe existing DB - succeeds.
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"

    # Post-verify - succeeds.
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"

    "@drush -y pm:install ys_migrate"
    "@drush -y search-api:server-disable solr"
    "@drush -y migrate:reset-status ys_migrate_categories"
    "@drush -y migrate:import --feedback=50 --limit=50 ys_migrate_categories"
    "@drush -y search-api:server-enable solr"
    "@drush -y search-api:enable-all"
    "@drush -y migrate:status"

    "Source DB import:        0"
    "Source database import is set to be skipped. Checking existing database."
    "Source database is intact."
    "Using existing migration source database."
    "Finished migration operations."

    "- Importing migration source database."
    "- Migration source database file not found."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: empty source database in image is re-imported from the dump" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  mkdir -p "./.data"
  touch "./.data/db2.sql"

  create_global_command_wrapper "vendor/bin/drush"

  unset DRUPAL_MIGRATION_SOURCE_DB_IMPORT
  export VORTEX_PROVISION_OVERRIDE_DB=1
  export VORTEX_DB2_IMAGE="myorg/migration-db"

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    # Probe existing DB - fails (image holds no source data).
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories # 1"

    "@drush -y sql:drop --database=migrate"
    "@drush -y sql:connect --database=migrate"
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"
    "@drush -y pm:install ys_migrate"
    "@drush -y search-api:server-disable solr"
    "@drush -y migrate:reset-status ys_migrate_categories"
    "@drush -y migrate:import --feedback=50 --limit=50 ys_migrate_categories"
    "@drush -y search-api:server-enable solr"
    "@drush -y search-api:enable-all"
    "@drush -y migrate:status"

    "Source DB import:        0"
    "Migration source database is corrupted or empty. Re-importing."
    "Importing migration source database."
    "Imported migration source database."
    "Finished migration operations."

    "- Using existing migration source database."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: explicit import overrides the source database in image" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  mkdir -p "./.data"
  touch "./.data/db2.sql"

  create_global_command_wrapper "vendor/bin/drush"

  export DRUPAL_MIGRATION_SOURCE_DB_IMPORT=1
  export VORTEX_DB2_IMAGE="myorg/migration-db"

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    "@drush -y sql:drop --database=migrate"
    "@drush -y sql:connect --database=migrate"
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"
    "@drush -y pm:install ys_migrate"
    "@drush -y search-api:server-disable solr"
    "@drush -y migrate:reset-status ys_migrate_categories"
    "@drush -y migrate:import --feedback=50 --limit=50 ys_migrate_categories"
    "@drush -y search-api:server-enable solr"
    "@drush -y search-api:enable-all"
    "@drush -y migrate:status"

    "Source DB import:        1"
    "Importing migration source database."
    "Imported migration source database."
    "Finished migration operations."

    "- Source database import is set to be skipped. Checking existing database."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: missing dump file" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  # Do NOT create .data/db2.sql.

  create_global_command_wrapper "vendor/bin/drush"

  export DRUPAL_MIGRATION_SOURCE_DB_IMPORT=1

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    "Importing migration source database."
    "Migration source database file not found."

    "- Imported migration source database."
    "- Starting migrations."
    "- Finished migration operations."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_failure

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: verification failure after import" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  mkdir -p "./.data"
  touch "./.data/db2.sql"

  create_global_command_wrapper "vendor/bin/drush"

  export DRUPAL_MIGRATION_SOURCE_DB_IMPORT=1

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    # Import.
    "@drush -y sql:drop --database=migrate"
    "@drush -y sql:connect --database=migrate"

    # Verification fails.
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories # 1"

    # Debug: show tables.
    "@drush -y sql:query --database=migrate SHOW TABLES;"

    "Importing migration source database."
    "Imported migration source database."
    "Verifying migration source database."
    "Migration source database is corrupted."

    "- Enabling migration modules."
    "- Starting migrations."
    "- Finished migration operations."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_failure

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}

@test "Provision migration: rollback enabled" {
  pushd "${LOCAL_REPO_DIR}" >/dev/null || exit 1

  rm ./.env && touch ./.env

  mkdir -p "./.data"
  touch "./.data/db2.sql"

  create_global_command_wrapper "vendor/bin/drush"

  export DRUPAL_MIGRATION_SOURCE_DB_IMPORT=1
  export DRUPAL_MIGRATION_ROLLBACK_SKIP=0

  declare -a STEPS=(
    "@drush -y php:eval print \Drupal\Core\Site\Settings::get('environment'); # local"

    "@drush -y sql:drop --database=migrate"
    "@drush -y sql:connect --database=migrate"
    "@drush -y sql:query --database=migrate SELECT COUNT(*) FROM categories"
    "@drush -y pm:install ys_migrate"

    # Search server is disabled before the rollback, which also writes entities.
    "@drush -y search-api:server-disable solr"

    # Rollback.
    "@drush -y migrate:rollback --all"

    # Migration.
    "@drush -y migrate:reset-status ys_migrate_categories"
    "@drush -y migrate:import --feedback=50 --limit=50 ys_migrate_categories"
    "@drush -y search-api:server-enable solr"
    "@drush -y search-api:enable-all"
    "@drush -y migrate:status"

    "Rolling back all migrations."
    "Running migration: ys_migrate_categories"
    "Finished migration operations."

    "- Skipped rollback of all migrations."
  )

  mocks="$(steps_run "setup")"

  run ./scripts/provision-20-migration.sh
  assert_success

  steps_run "assert" "${mocks[@]}"

  popd >/dev/null || exit 1
}
