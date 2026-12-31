<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use AlexSkrypnyk\File\Replacer\Replacement;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\JsonManipulator;

class Modules extends AbstractHandler {

  /**
   * Modules driven by the development modules provision script.
   *
   * These modules are not installed in production and are deliberately kept out
   * of the exported configuration, so the provision script is the only place
   * that can install them. Adding a module here also requires a fenced
   * 'MODULE_<NAME>' block in the script.
   *
   * The script has operations to perform while any one of these is selected.
   *
   * @var string[]
   */
  protected const DEV_MODULES = ['devel', 'sdc_devel', 'generated_content', 'testmode', 'reroute_email'];

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 260;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): array {
    return [
      'coffee' => '1.33.0',
      'config_split' => '1.33.0',
      'config_update' => '1.33.0',
      'devel' => '1.39.0',
      'diff' => '1.42.0',
      'drupal_helpers' => '1.39.0',
      'entity_usage' => '1.42.0',
      'environment_indicator' => '1.33.0',
      'fast_404' => '1.41.1',
      'field_group' => '1.42.0',
      'generated_content' => '1.39.0',
      'http_response_headers' => '1.42.0',
      'linkit' => '1.42.0',
      'menu_trail_by_path' => '1.42.0',
      'metatag' => '1.42.0',
      'navigation_extra_tools' => '1.40.2',
      'pathauto' => '1.33.0',
      'redirect' => '1.33.0',
      'rename_admin_paths' => '1.42.0',
      'reroute_email' => '1.37.0',
      'robotstxt' => '1.33.0',
      'scheduled_transitions' => '1.42.0',
      'schema_metatag' => '1.42.0',
      'sdc_devel' => '1.39.0',
      'seckit' => '1.33.0',
      'shield' => '1.33.0',
      'stage_file_proxy' => '1.33.0',
      'testmode' => '1.39.0',
      'views_bulk_operations' => '1.42.0',
      'xmlsitemap' => '1.35.3',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Modules';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆, ⬇ and Space bar to select one or more modules.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    return self::getAvailableModules();
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    // Default to all modules selected so that none are removed.
    return array_keys(self::getAvailableModules());
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    if (!$this->isInstalled()) {
      return NULL;
    }

    $composer_file = $this->destinationDir . '/composer.json';
    $discovered_modules = $this->getModulesFromComposerFile($composer_file);

    if ($discovered_modules === NULL) {
      return NULL;
    }

    $available_modules = array_keys(self::getAvailableModules());
    $modules = array_intersect($discovered_modules, $available_modules);

    sort($modules);

    return $modules;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsArray();
    $all_modules = self::getAvailableModules();

    $t = $this->tmpDir;
    $w = $this->webroot;

    $removed_packages = [];

    foreach (array_keys($all_modules) as $module_name) {
      if (!in_array($module_name, $v)) {
        $removed_packages[] = 'drupal/' . $module_name;

        File::remove($t . '/' . $w . '/sites/default/includes/modules/settings.' . $module_name . '.php');

        File::remove($t . '/recipes/' . $module_name);

        foreach (glob($t . '/patches/' . $module_name . '-*.patch') ?: [] as $patch) {
          File::remove($patch);
        }

        File::replaceContentInFile($t . '/scripts/provision-00-enable-demo-modules.sh', Replacement::create('module', function (string $content) use ($module_name): string {
          $pattern = '/^(\s*)(drush\s+pm:install.*\b' . preg_quote($module_name, '/') . '\b.*)$/m';
          $content = preg_replace_callback($pattern, function (array $matches) use ($module_name): string {
            $indent = $matches[1];
            $line = $matches[2];
            $line = preg_replace('/\s+\b' . preg_quote($module_name, '/') . '\b/', '', $line);
            $line = preg_replace('/\s{2,}/', ' ', $line) ?? $line;
            return $indent . $line;
          }, $content);
          return $content ?? '';
        }));

        File::remove($t . '/tests/behat/features/' . $module_name . '.feature');

        $pattern = '/\s*\$config\[\'' . preg_quote($module_name, '/') . '\..*;(\r?\n)?/';
        File::removeLineInFile($t . '/tests/phpunit/Drupal/EnvironmentSettingsTest.php', $pattern);

        File::removeTokenAsync('MODULE_' . strtoupper($module_name));
      }
    }

    if ($removed_packages !== []) {
      JsonManipulator::updateFile($t . '/composer.json', function (JsonManipulator $cj) use ($removed_packages): void {
        foreach ($removed_packages as $removed_package) {
          // Discovery reads both sections, so removal has to cover both.
          $cj->removeSubNode('require', $removed_package);
          $cj->removeSubNode('require-dev', $removed_package);
        }
      });

      $this->removePatches($t . '/composer.json', $removed_packages);
    }

    // The only scenario in the demo pages feature asserts Testmode filtering,
    // so the feature has no purpose without the module. It is not named after
    // the module, so the removal above does not cover it.
    if (!in_array('testmode', $v)) {
      File::remove($t . '/tests/behat/features/pages.feature');
    }

    // The test loads the module's class, so it cannot run without the module.
    if (!in_array('fast_404', $v)) {
      File::remove($t . '/tests/phpunit/Drupal/Fast404ResponseTest.php');
    }

    if (!in_array('xmlsitemap', $v)) {
      File::replaceContentInFile($t . '/.env', '/^(VORTEX_PROVISION_VERIFY_STATUS_REPORT_EXCLUDE=.*?)(?:xmlsitemap_generated,|,?xmlsitemap_generated$)/m', '$1');
    }

    // Without any of the modules it drives, the script has no operations to
    // perform, so it is removed. The script also installs the Storybook module.
    if (count(array_intersect(self::DEV_MODULES, $v)) === 0 && ($this->responses[Storybook::id()] ?? NULL) !== TRUE) {
      File::remove($t . '/scripts/provision-10-enable-dev-modules.sh');
    }

    if (count($v) === 0) {
      File::removeTokenAsync('MODULE');
    }
  }

  /**
   * Get the full list of available Drupal contributed modules.
   *
   * This list excludes Drupal core modules and service modules.
   *
   * @return array<string, string>
   *   Array of module machine names as keys and labels as values.
   */
  public static function getAvailableModules(): array {
    return [
      'coffee' => 'Coffee',
      'config_split' => 'Config split',
      'config_update' => 'Config update',
      'devel' => 'Devel',
      'diff' => 'Diff',
      'drupal_helpers' => 'Drupal helpers',
      'entity_usage' => 'Entity usage',
      'environment_indicator' => 'Environment indicator',
      'fast_404' => 'Fast 404',
      'field_group' => 'Field group',
      'generated_content' => 'Generated content',
      'http_response_headers' => 'HTTP response headers',
      'linkit' => 'Linkit',
      'menu_trail_by_path' => 'Menu trail by path',
      'metatag' => 'Metatag',
      'navigation_extra_tools' => 'Navigation extra tools',
      'pathauto' => 'Pathauto',
      'redirect' => 'Redirect',
      'rename_admin_paths' => 'Rename admin paths',
      'reroute_email' => 'Reroute email',
      'robotstxt' => 'Robots.txt',
      'scheduled_transitions' => 'Scheduled transitions',
      'schema_metatag' => 'Schema.org Metatag',
      'sdc_devel' => 'SDC Devel',
      'seckit' => 'Seckit',
      'shield' => 'Shield',
      'stage_file_proxy' => 'Stage file proxy',
      'testmode' => 'Testmode',
      'views_bulk_operations' => 'Views bulk operations',
      'xmlsitemap' => 'XML Sitemap',
    ];
  }

  /**
   * Extract Drupal contributed module names from a composer.json file.
   *
   * @param string $composer_file
   *   Path to the composer.json file.
   *
   * @return array|null
   *   Array of module machine names (without drupal/ prefix), or NULL on error.
   */
  protected function getModulesFromComposerFile(string $composer_file): ?array {
    if (!File::isReadable($composer_file)) {
      return NULL;
    }

    $cj = JsonManipulator::fromFile($composer_file);

    if (!$cj instanceof JsonManipulator) {
      return NULL;
    }

    $require = $cj->getProperty('require');

    if (!is_array($require)) {
      return NULL;
    }

    $packages = array_keys($require);

    // Dev-only modules are declared in require-dev.
    $require_dev = $cj->getProperty('require-dev');
    if (is_array($require_dev)) {
      $packages = array_merge($packages, array_keys($require_dev));
    }

    $modules = [];
    foreach ($packages as $package) {
      if (str_starts_with((string) $package, 'drupal/') && !str_starts_with((string) $package, 'drupal/core-')) {
        // Extract module name (remove drupal/ prefix).
        $module_name = substr((string) $package, 7);
        $modules[] = $module_name;
      }
    }

    return $modules;
  }

}
