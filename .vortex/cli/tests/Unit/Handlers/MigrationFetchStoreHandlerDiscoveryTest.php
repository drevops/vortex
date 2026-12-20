<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Tests\Unit\Handlers;

use DrevOps\VortexCli\Prompts\Handlers\Migration;
use DrevOps\VortexCli\Prompts\Handlers\MigrationFetchSource;
use DrevOps\VortexCli\Prompts\Handlers\MigrationFetchStore;
use DrevOps\VortexCli\Prompts\Handlers\MigrationImage;
use DrevOps\VortexCli\Tests\Support\Key;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(MigrationFetchStore::class)]
class MigrationFetchStoreHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    yield 'migration fetch store - prompt' => [
      [
        Migration::id() => Key::LEFT . Key::ENTER,
        MigrationFetchSource::id() => Key::ENTER,
        MigrationFetchStore::id() => Key::ENTER,
      ],
      [Migration::id() => TRUE, MigrationFetchSource::id() => MigrationFetchSource::URL, MigrationFetchStore::id() => MigrationFetchStore::NONE] + $expected_defaults,
    ];
    yield 'migration fetch store - prompt - ftp' => [
      [
        Migration::id() => Key::LEFT . Key::ENTER,
        MigrationFetchSource::id() => Key::ENTER,
        MigrationFetchStore::id() => Key::DOWN . Key::ENTER,
      ],
      [Migration::id() => TRUE, MigrationFetchSource::id() => MigrationFetchSource::URL, MigrationFetchStore::id() => MigrationFetchStore::FTP] + $expected_defaults,
    ];
    yield 'migration fetch store - prompt - source excluded' => [
      [
        Migration::id() => Key::LEFT . Key::ENTER,
        MigrationFetchSource::id() => MigrationFetchSource::FTP,
        MigrationFetchStore::id() => Key::DOWN . Key::ENTER,
      ],
      [Migration::id() => TRUE, MigrationFetchSource::id() => MigrationFetchSource::FTP, MigrationFetchStore::id() => MigrationFetchStore::S3] + $expected_defaults,
    ];
    yield 'migration fetch store - skipped - container registry' => [
      [
        Migration::id() => Key::LEFT . Key::ENTER,
        MigrationFetchSource::id() => MigrationFetchSource::CONTAINER_REGISTRY,
        MigrationImage::id() => 'myregistry/myimage:mytag',
        MigrationFetchStore::id() => static::TUI_SKIP,
      ],
      [Migration::id() => TRUE, MigrationFetchSource::id() => MigrationFetchSource::CONTAINER_REGISTRY, MigrationImage::id() => 'myregistry/myimage:mytag'] + $expected_defaults,
    ];
    yield 'migration fetch store - skipped - migration disabled' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_FETCH_DB2_STORE', MigrationFetchStore::FTP);
      },
    ];
    yield 'migration fetch store - discovery - ftp' => [
      [
        Migration::id() => Key::LEFT . Key::ENTER,
        MigrationFetchSource::id() => Key::ENTER,
      ],
      [Migration::id() => TRUE, MigrationFetchSource::id() => MigrationFetchSource::URL, MigrationFetchStore::id() => MigrationFetchStore::FTP] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_FETCH_DB2_STORE', MigrationFetchStore::FTP);
      },
    ];
    yield 'migration fetch store - discovery - s3' => [
      [
        Migration::id() => Key::LEFT . Key::ENTER,
        MigrationFetchSource::id() => Key::ENTER,
      ],
      [Migration::id() => TRUE, MigrationFetchSource::id() => MigrationFetchSource::URL, MigrationFetchStore::id() => MigrationFetchStore::S3] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_FETCH_DB2_STORE', MigrationFetchStore::S3);
      },
    ];
    yield 'migration fetch store - discovery - empty' => [
      [
        Migration::id() => Key::LEFT . Key::ENTER,
        MigrationFetchSource::id() => Key::ENTER,
        MigrationFetchStore::id() => Key::ENTER,
      ],
      [Migration::id() => TRUE, MigrationFetchSource::id() => MigrationFetchSource::URL, MigrationFetchStore::id() => MigrationFetchStore::NONE] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_FETCH_DB2_STORE', '');
      },
    ];
    yield 'migration fetch store - discovery - invalid' => [
      [
        Migration::id() => Key::LEFT . Key::ENTER,
        MigrationFetchSource::id() => Key::ENTER,
        MigrationFetchStore::id() => Key::ENTER,
      ],
      [Migration::id() => TRUE, MigrationFetchSource::id() => MigrationFetchSource::URL, MigrationFetchStore::id() => MigrationFetchStore::NONE] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_FETCH_DB2_STORE', 'invalid_store');
      },
    ];
  }

}
