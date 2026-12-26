<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\Domain;
use DrevOps\VortexCustomizer\Prompts\Handlers\MachineName;
use DrevOps\VortexCustomizer\Prompts\Handlers\ModulePrefix;
use DrevOps\VortexCustomizer\Prompts\Handlers\Name;
use DrevOps\VortexCustomizer\Prompts\Handlers\Org;
use DrevOps\VortexCustomizer\Prompts\Handlers\OrgMachineName;
use DrevOps\VortexCustomizer\Prompts\Handlers\Theme;
use DrevOps\VortexCustomizer\Prompts\Handlers\ThemeCustom;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Name::class)]
#[CoversClass(MachineName::class)]
#[CoversClass(Org::class)]
#[CoversClass(OrgMachineName::class)]
#[CoversClass(Domain::class)]
#[CoversClass(ThemeCustom::class)]
#[CoversClass(ModulePrefix::class)]
class NamesHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_discovered = static::getExpectedDiscovered();
    yield 'project name - prompt' => [
      [Name::id() => 'Prompted project'],
      [
        Name::id() => 'Prompted project',
        MachineName::id() => 'prompted_project',
        Org::id() => 'Prompted project Org',
        OrgMachineName::id() => 'prompted_project_org',
        Domain::id() => 'prompted-project.com',
        ModulePrefix::id() => 'pp',
        Theme::id() => Theme::CUSTOM,
        ThemeCustom::id() => 'prompted_project',
      ] + $expected_defaults,
    ];
    yield 'project name - prompt - invalid' => [
      [Name::id() => 'a_word'],
      'Please enter a valid project name.',
    ];
    yield 'project name - discovery - dotenv' => [
      [],
      $expected_discovered,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_PROJECT', 'discovered_project');
        $test->stubComposerJsonValue('description', 'Drupal 11 Standard installation of Discovered project for Discovered project Org');
      },
    ];
    yield 'project name - discovery - description' => [
      [],
      $expected_discovered,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('description', 'Drupal 11 Standard installation of Discovered project for Discovered project Org');
      },
    ];
    yield 'project name - discovery - description short' => [
      [],
      $expected_discovered,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('description', 'Drupal 11 Standard installation of Discovered project.');
      },
    ];
    yield 'project name - discovery - description unmatched' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('description', 'Some other description');
      },
    ];
    yield 'project machine name - prompt' => [
      [MachineName::id() => 'prompted_project'],
      [
        MachineName::id() => 'prompted_project',
        Domain::id() => 'prompted-project.com',
        ModulePrefix::id() => 'pp',
        Theme::id() => Theme::CUSTOM,
        ThemeCustom::id() => 'prompted_project',
      ] + $expected_defaults,
    ];
    yield 'project machine name - prompt - invalid' => [
      [MachineName::id() => 'a word'],
      'Please enter a valid machine name: only lowercase letters, numbers, and underscores are allowed.',
    ];
    yield 'project machine name - discovery' => [
      [],
      [
        Name::id() => 'myproject',
        MachineName::id() => 'discovered_project',
        Org::id() => 'myproject Org',
      ] + $expected_discovered,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('name', 'discovered_project_org/discovered_project');
      },
    ];
    yield 'project machine name - discovery - hyphenated' => [
      [],
      [
        Name::id() => 'myproject',
        MachineName::id() => 'discovered-project',
        Org::id() => 'myproject Org',
      ] + $expected_discovered,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('name', 'discovered_project_org/discovered-project');
      },
    ];
    yield 'project machine name - discovery - unmatched' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('name', 'invalid_composer_name_format');
      },
    ];
    yield 'project machine name - discovery - invalid' => [
      [],
      'Invalid value "../../evil" discovered for "Site machine name" in the destination project: Please enter a valid machine name',
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubDotenvValue('VORTEX_PROJECT', '../../evil');
      },
    ];
    yield 'org name - prompt' => [
      [Org::id() => 'Prompted Org'],
      [
        Org::id() => 'Prompted Org',
        OrgMachineName::id() => 'prompted_org',
      ] + $expected_defaults,
    ];
    yield 'org name - invalid' => [
      [Org::id() => 'a_word'],
      'Please enter a valid organization name.',
    ];
    yield 'org name - discovery' => [
      [],
      $expected_discovered,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('description', 'Drupal 11 Standard installation of Discovered project for Discovered project Org');
      },
    ];
    yield 'org name - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('description', 'Some other description that does not match the expected pattern');
      },
    ];
    yield 'org machine name - prompt' => [
      [OrgMachineName::id() => 'prompted_org'],
      [OrgMachineName::id() => 'prompted_org'] + $expected_defaults,
    ];
    yield 'org machine name - invalid ' => [
      [OrgMachineName::id() => 'a word'],
      'Please enter a valid organisation machine name: only lowercase letters, numbers, and underscores are allowed.',
    ];
    yield 'org machine name - discovery' => [
      [],
      [
        Name::id() => 'myproject',
        MachineName::id() => 'discovered_project',
        Org::id() => 'myproject Org',
      ] + $expected_discovered,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('name', 'discovered_project_org/discovered_project');
      },
    ];
    yield 'org machine name - discovery - hyphenated' => [
      [],
      [
        Name::id() => 'myproject',
        MachineName::id() => 'discovered_project',
        Org::id() => 'myproject Org',
        OrgMachineName::id() => 'discovered-project-org',
      ] + $expected_discovered,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('name', 'discovered-project-org/discovered_project');
      },
    ];
    yield 'org machine name - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        $test->stubComposerJsonValue('name', 'invalid_format');
      },
    ];
  }

}
