<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\CodeProvider;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\Git;
use DrevOps\VortexCustomizer\Tests\Support\Key;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CodeProvider::class)]
class CodeProviderHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'code repo - prompt' => [
      [CodeProvider::id() => Key::ENTER],
      [CodeProvider::id() => CodeProvider::GITHUB] + $expected_defaults,
    ];
    yield 'code repo - prompt - other' => [
      [CodeProvider::id() => Key::DOWN . Key::ENTER],
      [
        CodeProvider::id() => CodeProvider::OTHER,
        // The narrowed options exclude GitHub Actions, but the default is
        // handed through unreconciled - the same value the install produces.
        CiProvider::id() => CiProvider::GITHUB_ACTIONS,
      ] + $expected_defaults,
    ];
    yield 'code repo - discovery' => [
      [],
      [CodeProvider::id() => CodeProvider::GITHUB] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        File::dump(static::$sut . '/.github/workflows/ci.yml');
      },
    ];
    yield 'code repo - discovery - other' => [
      [],
      [CodeProvider::id() => CodeProvider::OTHER] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        Git::init(static::$sut);
      },
    ];
    yield 'code repo - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // No .github directory and no .git directory - fall back to default.
      },
    ];
  }

}
