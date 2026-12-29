<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(HostingProvider::class)]
class HostingProviderHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'hosting_acquia' => [
      static::cw(function ($test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::ACQUIA;
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      // Cannot assert for the full absence of 'lagoon' since we use Lagoon
      // images for local and CI even with Acquia.
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutNotContains(['lagoon_', 'lagoon_logs', 'LAGOON_PROJECT', 'VORTEX_DEPLOY_WEBHOOK_URL']);
          $test->assertSutContains(['/VORTEX_DEPLOY_ARTIFACT_/', '/VORTEX_HOSTING_ACQUIA_/']);
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_HOSTING=acquia');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_PULL_FROM=prod');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB_ORIGIN');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FILES_PULL_FROM=prod');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_FILES_ORIGIN');
          $test->assertFileDoesNotExist(static::$sut . '/.github/workflows/close-pull-request.yml');
          $test->assertFileDoesNotExist(static::$sut . '/.github/workflows/delete-branch.yml');
      }),
    ];
    yield 'hosting_lagoon' => [
      static::cw(function ($test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (FunctionalTestCase $test): void {
          $test->assertSutNotContains(['acquia', '/VORTEX_DEPLOY_ARTIFACT_/', 'VORTEX_DEPLOY_WEBHOOK_URL']);
          $test->assertSutContains('LAGOON_PROJECT');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_HOSTING=lagoon');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_DB_PULL_FROM=prod');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_DB_ORIGIN');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FILES_PULL_FROM=prod');
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_FILES_ORIGIN');
          $test->assertFileExists(static::$sut . '/.github/workflows/close-pull-request.yml');
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/close-pull-request.yml', 'drevops/vortex');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/delete-branch.yml', "if: \${{ github.event.ref_type == 'branch' }}");
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', './vendor/bin/vortex pull db');
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', './vendor/bin/vortex pull files');
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', 'export VORTEX_PROVISION_OVERRIDE_DB=0');
      }),
    ];
  }

}
