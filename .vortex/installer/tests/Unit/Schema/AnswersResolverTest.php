<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Schema;

use DrevOps\VortexInstaller\Prompts\Handlers\AbstractHandler;
use DrevOps\VortexInstaller\Prompts\Handlers\Codeql;
use DrevOps\VortexInstaller\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexInstaller\Prompts\Handlers\DatabaseImage;
use DrevOps\VortexInstaller\Prompts\Handlers\Gitleaks;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\MachineName;
use DrevOps\VortexInstaller\Prompts\Handlers\Name;
use DrevOps\VortexInstaller\Prompts\Handlers\Org;
use DrevOps\VortexInstaller\Prompts\Handlers\ProvisionType;
use DrevOps\VortexInstaller\Prompts\Handlers\Services;
use DrevOps\VortexInstaller\Prompts\Handlers\Starter;
use DrevOps\VortexInstaller\Prompts\Handlers\Webroot;
use DrevOps\VortexInstaller\Prompts\PromptException;
use DrevOps\VortexInstaller\Prompts\PromptManager;
use DrevOps\VortexInstaller\Schema\AnswersResolver;
use DrevOps\VortexInstaller\Tests\Unit\UnitTestCase;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the AnswersResolver class.
 */
#[CoversClass(AnswersResolver::class)]
#[CoversClass(AbstractHandler::class)]
#[CoversClass(PromptException::class)]
#[CoversClass(PromptManager::class)]
class AnswersResolverTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    static::envUnsetProjectVars();
  }

  #[DataProvider('dataProviderResolve')]
  public function testResolve(array $files, array $env, array $given, array $expected, array $expected_warnings = []): void {
    $result = $this->resolve($files, $env, $given);

    $this->assertTrue($result['valid'], (string) json_encode($result['errors']));
    $this->assertSame([], $result['errors']);
    $this->assertSame($expected_warnings, array_column($result['warnings'], 'message', 'prompt'));
    $this->assertSame(array_keys($result['resolved']), array_keys($result['origins']));

    foreach ($expected as $id => $answer) {
      $actual = array_key_exists($id, $result['resolved']) ? [$result['resolved'][$id], $result['origins'][$id]] : NULL;
      $this->assertSame($answer, $actual, sprintf('Prompt "%s" has the expected answer and origin.', $id));
    }
  }

  public static function dataProviderResolve(): \Iterator {
    yield 'defaults' => [
      [],
      [],
      [],
      [
        Starter::id() => [Starter::LOAD_DATABASE_DEMO, 'default'],
        HostingProvider::id() => [HostingProvider::NONE, 'default'],
        HostingProjectName::id() => NULL,
        Webroot::id() => [Webroot::WEB, 'default'],
        Gitleaks::id() => [TRUE, 'default'],
      ],
    ];
    yield 'default that depends on a given answer' => [
      [],
      [],
      [Name::id() => 'Star Wars'],
      [
        Name::id() => ['Star Wars', 'given'],
        MachineName::id() => ['star_wars', 'default'],
        Org::id() => ['Star Wars Org', 'default'],
      ],
    ];
    yield 'discovered' => [
      ['.env' => "VORTEX_PROJECT=star_wars\nWEBROOT=docroot\n"],
      [],
      [],
      [
        MachineName::id() => ['star_wars', 'discovered'],
        Webroot::id() => ['docroot', 'discovered'],
      ],
    ];
    yield 'given wins over discovered' => [
      ['.env' => "VORTEX_PROJECT=star_wars\n"],
      [],
      [MachineName::id() => 'death_star'],
      [MachineName::id() => ['death_star', 'given']],
    ];
    yield 'given empty list' => [
      [],
      [],
      [Services::id() => []],
      [Services::id() => [[], 'given']],
    ];
    yield 'environment wins over given' => [
      [],
      ['VORTEX_INSTALLER_PROMPT_MACHINE_NAME' => 'from_env', 'VORTEX_INSTALLER_PROMPT_SERVICES' => '', 'VORTEX_INSTALLER_PROMPT_ORG' => ''],
      [MachineName::id() => 'death_star'],
      [
        MachineName::id() => ['from_env', 'environment'],
        Services::id() => [[], 'environment'],
        Org::id() => ['sut Org', 'default'],
      ],
      [MachineName::id() => 'Value will be ignored: the installation uses "from_env" (environment).'],
    ];
    yield 'discovered web root wins over given' => [
      ['.env' => "WEBROOT=docroot\n"],
      [],
      [Webroot::id() => 'web'],
      [Webroot::id() => ['docroot', 'discovered']],
      [Webroot::id() => 'Value will be ignored: the installation uses "docroot" (discovered).'],
    ];
    yield 'discovered web root matches given' => [
      ['.env' => "WEBROOT=docroot\n"],
      [],
      [Webroot::id() => 'docroot'],
      [Webroot::id() => ['docroot', 'discovered']],
    ];
    yield 'web root settled by another answer' => [
      [],
      [],
      [HostingProvider::id() => HostingProvider::ACQUIA, Webroot::id() => 'web'],
      [Webroot::id() => ['docroot', 'default']],
      [Webroot::id() => 'Value will be ignored: the installation uses "docroot" (default).'],
    ];
    yield 'dependency met by a discovered answer' => [
      ['.lagoon.yml' => "project: star_wars\n"],
      [],
      [HostingProjectName::id() => 'death-star'],
      [
        HostingProvider::id() => [HostingProvider::LAGOON, 'discovered'],
        HostingProjectName::id() => ['death-star', 'given'],
      ],
    ];
    yield 'dependency not met' => [
      [],
      [],
      [ProvisionType::id() => ProvisionType::PROFILE, DatabaseFetchSource::id() => DatabaseFetchSource::URL, DatabaseImage::id() => 'org/db:latest'],
      [DatabaseFetchSource::id() => NULL, DatabaseImage::id() => NULL],
      [
        DatabaseFetchSource::id() => "Value will be ignored: provision_type='database' condition is not met.",
        DatabaseImage::id() => "Value will be ignored: database_fetch_source='container_registry' condition is not met.",
      ],
    ];
    yield 'update - new feature gets its default' => [
      ['README.md' => static::badge('1.42.0'), '.github/workflows/build-test-deploy.yml' => "jobs:\n  build: {}\n"],
      [],
      [Starter::id() => Starter::LOAD_DATABASE_DEMO],
      [
        Starter::id() => NULL,
        Codeql::id() => [TRUE, 'default'],
      ],
      [Starter::id() => 'Value will be ignored: the prompt does not apply to this project.'],
    ];
    yield 'update - feature switched off' => [
      ['README.md' => static::badge('1.999.0'), '.github/workflows/build-test-deploy.yml' => "jobs:\n  build: {}\n", 'docker-compose.yml' => "services:\n  cli: {}\n"],
      [],
      [],
      [
        Codeql::id() => [FALSE, 'discovered'],
        Services::id() => [[], 'discovered'],
      ],
    ];
  }

  #[DataProvider('dataProviderResolveInvalid')]
  public function testResolveInvalid(array $files, array $env, array $given, string $expected_prompt, string $expected_message): void {
    $result = $this->resolve($files, $env, $given);

    $this->assertFalse($result['valid']);
    $this->assertSame([$expected_prompt], array_column($result['errors'], 'prompt'));
    $this->assertStringContainsString($expected_message, (string) $result['errors'][0]['message']);
    $this->assertSame([], $result['warnings']);
    $this->assertSame([], $result['resolved']);
    $this->assertSame([], $result['origins']);
  }

  public static function dataProviderResolveInvalid(): \Iterator {
    yield 'given' => [[], [], [HostingProvider::id() => 'aws'], HostingProvider::id(), "Invalid value 'aws'"];
    yield 'required answer is empty' => [[], [], [Name::id() => ''], Name::id(), 'Required.'];
    yield 'environment - text' => [[], ['VORTEX_INSTALLER_PROMPT_MACHINE_NAME' => 'Not Valid'], [], MachineName::id(), 'Please enter a valid machine name'];
    yield 'environment - option' => [[], ['VORTEX_INSTALLER_PROMPT_HOSTING_PROVIDER' => 'aws'], [], HostingProvider::id(), 'is not a valid option'];
    yield 'environment - boolean' => [[], ['VORTEX_INSTALLER_PROMPT_GITLEAKS' => 'maybe'], [], Gitleaks::id(), 'is not a valid answer'];
    yield 'discovered' => [['.env' => "VORTEX_PROJECT=../evil\n"], [], [MachineName::id() => 'star_wars'], MachineName::id(), 'discovered for "Site machine name"'];
    yield 'given - dependency met by a discovered answer' => [['.lagoon.yml' => "project: star_wars\n"], [], [HostingProjectName::id() => 'Not Valid'], HostingProjectName::id(), 'Please enter a valid machine name'];
  }

  /**
   * Resolve the answers against a project with the given files.
   */
  protected function resolve(array $files, array $env, array $given): array {
    static::envSetMultiple($env);

    $destination = File::mkdir(static::$sut . '/sut');

    foreach ($files as $file => $content) {
      File::dump($destination . '/' . $file, $content);
    }

    $config = new Config($destination);
    $config->set(Config::IS_VORTEX_PROJECT, isset($files['README.md']));

    return (new AnswersResolver($config))->resolve($given);
  }

  protected static function badge(string $version): string {
    return sprintf('[![Vortex](https://img.shields.io/badge/Vortex-%s-65ACBC.svg)](https://github.com/drevops/vortex/tree/%s)', $version, $version) . PHP_EOL;
  }

}
