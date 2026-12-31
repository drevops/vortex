<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Command\InstallCommand;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\Migration;
use DrevOps\VortexInstaller\Prompts\Handlers\ReleaseFlow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

#[CoversClass(ReleaseFlow::class)]
class ReleaseFlowHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'release_flow_direct' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
          $test->prompts[ReleaseFlow::id()] = ReleaseFlow::DIRECT;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertDirectoryDoesNotExist(static::$sut . '/config/uat');
          $test->assertDirectoryNotContainsWord(static::$sut, 'uat', ['logo.png']);
          $test->assertDirectoryNotContainsString(static::$sut, 'ENVIRONMENT_UAT');
      }),
    ];
    yield 'release_flow_direct_acquia' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::ACQUIA;
          $test->prompts[ReleaseFlow::id()] = ReleaseFlow::DIRECT;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertDirectoryDoesNotExist(static::$sut . '/config/uat');
          $test->assertDirectoryNotContainsWord(static::$sut, 'uat', ['logo.png']);
          $test->assertDirectoryNotContainsString(static::$sut, 'ENVIRONMENT_UAT');
      }),
    ];
    yield 'release_flow_promoted' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::LAGOON;
          $test->prompts[ReleaseFlow::id()] = ReleaseFlow::PROMOTED;
          $test->prompts[Migration::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_LAGOON_PRODUCTION_BRANCH=production');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB_ENVIRONMENT=production');
          $test->assertFileContainsString(static::$sut . '/.env', 'VORTEX_FETCH_DB2_ENVIRONMENT=production');
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', "  # Production environment.\n  production:");
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', "  # UAT environment.\n  main:");
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', '${VORTEX_LAGOON_PRODUCTION_BRANCH:-production}');
          $test->assertFileContainsString(static::$sut . '/.lagoon.yml', 'Running in UAT environment.');
          $test->assertDirectoryExists(static::$sut . '/config/uat');
          $test->assertFileContainsString(static::$sut . '/web/sites/default/includes/modules/settings.config_split.php', 'config_split.config_split.uat');
          $test->assertFileContainsString(static::$sut . '/web/sites/default/settings.php', "define('ENVIRONMENT_UAT', 'uat');");
          $test->assertFileContainsString(static::$sut . '/web/sites/default/includes/modules/settings.environment_indicator.php', 'ENVIRONMENT_UAT');
          $test->assertFileContainsString(static::$sut . '/web/sites/default/includes/modules/settings.reroute_email.php', 'ENVIRONMENT_UAT');
          $test->assertFileContainsString(static::$sut . '/web/sites/default/includes/modules/settings.system.php', 'ENVIRONMENT_UAT');
          $test->assertFileContainsString(static::$sut . '/web/sites/default/includes/providers/settings.lagoon.php', 'ENVIRONMENT_UAT');
          $test->assertFileContainsString(static::$sut . '/tests/phpunit/Drupal/EnvironmentSettingsTest.php', 'testEnvironmentLagoonUat');
          $test->assertFileContainsString(static::$sut . '/tests/phpunit/Drupal/SettingsTestCase.php', 'ENVIRONMENT_UAT');
          $test->assertFileContainsString(static::$sut . '/tests/phpunit/Drupal/SwitchableSettingsTest.php', 'ENVIRONMENT_UAT');
      }),
    ];
    yield 'release_flow_promoted_acquia' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[HostingProvider::id()] = HostingProvider::ACQUIA;
          $test->prompts[ReleaseFlow::id()] = ReleaseFlow::PROMOTED;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileNotContainsString(static::$sut . '/.env', 'VORTEX_LAGOON_PRODUCTION_BRANCH');
          $test->assertDirectoryExists(static::$sut . '/config/uat');
          $test->assertFileContainsString(static::$sut . '/docroot/sites/default/includes/modules/settings.config_split.php', 'config_split.config_split.uat');
          $test->assertFileContainsString(static::$sut . '/docs/releasing.md', 'production` branch matches');
      }),
    ];
  }

  /**
   * Test the environment type of Acquia environments named 'uat'.
   */
  #[DataProvider('dataProviderAcquiaUatEnvironment')]
  #[RunInSeparateProcess]
  public function testAcquiaUatEnvironment(string $flow, string $acquia_environment, string $expected): void {
    $this->runNonInteractiveInstall(options: [
      InstallCommand::OPTION_PROMPTS => json_encode([
        HostingProvider::id() => HostingProvider::ACQUIA,
        ReleaseFlow::id() => $flow,
      ]),
    ]);

    foreach (['dev', 'stage', 'uat', 'prod'] as $name) {
      define('ENVIRONMENT_' . strtoupper($name), $name);
    }

    putenv('AH_SITE_GROUP');
    putenv('AH_SITE_ENVIRONMENT=' . $acquia_environment);

    $settings = $this->loadSettings(static::$sut . '/docroot/sites/default/includes/providers/settings.acquia.php');

    $this->assertSame($expected, $settings['environment'] ?? NULL);
  }

  public static function dataProviderAcquiaUatEnvironment(): \Iterator {
    yield 'direct, uat' => [ReleaseFlow::DIRECT, 'uat', 'dev'];
    yield 'direct, uat2' => [ReleaseFlow::DIRECT, 'uat2', 'dev'];
    yield 'promoted, uat' => [ReleaseFlow::PROMOTED, 'uat', 'uat'];
    yield 'promoted, uat2' => [ReleaseFlow::PROMOTED, 'uat2', 'uat'];
  }

  /**
   * Load the settings that a settings file sets.
   *
   * @param string $file
   *   Path to the settings file.
   *
   * @return array<string, mixed>
   *   The settings.
   */
  protected function loadSettings(string $file): array {
    $settings = [];
    require $file;

    return $settings;
  }

}
