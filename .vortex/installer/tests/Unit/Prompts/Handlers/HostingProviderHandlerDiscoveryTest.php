<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexInstaller\Prompts\Handlers\DeployTypes;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\Services;
use DrevOps\VortexInstaller\Prompts\Handlers\Tools;
use DrevOps\VortexInstaller\Prompts\Handlers\Webroot;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(HostingProvider::class)]
class HostingProviderHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    yield 'hosting provider - prompt' => [
      [HostingProvider::id() => self::KEY_ENTER],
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
      [HostingProvider::id() => self::KEY_ENTER . self::KEY_ENTER],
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
    yield 'hosting provider - discovery - Quant Hosting' => [
      [],
      [HostingProvider::id() => HostingProvider::QUANT_HOSTING] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/docker-compose.yml', 'x-quant-labels:');
      },
    ];
    yield 'hosting provider - discovery - Quant Hosting forces web root' => [
      [],
      [
        HostingProvider::id() => HostingProvider::QUANT_HOSTING,
        Webroot::id() => Webroot::WEB,
      ] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/docker-compose.yml', 'x-quant-labels:');
        $test->stubDotenvValue('WEBROOT', 'src');
      },
    ];
    yield 'hosting provider - discovery - Quant Hosting reads the application directory' => [
      [],
      [
        HostingProvider::id() => HostingProvider::QUANT_HOSTING,
        Webroot::id() => Webroot::WEB,
        Tools::id() => [Tools::BEHAT, Tools::DCLINT, Tools::ESLINT, Tools::JEST, Tools::PHPCS, Tools::PHPSTAN, Tools::PHPUNIT, Tools::RECTOR, Tools::STYLELINT, Tools::TWIG_CS_FIXER],
        // The stub of the Compose file has no services.
        Services::id() => [],
      ] + static::getExpectedInstalled(),
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/docker-compose.yml', 'x-quant-labels:');
        File::dump(static::$sut . '/.dclintrc');
        // The files of the application are in its own directory.
        $dependencies = [
          'squizlabs/php_codesniffer' => '*',
          'phpstan/phpstan' => '*',
          'rector/rector' => '*',
          'phpunit/phpunit' => '*',
          'behat/behat' => '*',
          'vincentlanglet/twig-cs-fixer' => '*',
        ];
        File::dump(static::$sut . '/src/composer.json', (string) json_encode(['require-dev' => $dependencies], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        File::dump(static::$sut . '/src/package.json', (string) json_encode(['devDependencies' => ['eslint' => '*', 'jest' => '*', 'stylelint' => '*']], JSON_PRETTY_PRINT));
      },
    ];
    yield 'hosting provider - discovery - Lagoon wins over Quant Hosting' => [
      [HostingProvider::id() => self::KEY_ENTER . self::KEY_ENTER],
      [
        HostingProvider::id() => HostingProvider::LAGOON,
        HostingProjectName::id() => 'myproject',
        DeployTypes::id() => [DeployTypes::LAGOON],
        DatabaseFetchSource::id() => DatabaseFetchSource::LAGOON,
      ] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.lagoon.yml');
        File::dump(static::$sut . '/docker-compose.yml', 'x-quant-labels:');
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
