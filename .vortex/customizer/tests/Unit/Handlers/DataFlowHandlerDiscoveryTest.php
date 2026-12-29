<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\DataFlow;
use DrevOps\VortexCustomizer\Prompts\Handlers\Pipeline;
use DrevOps\VortexCustomizer\Tests\Support\Key;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DataFlow::class)]
class DataFlowHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    yield 'data flow - prompt' => [
      [DataFlow::id() => Key::ENTER],
      [DataFlow::id() => DataFlow::SANITIZED_PULL] + $expected_defaults,
    ];
    yield 'data flow - prompt - image' => [
      [DataFlow::id() => DataFlow::SANITIZED_PUSH_IMAGE],
      [DataFlow::id() => DataFlow::SANITIZED_PUSH_IMAGE, Pipeline::id() => Pipeline::SPLIT] + $expected_defaults,
    ];

    $discovered = [
      'raw pull from hosting' => ["VORTEX_DB_PULL_FROM=prod\nVORTEX_DB_PULL_SANITIZE=0\n", DataFlow::RAW_PULL],
      'raw pull from an origin' => ["VORTEX_DB_ORIGIN=s3\nVORTEX_DB_PULL_FROM=origin\nVORTEX_DB_PULL_SANITIZE=0\n", DataFlow::RAW_PULL],
      'sanitized pull' => ["VORTEX_DB_PULL_FROM=prod\n", DataFlow::SANITIZED_PULL],
      'sanitized pull with an explicit setting' => ["VORTEX_DB_PULL_FROM=prod\nVORTEX_DB_PULL_SANITIZE=1\n", DataFlow::SANITIZED_PULL],
      'sanitized push' => ["VORTEX_DB_DEPOT=s3\nVORTEX_DB_PULL_FROM=depot\n", DataFlow::SANITIZED_PUSH],
      'no place' => ["VORTEX_DB_PULL_FROM=\n", DataFlow::SANITIZED_PULL],
    ];

    foreach ($discovered as $name => [$dotenv, $flow]) {
      yield 'data flow - discovery - ' . $name => [
        [],
        [DataFlow::id() => $flow] + $expected_defaults,
        function (AbstractHandlerDiscoveryTestCase $test) use ($dotenv): void {
          file_put_contents(static::$sut . '/.env', $dotenv);
        },
      ];
    }

    foreach (['image depot' => "VORTEX_DB_PULL_FROM=depot2\n", 'image storage' => "VORTEX_DB_STORAGE=image\nVORTEX_DB_PULL_FROM=depot\n"] as $name => $dotenv) {
      yield 'data flow - discovery - ' . $name => [
        [],
        [DataFlow::id() => DataFlow::SANITIZED_PUSH_IMAGE, Pipeline::id() => Pipeline::SPLIT] + $expected_defaults,
        function (AbstractHandlerDiscoveryTestCase $test) use ($dotenv): void {
          file_put_contents(static::$sut . '/.env', $dotenv);
        },
      ];
    }
  }

}
