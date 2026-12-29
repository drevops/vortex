<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Lighthouse;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Lighthouse::class)]
class LighthouseHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'lighthouse_enabled' => [
      static::cw(fn($test): true => $test->prompts[Lighthouse::id()] = TRUE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/docker-compose.yml', 'image: patrickhulce/lhci-client:');
          $test->assertFileContainsString(static::$sut . '/.ahoy.yml', './vendor/bin/vortex test lighthouse');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'Audit with Lighthouse');
          $test->assertSutNotContains('#;< LIGHTHOUSE');
      }),
    ];
    yield 'lighthouse_enabled_circleci' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Lighthouse::id()] = TRUE;
          $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertFileContainsString(static::$sut . '/.circleci/config.yml', 'Audit with Lighthouse')),
    ];
    yield 'lighthouse_disabled' => [
      static::cw(fn($test): false => $test->prompts[Lighthouse::id()] = FALSE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertSutNotContains('lighthouse');
          $test->assertSutNotContains('LIGHTHOUSE');
      }),
    ];
  }

}
