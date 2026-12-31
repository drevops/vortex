<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\CiProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\CodeCoverageProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\Codeql;
use DrevOps\VortexInstaller\Prompts\Handlers\TestAfterLint;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CodeCoverageProvider::class)]
class CodeCoverageProviderHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'code coverage provider - prompt' => [
      [CodeCoverageProvider::id() => self::KEY_ENTER],
      [CodeCoverageProvider::id() => CodeCoverageProvider::NONE] + $expected_defaults,
    ];
    yield 'code coverage provider - discovery - codecov - gha' => [
      [],
      [
        CiProvider::id() => CiProvider::GITHUB_ACTIONS,
        TestAfterLint::id() => FALSE,
        Codeql::id() => FALSE,
        CodeCoverageProvider::id() => CodeCoverageProvider::CODECOV,
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.yml', 'codecov/codecov-action');
      },
    ];
    yield 'code coverage provider - discovery - codecov - circleci' => [
      [],
      [
        CiProvider::id() => CiProvider::CIRCLECI,
        TestAfterLint::id() => FALSE,
        CodeCoverageProvider::id() => CodeCoverageProvider::CODECOV,
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.circleci/config.yml', 'codecov -Z -s');
      },
    ];
    yield 'code coverage provider - discovery - none' => [
      [],
      [CodeCoverageProvider::id() => CodeCoverageProvider::NONE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
      },
    ];
    yield 'code coverage provider - discovery - non-Vortex' => [
      [],
      [CodeCoverageProvider::id() => CodeCoverageProvider::NONE] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.yml', 'codecov/codecov-action');
      },
    ];
    yield 'code coverage provider - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // No CI config and not installed - fall back to default.
      },
    ];
  }

}
