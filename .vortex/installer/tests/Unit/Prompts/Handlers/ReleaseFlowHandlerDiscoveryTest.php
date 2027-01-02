<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexInstaller\Prompts\Handlers\DeployTypes;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\ReleaseFlow;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(ReleaseFlow::class)]
class ReleaseFlowHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    $expected_lagoon = [
      HostingProvider::id() => HostingProvider::LAGOON,
      HostingProjectName::id() => 'myproject',
      DeployTypes::id() => [DeployTypes::LAGOON],
      DatabaseFetchSource::id() => DatabaseFetchSource::LAGOON,
    ] + $expected_defaults;
    // Hosting provider and hosting project name.
    $lagoon_keys = [HostingProvider::id() => self::KEY_ENTER . self::KEY_ENTER];

    yield 'release flow - prompt - default' => [
      [],
      [ReleaseFlow::id() => ReleaseFlow::DIRECT] + $expected_defaults,
    ];
    yield 'release flow - prompt - promoted' => [
      [ReleaseFlow::id() => self::KEY_DOWN . self::KEY_ENTER],
      [ReleaseFlow::id() => ReleaseFlow::PROMOTED] + $expected_defaults,
    ];
    yield 'release flow - discovery - Lagoon main' => [
      $lagoon_keys,
      [ReleaseFlow::id() => ReleaseFlow::DIRECT] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', 'main');
      },
    ];
    yield 'release flow - discovery - Lagoon production' => [
      $lagoon_keys,
      [ReleaseFlow::id() => ReleaseFlow::PROMOTED] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', 'production');
      },
    ];
    yield 'release flow - discovery - Lagoon custom branch' => [
      $lagoon_keys,
      [ReleaseFlow::id() => ReleaseFlow::PROMOTED] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', 'release+live');
      },
    ];
    yield 'release flow - discovery - Lagoon INI keyword' => [
      $lagoon_keys,
      [ReleaseFlow::id() => ReleaseFlow::PROMOTED] + $expected_lagoon,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', 'off');
      },
    ];
    yield 'release flow - discovery - Lagoon invalid' => [
      $lagoon_keys,
      'Invalid value "live$branch" discovered for "Release flow" in the destination project: only letters, numbers, ".", "_", "+", "-" and "/" are allowed.',
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        $test->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', "'live\$branch'");
      },
    ];
    yield 'release flow - discovery - UAT config split' => [
      [],
      [ReleaseFlow::id() => ReleaseFlow::PROMOTED] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/config/uat/.gitkeep');
      },
    ];
    yield 'release flow - discovery - installed' => [
      [],
      [ReleaseFlow::id() => ReleaseFlow::DIRECT] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
      },
    ];
  }

  #[DataProvider('dataProviderProductionBranch')]
  public function testProductionBranch(string $flow, ?string $discovered, string $expected): void {
    if ($discovered !== NULL) {
      $this->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', $discovered);
    }

    $handler = (new ReleaseFlow(new Config(static::$sut, static::$sut, static::$tmp)))->setResponses([ReleaseFlow::id() => $flow]);

    $this->assertSame($expected, $handler->productionBranch());
  }

  public static function dataProviderProductionBranch(): \Iterator {
    yield 'direct' => [ReleaseFlow::DIRECT, NULL, 'main'];
    yield 'direct, custom discovered' => [ReleaseFlow::DIRECT, 'release/live', 'main'];
    yield 'promoted' => [ReleaseFlow::PROMOTED, NULL, 'production'];
    yield 'promoted, main discovered' => [ReleaseFlow::PROMOTED, 'main', 'production'];
    yield 'promoted, custom discovered' => [ReleaseFlow::PROMOTED, 'release/live', 'release/live'];
  }

  #[DataProvider('dataProviderLagoonEnvironment')]
  public function testLagoonEnvironment(?string $discovered, string $expected): void {
    if ($discovered !== NULL) {
      $this->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', $discovered);
    }

    $handler = (new ReleaseFlow(new Config(static::$sut, static::$sut, static::$tmp)))->setResponses([ReleaseFlow::id() => ReleaseFlow::PROMOTED]);

    $this->assertSame($expected, $handler->lagoonEnvironment());
  }

  public static function dataProviderLagoonEnvironment(): \Iterator {
    yield 'production' => [NULL, 'production'];
    yield 'slash' => ['release/live', 'release-live'];
    yield 'dot, plus and uppercase' => ['Release.Live+2', 'release-live-2'];
  }

  #[DataProvider('dataProviderProcessLagoonEnvironments')]
  public function testProcessLagoonEnvironments(?string $discovered, array $expected_keys, string $expected_branch, string $expected_key): void {
    if ($discovered !== NULL) {
      $this->stubDotenvValue('VORTEX_LAGOON_PRODUCTION_BRANCH', $discovered);
    }

    File::copy(static::$root . '/.lagoon.yml', static::$tmp . '/.lagoon.yml');
    File::dump(static::$tmp . '/.env', 'VORTEX_LAGOON_PRODUCTION_BRANCH=main' . PHP_EOL);

    $handler = (new ReleaseFlow(new Config(static::$sut, static::$sut, static::$tmp)))->setResponses([
      HostingProvider::id() => HostingProvider::LAGOON,
      ReleaseFlow::id() => ReleaseFlow::PROMOTED,
    ]);
    $handler->process();

    $lagoon = File::read(static::$tmp . '/.lagoon.yml');
    $environments_start = (int) strpos($lagoon, "\nenvironments:\n");
    $environments = substr($lagoon, $environments_start, (int) strpos($lagoon, "\nroutes:\n") - $environments_start);
    preg_match_all('/^  ([^\s#][^:]*):$/m', $environments, $matches);

    $this->assertSame($expected_keys, $matches[1]);
    $this->assertSame(3, substr_count($lagoon, '${VORTEX_LAGOON_PRODUCTION_BRANCH:-' . $expected_branch . '}'));
    $this->assertStringContainsString("  # Production environment.\n  " . $expected_key . ":\n", $lagoon);
    $this->assertStringContainsString("tasks:\n  post-rollout:\n    - run:\n", $lagoon);
    $this->assertStringContainsString("routes:\n  autogenerate:\n    insecure: Redirect", $lagoon);
    $this->assertStringContainsString('VORTEX_LAGOON_PRODUCTION_BRANCH=' . $expected_branch, File::read(static::$tmp . '/.env'));
  }

  public static function dataProviderProcessLagoonEnvironments(): \Iterator {
    yield 'production' => [NULL, ['production', 'main', 'develop'], 'production', 'production'];
    yield 'custom' => ['release/live', ['"release/live"', 'main', 'develop'], 'release/live', '"release/live"'];
    yield 'YAML keyword' => ['true', ['"true"', 'main', 'develop'], 'true', '"true"'];
    yield 'existing environment' => ['develop', ['"develop"', 'main'], 'develop', '"develop"'];
    yield 'same name as a task key' => ['post-rollout', ['"post-rollout"', 'main', 'develop'], 'post-rollout', '"post-rollout"'];
    yield 'same name as a route key' => ['autogenerate', ['"autogenerate"', 'main', 'develop'], 'autogenerate', '"autogenerate"'];
  }

}
