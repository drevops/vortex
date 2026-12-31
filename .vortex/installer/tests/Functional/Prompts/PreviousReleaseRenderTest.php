<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts;

use AlexSkrypnyk\PhpunitHelpers\Traits\ProcessTrait;
use AlexSkrypnyk\Snapshot\Rules\Rules;
use DrevOps\VortexInstaller\Command\InstallCommand;
use DrevOps\VortexInstaller\Downloader\Artifact;
use DrevOps\VortexInstaller\Downloader\Downloader;
use DrevOps\VortexInstaller\Downloader\RepositoryDownloader;
use DrevOps\VortexInstaller\Prompts\PromptManager;
use DrevOps\VortexInstaller\Tests\Functional\FunctionalTestCase;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\OptionsResolver;
use DrevOps\VortexInstaller\Utils\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use function DrevOps\VortexInstaller\VerifyRelease\verify_checksums;

/**
 * Tests that the last release renders the way its own installer rendered it.
 *
 * An update compares the project with the version it runs, rendered by the
 * current handlers. A file they render differently is reported as a change
 * that the project made.
 */
#[CoversClass(PromptManager::class)]
class PreviousReleaseRenderTest extends FunctionalTestCase {

  use ProcessTrait;

  /**
   * URL of a file attached to a release.
   */
  const ASSET_URL = 'https://github.com/drevops/vortex/releases/download/%s/%s';

  /**
   * Directory shared by the tests, holding the template and the installer.
   */
  protected static ?string $releaseDir = NULL;

  /**
   * The last release of this major version.
   */
  protected static ?string $release = NULL;

