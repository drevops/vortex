<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\Timezone;
use DrevOps\VortexInstaller\Utils\Config;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Timezone::class)]
class TimezoneHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'timezone - prompt' => [
      [Timezone::id() => 'America/New_York'],
      [Timezone::id() => 'America/New_York'] + $expected_defaults,
    ];
    yield 'timezone - prompt - invalid' => [
      [Timezone::id() => 'Not/A_Zone'],
      'Please enter a valid timezone identifier, for example "UTC" or "Australia/Melbourne".',
    ];
    yield 'timezone - discovery' => [
      [],
      [Timezone::id() => 'Europe/London'] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('TZ', 'Europe/London');
      },
    ];
    yield 'timezone - discovery - backward-compatible identifier' => [
      [],
      [Timezone::id() => 'US/Eastern'] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('TZ', 'US/Eastern');
      },
    ];
    yield 'timezone - discovery - not an identifier' => [
      [],
      'Please enter a valid timezone identifier, for example "UTC" or "Australia/Melbourne".',
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('TZ', '../../evil');
      },
    ];
    yield 'timezone - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // No TZ in .env - should fall back to default.
      },
    ];
  }

}
