<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\CiProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\Codeql;
use DrevOps\VortexInstaller\Prompts\Handlers\TestAfterLint;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CiProvider::class)]
class CiProviderHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'ci provider - prompt' => [
      [CiProvider::id() => self::KEY_ENTER],
      [CiProvider::id() => CiProvider::GITHUB_ACTIONS] + $expected_defaults,
    ];
    yield 'ci provider - discovery - gha' => [
      [],
      [CiProvider::id() => CiProvider::GITHUB_ACTIONS, TestAfterLint::id() => FALSE, Codeql::id() => TRUE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.yml');
      },
    ];
    yield 'ci provider - discovery - circleci' => [
      [],
      [CiProvider::id() => CiProvider::CIRCLECI, TestAfterLint::id() => FALSE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.circleci/config.yml');
      },
    ];
    yield 'ci provider - discovery - none' => [
      [],
      [CiProvider::id() => CiProvider::NONE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
      },
    ];
    yield 'ci provider - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // No CI files and not installed - should fall back to default.
      },
    ];
  }

}
