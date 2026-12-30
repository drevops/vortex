<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Command;

use DrevOps\VortexCustomizer\Command\ConfigureCommand;
use DrevOps\VortexCustomizer\Command\InstallCommand;
use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexCustomizer\Prompts\Handlers\MachineName;
use DrevOps\VortexCustomizer\Prompts\Handlers\Name;
use DrevOps\VortexCustomizer\Prompts\Handlers\Org;
use DrevOps\VortexCustomizer\Prompts\Handlers\OrgMachineName;
use DrevOps\VortexCustomizer\Prompts\Handlers\Webroot;
use DrevOps\VortexCustomizer\Tests\Functional\FunctionalTestCase;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\Project;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Process\Process;

/**
 * Functional tests for ConfigureCommand.
 *
 * A run is scripted by the flag or by answers given up front, and both reach
 * the same code, so each is exercised here rather than assumed equivalent.
 */
#[CoversClass(ConfigureCommand::class)]
class ConfigureCommandTest extends FunctionalTestCase {

  protected function setUp(): void {
    parent::setUp();

    static::envUnsetPrefix('VORTEX_');
    static::envUnsetPrefix('DRUPAL_');

    // A two-word directory name so the derived answers are recognisable.
    static::$sut = File::mkdir(static::$workspace . DIRECTORY_SEPARATOR . 'star_wars');

    chdir(static::$sut);
  }

  /**
   * Approved answers reach the project on both scripted routes.
   */
  #[DataProvider('dataProviderApprovedAnswersAreWritten')]
  public function testApprovedAnswersAreWritten(bool $no_interaction): void {
    $this->installProject();
    $this->assertFileExists(self::$sut . '/AGENTS.md');

    $this->runConfigure($this->configureOptions($no_interaction, [
      '--' . ConfigureCommand::OPTION_YES => TRUE,
    ]));

    $this->assertFileDoesNotExist(self::$sut . '/AGENTS.md', 'Turning the answer off should remove the file it controls');
    $this->assertFileDoesNotExist(self::$sut . '/CLAUDE.md');
  }

  /**
   * Data provider for testApprovedAnswersAreWritten().
   *
   * @return \Iterator<string, array{bool}>
   *   Test data.
   */
  public static function dataProviderApprovedAnswersAreWritten(): \Iterator {
    yield 'flag' => [TRUE];
    yield 'answers up front' => [FALSE];
  }

  /**
   * A dry run writes nothing on either scripted route.
   */
  #[DataProvider('dataProviderDryRunChangesNothing')]
  public function testDryRunChangesNothing(bool $no_interaction): void {
    $this->installProject();

    $before = $this->snapshotOf(self::$sut);

    $this->runConfigure($this->configureOptions($no_interaction, ['--' . ConfigureCommand::OPTION_DRY_RUN => TRUE]));

    $this->assertSame($before, $this->snapshotOf(self::$sut), 'No file should change in a dry run');
    $this->assertFileExists(self::$sut . '/AGENTS.md');
  }

  /**
   * Data provider for testDryRunChangesNothing().
   *
   * @return \Iterator<string, array{bool}>
   *   Test data.
   */
  public static function dataProviderDryRunChangesNothing(): \Iterator {
    yield 'flag' => [TRUE];
    yield 'answers up front' => [FALSE];
  }

  /**
   * A scripted run emits the answers as JSON and nothing else.
   */
  public function testScriptedRunEmitsAnswersAsJson(): void {
    $this->installProject();

    $output = $this->runConfigure([
      '--' . ConfigureCommand::OPTION_DESTINATION => self::$sut,
      '--' . ConfigureCommand::OPTION_NO_INTERACTION => TRUE,
      '--' . ConfigureCommand::OPTION_DRY_RUN => TRUE,
    ]);

    $this->assertJson(trim($output), 'A scripted run should emit only the answers as JSON');

    $answers = json_decode(trim($output), TRUE);
    $this->assertIsArray($answers);
    $this->assertArrayHasKey(Name::id(), $answers);
  }

