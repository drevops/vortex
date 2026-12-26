<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\Migration;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationFetchStore;
use DrevOps\VortexCustomizer\Prompts\Handlers\MigrationImage;
use DrevOps\VortexCustomizer\Tests\Support\Key;
use DrevOps\VortexCustomizer\Utils\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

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
        MigrationFetchStore::id() => MigrationFetchStore::S3,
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

  #[DataProvider('dataProviderOptions')]
  public function testOptions(?string $source, array $expected): void {
    $handler = new MigrationFetchStore(new Config(static::$sut, static::$sut, static::$tmp));
    $responses = $source === NULL ? [] : [MigrationFetchSource::id() => $source];

    $this->assertSame($expected, array_keys((array) $handler->options($responses)));
  }

  public static function dataProviderOptions(): \Iterator {
    yield 'no source' => [NULL, [MigrationFetchStore::NONE, MigrationFetchStore::FTP, MigrationFetchStore::S3]];
    yield 'url source' => [MigrationFetchSource::URL, [MigrationFetchStore::NONE, MigrationFetchStore::FTP, MigrationFetchStore::S3]];
    yield 'ftp source' => [MigrationFetchSource::FTP, [MigrationFetchStore::NONE, MigrationFetchStore::S3]];
    yield 's3 source' => [MigrationFetchSource::S3, [MigrationFetchStore::NONE, MigrationFetchStore::FTP]];
  }

}
