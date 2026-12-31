<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Command;

use DrevOps\VortexInstaller\Command\InstallCommand;
use DrevOps\VortexInstaller\Downloader\RepositoryDownloader;
use DrevOps\VortexInstaller\Prompts\Handlers\Codeql;
use DrevOps\VortexInstaller\Prompts\Handlers\DatabaseFetchSource;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProjectName;
use DrevOps\VortexInstaller\Prompts\Handlers\HostingProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\MachineName;
use DrevOps\VortexInstaller\Prompts\Handlers\Migration;
use DrevOps\VortexInstaller\Prompts\Handlers\Name;
use DrevOps\VortexInstaller\Prompts\Handlers\Services;
use DrevOps\VortexInstaller\Prompts\Handlers\Starter;
use DrevOps\VortexInstaller\Prompts\Handlers\Theme;
use DrevOps\VortexInstaller\Prompts\Handlers\ThemeCustom;
use DrevOps\VortexInstaller\Prompts\Handlers\Timezone;
use DrevOps\VortexInstaller\Prompts\Handlers\Webroot;
use DrevOps\VortexInstaller\Prompts\PromptManager;
use DrevOps\VortexInstaller\Schema\AnswersResolver;
use DrevOps\VortexInstaller\Schema\SchemaGenerator;
use DrevOps\VortexInstaller\Schema\SchemaValidator;
use DrevOps\VortexInstaller\Tests\Functional\FunctionalTestCase;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Functional tests for --schema, --validate, and --agent-help options.
 */
#[CoversClass(InstallCommand::class)]
#[CoversClass(AnswersResolver::class)]
#[CoversClass(SchemaGenerator::class)]
#[CoversClass(SchemaValidator::class)]
class SchemaValidateCommandTest extends FunctionalTestCase {

  /**
   * Path to schema fixture files.
   */
  protected static string $schemaFixturesDir;

  protected function setUp(): void {
    parent::setUp();

    static::envUnsetProjectVars();
    static::$schemaFixturesDir = dirname(__DIR__, 2) . '/Fixtures/schema';
    static::applicationInitFromCommand(InstallCommand::class);
  }

  // -------------------------------------------------------------------------
  // --schema tests.
  // -------------------------------------------------------------------------

  /**
   * Test --schema outputs valid JSON with expected structure.
   */
  public function testSchemaOutputIsValidJson(): void {
    $this->applicationRun([
      '--' . InstallCommand::OPTION_SCHEMA => TRUE,
    ]);

    $output = $this->applicationGetOutput();
    $schema = json_decode($output, TRUE);

    $this->assertIsArray($schema);
    $this->assertArrayHasKey('prompts', $schema);
    $this->assertNotEmpty($schema['prompts']);
  }

  /**
   * Test --schema contains expected prompt fields.
   */
  public function testSchemaPromptsHaveRequiredFields(): void {
    $this->applicationRun([
      '--' . InstallCommand::OPTION_SCHEMA => TRUE,
    ]);

    $schema = json_decode($this->applicationGetOutput(), TRUE);
    $required_fields = ['id', 'type', 'label', 'required'];

    foreach ($schema['prompts'] as $prompt) {
      foreach ($required_fields as $required_field) {
        $this->assertArrayHasKey($required_field, $prompt, sprintf('Prompt "%s" missing field "%s".', $prompt['id'] ?? '?', $required_field));
      }
    }
  }

  /**
   * Test --schema excludes utility handlers.
   */
  public function testSchemaExcludesUtilityHandlers(): void {
    $this->applicationRun([
      '--' . InstallCommand::OPTION_SCHEMA => TRUE,
    ]);

    $schema = json_decode($this->applicationGetOutput(), TRUE);
    $ids = array_column($schema['prompts'], 'id');

    $this->assertNotContains('dotenv', $ids);
    $this->assertNotContains('internal', $ids);
  }

  /**
   * Test --schema select prompts have options with value and label.
   */
  public function testSchemaSelectOptionsFormat(): void {
    $this->applicationRun([
      '--' . InstallCommand::OPTION_SCHEMA => TRUE,
    ]);

    $schema = json_decode($this->applicationGetOutput(), TRUE);

    foreach ($schema['prompts'] as $prompt) {
      if ($prompt['type'] !== 'select' && $prompt['type'] !== 'multiselect') {
        continue;
      }

      $this->assertNotNull($prompt['options'], sprintf('Select prompt "%s" should have options.', $prompt['id']));

      foreach ($prompt['options'] as $option) {
        $this->assertArrayHasKey('value', $option, sprintf('Option in "%s" missing "value".', $prompt['id']));
        $this->assertArrayHasKey('label', $option, sprintf('Option in "%s" missing "label".', $prompt['id']));
      }
    }
  }

  // -------------------------------------------------------------------------
  // --validate tests.
  // -------------------------------------------------------------------------

