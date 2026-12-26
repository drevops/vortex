<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\Services;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\Yaml;
use PHPUnit\Framework\Attributes\CoversClass;
use DrevOps\VortexCustomizer\Tests\Support\Key;

#[CoversClass(Services::class)]
class ServicesHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'services - prompt' => [
      [Services::id() => Key::ENTER],
      [Services::id() => [Services::CLAMAV, Services::REDIS, Services::SOLR]] + $expected_defaults,
    ];
    yield 'services - discovery - solr' => [
      [],
      [Services::id() => [Services::SOLR]] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/docker-compose.yml', Yaml::dump(['services' => ['search' => []]]));
      },
    ];
    yield 'services - discovery - redis' => [
      [],
      [Services::id() => [Services::REDIS]] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/docker-compose.yml', Yaml::dump(['services' => ['cache' => []]]));
      },
    ];
    yield 'services - discovery - clamav' => [
      [],
      [Services::id() => [Services::CLAMAV]] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/docker-compose.yml', Yaml::dump(['services' => ['antivirus' => []]]));
      },
    ];
    yield 'services - discovery - dbui' => [
      [],
      [Services::id() => [Services::DBUI]] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/docker-compose.yml', Yaml::dump(['services' => ['dbui' => []]]));
      },
    ];
    yield 'services - discovery - all' => [
      [],
      [
        Services::id() => [Services::CLAMAV, Services::DBUI, Services::REDIS, Services::SOLR],
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/docker-compose.yml', Yaml::dump(['services' => ['antivirus' => [], 'cache' => [], 'dbui' => [], 'search' => []]]));
      },
    ];
    yield 'services - discovery - none' => [
      [],
      [Services::id() => []] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/docker-compose.yml', Yaml::dump(['services' => ['other_service' => []]]));
      },
    ];
    yield 'services - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // Invalid YAML causes discovery to fail and fall back to defaults.
        File::dump(static::$sut . '/docker-compose.yml', <<<'YAML'
- !text |
  first line
YAML
        );
      },
    ];
    yield 'services - discovery - non-Vortex project' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/docker-compose.yml', Yaml::dump(['services' => ['cache' => [], 'antivirus' => [], 'search' => []]]));
      },
    ];
  }

}
