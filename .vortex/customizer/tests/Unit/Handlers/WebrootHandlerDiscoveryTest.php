<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Webroot;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Tests\Support\Key;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Webroot::class)]
class WebrootHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    yield 'webroot - prompt' => [
      [
        HostingProvider::id() => Key::DOWN . Key::DOWN . Key::DOWN . Key::ENTER,
        Webroot::id() => 'my_webroot',
      ],
      [
        HostingProvider::id() => HostingProvider::OTHER,
        Webroot::id() => 'my_webroot',
      ] + $expected_defaults,
    ];
    yield 'webroot - prompt - capitalization' => [
      [
        HostingProvider::id() => Key::DOWN . Key::DOWN . Key::DOWN . Key::ENTER,
        Webroot::id() => 'MyWebroot',
      ],
      [
        HostingProvider::id() => HostingProvider::OTHER,
        Webroot::id() => 'MyWebroot',
      ] + $expected_defaults,
    ];
    yield 'webroot - prompt - invalid' => [
      [
        HostingProvider::id() => Key::DOWN . Key::DOWN . Key::DOWN . Key::ENTER,
        Webroot::id() => 'my webroot',
      ],
      'Please enter a valid webroot name: only lowercase letters, numbers, and underscores are allowed.',
    ];
    yield 'webroot - discovery' => [
      [],
      [Webroot::id() => 'discovered_webroot'] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubDotenvValue('WEBROOT', 'discovered_webroot');
      },
    ];
    yield 'webroot - discovery - composer' => [
      [],
      [Webroot::id() => 'discovered_webroot'] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubComposerJsonValue('extra', ['drupal-scaffold' => ['locations' => ['web-root' => 'discovered_webroot']]]);
      },
    ];
    yield 'webroot - discovery - composer, relative' => [
      [],
      [Webroot::id() => 'discovered_webroot'] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubComposerJsonValue('extra', ['drupal-scaffold' => ['locations' => ['web-root' => './discovered_webroot']]]);
      },
    ];
    yield 'webroot - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // No WEBROOT in .env and no composer.json scaffold - fall back.
      },
    ];
    yield 'webroot - discovery - trailing slash' => [
      [],
      [Webroot::id() => 'discovered_webroot'] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('WEBROOT', 'discovered_webroot/');
      },
    ];
    yield 'webroot - discovery - path traversal' => [
      [],
      'Please enter a valid webroot name: only lowercase letters, numbers, and underscores are allowed.',
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('WEBROOT', '../../../../home/user/.ssh');
      },
    ];
  }

  #[DataProvider('dataProviderProcessInvalidWebroot')]
  public function testProcessInvalidWebroot(string $webroot): void {
    $config = new Config(static::$sut, static::$sut, static::$tmp);
    $handler = (new Webroot($config))->setResponses([Webroot::id() => $webroot]);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('Invalid web root "%s": expected a single directory name.', $webroot));

    $handler->process();
  }

  public static function dataProviderProcessInvalidWebroot(): \Iterator {
    yield 'parent directory' => ['..'];
    yield 'relative path' => ['../outside'];
    yield 'absolute path' => ['/home/user/.ssh'];
    yield 'nested path' => ['docroot/web'];
  }

}
