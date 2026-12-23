<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\Migration;
use DrevOps\VortexInstaller\Prompts\Handlers\ReleaseFlow;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ReleaseFlow::class)]
class ReleaseFlowHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'release_flow_promoted' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
          $test->prompts[ReleaseFlow::id()] = ReleaseFlow::PROMOTED;
          $test->prompts[Migration::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_LAGOON_PRODUCTION_BRANCH=production');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_ENVIRONMENT=production');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB2_ENVIRONMENT=production');
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', "  # Production environment.\n  production:");
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', "  # UAT environment.\n  main:");
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', '${VORTEX_LAGOON_PRODUCTION_BRANCH:-production}');
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', 'Running in UAT environment.');
          $test->assertDirectoryExists(static::$sut . '/config/uat');
          $test->assertFileContainsString(static::$sut . '/web/sites/default/includes/modules/settings.config_split.php', 'config_split.config_split.uat');
      }),
    ];
    yield 'release_flow_promoted_acquia' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::ACQUIA;
          $test->prompts[ReleaseFlow::id()] = ReleaseFlow::PROMOTED;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_LAGOON_PRODUCTION_BRANCH');
          $test->assertDirectoryExists(static::$sut . '/config/uat');
          $test->assertFileContainsString(static::$sut . '/docroot/sites/default/includes/modules/settings.config_split.php', 'config_split.config_split.uat');
          $test->assertFileContainsString(static::$sut . '/docs/releasing.md', 'production` branch matches');
      }),
    ];
  }

}
