<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchStore;
use DrevOps\VortexCustomizer\Prompts\Handlers\DeployTypes;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use DrevOps\VortexCustomizer\Tests\Support\Key;

#[CoversClass(DatabaseFetchSource::class)]
class DatabaseFetchSourceHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    yield 'database fetch source - prompt' => [
      [DatabaseFetchSource::id() => Key::ENTER],
      [DatabaseFetchSource::id() => DatabaseFetchSource::URL] + $expected_defaults,
    ];
    yield 'database fetch source - discovery' => [
      [],
      [DatabaseFetchSource::id() => DatabaseFetchSource::FTP] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_DB_ORIGIN', DatabaseFetchSource::FTP);
      },
    ];
    yield 'database fetch source - discovery - s3' => [
      [],
      [DatabaseFetchSource::id() => DatabaseFetchSource::S3] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_DB_ORIGIN', DatabaseFetchSource::S3);
      },
    ];
    yield 'database fetch source - discovery - hosting' => [
      [],
      [
        HostingProvider::id() => HostingProvider::LAGOON,
        HostingProjectName::id() => 'myproject',
        DeployTypes::id() => [DeployTypes::LAGOON],
        DatabaseFetchSource::id() => DatabaseFetchSource::LAGOON,
        DatabaseFetchStore::id() => DatabaseFetchStore::S3,
      ] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // The place is a depot, and the origin is empty, so the database comes
        // from the hosting.
        file_put_contents(static::$sut . '/.env', "VORTEX_HOSTING=lagoon\nVORTEX_DB_ORIGIN=\nVORTEX_DB_DEPOT=s3\nVORTEX_DB_PULL_FROM=depot\n");
      },
    ];
    yield 'database fetch source - discovery - none' => [
      [],
      [DatabaseFetchSource::id() => DatabaseFetchSource::NONE, DatabaseFetchStore::id() => NULL] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        file_put_contents(static::$sut . '/.env', "VORTEX_DB_ORIGIN=\nVORTEX_DB_PULL_FROM=\n");
      },
    ];
    yield 'database fetch source - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_DB_ORIGIN', 'invalid_source');
      },
    ];
  }

}
