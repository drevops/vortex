<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\CiProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\Codeql;
use DrevOps\VortexInstaller\Prompts\Handlers\TestAfterLint;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Codeql::class)]
class CodeqlHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();

    yield 'codeql - prompt - enabled' => [
      [Codeql::id() => self::KEY_ENTER],
      [Codeql::id() => TRUE] + $expected_defaults,
    ];
    yield 'codeql - prompt - disabled' => [
      [Codeql::id() => self::KEY_RIGHT . self::KEY_ENTER],
      [Codeql::id() => FALSE] + $expected_defaults,
    ];
    yield 'codeql - not shown for circleci' => [
      [CiProvider::id() => self::KEY_DOWN . self::KEY_ENTER],
      [CiProvider::id() => CiProvider::CIRCLECI, Codeql::id() => NULL] + $expected_defaults,
    ];
    yield 'codeql - not shown for no ci' => [
      [CiProvider::id() => self::KEY_DOWN . self::KEY_DOWN . self::KEY_ENTER],
      [CiProvider::id() => CiProvider::NONE, TestAfterLint::id() => NULL, Codeql::id() => NULL] + $expected_defaults,
    ];
    yield 'codeql - discovery - job present' => [
      [],
      [CiProvider::id() => CiProvider::GITHUB_ACTIONS, TestAfterLint::id() => FALSE, Codeql::id() => TRUE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.yml');
        File::dump(static::$sut . '/.github/workflows/audit.yml', "jobs:\n  scan-code:\n    steps:\n      - uses: github/codeql-action/init@v4\n");
      },
    ];
    yield 'codeql - discovery - job absent' => [
      [],
      [CiProvider::id() => CiProvider::GITHUB_ACTIONS, TestAfterLint::id() => FALSE, Codeql::id() => FALSE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.yml');
        File::dump(static::$sut . '/.github/workflows/audit.yml', "jobs:\n  audit:\n    steps:\n      - uses: actions/checkout@v7\n");
      },
    ];
    yield 'codeql - discovery - workflow absent' => [
      [],
      [CiProvider::id() => CiProvider::GITHUB_ACTIONS, TestAfterLint::id() => FALSE, Codeql::id() => TRUE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/build-test-deploy.yml');
      },
    ];
  }

}
