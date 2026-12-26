<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchStore;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseImage;
use DrevOps\VortexCustomizer\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DatabaseFetchSource::class)]
#[CoversClass(DatabaseFetchStore::class)]
#[CoversClass(DatabaseImage::class)]
class DatabaseFetchSourceHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'db_fetch_source_url' => [
      static::cw(fn($test): string => $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::URL),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutContains('VORTEX_FETCH_DB_URL');
          $test->assertSutNotContains(['/VORTEX_FETCH_DB_SSH_/', 'VORTEX_FETCH_DB_ENVIRONMENT', 'vortex-push-db-image', '/VORTEX_ACQUIA_/', 'VORTEX_DB_IMAGE_BASE', 'pull-db']);
          $test->assertFileContainsString(static::$sut . '/.env', "VORTEX_FETCH_DB_STORE=\n");
          $test->assertFileContainsString(static::$sut . '/.github/workflows/refresh-database.yml', './vendor/bin/vortex-push-db');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.yml', './vendor/bin/vortex-refresh-db');
      }),
    ];
    yield 'db_fetch_source_ftp' => [
      static::cw(fn($test): string => $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::FTP),
    ];
    yield 'db_fetch_source_acquia' => [
      static::cw(fn($test): string => $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::ACQUIA),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutContains(['/VORTEX_ACQUIA_/', 'VORTEX_FETCH_DB_ENVIRONMENT']);
          $test->assertSutNotContains('/VORTEX_FETCH_DB_SSH_/');
      }),
    ];
    yield 'db_fetch_source_lagoon' => [
      static::cw(fn($test): string => $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::LAGOON),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutContains(['/VORTEX_FETCH_DB_SSH_/', 'VORTEX_FETCH_DB_ENVIRONMENT']);
          $test->assertSutNotContains('/VORTEX_ACQUIA_/');
      }),
    ];
    yield 'db_fetch_source_container_registry' => [
      static::cw(function ($test): void {
          $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::CONTAINER_REGISTRY;
          $test->prompts[DatabaseImage::id()] = 'the_empire/star_wars:latest';
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutContains(['vortex-push-db-image', 'VORTEX_DB_IMAGE_BASE', 'pull-db']);
          $test->assertSutNotContains(['/VORTEX_FETCH_DB_SSH_/', 'VORTEX_FETCH_DB_ENVIRONMENT']);
      }),
    ];
    yield 'db_fetch_source_s3' => [
      static::cw(fn($test): string => $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::S3),
    ];
    yield 'db_fetch_store_ftp' => [
      static::cw(function ($test): void {
          $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::LAGOON;
          $test->prompts[DatabaseFetchStore::id()] = DatabaseFetchStore::FTP;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_SOURCE=lagoon');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_STORE=ftp');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_FTP_HOST=');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_S3_BUCKET');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/refresh-database.yml', 'VORTEX_FETCH_DB_FTP_USER');
      }),
    ];
    yield 'db_fetch_store_s3' => [
      static::cw(function ($test): void {
          $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::URL;
          $test->prompts[DatabaseFetchStore::id()] = DatabaseFetchStore::S3;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_SOURCE=url');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_STORE=s3');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_S3_BUCKET=');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_FTP_HOST');
      }),
    ];
  }

}
