<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexInstaller\Prompts\Handlers\DeployTypes;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\ProductionBranch;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ProductionBranch::class)]
class ProductionBranchHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_lagoon = [
      HostingProvider::id() => HostingProvider::LAGOON,
      HostingProjectName::id() => 'myproject',
      DeployTypes::id() => [DeployTypes::LAGOON],
      DatabaseFetchSource::id() => DatabaseFetchSource::LAGOON,
    ] + $expected_defaults;
    // Hosting provider, hosting project name and production branch.
    $asked = self::KEY_ENTER . self::KEY_ENTER . self::KEY_ENTER;
    // A resolved production branch is not asked.
    $resolved = self::KEY_ENTER . self::KEY_ENTER;

    yield 'production branch - prompt - default' => [
      [HostingProvider::id() => $asked],
      [ProductionBranch::id() => ProductionBranch::MAIN] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
      },
    ];
    yield 'production branch - prompt - production' => [
      [HostingProvider::id() => self::KEY_ENTER . self::KEY_ENTER . self::KEY_DOWN . self::KEY_ENTER],
      [ProductionBranch::id() => ProductionBranch::PRODUCTION] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
      },
    ];
    yield 'production branch - discovery - main' => [
      [HostingProvider::id() => $asked],
      [ProductionBranch::id() => ProductionBranch::MAIN] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', ProductionBranch::MAIN);
      },
    ];
    yield 'production branch - discovery - production' => [
      [HostingProvider::id() => $asked],
      [ProductionBranch::id() => ProductionBranch::PRODUCTION] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', ProductionBranch::PRODUCTION);
      },
    ];
    yield 'production branch - discovery - custom' => [
      [HostingProvider::id() => $resolved],
      [ProductionBranch::id() => 'release/live'] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', 'release/live');
      },
    ];
    yield 'production branch - discovery - invalid' => [
      [HostingProvider::id() => $asked],
      [ProductionBranch::id() => ProductionBranch::MAIN] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', '"not a branch"');
      },
    ];
    yield 'production branch - not Lagoon - skipped' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', ProductionBranch::PRODUCTION);
      },
    ];
  }

}
