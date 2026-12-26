<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchStore;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseImage;
use DrevOps\VortexCustomizer\Tests\Support\Key;
use DrevOps\VortexCustomizer\Utils\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DatabaseFetchStore::class)]
class DatabaseFetchStoreHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    yield 'database fetch store - prompt' => [
      [DatabaseFetchStore::id() => Key::ENTER],
      [DatabaseFetchStore::id() => DatabaseFetchStore::NONE] + $expected_defaults,
    ];
    yield 'database fetch store - prompt - ftp' => [
      [DatabaseFetchStore::id() => Key::DOWN . Key::ENTER],
      [DatabaseFetchStore::id() => DatabaseFetchStore::FTP] + $expected_defaults,
    ];
    yield 'database fetch store - prompt - s3' => [
      [DatabaseFetchStore::id() => Key::DOWN . Key::DOWN . Key::ENTER],
      [DatabaseFetchStore::id() => DatabaseFetchStore::S3] + $expected_defaults,
    ];
    yield 'database fetch store - prompt - source excluded' => [
      [
        DatabaseFetchSource::id() => DatabaseFetchSource::FTP,
        DatabaseFetchStore::id() => DatabaseFetchStore::S3,
      ],
      [DatabaseFetchSource::id() => DatabaseFetchSource::FTP, DatabaseFetchStore::id() => DatabaseFetchStore::S3] + $expected_defaults,
    ];
    yield 'database fetch store - skipped - source none' => [
      [
        DatabaseFetchSource::id() => DatabaseFetchSource::NONE,
        DatabaseFetchStore::id() => static::TUI_SKIP,
      ],
      [DatabaseFetchSource::id() => DatabaseFetchSource::NONE, DatabaseFetchStore::id() => NULL] + $expected_defaults,
    ];
    yield 'database fetch store - skipped - container registry' => [
      [
        DatabaseFetchSource::id() => DatabaseFetchSource::CONTAINER_REGISTRY,
        DatabaseImage::id() => 'myregistry/myimage:mytag',
        DatabaseFetchStore::id() => static::TUI_SKIP,
      ],
      [DatabaseFetchSource::id() => DatabaseFetchSource::CONTAINER_REGISTRY, DatabaseImage::id() => 'myregistry/myimage:mytag', DatabaseFetchStore::id() => NULL] + $expected_defaults,
    ];
    yield 'database fetch store - discovery - ftp' => [
      [],
      [DatabaseFetchStore::id() => DatabaseFetchStore::FTP] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_FETCH_DB_STORE', DatabaseFetchStore::FTP);
      },
    ];
    yield 'database fetch store - discovery - s3' => [
      [],
      [DatabaseFetchStore::id() => DatabaseFetchStore::S3] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_FETCH_DB_STORE', DatabaseFetchStore::S3);
      },
    ];
    yield 'database fetch store - discovery - empty' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_FETCH_DB_STORE', '');
      },
    ];
    yield 'database fetch store - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_FETCH_DB_STORE', 'invalid_store');
      },
    ];
  }

  #[DataProvider('dataProviderOptions')]
  public function testOptions(?string $source, array $expected): void {
    $handler = new DatabaseFetchStore(new Config(static::$sut, static::$sut, static::$tmp));
    $responses = $source === NULL ? [] : [DatabaseFetchSource::id() => $source];

    $this->assertSame($expected, array_keys((array) $handler->options($responses)));
  }

  public static function dataProviderOptions(): \Iterator {
    yield 'no source' => [NULL, [DatabaseFetchStore::NONE, DatabaseFetchStore::FTP, DatabaseFetchStore::S3]];
    yield 'url source' => [DatabaseFetchSource::URL, [DatabaseFetchStore::NONE, DatabaseFetchStore::FTP, DatabaseFetchStore::S3]];
    yield 'ftp source' => [DatabaseFetchSource::FTP, [DatabaseFetchStore::NONE, DatabaseFetchStore::S3]];
    yield 's3 source' => [DatabaseFetchSource::S3, [DatabaseFetchStore::NONE, DatabaseFetchStore::FTP]];
  }

}
