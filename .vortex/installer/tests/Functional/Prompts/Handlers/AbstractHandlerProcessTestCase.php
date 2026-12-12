<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Command\InstallCommand;
use DrevOps\VortexInstaller\Tests\Functional\FunctionalTestCase;
use DrevOps\VortexInstaller\Tests\Traits\WorkflowTrait;
use DrevOps\VortexInstaller\Utils\File;
use Laravel\SerializableClosure\SerializableClosure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Abstract base class for installer tests.
 *
 * Provides common test logic for all installer test scenarios.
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

    $expected = empty($expected) ? ['Welcome to the Vortex non-interactive installer'] : $expected;
    $this->assertApplicationOutputContains($expected);

    $baseline = File::dir(static::$fixtures . '/../' . self::BASELINE_DIR);
    $this->replaceVersions(static::$sut);

    // A snapshot stores a scenario as diffs of the baseline, and reads any
    // file with a hunk header as one. A patch file moved to a path that the
    // baseline does not have cannot be stored, so it is compared with the
    // baseline copy here and left out of the snapshot.
    if (is_dir(static::$sut . '/src/patches')) {
      foreach (glob($baseline . '/patches/*.patch') ?: [] as $patch) {
        $this->assertFileExists(static::$sut . '/src/patches/' . basename($patch), 'Patch file was moved with the application.');
      }
    }
    foreach (glob(static::$sut . '/src/patches/*.patch') ?: [] as $patch) {
      $this->assertFileEquals($baseline . '/patches/' . basename($patch), $patch, 'Patch file was not modified by the move.');
      File::remove($patch);
    }

    $this->assertSnapshotMatchesBaseline($baseline, static::$fixtures, static::$sut);

    $this->assertCommon();

    if ($after instanceof SerializableClosure) {
      $after = static::cu($after);
      $after($this);
    }
  }

  abstract public static function dataProviderHandlerProcess(): \Iterator;

  protected function assertCommon(): void {
    if (File::exists(static::$root . '/scripts/vortex.yml')) {
      $this->assertFileEquals(static::$root . '/tests/behat/fixtures/image.jpg', static::$sut . '/tests/behat/fixtures/image.jpg', 'Binary files were not modified.');
    }

    $this->assertYamlFileIsValid('.ahoy.yml');
    // The application, with its composer.json, may be in its own directory.
    $this->assertJsonFileIsValid(File::exists(static::$sut . '/src/composer.json') ? 'src/composer.json' : 'composer.json');
    $this->assertWorkflowsFollowRules(static::$sut . '/.github/workflows');
  }

}
