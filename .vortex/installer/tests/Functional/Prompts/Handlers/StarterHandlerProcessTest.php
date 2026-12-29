<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\Starter;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Starter::class)]
class StarterHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'starter_demo_db' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[Starter::id()] = Starter::LOAD_DATABASE_DEMO),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains([
        'drupal/cms',
        'wikimedia/composer-merge-plugin',
        'vendor/drupal/cms/composer.json',
      ])),
    ];
    yield 'starter_drupal_profile' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[Starter::id()] = Starter::INSTALL_PROFILE_CORE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutNotContains([
          'drupal/cms',
          'wikimedia/composer-merge-plugin',
          'vendor/drupal/cms/composer.json',
        ]);
        $test->assertFileContainsString(static::$sut . '/scripts/provision-00-enable-demo-modules.sh', 'system.theme admin default_admin');
      }),
    ];
    yield 'starter_drupal_cms_profile' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[Starter::id()] = Starter::INSTALL_PROFILE_DRUPALCMS),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->assertSutContains([
          'drupal/cms',
          'drupal/drupal_cms_starter',
          'wikimedia/composer-merge-plugin',
          'vendor/drupal/cms/composer.json',
        ]);
        $test->assertFileNotContainsString(static::$sut . '/scripts/provision-00-enable-demo-modules.sh', 'default_admin');
        $test->assertSutNotContains(['STARTER_DRUPAL_CMS', 'masterminds/html5']);
      }),
    ];
  }

}