  /**
   * Answers given up front make the whole run scripted, not just the form.
   */
  #[DataProvider('dataProviderAnswersUpFrontRunHeadless')]
  public function testAnswersUpFrontRunHeadless(bool $apply): void {
    $this->installProject();

    $options = [
      '--' . ConfigureCommand::OPTION_DESTINATION => self::$sut,
      '--' . ConfigureCommand::OPTION_PROMPTS => (string) json_encode([Name::id() => 'Star Wars']),
    ];

    $options['--' . ($apply ? ConfigureCommand::OPTION_YES : ConfigureCommand::OPTION_DRY_RUN)] = TRUE;

    $output = $this->runConfigure($options);

    $this->assertStringNotContainsString('Write the answers to the project?', $output, 'A run answered up front should not stop to confirm');

    if ($apply) {
      return;
    }

    $this->assertJson(trim($output), 'A run answered up front should emit only the answers as JSON');
  }

  /**
   * Data provider for testAnswersUpFrontRunHeadless().
   *
   * @return \Iterator<string, array{bool}>
   *   Test data.
   */
  public static function dataProviderAnswersUpFrontRunHeadless(): \Iterator {
    yield 'collect only' => [FALSE];
    yield 'apply' => [TRUE];
  }

  /**
   * An interactive run reports a summary instead of raw JSON.
   */
  public function testInteractiveRunReportsSummary(): void {
    $this->installProject();

    $this->runConfigure(['--' . ConfigureCommand::OPTION_DESTINATION => self::$sut, '--' . ConfigureCommand::OPTION_DRY_RUN => TRUE]);

    $this->assertApplicationAnyOutputContainsOrNot([
      '* Configuration summary',
      '* Finished collecting answers',
      '* Run again without --dry-run',
    ]);
  }

  /**
   * Answers are pre-filled from the project being reconfigured.
   */
  public function testDiscoveryPreFillsFromTheProject(): void {
    $this->installProject([InstallCommand::OPTION_PROMPTS => (string) json_encode([Name::id() => 'Star Wars'])]);

    $output = $this->runConfigure([
      '--' . ConfigureCommand::OPTION_DESTINATION => self::$sut,
      '--' . ConfigureCommand::OPTION_NO_INTERACTION => TRUE,
      '--' . ConfigureCommand::OPTION_DRY_RUN => TRUE,
    ]);

    $answers = json_decode(trim($output), TRUE);
    $this->assertIsArray($answers);
    $this->assertSame('Star Wars', $answers[Name::id()], 'The site name should be discovered from the project rather than defaulted');
  }

  /**
   * A relative destination is resolved before any value is derived from it.
   */
  public function testRelativeDestinationIsResolved(): void {
    $this->installProject();

    $cwd = getcwd();
    $this->assertNotFalse($cwd);
    chdir(self::$sut);

    try {
      $output = $this->runConfigure([
        '--' . ConfigureCommand::OPTION_DESTINATION => '.',
        '--' . ConfigureCommand::OPTION_NO_INTERACTION => TRUE,
        '--' . ConfigureCommand::OPTION_DRY_RUN => TRUE,
      ]);
    }
    finally {
      chdir($cwd);
    }

    $answers = json_decode(trim($output), TRUE);
    $this->assertIsArray($answers);
    $this->assertNotSame('.', $answers[Name::id()], 'A relative destination should not reach the derived values literally');
  }

  /**
   * Applying to a directory that is not a Vortex project is refused.
   */
  public function testConfigureRefusesOtherProjects(): void {
    $this->runConfigure([
      '--' . ConfigureCommand::OPTION_DESTINATION => self::$sut,
      '--' . ConfigureCommand::OPTION_NO_INTERACTION => TRUE,
      '--' . ConfigureCommand::OPTION_YES => TRUE,
    ], TRUE);

    $this->assertApplicationAnyOutputContainsOrNot([
      '* is not a Vortex project, so there is nothing to configure',
    ]);
  }

  /**
   * A run that nobody can approve stops before it writes.
   */
  public function testScriptedRunNeedsApproval(): void {
    $this->installProject();
    $before = $this->snapshotOf(self::$sut);

    $this->runConfigure($this->configureOptions(TRUE), TRUE);

    $this->assertApplicationAnyOutputContainsOrNot(['* Use --yes to write the answers, or --dry-run to read them.']);
    $this->assertSame($before, $this->snapshotOf(self::$sut));
  }

