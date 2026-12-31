<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\NotificationChannels;
use DrevOps\VortexInstaller\Prompts\Handlers\VisualRegression;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\Converter;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(NotificationChannels::class)]
class NotificationChannelsHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'notification channels - prompt' => [
      [NotificationChannels::id() => self::KEY_ENTER],
      $expected_defaults,
    ];
    yield 'notification channels - discovery - email only' => [
      [],
      [NotificationChannels::id() => [NotificationChannels::EMAIL]] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('VORTEX_NOTIFY_CHANNELS', Converter::toList([NotificationChannels::EMAIL]));
      },
    ];
    yield 'notification channels - discovery - slack only' => [
      [],
      [NotificationChannels::id() => [NotificationChannels::SLACK]] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('VORTEX_NOTIFY_CHANNELS', Converter::toList([NotificationChannels::SLACK]));
      },
    ];
    yield 'notification channels - discovery - multiple' => [
      [],
      [NotificationChannels::id() => [NotificationChannels::EMAIL, NotificationChannels::GITHUB, NotificationChannels::SLACK]] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('VORTEX_NOTIFY_CHANNELS', Converter::toList([NotificationChannels::EMAIL, NotificationChannels::SLACK, NotificationChannels::GITHUB]));
      },
    ];
    yield 'notification channels - discovery - all channels' => [
      [],
      [
        NotificationChannels::id() => [
          NotificationChannels::EMAIL,
          NotificationChannels::GITHUB,
          NotificationChannels::JIRA,
          NotificationChannels::NEWRELIC,
          NotificationChannels::SLACK,
          NotificationChannels::WEBHOOK,
        ],
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('VORTEX_NOTIFY_CHANNELS', Converter::toList([
          NotificationChannels::EMAIL,
          NotificationChannels::SLACK,
          NotificationChannels::WEBHOOK,
          NotificationChannels::NEWRELIC,
          NotificationChannels::JIRA,
          NotificationChannels::GITHUB,
        ]));
      },
    ];
    yield 'notification channels - discovery - order' => [
      [],
      [NotificationChannels::id() => [NotificationChannels::EMAIL, NotificationChannels::SLACK]] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        // Test that order is normalized (alphabetically sorted).
        $test->stubDotenvValue('VORTEX_NOTIFY_CHANNELS', Converter::toList([NotificationChannels::SLACK, NotificationChannels::EMAIL]));
      },
    ];
    yield 'notification channels - diffy - visual regression enabled' => [
      [VisualRegression::id() => 'y'],
      [
        VisualRegression::id() => TRUE,
        NotificationChannels::id() => [NotificationChannels::DIFFY, NotificationChannels::EMAIL],
      ] + $expected_defaults,
    ];
    yield 'notification channels - diffy - discovered with visual regression' => [
      [],
      [
        VisualRegression::id() => TRUE,
        NotificationChannels::id() => [NotificationChannels::DIFFY, NotificationChannels::GITHUB],
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/test-vr.yml');
        $test->stubDotenvValue('VORTEX_NOTIFY_CHANNELS', 'diffy,github');
      },
    ];
    yield 'notification channels - diffy - not discovered with visual regression' => [
      [],
      [
        VisualRegression::id() => TRUE,
        NotificationChannels::id() => [NotificationChannels::DIFFY, NotificationChannels::GITHUB],
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/test-vr.yml');
        $test->stubDotenvValue('VORTEX_NOTIFY_CHANNELS', 'github');
      },
    ];
    yield 'notification channels - diffy - discovered without visual regression' => [
      [],
      [NotificationChannels::id() => [NotificationChannels::GITHUB]] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('VORTEX_NOTIFY_CHANNELS', 'diffy,github');
      },
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->assertSame([NotificationChannels::GITHUB], (new NotificationChannels($config))->discover());
      },
    ];
    yield 'notification channels - diffy - only channel without visual regression' => [
      [],
      [NotificationChannels::id() => []] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('VORTEX_NOTIFY_CHANNELS', 'diffy');
      },
    ];
    yield 'notification channels - discovery - switched off' => [
      [],
      [NotificationChannels::id() => []] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.env', "VORTEX_PROJECT=myproject\n# VORTEX_NOTIFY_CHANNELS=\n");
      },
    ];
    yield 'notification channels - discovery - invalid' => [
      [],
      [NotificationChannels::id() => [NotificationChannels::EMAIL]] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        // No VORTEX_NOTIFY_CHANNELS in .env - should fall back to default.
      },
    ];
  }

}
