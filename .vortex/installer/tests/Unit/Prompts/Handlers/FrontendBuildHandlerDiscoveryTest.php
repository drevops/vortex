<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\FrontendBuild;
use DrevOps\VortexInstaller\Prompts\Handlers\Gitleaks;
use DrevOps\VortexInstaller\Prompts\Handlers\Storybook;
use DrevOps\VortexInstaller\Prompts\Handlers\Theme;
use DrevOps\VortexInstaller\Prompts\Handlers\Tools;
use DrevOps\VortexInstaller\Utils\Config;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(FrontendBuild::class)]
class FrontendBuildHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();

    // Core themes have no front-end build, so FrontendBuild is skipped and
    // resolves to null.
    $expected_defaults_core = $expected_defaults;
    $expected_defaults_core[FrontendBuild::id()] = NULL;
    $expected_defaults_core[Storybook::id()] = NULL;

    yield 'frontend build - prompt' => [
      [FrontendBuild::id() => self::KEY_ENTER],
      [FrontendBuild::id() => TRUE] + $expected_defaults,
    ];
    yield 'frontend build - not shown for core theme' => [
      [Theme::id() => self::KEY_DOWN . self::KEY_ENTER],
      [Theme::id() => Theme::OLIVERO] + $expected_defaults_core,
    ];
    yield 'frontend build - discovery - build in container' => [
      [],
      [Theme::id() => 'discovered_project', FrontendBuild::id() => TRUE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('DRUPAL_THEME', 'discovered_project');
        $test->stubDotenvValue('VORTEX_FRONTEND_BUILD_SKIP', '0');
      },
    ];
    yield 'frontend build - discovery - skip' => [
      [],
      [Theme::id() => 'discovered_project', FrontendBuild::id() => FALSE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('DRUPAL_THEME', 'discovered_project');
        $test->stubDotenvValue('VORTEX_FRONTEND_BUILD_SKIP', '1');
      },
    ];
    yield 'frontend build - update - opt-out made before the prompt existed' => [
      [],
      [
        Theme::id() => 'discovered_project',
        FrontendBuild::id() => FALSE,
        Tools::id() => [Tools::DCLINT, Tools::HADOLINT, Tools::TWIG_CS_FIXER],
        Gitleaks::id() => TRUE,
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config, '1.39.0');
        $test->stubDotenvValue('DRUPAL_THEME', 'discovered_project');
        $test->stubDotenvValue('VORTEX_FRONTEND_BUILD_SKIP', '1');
      },
    ];
    yield 'frontend build - discovery - default when absent' => [
      [],
      [Theme::id() => 'discovered_project', FrontendBuild::id() => TRUE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('DRUPAL_THEME', 'discovered_project');
      },
    ];
  }

}
