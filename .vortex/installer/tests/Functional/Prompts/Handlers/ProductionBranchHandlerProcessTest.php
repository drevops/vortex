<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\Migration;
use DrevOps\VortexInstaller\Prompts\Handlers\ProductionBranch;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ProductionBranch::class)]
class ProductionBranchHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'production_branch_production' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
          $test->prompts[ProductionBranch::id()] = ProductionBranch::PRODUCTION;
          $test->prompts[Migration::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_LAGOON_PRODUCTION_BRANCH=production');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_ENVIRONMENT=production');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB2_ENVIRONMENT=production');
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', '${VORTEX_LAGOON_PRODUCTION_BRANCH:-production}');
          $test->assertFileNotContainsString(static::$sut . '/.lagoon.yml', '${VORTEX_LAGOON_PRODUCTION_BRANCH:-main}');
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', "  # Branch name that represents production environment.\n  production:");
      }),
    ];
  }

}
