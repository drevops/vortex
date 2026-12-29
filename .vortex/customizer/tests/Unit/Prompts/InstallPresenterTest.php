<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Prompts;

use DrevOps\VortexCustomizer\Downloader\Artifact;
use DrevOps\VortexCustomizer\Downloader\RepositoryDownloader;
use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\DataFlow;
use DrevOps\VortexCustomizer\Prompts\Handlers\HostingProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Starter;
use DrevOps\VortexCustomizer\Prompts\InstallPresenter;
use DrevOps\PhpTui\Answers\Answers;
use DrevOps\VortexCustomizer\Process\Processor;
use DrevOps\VortexCustomizer\Tests\Unit\UnitTestCase;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\InstallReport;
use DrevOps\VortexCustomizer\Utils\Tui;
use DrevOps\VortexCustomizer\Utils\UpdateRegistry;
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
    $this->assertStringContainsString('Customizer version: development', $output);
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

  #[DataProvider('dataProviderFooterBuild')]
  public function testFooterBuild(string $starter, bool $expect_profile_command, bool $expect_export_db): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $mock_processor = $this->createMock(Processor::class);
    $mock_processor->expects($this->once())->method('postInstall')
      ->willReturn('');
    $presenter->setAnswers(new Answers([Starter::id() => $starter]), $mock_processor);

    $presenter->footerBuild();

    $output = $this->output->fetch();
    $this->assertStringContainsString('Ready to build', $output);
    $this->assertStringContainsString('Build the site', $output);

    if ($expect_profile_command) {
      $this->assertStringContainsString('VORTEX_PROVISION_TYPE=profile ahoy fresh', $output);
    }
    else {
      $this->assertStringNotContainsString('VORTEX_PROVISION_TYPE=profile', $output);
      $this->assertStringContainsString('ahoy fresh', $output);
    }

    if ($expect_export_db) {
      $this->assertStringContainsString('vortex export db', $output);
    }
    else {
      $this->assertStringNotContainsString('vortex export db', $output);
    }
  }

  public static function dataProviderFooterBuild(): \Iterator {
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

  public function testFooterBuildDefaultsToDemo(): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $presenter = new InstallPresenter($config);

    $mock_processor = $this->createStub(Processor::class);
    $mock_processor->method('postInstall')->willReturn('');
    $presenter->setAnswers(new Answers(), $mock_processor);

    $presenter->footerBuild();

    $output = $this->output->fetch();
    // Default is demo mode - no profile command.
    $this->assertStringNotContainsString('VORTEX_PROVISION_TYPE=profile', $output);
  }

  #[DataProvider('dataProviderFooterBuildPull')]
  public function testFooterBuildPull(string $flow, string $from, bool $is_demo, array $expected): void {
    file_put_contents(static::$sut . '/.env', 'VORTEX_DB_PULL_FROM=' . $from . PHP_EOL);

    $config = new Config('/tmp/root', static::$sut, '/tmp/tmp');
    $config->set(Config::IS_DEMO, $is_demo);
    $presenter = new InstallPresenter($config);
    $presenter->setAnswers(new Answers([DataFlow::id() => $flow, CiProvider::id() => CiProvider::NONE, HostingProvider::id() => HostingProvider::NONE]));

    $presenter->footerBuild();

    preg_match_all('/scripts\/vortex-tooling\.sh|ahoy up|vortex pull db/', $this->output->fetch(), $matches);
    $this->assertSame($expected, $matches[0]);
  }

  public static function dataProviderFooterBuildPull(): \Iterator {
    $pull = ['scripts/vortex-tooling.sh', 'vortex pull db'];

    yield 'sanitized pull from an origin' => [DataFlow::SANITIZED_PULL, 'origin', FALSE, ['scripts/vortex-tooling.sh', 'ahoy up', 'vortex pull db']];
    yield 'sanitized pull from Production' => [DataFlow::SANITIZED_PULL, 'prod', FALSE, $pull];
    yield 'raw pull from an origin' => [DataFlow::RAW_PULL, 'origin', FALSE, $pull];
    yield 'sanitized push' => [DataFlow::SANITIZED_PUSH, 'depot', FALSE, $pull];
    yield 'database image' => [DataFlow::SANITIZED_PUSH_IMAGE, 'depot2', FALSE, []];
    yield 'demo database' => [DataFlow::SANITIZED_PULL, 'origin', TRUE, []];
  }

  #[DataProvider('dataProviderFooterBuildSetup')]
  public function testFooterBuildSetup(bool $is_vortex_project, array $answers, array $present, array $absent): void {
    $config = new Config('/tmp/root', '/tmp/dst', '/tmp/tmp');
    $config->set(Config::IS_VORTEX_PROJECT, $is_vortex_project);
    $presenter = new InstallPresenter($config);
    $presenter->setAnswers(new Answers($answers));

    $presenter->footerBuild();

    $output = $this->output->fetch();
    $this->assertStringContainsString('Ready to build', $output);

    foreach ($present as $needle) {
      $this->assertStringContainsString($needle, $output);
    }

    foreach ($absent as $needle) {
      $this->assertStringNotContainsString($needle, $output);
    }
  }

  public static function dataProviderFooterBuildSetup(): \Iterator {
    yield 'GitHub Actions and Acquia' => [
      FALSE,
      [CiProvider::id() => CiProvider::GITHUB_ACTIONS, HostingProvider::id() => HostingProvider::ACQUIA],
      ['Setup GitHub Actions:', 'Setup Acquia hosting:'],
      ['Setup CircleCI:', 'Setup Lagoon hosting:'],
    ];
    yield 'CircleCI and Lagoon' => [
      FALSE,
      [CiProvider::id() => CiProvider::CIRCLECI, HostingProvider::id() => HostingProvider::LAGOON],
      ['Setup CircleCI:', 'Setup Lagoon hosting:'],
      ['Setup GitHub Actions:', 'Setup Acquia hosting:'],
    ];
    yield 'no provider' => [
      FALSE,
      [CiProvider::id() => CiProvider::NONE, HostingProvider::id() => HostingProvider::NONE],
      [],
      ['Setup'],
    ];
    yield 'existing project' => [
      TRUE,
      [CiProvider::id() => CiProvider::GITHUB_ACTIONS, HostingProvider::id() => HostingProvider::ACQUIA],
      [],
      ['Setup'],
    ];
  }

}
