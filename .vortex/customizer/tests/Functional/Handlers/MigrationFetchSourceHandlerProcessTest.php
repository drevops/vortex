<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\Migration;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationFetchStore;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationImage;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(MigrationFetchSource::class)]
#[CoversClass(MigrationFetchStore::class)]
class MigrationFetchSourceHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'migration_fetch_source_url' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[MigrationFetchSource::id()] = MigrationFetchSource::URL;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN=url');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_URL_ADDRESS=');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_FTP_HOST');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_S3_BUCKET');
          $test->assertSutNotContains(['/VORTEX_DB2_ORIGIN_LAGOON_/', '/VORTEX_DB2_ORIGIN_ACQUIA_/', '/VORTEX_DB2_DEPOT2/', 'VORTEX_DB_INDEX=2 ./vendor/bin/vortex-refresh-db', 'VORTEX_DB_IMAGE_BASE']);
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'VORTEX_DB_INDEX=2 ./vendor/bin/vortex-push-db');
          $test->assertFileContainsString(static::$sut . '/.env', "VORTEX_DB2_DEPOT=\n");
      }),
    ];
    yield 'migration_fetch_store_ftp' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[MigrationFetchSource::id()] = MigrationFetchSource::URL;
          $test->prompts[MigrationFetchStore::id()] = MigrationFetchStore::FTP;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN=url');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_DEPOT=ftp');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_URL_ADDRESS=');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_DEPOT_FTP_HOST=');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_S3_BUCKET');
      }),
    ];
    yield 'migration_fetch_source_ftp' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[MigrationFetchSource::id()] = MigrationFetchSource::FTP;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN=ftp');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_FTP_HOST');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_URL_ADDRESS=');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_S3_BUCKET');
      }),
    ];
    yield 'migration_fetch_source_acquia' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[MigrationFetchSource::id()] = MigrationFetchSource::ACQUIA;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN=acquia');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_URL_ADDRESS=');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_FTP_HOST');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_S3_BUCKET');
          $test->assertSutContains('/VORTEX_DB2_ORIGIN_ACQUIA_/');
          $test->assertSutNotContains('/VORTEX_DB2_ORIGIN_LAGOON_/');
      }),
    ];
    yield 'migration_fetch_source_lagoon' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[MigrationFetchSource::id()] = MigrationFetchSource::LAGOON;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN=lagoon');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_URL_ADDRESS=');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_FTP_HOST');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_S3_BUCKET');
          $test->assertSutContains('/VORTEX_DB2_ORIGIN_LAGOON_/');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_LAGOON_ENVIRONMENT=main');
          $test->assertSutNotContains('/VORTEX_DB2_ORIGIN_ACQUIA_/');
      }),
    ];
    yield 'migration_fetch_source_s3' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[MigrationFetchSource::id()] = MigrationFetchSource::S3;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN=s3');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_S3_BUCKET');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_URL_ADDRESS=');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_FTP_HOST');
      }),
    ];
    yield 'migration_fetch_source_container_registry' => [
      static::cw(function ($test): void {
          $test->prompts[Migration::id()] = TRUE;
          $test->prompts[MigrationFetchSource::id()] = MigrationFetchSource::CONTAINER_REGISTRY;
          $test->prompts[MigrationImage::id()] = 'the_empire/star_wars-migration:latest';
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_STORAGE=image');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_IMAGE=the_empire/star_wars-migration:latest');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB2_ORIGIN_URL_ADDRESS=');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_FTP_HOST');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_S3_BUCKET');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB2_DEPOT2_REGISTRY_REPOSITORY=the_empire/star_wars-migration');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'VORTEX_DB_INDEX=2 ./vendor/bin/vortex-refresh-db');
          // The main database stays on a dump file, so only the shared
          // variables of the scheduled refresh ship.
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'VORTEX_DB_IMAGE_BASE');
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'Deploy DB image');
      }),
    ];
  }

}
