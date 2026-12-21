<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\Modules;
use DrevOps\VortexInstaller\Prompts\Handlers\Storybook;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Modules::class)]
class ModulesHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'modules_no_coffee' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('coffee');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('coffee')),
    ];
    yield 'modules_no_config_split' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('config_split');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('config_split')),
    ];
    yield 'modules_no_config_update' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('config_update');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('config_update')),
    ];
    yield 'modules_no_devel' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('devel');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('drupal/devel')),
    ];
    yield 'modules_no_diff' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('diff');
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains('drupal/diff');
        $test->assertFileNotContainsString(static::$sut . '/scripts/provision-00-enable-demo-modules.sh', ' diff ');
      }),
    ];
    yield 'modules_no_drupal_helpers' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('drupal_helpers');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('drupal/drupal_helpers')),
    ];
    yield 'modules_no_entity_usage' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('entity_usage');
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains('entity_usage');
        $test->assertFileDoesNotExist(static::$sut . '/patches/entity_usage-site-domains-null-base-url.patch');
        $test->assertFileContainsString(static::$sut . '/composer.json', '"patches": {' . "\n" . '            "druidfi/drush-gdpr-dumper": {');
        $test->assertFileContainsString(static::$sut . '/composer.json', '"web/core": [' . "\n");
      }),
    ];
    yield 'modules_no_environment_indicator' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('environment_indicator');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('environment_indicator')),
    ];
    yield 'modules_no_fast_404' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('fast_404');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('fast_404')),
    ];
    yield 'modules_no_field_group' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('field_group');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('field_group')),
    ];
    yield 'modules_no_generated_content' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('generated_content');
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains('drupal/generated_content');
        // The script still installs the development modules, so it survives
        // with only its content generation removed.
        $test->assertFileExists(static::$sut . '/scripts/provision-10-enable-dev-modules.sh');
        $test->assertFileNotContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'GENERATED_CONTENT_CREATE');
      }),
    ];
    yield 'modules_no_gin' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('gin');
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains('drupal/gin');
        $test->assertFileNotContainsString(static::$sut . '/scripts/provision-00-enable-demo-modules.sh', 'theme:install gin');
        $test->assertFileNotContainsString(static::$sut . '/scripts/provision-00-enable-demo-modules.sh', 'system.theme admin gin');
      }),
    ];
    yield 'modules_no_http_response_headers' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('http_response_headers');
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains('http_response_headers');
        $test->assertDirectoryDoesNotExist(static::$sut . '/recipes/http_response_headers');
        $test->assertFileNotContainsString(static::$sut . '/scripts/provision-00-enable-demo-modules.sh', 'HTTP response headers');
      }),
    ];
    yield 'modules_no_linkit' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('linkit');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('linkit')),
    ];
    yield 'modules_no_menu_trail_by_path' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('menu_trail_by_path');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('menu_trail_by_path')),
    ];
    yield 'modules_no_metatag' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('metatag');
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        // Schema.org Metatag remains selected and its name contains the
        // module name, so the assertions target the package and the install.
        $test->assertSutNotContains('drupal/metatag');
        $test->assertFileNotContainsString(static::$sut . '/scripts/provision-00-enable-demo-modules.sh', ' metatag ');
        $test->assertFileDoesNotExist(static::$sut . '/tests/behat/features/metatag.feature');
      }),
    ];
    yield 'modules_no_navigation_extra_tools' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('navigation_extra_tools');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('drupal/navigation_extra_tools')),
    ];
    yield 'modules_no_pathauto' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('pathauto');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('drupal/pathauto')),
    ];
    yield 'modules_no_redirect' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('redirect');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('drupal/redirect')),
    ];
    yield 'modules_no_rename_admin_paths' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('rename_admin_paths');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains(['rename_admin_paths', 'DRUPAL_USER_PATH'])),
    ];
    yield 'modules_no_reroute_email' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('reroute_email');
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains('drupal/reroute_email');
        // The development modules still install from the script, so it survives
        // with only the email rerouting install removed.
        $test->assertFileExists(static::$sut . '/scripts/provision-10-enable-dev-modules.sh');
        $test->assertFileNotContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'pm:install reroute_email');
      }),
    ];
    yield 'modules_no_robotstxt' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('robotstxt');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('robotstxt')),
    ];
    yield 'modules_no_scheduled_transitions' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('scheduled_transitions');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('scheduled_transitions')),
    ];
    yield 'modules_no_schema_metatag' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('schema_metatag');
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains('schema_metatag');
        $test->assertFileExists(static::$sut . '/tests/behat/features/metatag.feature');
      }),
    ];
    yield 'modules_no_sdc_devel' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('sdc_devel');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('drupal/sdc_devel')),
    ];
    yield 'modules_no_seckit' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('seckit');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('seckit')),
    ];
    yield 'modules_no_shield' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('shield');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('shield')),
    ];
    yield 'modules_no_stage_file_proxy' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('stage_file_proxy');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('stage_file_proxy')),
    ];
    yield 'modules_no_testmode' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('testmode');
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        // Covers the demo module dependency and its deploy hook, which call
        // the Testmode API, alongside the Composer requirement and settings.
        $test->assertSutNotContains('testmode');
        // The only scenario in the pages feature asserts Testmode filtering.
        $test->assertFileDoesNotExist(static::$sut . '/tests/behat/features/pages.feature');
      }),
    ];
    yield 'modules_no_views_bulk_operations' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('views_bulk_operations');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('views_bulk_operations')),
    ];
    yield 'modules_no_xmlsitemap' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept('xmlsitemap');
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('drupal/xmlsitemap')),
    ];
    yield 'modules_no_seckit_shield_stage_file_proxy' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept(['seckit', 'shield', 'stage_file_proxy']);
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains([
        'seckit',
        'shield',
        'stage_file_proxy',
      ])),
    ];
    yield 'modules_no_devel_sdc_devel' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept(['devel', 'sdc_devel']);
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains(['drupal/devel', 'drupal/sdc_devel']);
        // Content generation still runs from the script, so it survives with
        // only its development module installs removed.
        $test->assertFileExists(static::$sut . '/scripts/provision-10-enable-dev-modules.sh');
        $test->assertFileContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'GENERATED_CONTENT_CREATE');
      }),
    ];
    yield 'modules_no_devel_sdc_devel_generated_content' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept(['devel', 'sdc_devel', 'generated_content']);
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains(['drupal/devel', 'drupal/sdc_devel', 'drupal/generated_content']);
        // Testmode still installs from the script, so it survives with only
        // its other development module installs removed.
        $test->assertFileExists(static::$sut . '/scripts/provision-10-enable-dev-modules.sh');
        $test->assertFileContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'pm:install testmode');
      }),
    ];
    yield 'modules_no_devel_sdc_devel_generated_content_testmode' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept(['devel', 'sdc_devel', 'generated_content', 'testmode']);
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains(['drupal/devel', 'drupal/sdc_devel', 'drupal/generated_content', 'testmode']);
        // Reroute Email still installs from the script, so it survives with
        // only the development module installs removed.
        $test->assertFileExists(static::$sut . '/scripts/provision-10-enable-dev-modules.sh');
        $test->assertFileContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'pm:install reroute_email');
      }),
    ];
    yield 'modules_no_devel_sdc_devel_generated_content_testmode_reroute_email' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept(['devel', 'sdc_devel', 'generated_content', 'testmode', 'reroute_email']);
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains(['drupal/devel', 'drupal/sdc_devel', 'drupal/generated_content', 'testmode', 'drupal/reroute_email']);
        $test->assertFileDoesNotExist(static::$sut . '/scripts/provision-10-enable-dev-modules.sh');
      }),
    ];
    yield 'modules_no_dev_modules_storybook' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Modules::id()] = static::getModulesExcept(['devel', 'sdc_devel', 'generated_content', 'testmode', 'reroute_email']);
          $test->prompts[Storybook::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertFileContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'drush pm:install storybook');
        $test->assertFileNotContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'drush pm:install devel');
        $test->assertFileNotContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'drush pm:install sdc_devel');
      }),
    ];
    yield 'modules_none' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): array => $test->prompts[Modules::id()] = []),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        foreach (array_keys(Modules::getAvailableModules()) as $module) {
          // Cannot assert by the module name alone, as some module names
          // are generic words that may appear elsewhere.
          $test->assertSutNotContains('drupal/' . $module);
        }
      }),
    ];
  }

  /**
   * Get modules list with specified modules removed.
   *
   * @param array|string $modules_to_remove
   *   Module name(s) to remove from the full list.
   *
   * @return array
   *   Array of module names with specified modules removed.
   */
  protected static function getModulesExcept(array|string $modules_to_remove): array {
    $all_modules = array_keys(Modules::getAvailableModules());
    $remove = is_array($modules_to_remove) ? $modules_to_remove : [$modules_to_remove];
    return array_values(array_diff($all_modules, $remove));
  }

}
