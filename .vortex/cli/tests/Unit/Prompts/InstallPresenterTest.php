<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Tests\Unit\Prompts;

use DrevOps\VortexCli\Downloader\Artifact;
use DrevOps\VortexCli\Downloader\RepositoryDownloader;
use DrevOps\VortexCli\Prompts\Handlers\Starter;
use DrevOps\VortexCli\Prompts\InstallPresenter;
use DrevOps\PhpTui\Answers\Answers;
use DrevOps\VortexCli\Process\Processor;
use DrevOps\VortexCli\Tests\Unit\UnitTestCase;
use DrevOps\VortexCli\Utils\Config;
use DrevOps\VortexCli\Utils\InstallReport;
use DrevOps\VortexCli\Utils\Tui;
use DrevOps\VortexCli\Utils\UpdateRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests for the InstallPresenter class.
 */
#[CoversClass(InstallPresenter::class)]
class InstallPresenterTest extends UnitTestCase {

  protected BufferedOutput $output;

  protected function setUp(): void {
    parent::setUp();

    $this->output = new BufferedOutput();
    Tui::init($this->output, FALSE);
  }

  public function testConstructor(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $this->assertInstanceOf(InstallPresenter::class, $presenter);
  }

  public function testSetAnswers(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $mock_processor = $this->createStub(Processor::class);
    $presenter->setAnswers(new Answers(), $mock_processor);

    // No exception means success - the answer set was accepted.
    $this->addToAssertionCount(1);
  }

  #[DataProvider('dataProviderHeaderWithStableArtifact')]
  public function testHeaderWithStableArtifact(bool $is_vortex_project, bool $no_interaction): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $config->set(Config::IS_VORTEX_PROJECT, $is_vortex_project);
    $config->setNoInteraction($no_interaction);
    $presenter = new InstallPresenter($config);

    $artifact = Artifact::fromUri(NULL);
    $presenter->header($artifact, '1.0.0');

