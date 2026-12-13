<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\Storybook;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Storybook::class)]
class StorybookHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'storybook_enabled' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): true => $test->prompts[Storybook::id()] = TRUE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileExists(static::$sut . '/scripts/provision-50-storybook.sh');
          $test->assertFileExists(static::$sut . '/.docker/config/nginx/storybook.conf');
          $test->assertFileExists(static::$sut . '/web/sites/default/includes/modules/settings.storybook.php');
          $test->assertFileExists(static::$sut . '/web/themes/custom/star_wars/.storybook/main.mjs');
          $test->assertFileContainsString(static::$sut . '/composer.json', 'drupal/storybook');
          $test->assertFileExists(static::$sut . '/patches/storybook-asset-resolver-with-dependencies.patch');
          $test->assertFileContainsString(static::$sut . '/composer.json', 'patches/storybook-asset-resolver-with-dependencies.patch');
          $test->assertFileContainsString(static::$sut . '/web/themes/custom/star_wars/package.json', '"@storybook/server-webpack5"');
          $test->assertFileContainsString(static::$sut . '/.ahoy.yml', 'storybook-build');
          $test->assertFileContainsString(static::$sut . '/.ahoy.yml', 'VORTEX_HOST_STORYBOOK_PORT');
          $test->assertFileContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'drush pm:install storybook');
      }),
    ];

    yield 'storybook_disabled' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): false => $test->prompts[Storybook::id()] = FALSE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileDoesNotExist(static::$sut . '/scripts/provision-50-storybook.sh');
          $test->assertFileDoesNotExist(static::$sut . '/.docker/config/nginx/storybook.conf');
          $test->assertFileDoesNotExist(static::$sut . '/web/sites/default/includes/modules/settings.storybook.php');
          $test->assertDirectoryDoesNotExist(static::$sut . '/web/themes/custom/star_wars/.storybook');
          $test->assertFileNotContainsString(static::$sut . '/composer.json', 'drupal/storybook');
          $test->assertFileDoesNotExist(static::$sut . '/patches/storybook-asset-resolver-with-dependencies.patch');
          $test->assertFileContainsString(static::$sut . '/composer.json', 'patches/entity_usage-site-domains-null-base-url.patch');
          $test->assertFileNotContainsString(static::$sut . '/web/themes/custom/star_wars/package.json', '"overrides"');
          $test->assertFileNotContainsString(static::$sut . '/web/themes/custom/star_wars/package-lock.json', 'webpack-dev-middleware');
          $test->assertFileNotContainsString(static::$sut . '/.ahoy.yml', 'storybook-build');
          $test->assertFileNotContainsString(static::$sut . '/.ahoy.yml', 'VORTEX_HOST_STORYBOOK_PORT');
          $test->assertFileNotContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'drush pm:install storybook');
          $test->assertFileNotContainsString(static::$sut . '/scripts/provision-10-enable-dev-modules.sh', 'development_settings');
      }),
    ];
  }

}