  /**
   * Test --validate with various config inputs.
   *
   * Expectations array supports the following keys:
   * - 'valid' (bool): Expected validity of the config.
   * - 'output_contains' (string): Substring expected in raw output (for
   *   non-JSON responses like broken JSON or missing --config).
   * - 'error_prompt' (string): Expected prompt ID in errors.
   * - 'error_message' (string): Expected substring in the error message.
   * - 'warning_prompt' (string): Expected prompt ID in warnings.
   * - 'resolved' (array): Key-value pairs expected in resolved config.
   */
  #[DataProvider('dataProviderValidate')]
  public function testValidate(?string $config, array $expectations): void {
    $options = [
      '--' . InstallCommand::OPTION_VALIDATE => TRUE,
      '--' . InstallCommand::OPTION_DESTINATION => static::$sut,
    ];

    if ($config !== NULL) {
      // Resolve fixture files relative to the fixtures directory.
      $path = str_starts_with($config, '/') ? $config : static::$schemaFixturesDir . '/' . $config;
      $options['--' . InstallCommand::OPTION_PROMPTS] = $path;
    }

    $expect_failure = isset($expectations['valid']) ? !$expectations['valid'] : TRUE;
    $this->applicationRun($options, [], $expect_failure);

    $output = $this->applicationGetOutput();

    // Raw output assertion (for non-JSON responses).
    if (isset($expectations['output_contains'])) {
      $this->assertStringContainsString($expectations['output_contains'], $output);
    }

    // JSON result assertions.
    if (isset($expectations['valid'])) {
      $result = json_decode($output, TRUE);
      $this->assertIsArray($result);
      $this->assertSame($expectations['valid'], $result['valid'], sprintf('Errors: %s', json_encode($result['errors'] ?? [])));
      $this->assertArrayHasKey('resolved', $result);

      $this->assertArrayHasKey('origins', $result);
      $this->assertSame(array_keys($result['resolved']), array_keys($result['origins']));

      if ($expectations['valid']) {
        $this->assertEmpty($result['errors']);
        $this->assertNotEmpty($result['resolved']);
      }
      else {
        $this->assertNotEmpty($result['errors']);
        $this->assertStringContainsString('"resolved": {}', $output);
        $this->assertStringContainsString('"origins": {}', $output);
      }

      if (isset($expectations['error_prompt'])) {
        $error_prompts = array_column($result['errors'], 'prompt');
        $this->assertContains($expectations['error_prompt'], $error_prompts, sprintf('Errors: %s', json_encode($result['errors'])));

        if (isset($expectations['error_message'])) {
          $error = NULL;
          foreach ($result['errors'] as $e) {
            if ($e['prompt'] === $expectations['error_prompt']) {
              $error = $e;
              break;
            }
          }
          $this->assertNotNull($error);
          $this->assertStringContainsString($expectations['error_message'], $error['message']);
        }
      }

      if (isset($expectations['warning_prompt'])) {
        $this->assertNotEmpty($result['warnings']);
        $warning_prompts = array_column($result['warnings'], 'prompt');
        $this->assertContains($expectations['warning_prompt'], $warning_prompts);
      }

      if (isset($expectations['resolved'])) {
        foreach ($expectations['resolved'] as $key => $value) {
          $this->assertSame($value, $result['resolved'][$key] ?? NULL, sprintf('Resolved key "%s" mismatch.', $key));
        }
      }
    }
  }

  /**
   * Data provider for testValidate.
   */
  public static function dataProviderValidate(): \Iterator {
    // Valid configs.
    yield 'full config with lagoon hosting' => ['valid_full.json', ['valid' => TRUE]];
    yield 'minimal config' => [
      'valid_minimal.json',
      [
        'valid' => TRUE,
        'resolved' => [
          Name::id() => 'Minimal Site',
        ],
      ],
    ];
    yield 'database provision with container registry' => ['valid_database_provision.json', ['valid' => TRUE]];
    yield 'migration enabled' => ['valid_migration.json', ['valid' => TRUE]];
    yield 'acquia hosting' => ['valid_acquia.json', ['valid' => TRUE]];
    // Invalid configs.
    yield 'invalid hosting provider value' => [
      'invalid_hosting_provider.json',
      ['valid' => FALSE, 'error_prompt' => HostingProvider::id(), 'error_message' => 'aws'],
    ];
    yield 'non-boolean for confirm field' => [
      'invalid_confirm_not_boolean.json',
      ['valid' => FALSE, 'error_prompt' => Migration::id(), 'error_message' => 'Expected boolean'],
    ];
    yield 'invalid database fetch source' => [
      'invalid_database_source.json',
      ['valid' => FALSE, 'error_prompt' => DatabaseFetchSource::id(), 'error_message' => 'dropbox'],
    ];
    yield 'invalid provision type' => [
      'invalid_provision_type.json',
      ['valid' => FALSE, 'error_prompt' => 'provision_type', 'error_message' => 'magic'],
    ];
    // Warnings.
    yield 'warning for unmet dependency' => [
      'warning_unmet_dependency.json',
      ['valid' => TRUE, 'warning_prompt' => HostingProjectName::id()],
    ];
    // Empty and array configs.
    yield 'empty JSON object is valid' => [
      'empty.json',
      ['valid' => TRUE],
    ];
    yield 'JSON array rejected' => [
      'json_array.json',
      ['output_contains' => 'Invalid JSON'],
    ];
    // Broken/unparseable inputs.
    yield 'broken JSON syntax' => ['broken_json.json', ['output_contains' => 'Invalid JSON']];
    yield 'plain text file' => ['not_json.txt', ['output_contains' => 'Invalid JSON']];
    yield 'empty file' => ['empty_file.txt', ['output_contains' => 'Invalid JSON']];
    yield 'JSON string instead of object' => ['json_string.json', ['output_contains' => 'Invalid JSON']];
    yield 'non-existent file treated as raw JSON' => ['/nonexistent/path/config.json', ['output_contains' => 'Invalid JSON']];
    // Missing --config.
    yield 'validate without --prompts fails' => [NULL, ['output_contains' => '--prompts']];
  }

