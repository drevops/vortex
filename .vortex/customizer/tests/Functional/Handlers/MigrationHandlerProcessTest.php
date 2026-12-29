<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\DataFlow;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Migration;
use DrevOps\VortexCustomizer\Utils\Env;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Migration::class)]
class MigrationHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'migration_enabled' => [
      static::cw(fn($test): true => $test->prompts[Migration::id()] = TRUE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          // Files and directories created by the handler.
          $test->assertFileExists(static::$sut . '/web/sites/default/settings.migration.php');
          $test->assertFileExists(static::$sut . '/web/modules/custom/ys_migrate/src/Plugin/DeployStep/MigrateContentDeployStep.php');
          $test->assertDirectoryExists(static::$sut . '/web/modules/custom/ys_migrate');

          // Composer dependencies.
          $test->assertFileContainsString(static::$sut . '/composer.json', 'drupal/migrate_plus');
          $test->assertFileContainsString(static::$sut . '/composer.json', 'drupal/migrate_tools');

          // Token-controlled content preserved in files.
          $test->assertFileContainsString(static::$sut . '/docker-compose.yml', 'database2');
          $test->assertFileContainsString(static::$sut . '/.ahoy.yml', 'dbui2');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN=url');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_PULL_FROM=origin');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB2_DEPOT');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB2_PULL_SANITIZE');
          $test->assertFileContainsString(static::$sut . '/web/sites/default/settings.php', 'settings.migration.php');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'vortex import db2');
          $test->assertFileContainsString(static::$sut . '/.ahoy.yml', 'vortex import db2');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FILES2_PULL_FROM');
          $test->assertFileContainsString(static::$sut . '/tests/phpunit/Drupal/SettingsTestCase.php', 'DATABASE2_');
          $test->assertFileContainsString(static::$sut . '/sanitizer.yml', 'migration:');
      }),
    ];
    yield 'migration_enabled_raw_pull' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[DataFlow::id()] = DataFlow::RAW_PULL;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_PULL_SANITIZE=0');
      }),
    ];
    yield 'migration_enabled_depot' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[DataFlow::id()] = DataFlow::SANITIZED_PUSH;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          // The database has a depot, so the migration database has one too.
          $settings = Env::parseDotenv(static::$sut . '/.env');
          $test->assertSame('url', $settings['VORTEX_DB2_ORIGIN']);
          $test->assertSame('s3', $settings['VORTEX_DB2_DEPOT']);
          $test->assertSame($settings['VORTEX_DB_DEPOT_S3_BUCKET'], $settings['VORTEX_DB2_DEPOT_S3_BUCKET']);
          $test->assertSame('db2/', $settings['VORTEX_DB2_DEPOT_S3_PREFIX']);
          $test->assertSame('depot', $settings['VORTEX_DB2_PULL_FROM']);
      }),
    ];
    yield 'migration_enabled_split' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[DataFlow::id()] = DataFlow::SANITIZED_PUSH_IMAGE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_STORAGE=dump');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.split.yml', 'vortex import db2');
          $test->assertSutNotContains('vortex export db2 image');
      }),
    ];
    yield 'migration_existing_origin' => [
      static::cw(function ($test): void {
          $test->makeExistingProject("VORTEX_DB2_ORIGIN=lagoon\nVORTEX_DB2_ORIGIN_LAGOON_PROJECT=old_site\nVORTEX_DB2_PULL_FROM=origin\n");
          $test->prompts[Migration::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN=lagoon');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_LAGOON_PROJECT=old_site');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_URL_ADDRESS');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'VORTEX_DB2_ORIGIN_LAGOON_SSH_KEY');
      }),
    ];
    yield 'migration_existing_image' => [
      static::cw(function ($test): void {
          $test->makeExistingProject("VORTEX_DB2_STORAGE=image\nVORTEX_DB2_IMAGE=the_empire/star_wars-migration:latest\nVORTEX_DB2_DEPOT2=registry\nVORTEX_DB2_DEPOT2_REGISTRY_REPOSITORY=the_empire/star_wars-migration\nVORTEX_DB2_PULL_FROM=depot2\n");
          $test->prompts[Migration::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $settings = Env::parseDotenv(static::$sut . '/.env');
          $test->assertSame('image', $settings['VORTEX_DB2_STORAGE']);
          $test->assertSame('the_empire/star_wars-migration:latest', $settings['VORTEX_DB2_IMAGE']);
          $test->assertSame('the_empire/star_wars-migration', $settings['VORTEX_DB2_DEPOT2_REGISTRY_REPOSITORY']);
          $test->assertSame('depot2', $settings['VORTEX_DB2_PULL_FROM']);
          $workflow = static::$sut . '/.github/workflows/build-test-deploy.combined.yml';
          $test->assertFileContainsString($workflow, 'vortex export db2 image');
          $test->assertFileNotContainsString($workflow, 'cli database2');
          // The main database stays in a dump.
          $test->assertFileNotContainsString($workflow, 'VORTEX_DB_IMAGE_BASE');
          $test->assertFileNotContainsString($workflow, 'Deploy DB image');
      }),
    ];
    yield 'migration_enabled_circleci' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileExists(static::$sut . '/web/sites/default/settings.migration.php');
          $test->assertFileExists(static::$sut . '/web/modules/custom/ys_migrate/src/Plugin/DeployStep/MigrateContentDeployStep.php');
          $test->assertDirectoryExists(static::$sut . '/web/modules/custom/ys_migrate');
          $test->assertFileContainsString(static::$sut . '/composer.json', 'drupal/migrate_plus');
          $test->assertFileContainsString(static::$sut . '/composer.json', 'drupal/migrate_tools');
          $test->assertFileContainsString(static::$sut . '/.circleci/config.yml', 'vortex import db2');
      }),
    ];
    yield 'migration_disabled' => [
      static::cw(fn($test): false => $test->prompts[Migration::id()] = FALSE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          // Files and directories removed by the handler.
          $test->assertFileDoesNotExist(static::$sut . '/web/sites/default/settings.migration.php');
          $test->assertDirectoryDoesNotExist(static::$sut . '/web/modules/custom/ys_migrate');

          // Composer dependencies removed.
          $test->assertFileNotContainsString(static::$sut . '/composer.json', 'drupal/migrate_plus');
          $test->assertFileNotContainsString(static::$sut . '/composer.json', 'drupal/migrate_tools');

          // Token-controlled content removed from files.
          $test->assertFileNotContainsString(static::$sut . '/docker-compose.yml', 'database2');
          $test->assertFileNotContainsString(static::$sut . '/.ahoy.yml', 'dbui2');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN');
          $test->assertFileNotContainsString(static::$sut . '/web/sites/default/settings.php', 'settings.migration.php');
          $test->assertSutNotContains(['/VORTEX_DB2_/', '/VORTEX_FILES2_/', '/vortex [a-z]+ (db|files)2/']);
          $test->assertFileNotContainsString(static::$sut . '/tests/phpunit/Drupal/SettingsTestCase.php', 'DATABASE2_');
          $test->assertFileNotContainsString(static::$sut . '/sanitizer.yml', 'migration');
      }),
    ];
    yield 'migration_disabled_circleci' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = FALSE;
          $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileDoesNotExist(static::$sut . '/web/sites/default/settings.migration.php');
          $test->assertDirectoryDoesNotExist(static::$sut . '/web/modules/custom/ys_migrate');
          $test->assertFileNotContainsString(static::$sut . '/composer.json', 'drupal/migrate_plus');
          $test->assertFileNotContainsString(static::$sut . '/composer.json', 'drupal/migrate_tools');
          $test->assertSutNotContains(['/VORTEX_DB2_/', '/VORTEX_FILES2_/', '/vortex [a-z]+ (db|files)2/']);
      }),
    ];
    yield 'migration_enabled_lagoon' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileExists(static::$sut . '/web/sites/default/settings.migration.php');
          $test->assertFileExists(static::$sut . '/web/modules/custom/ys_migrate/src/Plugin/DeployStep/MigrateContentDeployStep.php');
          $test->assertDirectoryExists(static::$sut . '/web/modules/custom/ys_migrate');
          $test->assertFileContainsString(static::$sut . '/composer.json', 'drupal/migrate_plus');
          $test->assertFileContainsString(static::$sut . '/composer.json', 'drupal/migrate_tools');
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', 'Get the migration data');
      }),
    ];
    yield 'migration_disabled_lagoon' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = FALSE;
          $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileDoesNotExist(static::$sut . '/web/sites/default/settings.migration.php');
          $test->assertDirectoryDoesNotExist(static::$sut . '/web/modules/custom/ys_migrate');
          $test->assertFileNotContainsString(static::$sut . '/composer.json', 'drupal/migrate_plus');
          $test->assertFileNotContainsString(static::$sut . '/composer.json', 'drupal/migrate_tools');
          $test->assertSutNotContains(['/VORTEX_DB2_/', '/VORTEX_FILES2_/', '/vortex [a-z]+ (db|files)2/']);
      }),
    ];
    yield 'migration_enabled_acquia' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[HostingProvider::id()] = HostingProvider::ACQUIA;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/hooks/library/provision.sh', 'vortex import db2');
      }),
    ];
    yield 'migration_disabled_acquia' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = FALSE;
          $test->prompts[HostingProvider::id()] = HostingProvider::ACQUIA;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertSutNotContains(['/VORTEX_DB2_/', '/VORTEX_FILES2_/', '/vortex [a-z]+ (db|files)2/']);
      }),
    ];
  }

}