  /**
   * {@inheritdoc}
   */
  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    require_once __DIR__ . '/../../../verify-release.php';
  }

  /**
   * {@inheritdoc}
   */
  public static function tearDownAfterClass(): void {
    if (static::$releaseDir !== NULL) {
      File::remove(static::$releaseDir);
      static::$releaseDir = NULL;
    }

    parent::tearDownAfterClass();
  }

  protected function setUp(): void {
    parent::setUp();

    static::tuiSetUp();

    if (PHP_OS_FAMILY === 'Windows') {
      $this->markTestSkipped('A released installer may not support Windows, and the comparison is the same on every platform.');
    }

    // The GitHub API limits requests without a token. Everything else is public
    // and runs without one.
    $release = static::$release ?? static::findRelease();
    static::envUnsetProjectVars();

    if ($release === NULL) {
      $this->markTestSkipped('This major version has no release yet.');
    }

    static::$release = $release;
    static::$releaseDir ??= static::downloadRelease($release);

    // A project holds its own database dump, so it does not run in demo mode.
    Env::put(Config::IS_DEMO, '0');

    static::$sut = File::mkdir(static::$workspace . DIRECTORY_SEPARATOR . 'star_wars');
  }

  protected function tearDown(): void {
    $this->processTearDown();

    parent::tearDown();
  }

  #[DataProvider('dataProviderRenderMatchesReleasedInstaller')]
  public function testRenderMatchesReleasedInstaller(array $prompts): void {
    $this->installWithReleasedInstaller($prompts);

    $rendered = $this->renderAsInstalled();

    $rules = Rules::create()->skip('.git/', '.env.local');
    $message = sprintf('The current installer renders %s differently from its own installer. [left] is what the released installer wrote, [right] is what the current one renders.', static::$release);
    $this->assertDirectoriesIdentical(static::$sut, $rendered, $rules, message: $message);
  }

  public static function dataProviderRenderMatchesReleasedInstaller(): \Iterator {
    yield 'defaults' => [
      [],
    ];
    yield 'Lagoon' => [
      [
        'hosting_provider' => 'lagoon',
        'deploy_types' => ['lagoon'],
        'database_fetch_source' => 'lagoon',
        'migration' => TRUE,
        'migration_fetch_source' => 'lagoon',
        'custom_modules' => ['base'],
      ],
    ];
    yield 'Acquia' => [
      [
        'hosting_provider' => 'acquia',
        'webroot' => 'docroot',
        'deploy_types' => ['artifact'],
        'database_fetch_source' => 'acquia',
        'ci_provider' => 'circleci',
        'version_scheme' => 'semver',
      ],
    ];
    yield 'database in image' => [
      [
        'database_fetch_source' => 'container_registry',
        'migration' => TRUE,
        'migration_fetch_source' => 'container_registry',
        'version_scheme' => 'other',
      ],
    ];
    yield 'minimal' => [
      [
        'modules' => [],
        'custom_modules' => ['base'],
        'theme' => 'olivero',
        'services' => [],
        'tools' => [],
        'deploy_types' => [],
        'provision_type' => 'profile',
        'ci_provider' => 'none',
        'visual_regression' => FALSE,
        'gitleaks' => FALSE,
        'notification_channels' => [],
        'dependency_updates_provider' => 'none',
        'code_coverage_provider' => 'none',
        'assign_author_pr' => FALSE,
        'label_merge_conflicts_pr' => FALSE,
        'ai_code_instructions' => FALSE,
      ],
    ];
  }

  /**
   * Find the last release of this major version.
   *
   * @return string|null
   *   The version, or NULL when the major version has no release.
   */
  protected static function findRelease(): ?string {
    $downloader = new class() extends RepositoryDownloader {

      public function latestRelease(string $prefix): ?string {
        return $this->discoverLatestReleaseRemote(Artifact::fromUri(NULL)->getRepoUrl(), $prefix)['tag_name'] ?? NULL;
      }

    };

    return $downloader->latestRelease(Version::detectProjectMajor(File::dir(static::$root)) . '.');
  }

  /**
   * Download the template and the installer of a release.
   *
   * @return string
   *   Directory with the template in 'template' and the installer in
   *   'installer.php'.
   */
  protected static function downloadRelease(string $release): string {
    $dir = File::tmpdir(prefix: 'vortex_release_');

    (new RepositoryDownloader())->download(Artifact::create(RepositoryDownloader::DEFAULT_REPO, $release), File::mkdir($dir . '/template'), verify: FALSE);

    $downloader = new Downloader();
    foreach (['installer.php', 'SHA256SUMS'] as $asset) {
      $downloader->download(sprintf(self::ASSET_URL, $release, $asset), $dir . '/' . $asset);
    }

    verify_checksums($dir);

    return $dir;
  }

  /**
   * Install the last release into the system under test with its installer.
   */
  protected function installWithReleasedInstaller(array $prompts): void {
    $this->processRun('php', [
      static::$releaseDir . '/installer.php',
      '--' . InstallCommand::OPTION_NO_INTERACTION,
      '--' . InstallCommand::OPTION_NO_CLEANUP,
      '--' . InstallCommand::OPTION_DESTINATION . '=' . static::$sut,
      '--' . InstallCommand::OPTION_URI . '=' . RepositoryDownloader::DEFAULT_REPO . '#' . static::$release,
      '--' . InstallCommand::OPTION_PROMPTS . '=' . json_encode($prompts, JSON_FORCE_OBJECT),
    ], [], [Config::IS_DEMO => '0'], 300, 300);

    $this->assertProcessSuccessful();
  }

  /**
   * Render the last release with the current code, as an update does.
   *
   * @return string
   *   Directory with the rendered template.
   */
  protected function renderAsInstalled(): string {
    $dir = static::$workspace . '/rendered';
    File::copy(static::$releaseDir . '/template', $dir);

    [$config] = OptionsResolver::resolve([
      'quiet' => FALSE,
      InstallCommand::OPTION_NO_INTERACTION => TRUE,
      InstallCommand::OPTION_DESTINATION => static::$sut,
      InstallCommand::OPTION_NO_CLEANUP => TRUE,
      InstallCommand::OPTION_BUILD => FALSE,
    ]);
    $this->assertTrue($config->isVortexProject(), 'The released installer wrote a Vortex project.');

    $manager = new PromptManager($config);
    $this->assertTrue($manager->runPrompts());
    $manager->renderAsInstalled($dir, static::$release);

    return $dir;
  }

}
