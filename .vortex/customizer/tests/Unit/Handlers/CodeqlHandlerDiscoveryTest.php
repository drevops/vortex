<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Pipeline;
use DrevOps\VortexCustomizer\Prompts\Handlers\Codeql;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use DrevOps\VortexCustomizer\Tests\Support\Key;

#[CoversClass(Codeql::class)]
class CodeqlHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'codeql - prompt - enabled' => [
      [Codeql::id() => Key::ENTER],
      [Codeql::id() => TRUE] + $expected_defaults,
    ];
    yield 'codeql - prompt - disabled' => [
      [Codeql::id() => FALSE],
      [Codeql::id() => FALSE] + $expected_defaults,
    ];
    yield 'codeql - not shown for circleci' => [
      [CiProvider::id() => Key::DOWN . Key::ENTER],
      [CiProvider::id() => CiProvider::CIRCLECI, Codeql::id() => NULL] + $expected_defaults,
    ];
    yield 'codeql - not shown for no ci' => [
      [CiProvider::id() => Key::DOWN . Key::DOWN . Key::ENTER],
      [CiProvider::id() => CiProvider::NONE, Pipeline::id() => NULL, Codeql::id() => NULL] + $expected_defaults,
    ];
    yield 'codeql - discovery - job present' => [
      [],
      [CiProvider::id() => CiProvider::GITHUB_ACTIONS, Pipeline::id() => Pipeline::COMBINED, Codeql::id() => TRUE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.combined.yml');
        File::dump(static::$sut . '/.github/workflows/audit.yml', "jobs:\n  codeql:\n    steps:\n      - uses: github/codeql-action/init@v4\n");
      },
    ];
    yield 'codeql - discovery - job absent' => [
      [],
      [CiProvider::id() => CiProvider::GITHUB_ACTIONS, Pipeline::id() => Pipeline::COMBINED, Codeql::id() => FALSE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.combined.yml');
        File::dump(static::$sut . '/.github/workflows/audit.yml', "jobs:\n  audit:\n    steps:\n      - uses: actions/checkout@v7\n");
      },
    ];
    yield 'codeql - discovery - workflow absent' => [
      [],
      [CiProvider::id() => CiProvider::GITHUB_ACTIONS, Pipeline::id() => Pipeline::COMBINED, Codeql::id() => TRUE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.combined.yml');
      },
    ];
  }

}
