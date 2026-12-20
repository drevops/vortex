<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Tests\Functional\Handlers;

use DrevOps\VortexCli\Command\InstallCommand;
use DrevOps\VortexCli\Tests\Functional\FunctionalTestCase;
use DrevOps\VortexCli\Tests\Traits\WorkflowTrait;
use DrevOps\VortexCli\Utils\File;
use Laravel\SerializableClosure\SerializableClosure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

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
    $expected = empty($expected) ? ['Welcome to the Vortex CLI non-interactive'] : $expected;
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

  protected function assertCommon(): void {
    if (file_exists(static::$root . '/scripts/vortex.yml')) {
      $this->assertFileEquals(static::$root . '/tests/behat/fixtures/image.jpg', static::$sut . '/tests/behat/fixtures/image.jpg', 'Binary files were not modified.');
    }

    $this->assertYamlFileIsValid('.ahoy.yml');
    $this->assertJsonFileIsValid('composer.json');
    $this->assertWorkflowsFollowRules(static::$sut . '/.github/workflows');
  }

}
