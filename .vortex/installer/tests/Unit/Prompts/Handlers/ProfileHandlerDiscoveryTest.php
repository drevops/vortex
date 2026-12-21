<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\Profile;
use DrevOps\VortexInstaller\Prompts\Handlers\Starter;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Profile::class)]
class ProfileHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'profile - prompt' => [
      [Profile::id() => self::KEY_DOWN . self::KEY_ENTER],
      [Profile::id() => 'minimal'] + $expected_defaults,
    ];
    yield 'profile - prompt - custom' => [
      [Profile::id() => self::KEY_DOWN . self::KEY_DOWN . self::KEY_DOWN . self::KEY_ENTER . 'myprofile' . self::KEY_ENTER],
      [Profile::id() => 'myprofile'] + $expected_defaults,
    ];
    yield 'profile - prompt - invalid' => [
      [Profile::id() => self::KEY_DOWN . self::KEY_DOWN . self::KEY_DOWN . self::KEY_ENTER . 'my profile'],
      'Please enter a valid profile name: only lowercase letters, numbers, and underscores are allowed.',
    ];
    yield 'profile - prompt - custom path' => [
      [Profile::id() => self::KEY_DOWN . self::KEY_DOWN . self::KEY_DOWN . self::KEY_ENTER . '../recipes/my-recipe_1.x' . self::KEY_ENTER],
      [Profile::id() => '../recipes/my-recipe_1.x'] + $expected_defaults,
    ];
    yield 'profile - prompt - custom path - invalid' => [
      [Profile::id() => self::KEY_DOWN . self::KEY_DOWN . self::KEY_DOWN . self::KEY_ENTER . '../recipes/my recipe'],
      'Please enter a valid profile path: only letters, numbers, underscores, hyphens, dots, and slashes are allowed.',
    ];
    yield 'profile - discovery' => [
      [],
      [Profile::id() => Profile::MINIMAL] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('DRUPAL_PROFILE', Profile::MINIMAL);
      },
    ];
    yield 'profile - discovery - custom' => [
      [],
      [Profile::id() => 'the_empire'] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('DRUPAL_PROFILE', 'the_empire');
      },
    ];
    yield 'profile - discovery - Drupal CMS recipe path' => [
      [],
      [Profile::id() => Starter::INSTALL_PROFILE_DRUPALCMS_PATH] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('DRUPAL_PROFILE', Starter::INSTALL_PROFILE_DRUPALCMS_PATH);
      },
    ];
    yield 'profile - discovery - non-Vortex project' => [
      [],
      [Profile::id() => 'discovered_profile'] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/web/profiles/discovered_profile/discovered_profile.info');
      },
    ];
    yield 'profile - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // No .env file and no profile info files - fall back to default.
      },
    ];
  }

}