  /**
   * A cancelled run writes nothing and has its own exit code.
   */
  public function testCancelledRunWritesNothing(): void {
    $this->installProject();
    $before = $this->snapshotOf(self::$sut);

    $command = new class() extends ConfigureCommand {

      protected function isWriteApproved(InputInterface $input, string $dir, bool $interactive): bool {
        return FALSE;
      }

    };
    static::applicationInitFromCommand($command);
    $this->applicationRun(['--' . ConfigureCommand::OPTION_DESTINATION => self::$sut, '--' . ConfigureCommand::OPTION_NO_INTERACTION => TRUE, '--' . ConfigureCommand::OPTION_YES => TRUE], [], TRUE);

    $this->assertSame(ConfigureCommand::EXIT_CANCELLED, $this->applicationGetTester()->getStatusCode());
    $this->assertSame($before, $this->snapshotOf(self::$sut));
  }

  /**
   * A copy of the template becomes a project without a download.
   */
  #[DataProvider('dataProviderTemplateBecomesProject')]
  public function testTemplateBecomesProject(string $webroot): void {
    $this->copyTemplate();
    File::dump(self::$sut . '/vendor/composer/installed.json', (string) json_encode(['packages' => [['name' => 'drupal/core', 'install-path' => '../../web/core']]]));
    File::dump(self::$sut . '/web/core/README.txt', "your_site\n");

    $this->runConfigure([
      '--' . ConfigureCommand::OPTION_DESTINATION => self::$sut,
      '--' . ConfigureCommand::OPTION_YES => TRUE,
      '--' . ConfigureCommand::OPTION_PROMPTS => (string) json_encode([Name::id() => 'Death Star', Webroot::id() => $webroot]),
    ]);

    $this->assertDirectoryDoesNotExist(self::$sut . '/.vortex');
    $this->assertFileDoesNotExist(self::$sut . '/README.dist.md');
    $this->assertStringContainsString('Death Star', (string) file_get_contents(self::$sut . '/README.md'));
    $this->assertTrue(Project::isVortex(self::$sut));
    $this->assertSame("your_site\n", file_get_contents(self::$sut . '/' . $webroot . '/core/README.txt'), 'Installed packages should not change');
    $this->assertDirectoryNotContainsString(self::$sut, '#;<', ['vendor', $webroot . '/core']);
    $this->assertDirectoryNotContainsString(self::$sut, 'your_site', ['vendor', $webroot . '/core']);
  }

  /**
   * Data provider for testTemplateBecomesProject().
   *
   * @return \Iterator<string, array{string}>
   *   Test data.
   */
  public static function dataProviderTemplateBecomesProject(): \Iterator {
    yield 'shipped web root' => ['web'];
    yield 'renamed web root' => ['docroot'];
  }

  /**
   * The project replaces the package name and description of the template.
   */
  #[DataProvider('dataProviderTemplatePackageBecomesProject')]
  public function testTemplatePackageBecomesProject(array $prompts, string $name, string $description): void {
    $this->copyTemplate();
    $this->assertSame('drevops/vortex', $this->composerJson()['name']);

    $this->runConfigure([
      '--' . ConfigureCommand::OPTION_DESTINATION => self::$sut,
      '--' . ConfigureCommand::OPTION_YES => TRUE,
      '--' . ConfigureCommand::OPTION_PROMPTS => (string) json_encode($prompts),
    ]);

    $this->assertSame($name, $this->composerJson()['name']);
    $this->assertSame($description, $this->composerJson()['description']);
    $this->assertFileContainsString(self::$sut . '/composer.json', $description, 'The description should not have escaped characters');
    $this->assertFileContainsString(self::$sut . '/README.md', $description, 'The README should have the same description');
  }

