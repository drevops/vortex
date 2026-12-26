<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\Lighthouse;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Tests\Support\Key;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Lighthouse::class)]
class LighthouseHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'lighthouse - prompt - disabled' => [
      [Lighthouse::id() => Key::ENTER],
      [Lighthouse::id() => FALSE] + $expected_defaults,
    ];
    yield 'lighthouse - prompt - enabled' => [
      [Lighthouse::id() => Key::LEFT . Key::ENTER],
      [Lighthouse::id() => TRUE] + $expected_defaults,
    ];
    yield 'lighthouse - discovery - command present' => [
      [],
      [Lighthouse::id() => TRUE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.ahoy.yml', "commands:\n  test-lighthouse:\n    cmd: ./vendor/bin/vortex test lighthouse\n");
      },
    ];
    yield 'lighthouse - discovery - command absent' => [
      [],
      [Lighthouse::id() => FALSE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.ahoy.yml', "commands:\n  test-bdd:\n    cmd: ahoy cli vendor/bin/behat\n");
      },
    ];
    yield 'lighthouse - discovery - ahoy file absent' => [
      [],
      [Lighthouse::id() => FALSE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
      },
    ];
  }

}
