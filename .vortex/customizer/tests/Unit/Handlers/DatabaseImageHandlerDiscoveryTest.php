<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchStore;
use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseImage;
use DrevOps\VortexCustomizer\Utils\Config;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DatabaseImage::class)]
class DatabaseImageHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    yield 'database image - prompt' => [
      [
        DatabaseFetchSource::id() => DatabaseFetchSource::CONTAINER_REGISTRY,
        DatabaseImage::id() => 'myregistry/myimage:mytag',
      ],
      [DatabaseFetchSource::id() => DatabaseFetchSource::CONTAINER_REGISTRY, DatabaseImage::id() => 'myregistry/myimage:mytag', DatabaseFetchStore::id() => NULL] + $expected_defaults,
    ];
    yield 'database image - invalid' => [
      [
        DatabaseFetchSource::id() => DatabaseFetchSource::CONTAINER_REGISTRY,
        DatabaseImage::id() => 'myregistry:myimage:mytag',
      ],
      'Please enter a valid container image name with an optional tag.',
    ];
    yield 'database image - invalid - capitalization' => [
      [
        DatabaseFetchSource::id() => DatabaseFetchSource::CONTAINER_REGISTRY,
        DatabaseImage::id() => 'MyRegistry/MyImage:mytag',
      ],
      'Please enter a valid container image name with an optional tag.',
    ];
    yield 'database image - discovery' => [
      [
        DatabaseFetchSource::id() => DatabaseFetchSource::CONTAINER_REGISTRY,
      ],
      [
        DatabaseFetchSource::id() => DatabaseFetchSource::CONTAINER_REGISTRY,
        DatabaseImage::id() => 'discovered_owner/discovered_image:tag',
        DatabaseFetchStore::id() => NULL,
      ] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubDotenvValue('VORTEX_DB_IMAGE', 'discovered_owner/discovered_image:tag');
      },
    ];
  }

}
