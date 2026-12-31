<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Utils;

use DrevOps\VortexInstaller\Downloader\Artifact;
use DrevOps\VortexInstaller\Downloader\Downloader;
use DrevOps\VortexInstaller\Downloader\RepositoryDownloader;
use DrevOps\VortexInstaller\Downloader\TemplateVerificationException;
use DrevOps\VortexInstaller\Tests\Unit\UnitTestCase;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\FileManager;
use DrevOps\VortexInstaller\Utils\InstallReport;
use DrevOps\VortexInstaller\Utils\UpdateRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(FileManager::class)]
class FileManagerTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    static::envUnsetPrefix('VORTEX_INSTALLER');
    static::envUnsetPrefix('VORTEX_FETCH');
    static::envUnsetPrefix('VORTEX_DB');
  }

  /**
   * Create a config for a destination, staging from a source when given.
   */
  protected function createConfig(string $destination, ?string $src = NULL): Config {
    return new Config(static::$tmp . '/root', $destination, $src ?? static::$tmp . '/staged');
  }

  public function testConstructor(): void {
    $config = $this->createConfig(self::$sut);
    $fm = new FileManager($config);

    $this->assertInstanceOf(FileManager::class, $fm);
  }

  /**
   * @param string $subdir
   *   Path appended to the test directory to form the destination.
   * @param bool $with_git
   *   Create a repository in the destination before preparing it.
   * @param array<int, string> $expected_messages
   *   Substrings every returned message set must contain.
   */
  #[DataProvider('dataProviderPrepareDestination')]
  public function testPrepareDestination(string $subdir, bool $with_git, array $expected_messages): void {
    $destination = self::$sut . $subdir;

    if ($with_git) {
      File::mkdir($destination . '/.git');
    }

    $fm = new FileManager($this->createConfig($destination));

    $messages = $fm->prepareDestination();

    $this->assertDirectoryExists($destination);
    $this->assertDirectoryExists($destination . '/.git');
    $this->assertCount(count($expected_messages), $messages);

    foreach ($expected_messages as $index => $expected_message) {
      $this->assertStringContainsString($expected_message, $messages[$index]);
    }
  }

  public static function dataProviderPrepareDestination(): \Iterator {
    yield 'existing directory with a repository' => ['', TRUE, []];
    yield 'existing directory without a repository' => ['', FALSE, ['Initializing a new Git repository']];
    yield 'directory created by the install' => ['/new_subdir', FALSE, ['Created directory', 'Initializing a new Git repository']];
  }

  public function testCopyFilesCopiesToDestination(): void {
    $src = self::$sut . '/src_copy';
    $destination = self::$sut . '/dst_copy';
    File::mkdir($src);
    File::mkdir($destination);
    File::dump($src . '/test.txt', 'content');

    $config = $this->createConfig($destination, $src);
    $fm = new FileManager($config);

    $fm->copyFiles();

    $this->assertFileExists($destination . '/test.txt');
    $this->assertEquals('content', File::read($destination . '/test.txt'));
  }

  public function testCopyFilesCreatesEnvLocal(): void {
    $src = self::$sut . '/src_envlocal';
    $destination = self::$sut . '/dst_envlocal';
    File::mkdir($src);
    File::mkdir($destination);
    File::dump($src . '/test.txt', 'content');

    $config = $this->createConfig($destination, $src);
    $fm = new FileManager($config);

    $fm->copyFiles();

    // Create the .env.local.example after copy.
    File::dump($destination . '/.env.local.example', 'EXAMPLE=1');

    // Re-run to trigger the .env.local creation.
    // Recreate src for the second run.
    File::mkdir($src);
    File::dump($src . '/dummy.txt', 'dummy');
    $fm->copyFiles();

    $this->assertFileExists($destination . '/.env.local');
    $this->assertEquals('EXAMPLE=1', File::read($destination . '/.env.local'));
  }

  public function testCopyFilesSkipsEnvLocalIfExists(): void {
    $src = self::$sut . '/src_envexist';
    $destination = self::$sut . '/dst_envexist';
    File::mkdir($src);
    File::mkdir($destination);
    File::dump($src . '/test.txt', 'content');
    File::dump($destination . '/.env.local', 'EXISTING=1');
    File::dump($destination . '/.env.local.example', 'EXAMPLE=1');

    $config = $this->createConfig($destination, $src);
    $fm = new FileManager($config);

    $fm->copyFiles();

    $this->assertEquals('EXISTING=1', File::read($destination . '/.env.local'));
  }

  public function testCopyFilesHandlesEmptySrc(): void {
    $src = self::$sut . '/src_empty';
    $destination = self::$sut . '/dst_empty';
    File::mkdir($src);
    File::mkdir($destination);

    $config = $this->createConfig($destination, $src);
    $fm = new FileManager($config);

    $fm->copyFiles();

    $this->assertNull($fm->getReportFile(), 'An empty copy writes no report.');
    $this->assertSame([], $fm->getReportSummary());
    $this->assertDirectoryDoesNotExist($destination . '/.artifacts');
  }

  public function testGetReportSummaryBeforeCopy(): void {
    $fm = new FileManager($this->createConfig(self::$sut));

    $this->assertNull($fm->getReportFile());
    $this->assertSame([], $fm->getReportSummary());
  }

  public function testCopyFilesRemovesUnmodifiedExcludedPaths(): void {
    $src = self::$sut . '/src_excluded';
    $destination = self::$sut . '/dst_excluded';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/phpstan.neon', 'parameters: []');
    File::dump(File::mkdir($src . '/.circleci') . '/config.yml', 'version: 2.1');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    // A previous install wrote both, unmodified since.
    File::dump(File::mkdir($destination) . '/phpstan.neon', 'parameters: []');
    File::dump(File::mkdir($destination . '/.circleci') . '/config.yml', 'version: 2.1');
    $this->stubPreviousTemplate($fm, $destination, [
      'phpstan.neon' => 'parameters: []',
      '.circleci/config.yml' => 'version: 2.1',
    ]);

    $fm->snapshotTemplate();

    // The current selection drops them from the staged copy.
    File::remove($src . '/phpstan.neon');
    File::remove($src . '/.circleci');

    $fm->copyFiles();

    $this->assertFileDoesNotExist($destination . '/phpstan.neon', 'Unmodified excluded file removed from the destination.');
    $this->assertFileDoesNotExist($destination . '/.circleci/config.yml', 'Unmodified excluded directory contents removed.');
    $this->assertDirectoryDoesNotExist($destination . '/.circleci', 'Directory emptied by the removal is pruned.');
    $this->assertFileExists($destination . '/composer.json', 'Shipped files still copied.');
  }

  public function testCopyFilesKeepsModifiedExcludedPaths(): void {
    $src = self::$sut . '/src_modified';
    $destination = self::$sut . '/dst_modified';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/phpstan.neon', 'parameters: []');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    // The project edited the file after the previous install wrote it.
    File::dump(File::mkdir($destination) . '/phpstan.neon', "parameters:\n  level: 8");
    $this->stubPreviousTemplate($fm, $destination, ['phpstan.neon' => 'parameters: []']);

    $fm->snapshotTemplate();
    File::remove($src . '/phpstan.neon');

    $fm->copyFiles();

    $this->assertFileExists($destination . '/phpstan.neon', 'A file the project edited is never removed.');
    $this->assertStringEqualsFile($destination . '/phpstan.neon', "parameters:\n  level: 8", 'The project edit is left untouched.');
  }

  public function testCopyFilesKeepsExcludedPathsWithoutRecordedHash(): void {
    $src = self::$sut . '/src_unverifiable';
    $destination = self::$sut . '/dst_unverifiable';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/phpstan.neon', 'parameters: []');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);
    $fm->snapshotTemplate();

    // No previous version, so ownership cannot be established.
    File::dump(File::mkdir($destination) . '/phpstan.neon', 'parameters: []');
    File::remove($src . '/phpstan.neon');

    $fm->copyFiles();

    $this->assertFileExists($destination . '/phpstan.neon', 'Without a recorded hash the file is left alone.');
  }

  public function testCopyFilesWritesNoManifest(): void {
    $src = self::$sut . '/src_no_manifest';
    $destination = self::$sut . '/dst_no_manifest';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump(File::mkdir($src . '/scripts') . '/provision.sh', 'echo 1');

    $config = $this->createConfig($destination, $src);
    $fm = new FileManager($config);
    $fm->snapshotTemplate();

    $fm->copyFiles();

    $this->assertFileDoesNotExist($destination . '/.vortex-manifest.json', 'Install records nothing in the project.');
  }

  public function testCopyFilesRemovesExcludedPathsMatchedOnlyAfterRendering(): void {
    $src = self::$sut . '/src_rendered';
    $destination = self::$sut . '/dst_rendered';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/rector.php', 'paths: your_site');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    // The project holds the rendered content, which the download never has.
    File::dump(File::mkdir($destination) . '/rector.php', 'paths: star_wars');
    $this->stubPreviousTemplate($fm, $destination, ['rector.php' => 'paths: your_site'], function (string $dir): void {
      File::dump($dir . '/rector.php', 'paths: star_wars');
    });

    $fm->snapshotTemplate();
    File::remove($src . '/rector.php');

    $fm->copyFiles();

    $this->assertFileDoesNotExist($destination . '/rector.php', 'Rendering resolves tokens that the download itself does not match.');
  }

  public function testCopyFilesRemovesExcludedPathsDeselectedByThisRun(): void {
    $src = self::$sut . '/src_deselected';
    $destination = self::$sut . '/dst_deselected';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/jest.config.js', 'module.exports = {};');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($destination) . '/jest.config.js', 'module.exports = {};');

    // Discovery answers describe the project, which still has the tool, so
    // the render keeps the file even though this run deselects it.
    $this->stubPreviousTemplate($fm, $destination, ['jest.config.js' => 'module.exports = {};']);

    $fm->snapshotTemplate();
    File::remove($src . '/jest.config.js');

    $fm->copyFiles();

    $this->assertFileDoesNotExist($destination . '/jest.config.js', 'A tool the project has is still removable when this run deselects it.');
  }

  public function testCopyFilesRecordsReplacedProjectChanges(): void {
    $src = self::$sut . '/src_registry';
    $destination = self::$sut . '/dst_registry';
    File::dump(File::mkdir($src) . '/phpstan.neon', "parameters:\n  level: 9\n");

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $config->set(Config::VERSION, '1.41.0', TRUE);
    $fm = new FileManager($config);

    // The project edited the file the previous version installed.
    File::dump(File::mkdir($destination) . '/phpstan.neon', "parameters:\n  level: 8\n");
    $this->stubPreviousTemplate($fm, $destination, ['phpstan.neon' => "parameters:\n  level: 5\n"]);

    $fm->snapshotTemplate();
    $fm->copyFiles();

    $registry = $destination . '/.artifacts/vortex-update-1.41.0/' . UpdateRegistry::FILE;

    $this->assertEquals($registry, $fm->getRegistryFile());
    $this->assertStringEqualsFile($destination . '/phpstan.neon', "parameters:\n  level: 9\n", 'The update still replaces the project file.');
    $this->assertFileContainsString($registry, '## 1.40.0 to 1.41.0');
    $this->assertFileContainsString($registry, '### phpstan.neon');
    $this->assertFileContainsString($registry, '-  level: 5');
    $this->assertFileContainsString($registry, '+  level: 8');
    $this->assertFileContainsString($registry, '+  level: 9');
  }

  /**
   * @param string $version
   *   Version held by the badge of the project.
   * @param \Throwable|null $download_error
   *   Error raised by the download, or NULL when it succeeds.
   * @param \Throwable|null $render_error
   *   Error raised by the render, or NULL when it succeeds.
   * @param array<int, string> $expected_messages
   *   Substrings the message of the exception must contain.
   */
  #[DataProvider('dataProviderSnapshotPreviousTemplateFails')]
  public function testSnapshotPreviousTemplateFails(string $version, ?\Throwable $download_error, ?\Throwable $render_error, array $expected_messages): void {
    $destination = self::$sut . '/dst_snapshot_fails';
    File::dump(File::mkdir($destination) . '/README.md', sprintf('[![Vortex](https://img.shields.io/badge/Vortex-%s-65ACBC.svg)](https://github.com/drevops/vortex)', $version));

    $config = $this->createConfig($destination);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    $downloader = $this->createStub(RepositoryDownloader::class);
    $downloader->method('download')->willReturnCallback(function (Artifact $artifact, ?string $dir = NULL) use ($download_error): string {
      File::dump($dir . '/partial.txt', 'partial');

      if ($download_error instanceof \Throwable) {
        throw $download_error;
      }

      return $artifact->getRef();
    });

    $render = function () use ($render_error): void {
      if ($render_error instanceof \Throwable) {
        throw $render_error;
      }
    };

    $exception = NULL;

    try {
      $fm->snapshotPreviousTemplate($downloader, Artifact::create('https://github.com/drevops/vortex.git', '1.41.0'), $render);
    }
    catch (\RuntimeException $runtime_exception) {
      $exception = $runtime_exception;
    }

    $this->assertInstanceOf(\RuntimeException::class, $exception);
    $this->assertSame($download_error ?? $render_error, $exception->getPrevious());

    foreach ($expected_messages as $expected_message) {
      $this->assertStringContainsString($expected_message, $exception->getMessage());
    }

    $this->assertDirectoryDoesNotExist($config->get(Config::TMP) . '-previous', 'The partial download is removed.');
  }

  public static function dataProviderSnapshotPreviousTemplateFails(): \Iterator {
    yield 'download fails' => ['1.40.0', new \RuntimeException('Connection refused.'), NULL, ['"1.40.0"', 'runs: Connection refused. No project files were changed.']];
    yield 'render fails' => ['1.40.0', NULL, new \RuntimeException('Render failed'), ['"1.40.0"', 'runs: Render failed. No project files were changed.']];
    yield 'render raises a PHP error' => ['1.40.0', NULL, new \TypeError('Wrong type'), ['"1.40.0"', 'runs: Wrong type. No project files were changed.']];
    yield 'badge holds no reference' => ['not%20a%20reference', NULL, NULL, ['Unable to read the Vortex version', 'README.md']];
  }

  public function testSnapshotPreviousTemplateSkipsNewInstallation(): void {
    $downloader = $this->createMock(RepositoryDownloader::class);
    $downloader->expects($this->never())->method('download');

    (new FileManager($this->createConfig(self::$sut)))->snapshotPreviousTemplate($downloader, Artifact::create('https://github.com/drevops/vortex.git', '1.41.0'));
  }

  public function testCopyFilesRecordsNothingWithoutProjectChanges(): void {
    $src = self::$sut . '/src_no_registry';
    $destination = self::$sut . '/dst_no_registry';
    File::dump(File::mkdir($src) . '/phpstan.neon', "parameters:\n  level: 9\n");

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($destination) . '/phpstan.neon', "parameters:\n  level: 5\n");
    $this->stubPreviousTemplate($fm, $destination, ['phpstan.neon' => "parameters:\n  level: 5\n"]);

    $fm->snapshotTemplate();
    $fm->copyFiles();

    $this->assertNull($fm->getRegistryFile());
    $this->assertFileDoesNotExist(dirname((string) $fm->getReportFile()) . '/' . UpdateRegistry::FILE, 'An untouched file leaves nothing to reconcile.');
  }

  public function testCopyFilesReportsEveryStatus(): void {
    $src = self::$sut . '/src_report';
    $destination = self::$sut . '/dst_report';
    File::dump(File::mkdir($src) . '/added.txt', 'added');
    File::dump($src . '/restored.txt', 'next');
    File::dump($src . '/unchanged.txt', 'same');
    File::dump($src . '/updated.txt', 'next');
    File::dump($src . '/overwritten.txt', 'next');
    File::dump($src . '/removed.txt', 'installed');
    File::dump($src . '/kept.txt', 'installed');
    File::dump($src . '/.env.local.example', 'EXAMPLE=1');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $config->set(Config::VERSION, '1.41.0', TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($destination) . '/unchanged.txt', 'same');
    File::dump($destination . '/updated.txt', 'installed');
    File::dump($destination . '/overwritten.txt', 'project');
    File::dump($destination . '/removed.txt', 'installed');
    File::dump($destination . '/kept.txt', 'project');
    File::dump(File::mkdir($destination . '/scripts/vortex') . '/legacy.sh', 'legacy');
    $this->stubPreviousTemplate($fm, $destination, [
      'restored.txt' => 'installed',
      'unchanged.txt' => 'same',
      'updated.txt' => 'installed',
      'overwritten.txt' => 'installed',
      'removed.txt' => 'installed',
      'kept.txt' => 'installed',
    ]);

    $fm->snapshotTemplate();

    // The current selection drops them from the staged copy.
    File::remove($src . '/removed.txt');
    File::remove($src . '/kept.txt');

    $fm->copyFiles(['CodeQL']);

    $this->assertSame([
      InstallReport::STATUS_ADDED => 3,
      InstallReport::STATUS_RESTORED => 1,
      InstallReport::STATUS_UPDATED => 1,
      InstallReport::STATUS_UNCHANGED => 1,
      InstallReport::STATUS_OVERWRITTEN => 1,
      InstallReport::STATUS_REMOVED => 2,
      InstallReport::STATUS_KEPT => 1,
    ], $fm->getReportSummary());

    $report = (string) $fm->getReportFile();

    $this->assertStringStartsWith($destination . '/.artifacts/vortex-update-1.41.0/' . InstallReport::PREFIX, $report);
    $this->assertFileContainsString($report, '- **From:** 1.40.0');
    $this->assertFileContainsString($report, '- **To:** 1.41.0');
    $this->assertFileContainsString($report, "## Added features\n\nThe project did not have these features, and the update turned them on.\n\n- CodeQL\n");

    // Status, whether the file is still in the project, and whether it has a
    // diff, keyed by path.
    $expected = [
      '.env.local' => [InstallReport::STATUS_ADDED, TRUE, FALSE],
      '.env.local.example' => [InstallReport::STATUS_ADDED, TRUE, FALSE],
      'added.txt' => [InstallReport::STATUS_ADDED, TRUE, FALSE],
      'restored.txt' => [InstallReport::STATUS_RESTORED, TRUE, FALSE],
      'unchanged.txt' => [InstallReport::STATUS_UNCHANGED, TRUE, FALSE],
      'updated.txt' => [InstallReport::STATUS_UPDATED, TRUE, TRUE],
      'overwritten.txt' => [InstallReport::STATUS_OVERWRITTEN, TRUE, TRUE],
      'removed.txt' => [InstallReport::STATUS_REMOVED, FALSE, TRUE],
      'kept.txt' => [InstallReport::STATUS_KEPT, TRUE, FALSE],
      'scripts/vortex' => [InstallReport::STATUS_REMOVED, FALSE, FALSE],
    ];
    $diff_dir = substr($report, 0, -strlen(InstallReport::EXTENSION));

    foreach ($expected as $path => [$status, $exists, $has_diff]) {
      $file = $exists ? sprintf('[%s](../../%s)', $path, $path) : sprintf('`%s`', $path);
      $this->assertFileContainsString($report, sprintf('| `%s` | %s |', $status, $file), sprintf('Path "%s" is reported as "%s".', $path, $status));

      if ($has_diff) {
        $this->assertFileExists($diff_dir . '/' . $path . InstallReport::DIFF_EXTENSION, sprintf('Path "%s" has a diff.', $path));
      }
      else {
        $this->assertFileDoesNotExist($diff_dir . '/' . $path . InstallReport::DIFF_EXTENSION, sprintf('Path "%s" has no diff.', $path));
      }
    }

    $this->assertFileContainsString($diff_dir . '/updated.txt.diff', '-installed');
    $this->assertFileContainsString($diff_dir . '/updated.txt.diff', '+next');
    $this->assertFileContainsString($diff_dir . '/overwritten.txt.diff', '-project', 'The diff starts from the project copy, not the template.');
    $this->assertFileContainsString($diff_dir . '/removed.txt.diff', '+++ /dev/null');

    $this->assertFileContainsString($destination . '/.artifacts/vortex-update-1.41.0/' . UpdateRegistry::FILE, '### overwritten.txt', 'An overwritten project change is recorded in the registry.');
    $this->assertFileNotContainsString($destination . '/.artifacts/vortex-update-1.41.0/' . UpdateRegistry::FILE, '### updated.txt', 'A file replaced as-is is not recorded in the registry.');
  }

  public function testCopyFilesReportsExistingFilesOfProjectThatIsNotVortex(): void {
    $src = self::$sut . '/src_report_fresh';
    $destination = self::$sut . '/dst_report_fresh';
    File::dump(File::mkdir($src) . '/composer.json', '{"name":"template"}');
    File::dump($src . '/README.md', 'readme');
    File::dump($src . '/phpcs.xml', 'phpcs');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::VERSION, '1.41.0', TRUE);
    $fm = new FileManager($config);
    $fm->snapshotTemplate();

    File::dump(File::mkdir($destination) . '/composer.json', '{"name":"project"}');
    File::dump($destination . '/README.md', 'readme');

    $fm->copyFiles();

    $this->assertSame([
      InstallReport::STATUS_ADDED => 1,
      InstallReport::STATUS_UNCHANGED => 1,
      InstallReport::STATUS_OVERWRITTEN => 1,
    ], $fm->getReportSummary());
    $this->assertFileNotContainsString((string) $fm->getReportFile(), '**From:**', 'A fresh installation has no previous version.');
    $this->assertNull($fm->getRegistryFile(), 'Without a previous version there is nothing to diff against.');
  }

  public function testCopyFilesReportsUnreadableProjectFileAsOverwritten(): void {
    $src = self::$sut . '/src_report_unreadable';
    $destination = self::$sut . '/dst_report_unreadable';
    File::dump(File::mkdir($src) . '/phpstan.neon', 'next');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($destination) . '/phpstan.neon', 'installed');
    $this->stubPreviousTemplate($fm, $destination, ['phpstan.neon' => 'installed']);
    $fm->snapshotTemplate();

    // Write-only, so the copy can still replace the file.
    chmod($destination . '/phpstan.neon', 0200);

    if (is_readable($destination . '/phpstan.neon')) {
      chmod($destination . '/phpstan.neon', 0644);
      $this->markTestSkipped('File permissions are not enforced for the current user.');
    }

    try {
      $fm->copyFiles();
    }
    finally {
      chmod($destination . '/phpstan.neon', 0644);
    }

    $this->assertSame([InstallReport::STATUS_OVERWRITTEN => 1], $fm->getReportSummary(), 'A copy that cannot be read cannot be shown to be unmodified.');
    $this->assertNull($fm->getRegistryFile(), 'Content that cannot be read is not diffed.');
  }

  public function testCopyFilesReportsFilesTheCopyCouldNotWrite(): void {
    $src = self::$sut . '/src_report_failed';
    $destination = self::$sut . '/dst_report_failed';
    File::dump(File::mkdir($src) . '/phpstan.neon', 'next');
    File::dump($src . '/composer.json', '{}');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($destination) . '/phpstan.neon', 'installed');
    $this->stubPreviousTemplate($fm, $destination, ['phpstan.neon' => 'installed']);
    $fm->snapshotTemplate();

    chmod($destination . '/phpstan.neon', 0444);

    if (is_writable($destination . '/phpstan.neon')) {
      chmod($destination . '/phpstan.neon', 0644);
      $this->markTestSkipped('File permissions are not enforced for the current user.');
    }

    try {
      $fm->copyFiles();
    }
    finally {
      chmod($destination . '/phpstan.neon', 0644);
    }

    $this->assertStringEqualsFile($destination . '/phpstan.neon', 'installed', 'The read-only file kept its content.');
    $this->assertSame([InstallReport::STATUS_ADDED => 1, InstallReport::STATUS_FAILED => 1], $fm->getReportSummary());
    $this->assertFileContainsString((string) $fm->getReportFile(), '| `failed` | [phpstan.neon](../../phpstan.neon) |  |', 'A file the copy did not write is not reported as updated, and has no diff.');
  }

  public function testRecordFailedCopiesKeepsStatusWhenStagedFileIsUnreadable(): void {
    $src = File::mkdir(self::$sut . '/src_staged_unreadable');
    $destination = self::$sut . '/dst_staged_unreadable';
    File::dump(File::mkdir($destination) . '/composer.json', '{}');

    $fm = new FileManager($this->createConfig($destination, $src));
    $report = new InstallReport($destination);
    $report->add('composer.json', InstallReport::STATUS_ADDED);

    // The staged copy is missing, as a path behind a directory symlink in the
    // staged tree is on Windows.
    $this->callProtectedMethod($fm, 'recordFailedCopies', [$src, $report]);

    $this->assertSame(['composer.json' => InstallReport::STATUS_ADDED], $report->getEntries(), 'A staged copy that cannot be read leaves the status unchanged.');
  }

  #[DataProvider('dataProviderRecordFailedCopiesReportsMissingFile')]
  public function testRecordFailedCopiesReportsMissingFile(string $status, string $expected): void {
    $src = File::mkdir(self::$sut . '/src_missing');
    $destination = File::mkdir(self::$sut . '/dst_missing');
    File::dump($src . '/composer.json', '{}');

    $fm = new FileManager($this->createConfig($destination, $src));
    $report = new InstallReport($destination);
    $report->add('composer.json', $status);

    $this->callProtectedMethod($fm, 'recordFailedCopies', [$src, $report]);

    $this->assertSame(['composer.json' => $expected], $report->getEntries());
  }

  public static function dataProviderRecordFailedCopiesReportsMissingFile(): \Iterator {
    yield 'added' => [InstallReport::STATUS_ADDED, InstallReport::STATUS_FAILED];
    yield 'restored' => [InstallReport::STATUS_RESTORED, InstallReport::STATUS_FAILED];
    yield 'updated' => [InstallReport::STATUS_UPDATED, InstallReport::STATUS_FAILED];
    yield 'overwritten' => [InstallReport::STATUS_OVERWRITTEN, InstallReport::STATUS_FAILED];
    yield 'removed is not written by the copy' => [InstallReport::STATUS_REMOVED, InstallReport::STATUS_REMOVED];
  }

  public function testCopyFilesReportsEnvLocalTheCopyCouldNotWrite(): void {
    $src = self::$sut . '/src_report_env_failed';
    $destination = self::$sut . '/dst_report_env_failed';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump(File::mkdir($destination) . '/.env.local.example', 'EXAMPLE=1');

    $fm = new FileManager($this->createConfig($destination, $src));
    $fm->snapshotTemplate();

    // Write-only, so the example exists but cannot be copied.
    chmod($destination . '/.env.local.example', 0200);

    if (is_readable($destination . '/.env.local.example')) {
      chmod($destination . '/.env.local.example', 0644);
      $this->markTestSkipped('File permissions are not enforced for the current user.');
    }

    try {
      $fm->copyFiles();
    }
    finally {
      chmod($destination . '/.env.local.example', 0644);
    }

    $this->assertFileDoesNotExist($destination . '/.env.local');
    $this->assertSame([InstallReport::STATUS_ADDED => 1, InstallReport::STATUS_FAILED => 1], $fm->getReportSummary(), 'A local environment file that was not created is reported as failed.');
  }

  public function testCopyFilesRemovesCommittedManifest(): void {
    $src = self::$sut . '/src_stale_manifest';
    $destination = self::$sut . '/dst_stale_manifest';
    File::dump(File::mkdir($src) . '/composer.json', '{}');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($destination) . '/.vortex-manifest.json', '{"composer.json":"abc"}');

    $fm->copyFiles();

    $this->assertFileDoesNotExist($destination . '/.vortex-manifest.json', 'A manifest an earlier install left behind is removed.');
  }

  public function testCopyFilesKeepsManifestInDestinationThatIsNotVortexProject(): void {
    $src = self::$sut . '/src_foreign_manifest';
    $destination = self::$sut . '/dst_foreign_manifest';
    File::dump(File::mkdir($src) . '/composer.json', '{}');

    $config = $this->createConfig($destination, $src);
    $fm = new FileManager($config);

    File::dump(File::mkdir($destination) . '/.vortex-manifest.json', '{"owned":"by the project"}');

    $fm->copyFiles();

    $this->assertFileExists($destination . '/.vortex-manifest.json', 'A destination that never ran Vortex keeps its own file.');
  }

  public function testCopyFilesKeepsPathsTheTemplateNeverShipped(): void {
    $src = self::$sut . '/src_unknown';
    $destination = self::$sut . '/dst_unknown';
    File::dump(File::mkdir($src) . '/composer.json', '{}');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);
    $fm->snapshotTemplate();

    File::dump(File::mkdir($destination) . '/phpstan.neon', 'project owned');
    File::dump(File::mkdir($destination . '/web/modules/custom/mymodule') . '/mymodule.info.yml', 'name: My module');

    $fm->copyFiles();

    $this->assertFileExists($destination . '/phpstan.neon', 'A path the template never shipped is left alone.');
    $this->assertFileExists($destination . '/web/modules/custom/mymodule/mymodule.info.yml', 'Project-authored content is left alone.');
  }

  public function testCopyFilesKeepsExcludedPathsForNonVortexProject(): void {
    $src = self::$sut . '/src_fresh';
    $destination = self::$sut . '/dst_fresh';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/phpstan.neon', 'parameters: []');

    $config = $this->createConfig($destination, $src);
    $fm = new FileManager($config);
    $fm->snapshotTemplate();

    File::dump(File::mkdir($destination) . '/phpstan.neon', 'project owned');
    File::remove($src . '/phpstan.neon');

    $fm->copyFiles();

    $this->assertFileExists($destination . '/phpstan.neon', 'A destination that is not a Vortex project is never pruned.');
  }

  public function testCopyFilesKeepsHarnessPaths(): void {
    $src = self::$sut . '/src_harness';
    $destination = self::$sut . '/dst_harness';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump(File::mkdir($src . '/.vortex') . '/CLAUDE.md', 'harness');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);
    $fm->snapshotTemplate();

    File::dump(File::mkdir($destination . '/.vortex') . '/CLAUDE.md', 'project owned');
    File::remove($src . '/.vortex');

    $fm->copyFiles();

    $this->assertFileExists($destination . '/.vortex/CLAUDE.md', "The harness never ships, so a matching path is the project's own.");
  }

  public function testCopyFilesRemovesObsoleteScriptsVortex(): void {
    // The destination mimics an upgrade from a Vortex version that shipped
    // scripts at 'scripts/vortex/'; the 'drevops/vortex-tooling' Composer
    // package ships them instead, so the copy removes the legacy directory.
    $src = self::$sut . '/src_obsolete';
    $destination = self::$sut . '/dst_obsolete';
    File::mkdir($src);
    File::mkdir($destination . '/scripts/vortex');
    File::dump($src . '/test.txt', 'new');
    File::dump($destination . '/scripts/vortex/legacy.sh', 'legacy');
    File::dump($destination . '/scripts/keep.sh', 'custom');

    $config = $this->createConfig($destination, $src);
    $fm = new FileManager($config);

    $fm->copyFiles();

    $this->assertDirectoryDoesNotExist($destination . '/scripts/vortex', 'Legacy scripts/vortex/ directory removed after copy.');
    $this->assertFileExists($destination . '/scripts/keep.sh', 'Sibling custom scripts/ entries preserved.');
    $this->assertFileExists($destination . '/test.txt', 'New files copied from source.');
  }

  public function testRemoveObsoletePathsSilentOnMissing(): void {
    $destination = self::$sut . '/dst_no_obsolete';
    File::mkdir($destination);

    $config = $this->createConfig($destination);
    $fm = new FileManager($config);

    $fm->removeObsoletePaths();

    $this->addToAssertionCount(1);
  }

  /**
   * @param array<string, bool|null> $config_values
   *   Config keys to set before preparing, keyed by constant.
   * @param string|null $dotenv
   *   Content for the project's '.env', or NULL to write none.
   * @param bool $with_database_file
   *   Seed the data directory with an already-fetched database dump.
   * @param string $expected_message
   *   Substring the returned messages must contain.
   */
  #[DataProvider('dataProviderPrepareDemo')]
  public function testPrepareDemo(array $config_values, ?string $dotenv, bool $with_database_file, string $expected_message): void {
    $destination = self::$sut;

    if ($dotenv !== NULL) {
      File::dump($destination . '/.env', $dotenv);
    }

    if ($with_database_file) {
      File::dump(File::mkdir($destination . '/.data') . '/db.sql', 'existing');
    }

    $config = $this->createConfig($destination);
    foreach ($config_values as $name => $value) {
      $config->set($name, $value);
    }

    $result = (new FileManager($config))->prepareDemo($this->createStub(Downloader::class));

    $messages = is_array($result) ? $result : [$result];
    $this->assertStringContainsString($expected_message, implode(PHP_EOL, array_map(strval(...), $messages)));
  }

  public static function dataProviderPrepareDemo(): \Iterator {
    $dotenv = "VORTEX_FETCH_DB_URL=https://example.com/db.sql\nVORTEX_DB_DIR=./.data\nVORTEX_DB_FILE=db.sql\n";

    yield 'not a demo' => [[], NULL, FALSE, 'Not a demo mode.'];
    yield 'fetch skipped' => [[Config::IS_DEMO => TRUE, Config::IS_DEMO_DB_FETCH_SKIP => TRUE], NULL, FALSE, 'Skipping demo database fetch'];
    yield 'no fetch url' => [[Config::IS_DEMO => TRUE], '', FALSE, 'No database fetch URL provided'];
    yield 'database already fetched' => [[Config::IS_DEMO => TRUE], $dotenv, TRUE, 'already exists'];
    yield 'data directory created' => [[Config::IS_DEMO => TRUE], $dotenv, FALSE, 'Created data directory'];
    yield 'database fetched' => [[Config::IS_DEMO => TRUE], $dotenv, FALSE, 'Fetched demo database'];
  }

  public function testPrepareDemoDownloadsFromTheConfiguredUrl(): void {
    $destination = self::$sut;
    File::dump($destination . '/.env', "VORTEX_FETCH_DB_URL=https://example.com/db.sql\nVORTEX_DB_DIR=./.data\nVORTEX_DB_FILE=db.sql\n");

    $config = $this->createConfig($destination);
    $config->set(Config::IS_DEMO, TRUE);

    $downloader = $this->createMock(Downloader::class);
    $downloader->expects($this->once())
      ->method('download')
      ->with('https://example.com/db.sql', $this->stringContains('db.sql'));

    (new FileManager($config))->prepareDemo($downloader);
  }

  #[DataProvider('dataProviderSnapshotPreviousTemplateFailure')]
  public function testSnapshotPreviousTemplateFailure(\RuntimeException $error, bool $expect_exception): void {
    $src = self::$sut . '/src_previous';
    $destination = self::$sut . '/dst_previous';
    File::mkdir($src);
    File::dump($destination . '/README.md', '[![Vortex](https://img.shields.io/badge/Vortex-1.43.0-65ACBC.svg)](https://github.com/drevops/vortex)');

    $config = $this->createConfig($destination, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);

    $downloader = $this->createStub(RepositoryDownloader::class);
    $downloader->method('download')->willThrowException($error);

    $caught = NULL;
    try {
      (new FileManager($config))->snapshotPreviousTemplate($downloader, Artifact::create('https://github.com/drevops/vortex.git', '1.44.0'));
    }
    catch (\RuntimeException $runtime_exception) {
      $caught = $runtime_exception;
    }

    $this->assertSame($expect_exception ? $error : NULL, $caught);
    $this->assertDirectoryDoesNotExist($src . '-previous');
  }

  public static function dataProviderSnapshotPreviousTemplateFailure(): \Iterator {
    yield 'failed verification stops' => [new TemplateVerificationException('Wrong checksum.'), TRUE];
    yield 'failed download is skipped' => [new \RuntimeException('Network error.'), FALSE];
  }

  /**
   * Snapshot a stubbed download of the version the project runs.
   *
   * @param \DrevOps\VortexInstaller\Utils\FileManager $fm
   *   The file manager to snapshot into.
   * @param string $destination
   *   The project directory.
   * @param array<string, string> $files
   *   Content the previous version installed, keyed by relative path.
   * @param callable|null $render
   *   Callback turning the download into installable content.
   */
  protected function stubPreviousTemplate(FileManager $fm, string $destination, array $files, ?callable $render = NULL): void {
    File::dump($destination . '/README.md', '[![Vortex](https://img.shields.io/badge/Vortex-1.40.0-65ACBC.svg)](https://github.com/drevops/vortex)');

    $verified = NULL;
    $downloader = $this->createStub(RepositoryDownloader::class);
    $downloader->method('download')->willReturnCallback(function (Artifact $artifact, ?string $dir = NULL, ?string $release_prefix = NULL, bool $verify = TRUE) use ($files, &$verified): string {
      $verified = $verify;
      foreach ($files as $path => $contents) {
        File::dump($dir . '/' . $path, $contents);
      }

      return $artifact->getRef();
    });

    $fm->snapshotPreviousTemplate($downloader, Artifact::create('https://github.com/drevops/vortex.git', '1.40.0'), $render);

    $this->assertFalse($verified, 'An unverifiable previous template must not stop the update.');
  }

}