  /**
   * Data provider for testTemplatePackageBecomesProject().
   *
   * @return \Iterator<string, array{array<string, string>, string, string}>
   *   Test data.
   */
  public static function dataProviderTemplatePackageBecomesProject(): \Iterator {
    yield 'derived' => [
      [Name::id() => 'Death Star'],
      'death_star_org/death_star',
      'Drupal 11 implementation of Death Star for Death Star Org',
    ];
    yield 'answered' => [
      [Name::id() => 'Death Star', MachineName::id() => 'ds1', Org::id() => 'Galactic Empire', OrgMachineName::id() => 'empire'],
      'empire/ds1',
      'Drupal 11 implementation of Death Star for Galactic Empire',
    ];
    yield 'non-ASCII' => [
      [Name::id() => 'Café Site', MachineName::id() => 'cafe', Org::id() => 'Café Org', OrgMachineName::id() => 'cafe_org'],
      'cafe_org/cafe',
      'Drupal 11 implementation of Café Site for Café Org',
    ];
  }

  /**
   * The project has none of the scripts that create it.
   */
  #[DataProvider('dataProviderProjectHasNoCreationScripts')]
  public function testProjectHasNoCreationScripts(array $scripts, ?array $expected): void {
    $this->copyTemplate();
    $composer_json = $this->composerJson();
    $this->assertIsArray($composer_json['scripts']);
    $this->assertEqualsCanonicalizing(['post-create-project-cmd', 'post-root-package-install'], array_keys($composer_json['scripts']));
    $composer_json['scripts'] += $scripts;
    File::dump(self::$sut . '/composer.json', (string) json_encode($composer_json));

    $this->runConfigure($this->configureOptions(FALSE, ['--' . ConfigureCommand::OPTION_YES => TRUE]));

    $this->assertSame($expected, $this->composerJson()['scripts'] ?? NULL);
  }

  /**
   * Data provider for testProjectHasNoCreationScripts().
   *
   * @return \Iterator<string, array{array<string, string>, array<string, string>|null}>
   *   Test data.
   */
  public static function dataProviderProjectHasNoCreationScripts(): \Iterator {
    yield 'shipped scripts' => [[], NULL];
    yield 'another script' => [['post-install-cmd' => 'true'], ['post-install-cmd' => 'true']];
  }

  /**
   * An existing project keeps the package name and description it has.
   */
  public function testExistingProjectKeepsItsPackage(): void {
    $this->installProject();
    File::dump(self::$sut . '/composer.json', (string) json_encode(['name' => 'empire/ds1', 'description' => 'Own description'] + $this->composerJson()));

    $this->runConfigure($this->configureOptions(FALSE, ['--' . ConfigureCommand::OPTION_YES => TRUE]));

    $this->assertFileDoesNotExist(self::$sut . '/AGENTS.md');
    $this->assertSame('empire/ds1', $this->composerJson()['name']);
    $this->assertSame('Own description', $this->composerJson()['description']);
  }

  /**
   * An existing project keeps its own files when an answer changes.
   */
  #[DataProvider('dataProviderExistingProjectKeepsItsFiles')]
  public function testExistingProjectKeepsItsFiles(string $webroot): void {
    $this->installProject([InstallCommand::OPTION_PROMPTS => (string) json_encode([Webroot::id() => $webroot])]);

    $custom = [
      'LICENSE' => 'Proprietary',
      'SECURITY.md' => 'Contact the owner',
      'CONTRIBUTING.md' => 'Ask first',
      'CLAUDE.local.md' => "#; a comment\n\n\n\ntrailing  \n",
      'scripts/custom.sh' => "echo web/index.php\n",
      $webroot . '/themes/custom/own_theme/own_theme.info.yml' => "name: Own\n",
    ];

    foreach ($custom as $path => $content) {
      File::dump(self::$sut . '/' . $path, $content);
    }

    File::replaceContentInFile(self::$sut . '/.env', '/^DRUPAL_THEME=.*$/m', 'DRUPAL_THEME=own_theme');

    $this->runConfigure($this->configureOptions(FALSE, ['--' . ConfigureCommand::OPTION_YES => TRUE]));

    $this->assertFileDoesNotExist(self::$sut . '/AGENTS.md');

    foreach ($custom as $path => $content) {
      $this->assertSame($content, @file_get_contents(self::$sut . '/' . $path), sprintf('%s should not change', $path));
    }
  }

