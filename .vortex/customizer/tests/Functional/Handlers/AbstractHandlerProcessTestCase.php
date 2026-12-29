<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Command\InstallCommand;
use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexCustomizer\Prompts\Handlers\AssignAuthorPr;
use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\CustomModules;
use DrevOps\VortexCustomizer\Prompts\Handlers\DependencyUpdatesProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Gitleaks;
use DrevOps\VortexCustomizer\Prompts\Handlers\LabelMergeConflictsPr;
use DrevOps\VortexCustomizer\Prompts\Handlers\Modules;
use DrevOps\VortexCustomizer\Prompts\Handlers\PreserveDocsProject;
use DrevOps\VortexCustomizer\Prompts\Handlers\Services;
use DrevOps\VortexCustomizer\Prompts\Handlers\Theme;
use DrevOps\VortexCustomizer\Prompts\Handlers\ThemeCustom;
use DrevOps\VortexCustomizer\Prompts\Handlers\Tools;
use DrevOps\VortexCustomizer\Tests\Functional\FunctionalTestCase;
use DrevOps\VortexCustomizer\Tests\Traits\WorkflowTrait;
use DrevOps\VortexCustomizer\Utils\File;
use Laravel\SerializableClosure\SerializableClosure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Component\Yaml\Yaml;

/**
 * Abstract base class for install tests.
 *
 * Provides common test logic for all install test scenarios.
 * Run `ahoy update-snapshots` from `.vortex/` to update test snapshots.
 */
abstract class AbstractHandlerProcessTestCase extends FunctionalTestCase {

  use WorkflowTrait;

  /**
   * Override options to pass to the install command.
   */
  public array $installOptions = [];

  /**
   * Prompt overrides to pass via --prompts option.
   *
   * Keyed by handler ID. Set in $before closures.
   *
   * @var array<string, mixed>
   */
  public array $prompts = [];

  protected function setUp(): void {
    parent::setUp();

    static::envUnsetProjectVars();

    static::applicationInitFromCommand(InstallCommand::class);

    // Use a two-words name for the sut directory.
    static::$sut = File::mkdir(static::$workspace . DIRECTORY_SEPARATOR . 'star_wars');

    // Change the current working directory to the 'system under test'.
    chdir(static::$sut);
  }

  #[DataProvider('dataProviderHandlerProcess')]
  #[RunInSeparateProcess]
  public function testHandlerProcess(
    ?SerializableClosure $before = NULL,
    ?SerializableClosure $after = NULL,
    array $expected = [],
  ): void {
    static::$fixtures = static::locationsFixtureDir();

    if ($before instanceof SerializableClosure) {
      $before = static::cu($before);
      $before($this);
    }

    if (!empty($this->prompts)) {
      $this->installOptions[InstallCommand::OPTION_PROMPTS] = json_encode($this->prompts);
    }

    $this->runNonInteractiveInstall(options: $this->installOptions);

    // The header names the operation, which follows the destination state, so
    // the smoke check stops at the part every scenario shares.
    $expected = empty($expected) ? ['Welcome to the Vortex customizer non-interactive'] : $expected;
    $this->assertApplicationOutputContains($expected);

    $baseline = File::dir(static::$fixtures . '/../' . self::BASELINE_DIR);
    $this->replaceVersions(static::$sut);
    $this->assertSnapshotMatchesBaseline($baseline, static::$fixtures, static::$sut);

    $this->assertCommon();

    if ($after instanceof SerializableClosure) {
      $after = static::cu($after);
      $after($this);
    }
  }

  abstract public static function dataProviderHandlerProcess(): \Iterator;

  /**
   * Make the destination look like an installed project.
   *
   * The project has only its settings. The other choices are answered as in a
   * new project, because they cannot be discovered.
   */
  public function makeExistingProject(string $dotenv): void {
    File::dump(static::$sut . '/README.md', '[![Vortex](https://img.shields.io/badge/Vortex-2.0.0-65ACBC.svg)](https://github.com/drevops/vortex/tree/2.0.0)');
    File::dump(static::$sut . '/.env', $dotenv);

    $this->prompts += [
      Modules::id() => array_keys(Modules::getAvailableModules()),
      CustomModules::id() => [CustomModules::BASE, CustomModules::SEARCH, CustomModules::DEMO],
      Theme::id() => Theme::CUSTOM,
      ThemeCustom::id() => 'star_wars',
      Services::id() => [Services::CLAMAV, Services::REDIS, Services::SOLR],
      Tools::id() => array_keys(Tools::getToolDefinitions('tools')),
      CiProvider::id() => CiProvider::GITHUB_ACTIONS,
      Gitleaks::id() => TRUE,
      DependencyUpdatesProvider::id() => DependencyUpdatesProvider::RENOVATEBOT_APP,
      AssignAuthorPr::id() => TRUE,
      LabelMergeConflictsPr::id() => TRUE,
      PreserveDocsProject::id() => TRUE,
      AiCodeInstructions::id() => TRUE,
    ];
  }

  protected function assertCommon(): void {
    if (file_exists(static::$root . '/scripts/vortex.yml')) {
      $this->assertFileEquals(static::$root . '/tests/behat/fixtures/image.jpg', static::$sut . '/tests/behat/fixtures/image.jpg', 'Binary files were not modified.');
    }

    $this->assertYamlFileIsValid('.ahoy.yml');
    $this->assertJsonFileIsValid('composer.json');
    $this->assertWorkflowsFollowRules(static::$sut . '/.github/workflows');

    if (File::exists(static::$sut . '/.claude/settings.json')) {
      $this->assertAhoyAllowRulesAreExact();
    }
  }

  /**
   * Assert that the Claude Code settings pre-approve only exact Ahoy commands.
   *
   * Most Ahoy commands pass their arguments to 'bash -c' in the CLI container,
   * so a prefix rule would approve arbitrary code in any argument.
   */
  protected function assertAhoyAllowRulesAreExact(): void {
    $settings = json_decode(File::read(static::$sut . '/.claude/settings.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertIsArray($settings);
    $this->assertIsArray($settings['permissions']['allow'] ?? NULL);

    $ahoy = Yaml::parseFile(static::$sut . '/.ahoy.yml');
    $this->assertIsArray($ahoy);
    $this->assertIsArray($ahoy['commands'] ?? NULL);

    foreach ($settings['permissions']['allow'] as $rule) {
      $this->assertIsString($rule);
      $this->assertMatchesRegularExpression('/^Bash\(ahoy [a-z0-9-]+\)$/', $rule, sprintf('Rule "%s" must approve 1 Ahoy command with no arguments.', $rule));

      $command = substr($rule, strlen('Bash(ahoy '), -1);
      $this->assertNotContains($command, ['cli', 'ssh', 'shell', 'drush', 'composer'], sprintf('Rule "%s" must not approve a command that runs arbitrary code.', $rule));
      $this->assertArrayHasKey($command, $ahoy['commands'], sprintf('Rule "%s" must approve a command defined in .ahoy.yml.', $rule));
    }
  }

}
