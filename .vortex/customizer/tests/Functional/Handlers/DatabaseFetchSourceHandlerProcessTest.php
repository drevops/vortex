<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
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
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_ORIGIN=url');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_PULL_FROM=origin');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_PULL_SANITIZE=0');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_ORIGIN_URL_ADDRESS=');
          $test->assertSutNotContains(['/VORTEX_DB_ORIGIN_LAGOON_/', 'vortex-push-db-image', '/VORTEX_DB_ORIGIN_ACQUIA_/', 'VORTEX_DB_IMAGE_BASE', '/VORTEX_DB_DEPOT2/']);
          $test->assertFileContainsString(static::$sut . '/.env', "VORTEX_DB_DEPOT=\n");
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', './vendor/bin/vortex pull db');
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'vortex-refresh-db');
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'Add SSH keys used to pull the database');
      }),
    ];
    yield 'db_fetch_source_ftp' => [
      static::cw(fn($test): string => $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::FTP),
    ];
    yield 'db_fetch_source_acquia' => [
      static::cw(fn($test): string => $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::ACQUIA),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutContains('/VORTEX_DB_ORIGIN_ACQUIA_/');
          // Without Acquia hosting, the database comes from another project.
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_ORIGIN=acquia');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_PULL_FROM=origin');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_ORIGIN_ACQUIA_APP_NAME=');
          $test->assertSutNotContains('/VORTEX_DB_ORIGIN_LAGOON_/');
      }),
    ];
    yield 'db_fetch_source_lagoon' => [
      static::cw(fn($test): string => $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::LAGOON),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutContains('/VORTEX_DB_ORIGIN_LAGOON_/');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_ORIGIN=lagoon');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_ORIGIN_LAGOON_ENVIRONMENT=main');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'VORTEX_DB_ORIGIN_LAGOON_SSH_KEY');
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'VORTEX_HOSTING_LAGOON_SSH_KEY');
          $test->assertSutNotContains('/VORTEX_DB_ORIGIN_ACQUIA_/');
      }),
    ];
    yield 'db_fetch_source_lagoon_circleci' => [
      static::cw(function ($test): void {
          $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::LAGOON;
          $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $config = static::$sut . '/.circleci/config.yml';
          $test->assertFileContainsString($config, 'VORTEX_DB_ORIGIN_LAGOON_SSH_FINGERPRINT: *db-ssh-fingerprint');
          $test->assertFileNotContainsString($config, 'VORTEX_HOSTING_LAGOON_SSH_FINGERPRINT');
          $test->assertFileContainsString($config, 'save_cache');
          $test->assertFileNotContainsString($config, 'vortex-refresh-db');
      }),
    ];
    yield 'db_fetch_source_container_registry_circleci' => [
      static::cw(function ($test): void {
          $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::CONTAINER_REGISTRY;
          $test->prompts[DatabaseImage::id()] = 'the_empire/star_wars:latest';
          $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $config = static::$sut . '/.circleci/config.yml';
          $test->assertFileContainsString($config, 'vortex-push-db-image');
          $test->assertFileContainsString($config, 'Pull DB image');
          $test->assertFileNotContainsString($config, 'save_cache');
          $test->assertFileNotContainsString($config, 'db-ssh-fingerprint');
      }),
    ];
    yield 'db_fetch_source_container_registry' => [
      static::cw(function ($test): void {
          $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::CONTAINER_REGISTRY;
          $test->prompts[DatabaseImage::id()] = 'the_empire/star_wars:latest';
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutContains(['vortex-push-db-image', 'VORTEX_DB_IMAGE_BASE']);
          $test->assertSutNotContains('/VORTEX_DB_ORIGIN_LAGOON_/');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_STORAGE=image');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_PULL_FROM=depot2');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_PULL_SANITIZE=1');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_DEPOT2_REGISTRY_HOST=docker.io');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY=the_empire/star_wars');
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
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_ORIGIN=lagoon');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_DEPOT=ftp');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_PULL_FROM=depot');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_PULL_SANITIZE=1');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_DEPOT_FTP_HOST=');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_S3_BUCKET');
          // A project with a depot has no key to the origin.
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'VORTEX_DB_DEPOT_FTP_USER');
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'VORTEX_DB_ORIGIN_');
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'VORTEX_HOSTING_LAGOON_SSH_KEY');
      }),
    ];
    yield 'db_fetch_store_s3' => [
      static::cw(function ($test): void {
          $test->prompts[DatabaseFetchSource::id()] = DatabaseFetchSource::URL;
          $test->prompts[DatabaseFetchStore::id()] = DatabaseFetchStore::S3;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_ORIGIN=url');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_DEPOT=s3');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_DEPOT_S3_BUCKET=');
          $test->assertFileNotContainsString(static::$sut . '/.env', '_FTP_HOST');
      }),
    ];
  }

}