  /**
   * Test that --validate resolves the answers of a non-interactive install.
   */
  #[DataProvider('dataProviderValidateMatchesInstallation')]
  public function testValidateMatchesInstallation(array $files, array $prompts, array $expected_origins): void {
    foreach ($files as $file => $content) {
      File::dump(static::$sut . '/' . $file, $content);
    }

    $before = $this->hashFiles(static::$sut);
    $prompts_json = (string) json_encode((object) $prompts);

    $this->applicationRun([
      '--' . InstallCommand::OPTION_VALIDATE => TRUE,
      '--' . InstallCommand::OPTION_PROMPTS => $prompts_json,
      '--' . InstallCommand::OPTION_DESTINATION => static::$sut,
    ]);

    $result = json_decode($this->applicationGetOutput(), TRUE);
    $this->assertIsArray($result);
    $this->assertTrue($result['valid']);
    $this->assertSame($expected_origins, array_intersect_key($result['origins'], $expected_origins));
    $this->assertSame($before, $this->hashFiles(static::$sut), 'Validation does not change the project.');

    // The first run loads the project's '.env' into the process.
    $this->envRestore();
    static::envUnsetProjectVars();

    // The answers are collected before the download, so the installation stops
    // there and does not need the project's version to exist as a tag.
    $downloader = $this->createStub(RepositoryDownloader::class);
    $downloader->method('download')->willThrowException(new \RuntimeException('Stopped at the download.'));

    $command = new InstallCommand();
    $command->setRepositoryDownloader($downloader);
    static::applicationInitFromCommand($command);
    $this->runNonInteractiveInstall(options: [InstallCommand::OPTION_PROMPTS => $prompts_json], expect_fail: TRUE);
    $this->assertStringContainsString('Stopped at the download.', $this->applicationGetOutput());

    $manager = (new \ReflectionProperty($command, 'promptManager'))->getValue($command);
    $this->assertInstanceOf(PromptManager::class, $manager);
    $this->assertSame($manager->getAnswers(), $result['resolved']);
  }

  /**
   * Data provider for testValidateMatchesInstallation.
   */
  public static function dataProviderValidateMatchesInstallation(): \Iterator {
    yield 'new project' => [
      [],
      [],
      [Name::id() => 'default', Starter::id() => 'default', HostingProvider::id() => 'default'],
    ];
    yield 'existing project' => [
      [
        '.env' => "VORTEX_PROJECT=star_wars\nWEBROOT=docroot\nDRUPAL_THEME=death_star\nTZ=Europe/London\n",
        'README.md' => "[![Vortex](https://img.shields.io/badge/Vortex-1.42.0-65ACBC.svg)](https://github.com/drevops/vortex/tree/1.42.0)\n",
        'docker-compose.yml' => "services:\n  solr: {}\n",
        '.github/workflows/build-test-deploy.yml' => "jobs:\n  build: {}\n",
      ],
      [HostingProvider::id() => HostingProvider::LAGOON],
      [
        Name::id() => 'default',
        MachineName::id() => 'discovered',
        Theme::id() => 'discovered',
        ThemeCustom::id() => 'discovered',
        Timezone::id() => 'discovered',
        Services::id() => 'discovered',
        HostingProvider::id() => 'given',
        Webroot::id() => 'discovered',
        Codeql::id() => 'default',
      ],
    ];
  }

  // -------------------------------------------------------------------------
  // --agent-help tests.
  // -------------------------------------------------------------------------

  /**
   * Test --agent-help outputs instructions.
   */
  public function testAgentHelpOutput(): void {
    $this->applicationRun([
      '--' . InstallCommand::OPTION_AGENT_HELP => TRUE,
    ]);

    $output = $this->applicationGetOutput();

    $this->assertStringContainsString('AI Agent Instructions', $output);
    $this->assertStringContainsString('--schema', $output);
    $this->assertStringContainsString('--validate', $output);
    $this->assertStringContainsString('--no-interaction', $output);
    $this->assertStringContainsString('depends_on', $output);
  }

  /**
   * Get the content hash of each file in a directory, keyed by path.
   */
  protected function hashFiles(string $dir): array {
    $files = File::scandir($dir);

    return array_combine($files, array_map(md5_file(...), $files));
  }

  /**
   * Get the application output as a string.
   */
  protected function applicationGetOutput(): string {
    return $this->applicationGetTester()->getDisplay();
  }

}