  /**
   * Data provider for testExistingProjectKeepsItsFiles().
   *
   * @return \Iterator<string, array{string}>
   *   Test data.
   */
  public static function dataProviderExistingProjectKeepsItsFiles(): \Iterator {
    yield 'shipped web root' => ['web'];
    yield 'renamed web root' => ['docroot'];
  }

  /**
   * The agent surface answers on the configure verb as well.
   */
  #[DataProvider('dataProviderConfigureExposesAgentSurface')]
  public function testConfigureExposesAgentSurface(string $option, string $expected): void {
    $output = $this->runConfigure(['--' . $option => TRUE]);

    $this->assertStringContainsString($expected, $output);
  }

  /**
   * Data provider for testConfigureExposesAgentSurface().
   *
   * @return \Iterator<string, array{string, string}>
   *   Test data.
   */
  public static function dataProviderConfigureExposesAgentSurface(): \Iterator {
    yield 'schema' => [ConfigureCommand::OPTION_SCHEMA, '"prompts"'];
    yield 'agent help' => [ConfigureCommand::OPTION_AGENT_HELP, 'AI Agent Instructions'];
  }

  /**
   * Options that answer one file-controlling question with "no".
   *
   * The answer is one the handlers can act on in an already-installed project,
   * so a run that honours it leaves a visible trace on disk. Each route carries
   * the answer the way that route is meant to: the flag route takes it from the
   * environment, so it is not silently also carrying the option that makes the
   * other route scripted.
   *
   * @param bool $no_interaction
   *   Whether the run is scripted by the flag rather than by answers.
   * @param array<string, mixed> $extra
   *   Options to add.
   *
   * @return array<string, mixed>
   *   The command options.
   */
  protected function configureOptions(bool $no_interaction, array $extra = []): array {
    $options = ['--' . ConfigureCommand::OPTION_DESTINATION => self::$sut] + $extra;

    if (!$no_interaction) {
      $options['--' . ConfigureCommand::OPTION_PROMPTS] = (string) json_encode([AiCodeInstructions::id() => FALSE]);

      return $options;
    }

    Env::put(AiCodeInstructions::envName(), '0');
    $options['--' . ConfigureCommand::OPTION_NO_INTERACTION] = TRUE;

    return $options;
  }

  /**
   * Run the configure command against a fresh application.
   */
  protected function runConfigure(array $options, bool $expect_failure = FALSE): string {
    $command = new ConfigureCommand();
    static::applicationInitFromCommand($command);

    return $this->applicationRun($options, [], $expect_failure);
  }

  /**
   * Install Vortex into the destination so there is a project to reconfigure.
   */
  protected function installProject(array $options = []): void {
    Env::put(Config::IS_DEMO_DB_FETCH_SKIP, '1');

    static::applicationInitFromCommand(InstallCommand::class);

    $this->runNonInteractiveInstall(options: $options);
  }

  /**
   * Read composer.json of the destination.
   *
   * @return array<string, mixed>
   *   The decoded content.
   */
  protected function composerJson(): array {
    $data = json_decode(File::read(self::$sut . '/composer.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertIsArray($data);

    return $data;
  }

  /**
   * Copy the tracked files of the template into the destination.
   */
  protected function copyTemplate(): void {
    $root = File::dir(static::$root);
    $process = new Process(['git', 'ls-files', '-z', '--', '.', ':!.vortex'], $root);
    $process->mustRun();

    foreach (array_filter(explode("\0", $process->getOutput())) as $path) {
      if (file_exists($root . '/' . $path)) {
        File::copy($root . '/' . $path, self::$sut . '/' . $path);
      }
    }

    File::dump(self::$sut . '/.vortex/README.md', 'Maintenance');
  }

  /**
   * Capture the content of every file in a directory, keyed by relative path.
   *
   * @return array<string, string>
   *   File contents keyed by path.
   */
  protected function snapshotOf(string $dir): array {
    $snapshot = [];

    foreach (File::scandir($dir, File::ignoredPaths()) as $path) {
      $snapshot[str_replace($dir, '', (string) $path)] = (string) file_get_contents((string) $path);
    }

    return $snapshot;
  }

}