    $output = $this->output->fetch();
    $this->assertStringContainsString('Vortex', $output);
    $this->assertStringContainsString('1.0.0', $output);
    $this->assertStringContainsString('stable', $output);
  }

  public static function dataProviderHeaderWithStableArtifact(): \Iterator {
    yield 'new project, interactive' => [FALSE, FALSE];
    yield 'new project, non-interactive' => [FALSE, TRUE];
    yield 'existing project, interactive' => [TRUE, FALSE];
    yield 'existing project, non-interactive' => [TRUE, TRUE];
  }

  public function testHeaderWithDevelopmentArtifact(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $artifact = Artifact::fromUri(RepositoryDownloader::DEFAULT_REPO . '#' . RepositoryDownloader::REF_HEAD);
    $presenter->header($artifact, '1.0.0');

    $output = $this->output->fetch();
    $this->assertStringContainsString('development', $output);
  }

  public function testHeaderWithCustomArtifact(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $artifact = Artifact::fromUri('https://github.com/drevops/vortex.git#abc123');
    $presenter->header($artifact, '1.0.0');

    $output = $this->output->fetch();
    $this->assertStringContainsString('custom', $output);
    $this->assertStringContainsString('abc123', $output);
  }

  public function testHeaderRendersVersionAsGiven(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $artifact = Artifact::fromUri(NULL);
    $presenter->header($artifact, 'development');

    $output = $this->output->fetch();
    $this->assertStringContainsString('CLI version: development', $output);
  }

  public function testHeaderInteractiveShowsControls(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $config->setNoInteraction(FALSE);
    $presenter = new InstallPresenter($config);

    $artifact = Artifact::fromUri(NULL);
    $presenter->header($artifact, '1.0.0');

    $output = $this->output->fetch();
    $this->assertStringContainsString('Ctrl+C', $output);
    $this->assertStringContainsString('Ctrl+U', $output);
  }

  public function testHeaderNonInteractiveHidesControls(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $config->setNoInteraction(TRUE);
    $presenter = new InstallPresenter($config);

    $artifact = Artifact::fromUri(NULL);
    $presenter->header($artifact, '1.0.0');

    $output = $this->output->fetch();
    $this->assertStringNotContainsString('Ctrl+C', $output);
    $this->assertStringNotContainsString('Ctrl+U', $output);
    $this->assertStringContainsString('non-interactive', $output);
  }

  public function testHeaderExistingVortexProject(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $config->set(Config::IS_VORTEX_PROJECT, TRUE);
    $presenter = new InstallPresenter($config);

    $artifact = Artifact::fromUri(NULL);
    $presenter->header($artifact, '1.0.0');

    $output = $this->output->fetch();
    $this->assertStringContainsString('already installed', $output);
  }

  public function testFooterNewProject(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $config->set(Config::IS_VORTEX_PROJECT, FALSE);
    $presenter = new InstallPresenter($config);

    $presenter->footer();

    $output = $this->output->fetch();
    $this->assertStringContainsString('Finished installing Vortex', $output);
    $this->assertStringContainsString('git add -A', $output);
    $this->assertStringContainsString('git commit', $output);
  }

  public function testFooterExistingProject(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $config->set(Config::IS_VORTEX_PROJECT, TRUE);
    $presenter = new InstallPresenter($config);

    $presenter->footer();

    $output = $this->output->fetch();
    $this->assertStringContainsString('Finished updating Vortex', $output);
    $this->assertStringContainsString('review the changes', $output);
    $this->assertStringNotContainsString('git add -A', $output);
    $this->assertStringNotContainsString('Project changes replaced by this update', $output);
  }

  public function testFooterExistingProjectWithReplacedChanges(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $config->set(Config::IS_VORTEX_PROJECT, TRUE);
    $presenter = new InstallPresenter($config);

    $presenter->footer('/tmp/dst/' . UpdateRegistry::FILE);

    $output = $this->output->fetch();
    $this->assertStringContainsString('Finished updating Vortex', $output);
    $this->assertStringContainsString('Project changes replaced by this update are recorded in:', $output);
    $this->assertStringContainsString(UpdateRegistry::FILE, $output);
    $this->assertStringNotContainsString('/tmp/dst/' . UpdateRegistry::FILE, $output, 'The registry is shown relative to the project.');
    $this->assertStringNotContainsString('Files:', $output, 'Nothing is reported without a report file.');
  }

  /**
   * @param bool $is_vortex_project
   *   Whether the destination already runs Vortex.
   * @param string|null $registry_file
   *   Path of the update registry, relative to the destination.
   * @param array<int, string> $expected
   *   Substrings the footer must contain, in order.
   */
  #[DataProvider('dataProviderFooterReport')]
  public function testFooterReport(bool $is_vortex_project, ?string $registry_file, array $expected): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $config->set(Config::IS_VORTEX_PROJECT, $is_vortex_project);
    $presenter = new InstallPresenter($config);

    $presenter->footer(
      $registry_file === NULL ? NULL : '/tmp/dst/' . $registry_file,
      '/tmp/dst/.logs/vortex-install-2026-10-30-101500.md',
      [InstallReport::STATUS_ADDED => 2, InstallReport::STATUS_UPDATED => 5, InstallReport::STATUS_OVERWRITTEN => 1],
    );

    $output = $this->output->fetch();
    $offset = 0;

    foreach ($expected as $needle) {
      $position = strpos($output, $needle, $offset);
      $this->assertNotFalse($position, sprintf('Footer contains "%s" after offset %d.', $needle, $offset));
      $offset = $position + strlen($needle);
    }
  }

  public static function dataProviderFooterReport(): \Iterator {
    $summary = 'Files: 2 added, 5 updated, 1 overwritten';
    $path = '.logs/vortex-install-2026-10-30-101500.md';

    yield 'installation' => [FALSE, NULL, ['Finished installing Vortex', 'git commit', $summary, 'Status and diff of every file are recorded in:', $path]];
    yield 'update' => [TRUE, NULL, ['Finished updating Vortex', 'review the changes', $summary, 'Status and diff of every file are recorded in:', $path]];
    yield 'update with registry' => [TRUE, '.logs/vortex-update.md', ['Finished updating Vortex', $summary, $path, 'Project changes replaced by this update are recorded in:', '.logs/vortex-update.md']];
  }

  public function testFooterBuildSucceeded(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $mock_processor = $this->createMock(Processor::class);
    $mock_processor->expects($this->once())->method('postBuild')
      ->with($this->anything(), $this->anything(), InstallPresenter::BUILD_RESULT_SUCCESS)
      ->willReturn('');
    $presenter->setAnswers(new Answers(), $mock_processor);

    $presenter->footerBuildSucceeded();

    $output = $this->output->fetch();
    $this->assertStringContainsString('Site is ready', $output);
    $this->assertStringContainsString('ahoy info', $output);
    $this->assertStringContainsString('ahoy login', $output);
  }

  public function testFooterBuildSucceededWithHandlerOutput(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $mock_processor = $this->createMock(Processor::class);
    $mock_processor->expects($this->once())->method('postBuild')
      ->with($this->anything(), $this->anything(), InstallPresenter::BUILD_RESULT_SUCCESS)
      ->willReturn('Setup GitHub Actions: ...');
    $presenter->setAnswers(new Answers(), $mock_processor);

    $presenter->footerBuildSucceeded();

    $output = $this->output->fetch();
    $this->assertStringContainsString('Setup GitHub Actions', $output);
  }

  #[DataProvider('dataProviderFooterBuildSkipped')]
  public function testFooterBuildSkipped(string $starter, bool $expect_profile_command, bool $expect_export_db): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $mock_processor = $this->createMock(Processor::class);
    $mock_processor->expects($this->once())->method('postBuild')
      ->with($this->anything(), $this->anything(), InstallPresenter::BUILD_RESULT_SKIPPED)
      ->willReturn('');
    $presenter->setAnswers(new Answers([Starter::id() => $starter]), $mock_processor);

    $presenter->footerBuildSkipped();

    $output = $this->output->fetch();
    $this->assertStringContainsString('Ready to build', $output);
    $this->assertStringContainsString('Build the site', $output);

    if ($expect_profile_command) {
      $this->assertStringContainsString('VORTEX_PROVISION_TYPE=profile ahoy build', $output);
    }
    else {
      $this->assertStringNotContainsString('VORTEX_PROVISION_TYPE=profile', $output);
    }

    if ($expect_export_db) {
      $this->assertStringContainsString('ahoy export-db', $output);
    }
    else {
      $this->assertStringNotContainsString('ahoy export-db', $output);
    }
  }

  public static function dataProviderFooterBuildSkipped(): \Iterator {
    yield 'demo database starter' => [
      Starter::LOAD_DATABASE_DEMO,
      FALSE,
      FALSE,
    ];
    yield 'core profile starter' => [
      Starter::INSTALL_PROFILE_CORE,
      TRUE,
      TRUE,
    ];
    yield 'drupalcms profile starter' => [
      Starter::INSTALL_PROFILE_DRUPALCMS,
      TRUE,
      TRUE,
    ];
  }

  public function testFooterBuildSkippedDefaultsToDemo(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $mock_processor = $this->createStub(Processor::class);
    $mock_processor->method('postBuild')->willReturn('');
    $presenter->setAnswers(new Answers(), $mock_processor);

    $presenter->footerBuildSkipped();

    $output = $this->output->fetch();
    // Default is demo mode - no profile command.
    $this->assertStringNotContainsString('VORTEX_PROVISION_TYPE=profile', $output);
  }

  public function testFooterBuildFailed(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $mock_processor = $this->createMock(Processor::class);
    $mock_processor->expects($this->once())->method('postBuild')
      ->with($this->anything(), $this->anything(), InstallPresenter::BUILD_RESULT_FAILED)
      ->willReturn('');
    $presenter->setAnswers(new Answers(), $mock_processor);

    $presenter->footerBuildFailed();

    $output = $this->output->fetch();
    $this->assertStringContainsString('Build encountered errors', $output);
    $this->assertStringContainsString('build process failed', $output);
    $this->assertStringContainsString('Troubleshooting', $output);
    $this->assertStringContainsString('ahoy logs', $output);
    $this->assertStringContainsString('ahoy build', $output);
    $this->assertStringContainsString('ahoy doctor', $output);
  }

  public function testFooterBuildFailedWithHandlerOutput(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $mock_processor = $this->createMock(Processor::class);
    $mock_processor->expects($this->once())->method('postBuild')
      ->with($this->anything(), $this->anything(), InstallPresenter::BUILD_RESULT_FAILED)
      ->willReturn('Check hosting config');
    $presenter->setAnswers(new Answers(), $mock_processor);

    $presenter->footerBuildFailed();

    $output = $this->output->fetch();
    $this->assertStringContainsString('Check hosting config', $output);
  }

  #[DataProvider('dataProviderBuildResultConstants')]
  public function testBuildResultConstants(string $constant, string $expected): void {
    $this->assertSame($expected, $constant);
  }

  public static function dataProviderBuildResultConstants(): \Iterator {
    yield 'success' => [InstallPresenter::BUILD_RESULT_SUCCESS, 'success'];
    yield 'skipped' => [InstallPresenter::BUILD_RESULT_SKIPPED, 'skipped'];
    yield 'failed' => [InstallPresenter::BUILD_RESULT_FAILED, 'failed'];
  }

}
