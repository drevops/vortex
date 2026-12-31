<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\Gitleaks;
use DrevOps\VortexInstaller\Prompts\Handlers\Modules;
use DrevOps\VortexInstaller\Prompts\Handlers\Tools;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Modules::class)]
class ModulesHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'modules - prompt' => [
      [Modules::id() => self::KEY_ENTER],
      [Modules::id() => array_keys(Modules::getAvailableModules())] + $expected_defaults,
    ];
    yield 'modules - discovery - some modules' => [
      [],
      [Modules::id() => ['config_split', 'pathauto', 'shield']] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubComposerJsonDependencies([
          'drupal/config_split' => '^2.0.2',
          'drupal/pathauto' => '^1.14',
          'drupal/shield' => '^1.8',
        ]);
      },
    ];
    yield 'modules - discovery - all modules' => [
      [],
      [Modules::id() => array_keys(Modules::getAvailableModules())] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubComposerJsonDependencies([
          'drupal/coffee' => '^2.0.1',
          'drupal/config_split' => '^2.0.2',
          'drupal/config_update' => '^2@alpha',
          'drupal/devel' => '^5.5',
          'drupal/diff' => '^2.1.1',
          'drupal/drupal_helpers' => '^2.0.1',
          'drupal/entity_usage' => '^5.0.1',
          'drupal/environment_indicator' => '^4.0.25',
          'drupal/fast_404' => '^3.7',
          'drupal/field_group' => '^4.0.0',
          'drupal/generated_content' => '^2.0.1',
          'drupal/http_response_headers' => '^3.0.10',
          'drupal/linkit' => '^7.0.18',
          'drupal/menu_trail_by_path' => '^2.2.0',
          'drupal/metatag' => '^2.2.6',
          'drupal/navigation_extra_tools' => '^1.3.2',
          'drupal/pathauto' => '^1.14',
          'drupal/redirect' => '^1.12',
          'drupal/rename_admin_paths' => '^3.1',
          'drupal/reroute_email' => '^2.3@RC',
          'drupal/robotstxt' => '^1.6',
          'drupal/scheduled_transitions' => '^2.8.4',
          'drupal/schema_metatag' => '^3.1.0',
          'drupal/seckit' => '^2.0.3',
          'drupal/shield' => '^1.8',
          'drupal/stage_file_proxy' => '^3.1.6',
          'drupal/testmode' => '^2.7.1',
          'drupal/views_bulk_operations' => '^4.4.9',
          'drupal/xmlsitemap' => '^2.0',
        ]);
        // Stub a module in require-dev to verify discovery reads both
        // require and require-dev.
        $test->stubComposerJsonDependencies(['drupal/sdc_devel' => '^1.0'], TRUE);
      },
    ];
    yield 'modules - update - new modules join the existing ones' => [
      [],
      [
        Modules::id() => [
          'diff',
          'entity_usage',
          'field_group',
          'http_response_headers',
          'linkit',
          'menu_trail_by_path',
          'metatag',
          'pathauto',
          'rename_admin_paths',
          'scheduled_transitions',
          'schema_metatag',
          'views_bulk_operations',
        ],
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config, '1.42.0');
        // The project has already added one of the new modules on its own.
        $test->stubComposerJsonDependencies(['drupal/pathauto' => '^1.14', 'drupal/linkit' => '^7.0.18']);
      },
    ];
    yield 'modules - update - CalVer badge' => [
      [],
      [
        // The development tools and the yes/no prompts added after 1.33 are
        // new to the project too.
        Tools::id() => [Tools::DCLINT, Tools::ESLINT, Tools::HADOLINT, Tools::JEST, Tools::STYLELINT, Tools::TWIG_CS_FIXER],
        Gitleaks::id() => TRUE,
        Modules::id() => array_keys(Modules::getAvailableModules()),
      ] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        // Published as 1.33.0, after which every module option was added.
        $test->stubVortexProject($config, '25.10.0');
        $test->stubComposerJsonDependencies(['drupal/coffee' => '^2.0.1', 'drupal/config_split' => '^2.0.2']);
      },
    ];
    yield 'modules - discovery - none' => [
      [],
      [Modules::id() => []] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubComposerJsonDependencies([
          'drupal/core-recommended' => '~11.2.5',
        ]);
      },
    ];
    yield 'modules - discovery - filters out core packages' => [
      [],
      [Modules::id() => ['navigation_extra_tools', 'pathauto']] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubComposerJsonDependencies([
          'drupal/core-recommended' => '~11.2.5',
          'drupal/core-composer-scaffold' => '~11.2.5',
          'drupal/core-dev' => '~11.2.5',
          'drupal/navigation_extra_tools' => '^1.3.2',
          'drupal/pathauto' => '^1.14',
        ]);
      },
    ];
    yield 'modules - discovery - filters out service modules' => [
      [],
      [Modules::id() => ['navigation_extra_tools', 'pathauto']] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubComposerJsonDependencies([
          'drupal/navigation_extra_tools' => '^1.3.2',
          'drupal/clamav' => '^2.1',
          'drupal/pathauto' => '^1.14',
          'drupal/redis' => '^1.10',
          'drupal/search_api' => '^1.40',
          'drupal/search_api_solr' => '^4.3.10',
        ]);
      },
    ];
    yield 'modules - discovery - invalid composer.json' => [
      [],
      $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        // Invalid JSON causes discovery to fail and fall back to defaults.
        File::dump(static::$sut . '/composer.json', 'invalid json content');
      },
    ];
    yield 'modules - discovery - non-Vortex project' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubComposerJsonDependencies([
          'drupal/navigation_extra_tools' => '^1.3.2',
          'drupal/pathauto' => '^1.14',
        ]);
      },
    ];
    yield 'modules - discovery - non-Vortex project, invalid composer.json' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        // Invalid JSON causes discovery to fail and fall back to defaults.
        File::dump(static::$sut . '/composer.json', 'invalid json content');
      },
    ];
  }

}
