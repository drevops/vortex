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
use PHPUnit\Framework\Attributes\DataProvider;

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
      [HostingProvider::id() => $asked],
      [ProductionBranch::id() => 'release/live'] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', 'release/live');
      },
    ];
    yield 'production branch - discovery - custom with plus' => [
      [HostingProvider::id() => $asked],
      [ProductionBranch::id() => 'release+live'] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', 'release+live');
      },
    ];
    yield 'production branch - discovery - custom - select main' => [
      [HostingProvider::id() => self::KEY_ENTER . self::KEY_ENTER . self::KEY_UP . self::KEY_UP . self::KEY_ENTER],
      [ProductionBranch::id() => ProductionBranch::MAIN] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', 'release/live');
      },
    ];
    yield 'production branch - discovery - INI keyword' => [
      [HostingProvider::id() => $asked],
      [ProductionBranch::id() => 'off'] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', 'off');
      },
    ];
    yield 'production branch - discovery - invalid' => [
      [HostingProvider::id() => $asked],
      'Invalid value "live$branch" discovered for "Production branch" in the destination project: only letters, numbers, ".", "_", "+", "-" and "/" are allowed.',
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', "'live\$branch'");
      },
    ];
    yield 'production branch - not Lagoon - skipped' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', ProductionBranch::PRODUCTION);
      },
    ];
    yield 'production branch - not Lagoon - custom - skipped' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', 'release/live');
      },
    ];
  }

  #[DataProvider('dataProviderProcessLagoonEnvironments')]
  public function testProcessLagoonEnvironments(string $branch, array $expected_keys, string $expected_default): void {
    File::copy(static::$root . '/.lagoon.yml', static::$tmp . '/.lagoon.yml');
    File::dump(static::$tmp . '/.env', 'VORTEX_LAGOON_PRODUCTION_BRANCH=main' . PHP_EOL);

    $config = new Config(static::$sut, static::$sut, static::$tmp);
    $handler = (new ProductionBranch($config))->setResponses([HostingProvider::id() => HostingProvider::LAGOON, ProductionBranch::id() => $branch]);
    $handler->process();

    $lagoon = File::read(static::$tmp . '/.lagoon.yml');
    $environments = substr($lagoon, (int) strpos($lagoon, "\nenvironments:\n"));
    preg_match_all('/^  ([^\s#][^:]*):$/m', $environments, $matches);

    $this->assertSame($expected_keys, $matches[1]);
    $this->assertSame(3, substr_count($lagoon, '${VORTEX_LAGOON_PRODUCTION_BRANCH:-' . $expected_default . '}'));
    $this->assertStringContainsString("  # Branch name that represents production environment.\n  " . $branch . ":\n", $lagoon);
    $this->assertStringContainsString("tasks:\n  post-rollout:\n    - run:\n", $lagoon);
    $this->assertStringContainsString("routes:\n  insecure: Redirect", $lagoon);
    $this->assertStringContainsString('VORTEX_LAGOON_PRODUCTION_BRANCH=' . $branch, File::read(static::$tmp . '/.env'));
  }

  public static function dataProviderProcessLagoonEnvironments(): \Iterator {
    yield 'main' => [ProductionBranch::MAIN, ['main', 'develop'], 'main'];
    yield 'production' => [ProductionBranch::PRODUCTION, ['production', 'develop'], 'production'];
    yield 'custom' => ['release/live', ['release/live', 'develop'], 'release/live'];
    yield 'custom with plus' => ['release+live', ['release+live', 'develop'], 'release+live'];
    yield 'existing environment' => ['develop', ['develop'], 'develop'];
    yield 'same name as a task key' => ['post-rollout', ['post-rollout', 'develop'], 'post-rollout'];
    yield 'same name as a route key' => ['insecure', ['insecure', 'develop'], 'insecure'];
  }

}
