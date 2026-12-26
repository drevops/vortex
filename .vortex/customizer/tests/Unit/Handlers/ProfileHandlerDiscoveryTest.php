<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\Profile;
use DrevOps\VortexCustomizer\Prompts\Handlers\ProfileCustom;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Tests\Support\Key;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Profile::class)]
#[CoversClass(ProfileCustom::class)]
class ProfileHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'profile - prompt' => [
      [Profile::id() => Key::DOWN . Key::ENTER],
      [Profile::id() => 'minimal'] + $expected_defaults,
    ];
    yield 'profile - prompt - custom' => [
      [Profile::id() => Profile::CUSTOM, ProfileCustom::id() => 'myprofile'],
      [Profile::id() => Profile::CUSTOM, ProfileCustom::id() => 'myprofile'] + $expected_defaults,
    ];
    yield 'profile - prompt - invalid' => [
      [Profile::id() => Profile::CUSTOM, ProfileCustom::id() => 'my profile'],
      'Please enter a valid profile name: only lowercase letters, numbers, and underscores are allowed.',
    ];
    yield 'profile - discovery' => [
      [],
      [Profile::id() => Profile::MINIMAL] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('DRUPAL_PROFILE', Profile::MINIMAL);
      },
    ];
    yield 'profile - discovery - recipe path' => [
      [],
      [Profile::id() => Profile::CUSTOM, ProfileCustom::id() => '../recipes/drupal_cms_starter'] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('DRUPAL_PROFILE', '../recipes/drupal_cms_starter');
      },
    ];
    yield 'profile - discovery - path with invalid characters' => [
      [],
      'Invalid value "../evil profile" discovered for "Custom profile machine name" in the destination project',
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        $test->stubDotenvValue('DRUPAL_PROFILE', '../evil profile');
      },
    ];
    yield 'profile - discovery - non-Vortex project' => [
      [],
      [Profile::id() => Profile::CUSTOM, ProfileCustom::id() => 'discovered_profile'] + $expected_defaults,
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

  #[DataProvider('dataProviderIsProfilePath')]
  public function testIsProfilePath(string $value, bool $expected): void {
    $this->assertSame($expected, ProfileCustom::isProfilePath($value));
  }

  public static function dataProviderIsProfilePath(): \Iterator {
    yield 'recipe path' => ['../recipes/drupal_cms_starter', TRUE];
    yield 'contrib profile path' => ['profiles/contrib/my-profile', TRUE];
    yield 'absolute path' => ['/app/recipes/starter', TRUE];
    yield 'dotted directory' => ['../recipes/releases/1.0/starter', TRUE];
    yield 'dotted name' => ['../recipes/starter.v2', TRUE];
    yield 'leading dot in name' => ['../recipes/.hidden', FALSE];
    yield 'consecutive dots in name' => ['../recipes/a..b', FALSE];
    yield 'parent path only written to env' => ['../../evil', TRUE];
    yield 'machine name' => ['myprofile', FALSE];
    yield 'parent directory' => ['..', FALSE];
    yield 'trailing slash' => ['../recipes/', FALSE];
    yield 'space' => ['../evil profile', FALSE];
    yield 'command substitution' => ['../$(evil)', FALSE];
    yield 'quote' => ['../evil"', FALSE];
    yield 'trailing newline' => ["../recipes/starter\n", FALSE];
    yield 'uppercase' => ['../Recipes/starter', FALSE];
  }

}
