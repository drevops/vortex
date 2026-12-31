<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\Tui;

class CustomModules extends AbstractHandler {

  const BASE = 'base';

  const DEMO = 'demo';

  const NEWRELIC = 'newrelic';

  const SEARCH = 'search';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 320;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): array {
    return [
      self::BASE => '1.36.1',
      self::SEARCH => '1.36.1',
      self::NEWRELIC => '1.42.0',
      self::DEMO => '1.36.1',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Custom modules';
  }

  /**
   * {@inheritdoc}
   */
  public static function description(array $responses): ?string {
    $base = Tui::bold('Base');
    $demo = Tui::bold('Demo');
    $newrelic = Tui::bold('New Relic');
    $search = Tui::bold('Search');

    return <<<DOC
Select which custom modules to include in your project:

    ○ {$base}
      Starter module with deploy hooks and test scaffolding for
      Unit, Kernel, Functional, and FunctionalJavascript tests.

    ○ {$search}
      Custom Solr search integration module. Requires the Solr
      service to be selected.

    ○ {$newrelic}
      Adds New Relic browser monitoring scripts to pages. Does nothing
      when the New Relic PHP extension is not loaded.

    ○ {$demo}
      Demonstrates how Vortex tooling works: includes a counter
      block with CSS/JS, PHPUnit example tests across all test
      types, and a Behat feature. Safe to remove on real projects.
DOC;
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
    return [
      self::BASE => 'Base - starter module with utilities and test scaffolding',
      self::SEARCH => 'Search - custom Solr search integration',
      self::NEWRELIC => 'New Relic - browser monitoring scripts',
      self::DEMO => 'Demo - counter block and example tests to demonstrate tooling',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return [self::BASE, self::SEARCH, self::NEWRELIC, self::DEMO];
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    if (!$this->isInstalled()) {
      return NULL;
    }

    $prefix = $this->discoverModulePrefix();

    if ($prefix === NULL) {
      return NULL;
    }

    $modules = [];

    $module_dir = $this->destinationDir . '/' . $this->webroot . '/modules/custom';

    if (File::isDir($module_dir . '/' . $prefix . '_base')) {
      $modules[] = self::BASE;
    }

    if (File::isDir($module_dir . '/' . $prefix . '_demo')) {
      $modules[] = self::DEMO;
    }

    if (File::isDir($module_dir . '/' . $prefix . '_newrelic')) {
      $modules[] = self::NEWRELIC;
    }

    if (File::isDir($module_dir . '/' . $prefix . '_search')) {
      $modules[] = self::SEARCH;
    }

    sort($modules);

    return $modules;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsArray();
    $t = $this->tmpDir;
    $w = $this->webroot;

    // The search module cannot function without Solr, so remove it from the
    // selection when the Solr service was not selected.
    if (in_array(self::SEARCH, $v) && isset($this->responses[Services::id()])) {
      $services = $this->responses[Services::id()];
      if (is_array($services) && !in_array(Services::SOLR, $services)) {
        $v = array_values(array_diff($v, [self::SEARCH]));
      }
    }

    if (!in_array(self::BASE, $v)) {
      File::removeTokenAsync('CUSTOM_MODULE_BASE');

      $locations = [
        $t . sprintf('/%s/modules/custom/*_base', $w),
        $t . sprintf('/%s/sites/all/modules/custom/*_base', $w),
        $t . sprintf('/%s/profiles/*/modules/*_base', $w),
        $t . sprintf('/%s/profiles/*/modules/custom/*_base', $w),
        $t . sprintf('/%s/profiles/custom/*/modules/*_base', $w),
        $t . sprintf('/%s/profiles/custom/*/modules/custom/*_base', $w),
      ];

      $path = File::findMatchingPath($locations);
      if ($path) {
        File::remove($path);
      }
    }

    if (!in_array(self::DEMO, $v)) {
      File::removeTokenAsync('CUSTOM_MODULE_DEMO');

      $locations = [
        $t . sprintf('/%s/modules/custom/*_demo', $w),
        $t . sprintf('/%s/sites/all/modules/custom/*_demo', $w),
        $t . sprintf('/%s/profiles/*/modules/*_demo', $w),
        $t . sprintf('/%s/profiles/*/modules/custom/*_demo', $w),
        $t . sprintf('/%s/profiles/custom/*/modules/*_demo', $w),
        $t . sprintf('/%s/profiles/custom/*/modules/custom/*_demo', $w),
      ];

      $path = File::findMatchingPath($locations);
      if ($path) {
        File::remove($path);
      }

      self::removeDemoBehatFeatures($t);
    }

    if (!in_array(self::NEWRELIC, $v)) {
      File::removeTokenAsync('CUSTOM_MODULE_NEWRELIC');

      $locations = [
        $t . sprintf('/%s/modules/custom/*_newrelic', $w),
        $t . sprintf('/%s/sites/all/modules/custom/*_newrelic', $w),
        $t . sprintf('/%s/profiles/*/modules/*_newrelic', $w),
        $t . sprintf('/%s/profiles/*/modules/custom/*_newrelic', $w),
        $t . sprintf('/%s/profiles/custom/*/modules/*_newrelic', $w),
        $t . sprintf('/%s/profiles/custom/*/modules/custom/*_newrelic', $w),
      ];

      $path = File::findMatchingPath($locations);
      if ($path) {
        File::remove($path);
      }
    }

    if (!in_array(self::SEARCH, $v)) {
      File::removeTokenAsync('CUSTOM_MODULE_SEARCH');

      $locations = [
        $t . sprintf('/%s/modules/custom/*_search', $w),
        $t . sprintf('/%s/sites/all/modules/custom/*_search', $w),
        $t . sprintf('/%s/profiles/*/modules/*_search', $w),
        $t . sprintf('/%s/profiles/*/modules/custom/*_search', $w),
        $t . sprintf('/%s/profiles/custom/*/modules/*_search', $w),
        $t . sprintf('/%s/profiles/custom/*/modules/custom/*_search', $w),
      ];

      $path = File::findMatchingPath($locations);
      if ($path) {
        File::remove($path);
      }

      if ($this->isTemplateNewerThan('1.42.0')) {
        File::remove($t . '/tests/behat/features/search.feature');
      }
    }

    // The 'page' content model is shared: the demo module attaches behavior to
    // the content type and the search tests index content of that type. It is
    // only removed once neither of them remains.
    if (!in_array(self::DEMO, $v) && !in_array(self::SEARCH, $v)) {
      File::removeTokenAsync('CONTENT_MODEL');
      File::remove($t . '/recipes/page');
    }
  }

  /**
   * Discover the module prefix from the existing codebase.
   *
   * @return string|null
   *   The discovered module prefix, or NULL if not found.
   */
  protected function discoverModulePrefix(): ?string {
    $locations = [
      $this->destinationDir . sprintf('/%s/modules/custom/*_base', $this->webroot),
      $this->destinationDir . sprintf('/%s/modules/custom/*_core', $this->webroot),
      $this->destinationDir . sprintf('/%s/sites/all/modules/custom/*_base', $this->webroot),
      $this->destinationDir . sprintf('/%s/sites/all/modules/custom/*_core', $this->webroot),
    ];

    return ModulePrefix::resolveFromLocations($locations);
  }

  /**
   * Remove Behat feature files tagged with @demo.
   *
   * Removes every file in the Behat features directory that contains
   * the @demo tag anywhere in its contents.
   *
   * @param string $dir
   *   The base directory to search in.
   */
  protected static function removeDemoBehatFeatures(string $dir): void {
    $features_dir = $dir . '/tests/behat/features';

    if (!File::isDir($features_dir)) {
      return;
    }

    $files = File::findContainingInDir($features_dir, '@demo');

    foreach ($files as $file) {
      File::remove($file);
    }
  }

}
