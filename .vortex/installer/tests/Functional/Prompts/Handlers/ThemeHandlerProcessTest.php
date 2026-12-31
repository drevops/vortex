<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Command\InstallCommand;
use DrevOps\VortexInstaller\Prompts\Handlers\Theme;
use DrevOps\VortexInstaller\Prompts\Handlers\ThemeCustom;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\Git;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Theme::class)]
class ThemeHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'theme_olivero' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[Theme::id()] = Theme::OLIVERO),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertDirectoryNotContainsString(static::$sut, 'themes/custom', [
        '.gitignore',
        'scripts/vortex',
        'composer.json',
        'AGENTS.md',
        'CLAUDE.md',
      ])),
    ];
    yield 'theme_claro' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[Theme::id()] = Theme::CLARO),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertDirectoryNotContainsString(static::$sut, 'themes/custom', [
        '.gitignore',
        'scripts/vortex',
        'composer.json',
        'AGENTS.md',
        'CLAUDE.md',
      ])),
    ];
    yield 'theme_stark' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[Theme::id()] = Theme::STARK),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertDirectoryNotContainsString(static::$sut, 'themes/custom', [
        '.gitignore',
        'scripts/vortex',
        'composer.json',
        'AGENTS.md',
        'CLAUDE.md',
      ])),
    ];
    yield 'theme_custom' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[Theme::id()] = Theme::CUSTOM;
          $test->prompts[ThemeCustom::id()] = 'light_saber';
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertDirectoryNotContainsString(static::$sut, 'your_site_theme')),
    ];
    yield 'theme_custom_non_vortex' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->prompts[Theme::id()] = Theme::CUSTOM;
        $test->prompts[ThemeCustom::id()] = 'star_wars';

        // Run a first install to create a proper Vortex project
        // with a Vortex-sourced custom theme. The update downloads the
        // installed version again, so it is installed from a commit.
        $root = File::dir(static::$root);
        $test->runNonInteractiveInstall(options: [InstallCommand::OPTION_URI => sprintf('%s#%s', $root, (new Git($root))->getLastShortCommitId())]);

        $theme_dir = static::$sut . '/web/themes/custom/star_wars';
        $test->assertFilesExist($theme_dir, ['src/Hook/StarWarsHooks.php'], 'Vortex template theme files should be present');

        // Replace the Vortex-installed theme files with custom
        // non-Vortex theme files (simulating a project that replaced the
        // Vortex theme scaffold with their own).
        File::remove($theme_dir);
        File::mkdir($theme_dir);
        File::dump($theme_dir . '/star_wars.info.yml', "name: Star Wars Custom\ntype: theme\ncore_version_requirement: ^11\n");
        File::dump($theme_dir . '/package.json', "{\"name\": \"star_wars_custom\"}\n");
        File::dump($theme_dir . '/styles.css', ".star-wars { color: blue; }\n");
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        // The project's own theme files must be preserved unchanged —
        // Vortex must not overwrite them with its template theme files.
        $theme_dir = static::$sut . '/web/themes/custom/star_wars';
        $test->assertDirectoryExists($theme_dir);
        $test->assertStringEqualsFile($theme_dir . '/star_wars.info.yml', "name: Star Wars Custom\ntype: theme\ncore_version_requirement: ^11\n");
        $test->assertStringEqualsFile($theme_dir . '/package.json', "{\"name\": \"star_wars_custom\"}\n");
        $test->assertStringEqualsFile($theme_dir . '/styles.css', ".star-wars { color: blue; }\n");

        $test->assertFilesDoNotExist($theme_dir, ['src/Hook/StarWarsHooks.php'], 'Vortex template theme files should not be present');
      }),
    ];
  }

}
