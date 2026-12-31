<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\CiProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\Codeql;
use DrevOps\VortexInstaller\Prompts\Handlers\TestAfterLint;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(TestAfterLint::class)]
class TestAfterLintHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    $expected_gha = [CiProvider::id() => CiProvider::GITHUB_ACTIONS, Codeql::id() => FALSE] + $expected_installed;
    $expected_circleci = [CiProvider::id() => CiProvider::CIRCLECI] + $expected_installed;

    yield 'test after lint - prompt - disabled' => [
      [TestAfterLint::id() => self::KEY_ENTER],
      [TestAfterLint::id() => FALSE] + $expected_defaults,
    ];
    yield 'test after lint - prompt - enabled' => [
      [TestAfterLint::id() => self::KEY_LEFT . self::KEY_ENTER],
      [TestAfterLint::id() => TRUE] + $expected_defaults,
    ];
    yield 'test after lint - prompt - enabled for circleci' => [
      [CiProvider::id() => self::KEY_DOWN . self::KEY_ENTER, TestAfterLint::id() => self::KEY_LEFT . self::KEY_ENTER],
      [CiProvider::id() => CiProvider::CIRCLECI, TestAfterLint::id() => TRUE, Codeql::id() => NULL] + $expected_defaults,
    ];
    yield 'test after lint - not shown for no ci' => [
      [CiProvider::id() => self::KEY_DOWN . self::KEY_DOWN . self::KEY_ENTER],
      [CiProvider::id() => CiProvider::NONE, TestAfterLint::id() => NULL, Codeql::id() => NULL] + $expected_defaults,
    ];

    yield 'test after lint - discovery - gha - list with lint' => [
      [],
      [TestAfterLint::id() => TRUE] + $expected_gha,
      static::stubConfig(TestAfterLint::GHA_CONFIG, "jobs:\n  build:\n    needs: [fetch-database, lint]\n"),
    ];
    yield 'test after lint - discovery - gha - only lint' => [
      [],
      [TestAfterLint::id() => TRUE] + $expected_gha,
      static::stubConfig(TestAfterLint::GHA_CONFIG, "jobs:\n  build:\n    needs: lint\n"),
    ];
    yield 'test after lint - discovery - gha - only database' => [
      [],
      [TestAfterLint::id() => FALSE] + $expected_gha,
      static::stubConfig(TestAfterLint::GHA_CONFIG, "jobs:\n  build:\n    needs: fetch-database\n  deploy:\n    needs: [build, lint]\n"),
    ];
    yield 'test after lint - discovery - gha - no dependencies' => [
      [],
      [TestAfterLint::id() => FALSE] + $expected_gha,
      static::stubConfig(TestAfterLint::GHA_CONFIG, "jobs:\n  build:\n    runs-on: ubuntu-latest\n"),
    ];
    yield 'test after lint - discovery - gha - invalid yaml' => [
      [],
      [TestAfterLint::id() => FALSE] + $expected_gha,
      static::stubConfig(TestAfterLint::GHA_CONFIG, "jobs:\n  build: [lint\n"),
    ];

    yield 'test after lint - discovery - circleci - with lint' => [
      [],
      [TestAfterLint::id() => TRUE] + $expected_circleci,
      static::stubConfig(TestAfterLint::CIRCLECI_CONFIG, "workflows:\n  commit:\n    jobs:\n      - lint\n      - build:\n          requires:\n            - fetch-database\n            - lint\n"),
    ];
    yield 'test after lint - discovery - circleci - lint success status' => [
      [],
      [TestAfterLint::id() => TRUE] + $expected_circleci,
      static::stubConfig(TestAfterLint::CIRCLECI_CONFIG, "workflows:\n  commit:\n    jobs:\n      - build:\n          requires:\n            - fetch-database\n            - lint: success\n"),
    ];
    yield 'test after lint - discovery - circleci - lint any status' => [
      [],
      [TestAfterLint::id() => FALSE] + $expected_circleci,
      static::stubConfig(TestAfterLint::CIRCLECI_CONFIG, "workflows:\n  commit:\n    jobs:\n      - build:\n          requires:\n            - fetch-database\n            - lint: [success, failed]\n"),
    ];
    yield 'test after lint - discovery - circleci - only database' => [
      [],
      [TestAfterLint::id() => FALSE] + $expected_circleci,
      static::stubConfig(TestAfterLint::CIRCLECI_CONFIG, "workflows:\n  commit:\n    jobs:\n      - build:\n          requires:\n            - fetch-database\n      - deploy:\n          requires:\n            - build\n            - lint\n"),
    ];
    yield 'test after lint - discovery - circleci - no dependencies' => [
      [],
      [TestAfterLint::id() => FALSE] + $expected_circleci,
      static::stubConfig(TestAfterLint::CIRCLECI_CONFIG, "workflows:\n  commit:\n    jobs:\n      - lint\n      - build\n"),
    ];
  }

  /**
   * Create a callback that installs a CI configuration file.
   */
  protected static function stubConfig(string $path, string $content): \Closure {
    return function (AbstractHandlerDiscoveryTestCase $test, Config $config) use ($path, $content): void {
      $test->stubVortexProject($config);
      File::dump(static::$sut . $path, $content);
    };
  }

}
