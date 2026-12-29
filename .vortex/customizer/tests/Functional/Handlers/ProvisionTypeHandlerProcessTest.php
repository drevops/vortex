<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\ProvisionType;
use DrevOps\VortexCustomizer\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ProvisionType::class)]
class ProvisionTypeHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'provision_database' => [
      static::cw(fn($test): string => $test->prompts[ProvisionType::id()] = ProvisionType::DATABASE),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertFileContainsString($test::$sut . '/.env', 'VORTEX_DB_PULL_FROM=');
      }),
    ];
    yield 'provision_database_lagoon' => [
      static::cw(function ($test): void {
          $test->prompts[ProvisionType::id()] = ProvisionType::DATABASE;
          $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
    ];
    yield 'provision_profile' => [
      static::cw(function ($test): void {
          $test->prompts[ProvisionType::id()] = ProvisionType::PROFILE;
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutNotContains(['/VORTEX_FETCH_DB/', '/VORTEX_DB_(PULL|ORIGIN|DEPOT|STORAGE)/', '/VORTEX_PROVISION_SANITIZE_DB_/', 'VORTEX_PROVISION_FALLBACK_TO_PROFILE', 'vortex-refresh-db']);
          $test->assertFileNotContainsString($test::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'refresh-database');
      }),
    ];
    yield 'provision_profile_lagoon' => [
      static::cw(function ($test): void {
          $test->prompts[ProvisionType::id()] = ProvisionType::PROFILE;
          $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertFileContainsString($test::$sut . '/.lagoon.yml', './vendor/bin/vortex provision --yes');
          $test->assertFileNotContainsString($test::$sut . '/.lagoon.yml', 'VORTEX_PROVISION_OVERRIDE_DB');
          $test->assertFileNotContainsString($test::$sut . '/.lagoon.yml', 'vortex pull');
          $test->assertFileNotContainsString($test::$sut . '/.lagoon.yml', 'export sanitized copies');
      }),
    ];
    yield 'provision_profile_circleci' => [
      static::cw(function ($test): void {
          $test->prompts[ProvisionType::id()] = ProvisionType::PROFILE;
          $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutNotContains(['/VORTEX_FETCH_DB/', '/VORTEX_DB_(PULL|ORIGIN|DEPOT|STORAGE)/', '/VORTEX_PROVISION_SANITIZE_DB_/', 'VORTEX_PROVISION_FALLBACK_TO_PROFILE', 'db-ssh-fingerprint', 'refresh-database', 'refresh_database', 'db_cache']);
      }),
    ];
  }

}
