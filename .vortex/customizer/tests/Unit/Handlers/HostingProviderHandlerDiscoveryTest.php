<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexCustomizer\Prompts\Handlers\DeployTypes;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Webroot;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use DrevOps\VortexCustomizer\Tests\Support\Key;

#[CoversClass(HostingProvider::class)]
class HostingProviderHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    yield 'hosting provider - prompt' => [
      [HostingProvider::id() => Key::ENTER],
      [HostingProvider::id() => HostingProvider::NONE] + $expected_defaults,
    ];
    yield 'hosting provider - discovery - Acquia' => [
      [],
      [
        HostingProvider::id() => HostingProvider::ACQUIA,
        HostingProjectName::id() => 'myproject',
        Webroot::id() => Webroot::DOCROOT,
        DeployTypes::id() => [DeployTypes::ARTIFACT],
        DatabaseFetchSource::id() => DatabaseFetchSource::ACQUIA,
      ] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/hooks/somehook');
      },
    ];
    yield 'hosting provider - discovery - Acquia from env' => [
      [],
      [
        HostingProvider::id() => HostingProvider::ACQUIA,
        HostingProjectName::id() => 'myproject',
        Webroot::id() => Webroot::DOCROOT,
        DeployTypes::id() => [DeployTypes::ARTIFACT],
        DatabaseFetchSource::id() => DatabaseFetchSource::ACQUIA,
      ] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubDotenvValue('VORTEX_FETCH_DB_SOURCE', DatabaseFetchSource::ACQUIA);
      },
    ];
    yield 'hosting provider - discovery - Lagoon' => [
      [],
      [
        HostingProvider::id() => HostingProvider::LAGOON,
        HostingProjectName::id() => 'myproject',
        DeployTypes::id() => [DeployTypes::LAGOON],
        DatabaseFetchSource::id() => DatabaseFetchSource::LAGOON,
      ] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
      },
    ];
    yield 'hosting provider - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // No hooks, .lagoon.yml, or ACQUIA env var - fall back to default.
      },
    ];
  }

}
