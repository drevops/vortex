<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\Starter;
use DrevOps\VortexCustomizer\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Starter::class)]
class StarterHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'starter_demo_db' => [
      static::cw(fn($test): string => $test->prompts[Starter::id()] = Starter::LOAD_DATABASE_DEMO),
      static::cw(fn(FunctionalTestCase $test) => $test->assertSutNotContains([
        'drupal/cms',
        'wikimedia/composer-merge-plugin',
        'vendor/drupal/cms/composer.json',
      ])),
    ];
    yield 'starter_drupal_profile' => [
      static::cw(fn($test): string => $test->prompts[Starter::id()] = Starter::INSTALL_PROFILE_CORE),
      static::cw(fn(FunctionalTestCase $test) => $test->assertSutNotContains([
        'drupal/cms',
        'wikimedia/composer-merge-plugin',
        'vendor/drupal/cms/composer.json',
      ])),
    ];
    yield 'starter_drupal_cms_profile' => [
      static::cw(fn($test): string => $test->prompts[Starter::id()] = Starter::INSTALL_PROFILE_DRUPALCMS),
      static::cw(function (FunctionalTestCase $test): void {
        $test->assertSutContains([
          'drupal/cms',
          'drupal/drupal_cms_starter',
          'wikimedia/composer-merge-plugin',
          'vendor/drupal/cms/composer.json',
        ]);
        $test->assertSutNotContains('masterminds/html5');
      }),
    ];
  }

}
