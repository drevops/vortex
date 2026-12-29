<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Pipeline;
use DrevOps\VortexCustomizer\Prompts\Handlers\CodeCoverageProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Codeql;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use DrevOps\VortexCustomizer\Tests\Support\Key;

#[CoversClass(CodeCoverageProvider::class)]
class CodeCoverageProviderHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'code coverage provider - prompt' => [
      [CodeCoverageProvider::id() => Key::ENTER],
      [CodeCoverageProvider::id() => CodeCoverageProvider::NONE] + $expected_defaults,
    ];
    yield 'code coverage provider - discovery - codecov - gha' => [
      [],
      [
        CiProvider::id() => CiProvider::GITHUB_ACTIONS,
        Pipeline::id() => Pipeline::COMBINED,
        Codeql::id() => TRUE,
        CodeCoverageProvider::id() => CodeCoverageProvider::CODECOV,
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'codecov/codecov-action');
      },
    ];
    yield 'code coverage provider - discovery - codecov - circleci' => [
      [],
      [
        CiProvider::id() => CiProvider::CIRCLECI,
        Pipeline::id() => Pipeline::COMBINED,
        CodeCoverageProvider::id() => CodeCoverageProvider::CODECOV,
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.circleci/config.yml', 'codecov/upload');
      },
    ];
    yield 'code coverage provider - discovery - codecov - circleci - uploader' => [
      [],
      [
        CiProvider::id() => CiProvider::CIRCLECI,
        Pipeline::id() => Pipeline::COMBINED,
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
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', 'codecov/codecov-action');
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
