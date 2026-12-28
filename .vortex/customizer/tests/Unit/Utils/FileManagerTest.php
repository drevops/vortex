<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Utils;

use DrevOps\VortexCustomizer\Downloader\Artifact;
use DrevOps\VortexCustomizer\Downloader\Downloader;
use DrevOps\VortexCustomizer\Downloader\RepositoryDownloader;
use DrevOps\VortexCustomizer\Tests\Unit\UnitTestCase;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\FileManager;
use DrevOps\VortexCustomizer\Utils\InstallReport;
use DrevOps\VortexCustomizer\Utils\UpdateRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the FileManager class.
 */
#[CoversClass(FileManager::class)]
class FileManagerTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    static::envUnsetPrefix('VORTEX_CUSTOMIZER');
    static::envUnsetPrefix('VORTEX_INSTALLER');
    static::envUnsetPrefix('VORTEX_DB');
  }

  public function testConstructor(): void {
    $config = new Config('/tmp/root', self::$sut, '/tmp/tmp');
    $fm = new FileManager($config);

    $this->assertInstanceOf(FileManager::class, $fm);
  }

  /**
   * Tests for prepareDestination().
   */
  public function testPrepareDestinationExistingDirWithGit(): void {
    $dst = self::$sut;
    mkdir($dst . '/.git', 0777, TRUE);

    $config = new Config('/tmp/root', $dst, '/tmp/tmp');
    $fm = new FileManager($config);

    $messages = $fm->prepareDestination();

    $this->assertEmpty($messages);
  }

  public function testPrepareDestinationExistingDirWithoutGit(): void {
    $dst = self::$sut;

    $config = new Config('/tmp/root', $dst, '/tmp/tmp');
    $fm = new FileManager($config);

    $messages = $fm->prepareDestination();

    $this->assertNotEmpty($messages);
    $this->assertDirectoryExists($dst . '/.git');
    $this->assertStringContainsString('Initialising a new Git repository', $messages[0]);
  }

  public function testPrepareDestinationCreatesNewDir(): void {
    $dst = self::$sut . '/new_subdir';

    $config = new Config('/tmp/root', $dst, '/tmp/tmp');
    $fm = new FileManager($config);

    $messages = $fm->prepareDestination();

    $this->assertDirectoryExists($dst);
    $this->assertDirectoryExists($dst . '/.git');

    $has_created_msg = FALSE;
    $has_git_msg = FALSE;
    foreach ($messages as $message) {
      if (str_contains($message, 'Created directory')) {
        $has_created_msg = TRUE;
      }
      if (str_contains($message, 'Initialising a new Git repository')) {
        $has_git_msg = TRUE;
      }
    }
    $this->assertTrue($has_created_msg);
    $this->assertTrue($has_git_msg);
  }

  /**
   * Tests for copyFiles().
   */
  public function testCopyFilesCopiesToDestination(): void {
    $src = self::$sut . '/src_copy';
    $dst = self::$sut . '/dst_copy';
    mkdir($src, 0777, TRUE);
    mkdir($dst, 0777, TRUE);
    file_put_contents($src . '/test.txt', 'content');

    $config = new Config('/tmp/root', $dst, $src);
    $fm = new FileManager($config);

    $fm->copyFiles();

    $this->assertFileExists($dst . '/test.txt');
    $this->assertEquals('content', file_get_contents($dst . '/test.txt'));
  }

  public function testCopyFilesCreatesEnvLocal(): void {
    $src = self::$sut . '/src_envlocal';
    $dst = self::$sut . '/dst_envlocal';
    mkdir($src, 0777, TRUE);
    mkdir($dst, 0777, TRUE);
    file_put_contents($src . '/test.txt', 'content');

    $config = new Config('/tmp/root', $dst, $src);
    $fm = new FileManager($config);

    $fm->copyFiles();

    // Create the .env.local.example after copy.
    file_put_contents($dst . '/.env.local.example', 'EXAMPLE=1');

    // Re-run to trigger the .env.local creation.
    // Recreate src for the second run.
    mkdir($src, 0777, TRUE);
    file_put_contents($src . '/dummy.txt', 'dummy');
    $fm->copyFiles();

    $this->assertFileExists($dst . '/.env.local');
    $this->assertEquals('EXAMPLE=1', file_get_contents($dst . '/.env.local'));
  }

  public function testCopyFilesSkipsEnvLocalIfExists(): void {
    $src = self::$sut . '/src_envexist';
    $dst = self::$sut . '/dst_envexist';
    mkdir($src, 0777, TRUE);
    mkdir($dst, 0777, TRUE);
    file_put_contents($src . '/test.txt', 'content');
    file_put_contents($dst . '/.env.local', 'EXISTING=1');
    file_put_contents($dst . '/.env.local.example', 'EXAMPLE=1');

    $config = new Config('/tmp/root', $dst, $src);
    $fm = new FileManager($config);

    $fm->copyFiles();

    $this->assertEquals('EXISTING=1', file_get_contents($dst . '/.env.local'));
  }

  public function testCopyFilesHandlesEmptySrc(): void {
    $src = self::$sut . '/src_empty';
    $dst = self::$sut . '/dst_empty';
    mkdir($src, 0777, TRUE);
    mkdir($dst, 0777, TRUE);

    $config = new Config('/tmp/root', $dst, $src);
    $fm = new FileManager($config);

    $fm->copyFiles();

    $this->assertNull($fm->getReportFile(), 'An empty copy writes no report.');
    $this->assertSame([], $fm->getReportSummary());
    $this->assertDirectoryDoesNotExist($dst . '/' . InstallReport::DIR);
  }

  public function testGetReportSummaryBeforeCopy(): void {
    $fm = new FileManager(new Config('/tmp/root', self::$sut, '/tmp/tmp'));

    $this->assertNull($fm->getReportFile());
    $this->assertSame([], $fm->getReportSummary());
  }

  public function testResetStaging(): void {
    $src = self::$sut . '/src_reset';
    File::dump(File::mkdir($src) . '/stale.txt', 'left behind');

    $fm = new FileManager(new Config('/tmp/root', self::$sut, $src));
    $fm->resetStaging();

    $this->assertDirectoryExists($src);
    $this->assertTrue(File::dirIsEmpty($src), 'A previous run leaves nothing in the staging directory.');
  }

  public function testCopyFilesRemovesUnmodifiedExcludedPaths(): void {
    $src = self::$sut . '/src_excluded';
    $dst = self::$sut . '/dst_excluded';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/phpstan.neon', 'parameters: []');
    File::dump(File::mkdir($src . '/.circleci') . '/config.yml', 'version: 2.1');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    // A previous install wrote both, unmodified since.
    File::dump(File::mkdir($dst) . '/phpstan.neon', 'parameters: []');
    File::dump(File::mkdir($dst . '/.circleci') . '/config.yml', 'version: 2.1');
    $this->stubPreviousTemplate($fm, $dst, [
      'phpstan.neon' => 'parameters: []',
      '.circleci/config.yml' => 'version: 2.1',
    ]);

    $fm->snapshotTemplate();

    // The current selection drops them from the staged copy.
    File::remove($src . '/phpstan.neon');
    File::remove($src . '/.circleci');

    $fm->copyFiles();

    $this->assertFileDoesNotExist($dst . '/phpstan.neon', 'Unmodified excluded file removed from the destination.');
    $this->assertFileDoesNotExist($dst . '/.circleci/config.yml', 'Unmodified excluded directory contents removed.');
    $this->assertDirectoryDoesNotExist($dst . '/.circleci', 'Directory emptied by the removal is pruned.');
    $this->assertFileExists($dst . '/composer.json', 'Shipped files still copied.');
  }

  public function testCopyFilesRemovesUnmodifiedPathsDroppedByTemplate(): void {
    $src = self::$sut . '/src_dropped';
    $dst = self::$sut . '/dst_dropped';
    File::dump(File::mkdir($src) . '/composer.json', '{}');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    // The version the project runs shipped the script; the new one does not.
    File::dump(File::mkdir($dst . '/scripts') . '/legacy.sh', 'echo legacy');
    File::dump($dst . '/scripts/custom.sh', 'echo custom');
    $this->stubPreviousTemplate($fm, $dst, ['scripts/legacy.sh' => 'echo legacy']);

    $fm->snapshotTemplate();
    $fm->copyFiles();

    $this->assertFileDoesNotExist($dst . '/scripts/legacy.sh', 'A file the template stopped shipping is removed.');
    $this->assertFileExists($dst . '/scripts/custom.sh', 'A sibling the project authored is kept.');
  }

  public function testCopyFilesKeepsModifiedExcludedPaths(): void {
    $src = self::$sut . '/src_modified';
    $dst = self::$sut . '/dst_modified';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/phpstan.neon', 'parameters: []');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    // The project edited the file after the previous install wrote it.
    File::dump(File::mkdir($dst) . '/phpstan.neon', "parameters:\n  level: 8");
    $this->stubPreviousTemplate($fm, $dst, ['phpstan.neon' => 'parameters: []']);

    $fm->snapshotTemplate();
    File::remove($src . '/phpstan.neon');

    $fm->copyFiles();

    $this->assertFileExists($dst . '/phpstan.neon', 'A file the project edited is never removed.');
    $this->assertStringEqualsFile($dst . '/phpstan.neon', "parameters:\n  level: 8", 'The project edit is left untouched.');
  }

  public function testCopyFilesKeepsExcludedPathsWithoutRecordedHash(): void {
    $src = self::$sut . '/src_unverifiable';
    $dst = self::$sut . '/dst_unverifiable';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/phpstan.neon', 'parameters: []');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);
    $fm->snapshotTemplate();

    // No previous version, so ownership cannot be established.
    File::dump(File::mkdir($dst) . '/phpstan.neon', 'parameters: []');
    File::remove($src . '/phpstan.neon');

    $fm->copyFiles();

    $this->assertFileExists($dst . '/phpstan.neon', 'Without a recorded hash the file is left alone.');
  }

  /**
   * @param string|null $readme
   *   Content of the project README, or NULL to write none.
   * @param bool $download_fails
   *   Whether the download of the previous version fails.
   */
  #[DataProvider('dataProviderSnapshotPreviousTemplateWithoutUsableVersion')]
  public function testSnapshotPreviousTemplateWithoutUsableVersion(?string $readme, bool $download_fails): void {
    $src = self::$sut . '/src_no_previous';
    $dst = self::$sut . '/dst_no_previous';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/phpstan.neon', 'parameters: []');
    File::dump(File::mkdir($dst) . '/phpstan.neon', 'parameters: []');

    if ($readme !== NULL) {
      File::dump($dst . '/README.md', $readme);
    }

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    $downloader = $this->createStub(RepositoryDownloader::class);
    $downloader->method('download')->willReturnCallback(function (Artifact $artifact, ?string $dir = NULL) use ($download_fails): string {
      if ($download_fails) {
        throw new \RuntimeException('Unable to download.');
      }

      File::dump($dir . '/phpstan.neon', 'parameters: []');

      return $artifact->getRef();
    });

    $fm->snapshotPreviousTemplate($downloader, Artifact::create('https://github.com/drevops/vortex.git', '2.1.0'));
    $fm->snapshotTemplate();
    File::remove($src . '/phpstan.neon');

    $fm->copyFiles();

    $this->assertFileExists($dst . '/phpstan.neon', 'Without the previous version the file is left alone.');
    $this->assertDirectoryDoesNotExist($src . '-previous', 'The previous version is never left behind.');
  }

  /**
   * Data provider for testSnapshotPreviousTemplateWithoutUsableVersion().
   *
   * @return \Iterator<string, array{(string | null), bool}>
   *   Test data.
   */
  public static function dataProviderSnapshotPreviousTemplateWithoutUsableVersion(): \Iterator {
    yield 'no badge' => ['# Project', FALSE];
    yield 'download failed' => ['[![Vortex](https://img.shields.io/badge/Vortex-2.0.0-65ACBC.svg)](https://github.com/drevops/vortex)', TRUE];
  }

  public function testCopyFilesRemovesExcludedPathsMatchedOnlyAfterRendering(): void {
    $src = self::$sut . '/src_rendered';
    $dst = self::$sut . '/dst_rendered';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/rector.php', 'paths: your_site');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    // The project holds the rendered content, which the download never has.
    File::dump(File::mkdir($dst) . '/rector.php', 'paths: star_wars');
    $this->stubPreviousTemplate($fm, $dst, ['rector.php' => 'paths: your_site'], function (string $dir, string $ref): void {
      $this->assertSame('2.0.0', $ref, 'The render receives the reference the project runs.');
      File::dump($dir . '/rector.php', 'paths: star_wars');
    });

    $fm->snapshotTemplate();
    File::remove($src . '/rector.php');

    $fm->copyFiles();

    $this->assertFileDoesNotExist($dst . '/rector.php', 'Rendering resolves tokens that the download itself does not match.');
    $this->assertDirectoryDoesNotExist($src . '-previous', 'The rendered previous version is removed after the copy.');
  }

  public function testCopyFilesRemovesExcludedPathsDeselectedByThisRun(): void {
    $src = self::$sut . '/src_deselected';
    $dst = self::$sut . '/dst_deselected';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/jest.config.js', 'module.exports = {};');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($dst) . '/jest.config.js', 'module.exports = {};');

    // Discovery answers describe the project, which still has the tool, so
    // the render keeps the file even though this run deselects it.
    $this->stubPreviousTemplate($fm, $dst, ['jest.config.js' => 'module.exports = {};']);

    $fm->snapshotTemplate();
    File::remove($src . '/jest.config.js');

    $fm->copyFiles();

    $this->assertFileDoesNotExist($dst . '/jest.config.js', 'A tool the project has is still removable when this run deselects it.');
  }

  public function testCopyFilesRecordsReplacedProjectChanges(): void {
    $src = self::$sut . '/src_registry';
    $dst = self::$sut . '/dst_registry';
    File::dump(File::mkdir($src) . '/phpstan.neon', "parameters:\n  level: 9\n");

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $config->set(Config::VERSION, '2.1.0', TRUE);
    $fm = new FileManager($config);

    // The project edited the file the previous version installed.
    File::dump(File::mkdir($dst) . '/phpstan.neon', "parameters:\n  level: 8\n");
    $this->stubPreviousTemplate($fm, $dst, ['phpstan.neon' => "parameters:\n  level: 5\n"]);

    $fm->snapshotTemplate();
    $fm->copyFiles();

    $registry = $dst . '/' . UpdateRegistry::FILE;

    $this->assertEquals($registry, $fm->getRegistryFile());
    $this->assertStringEqualsFile($dst . '/phpstan.neon', "parameters:\n  level: 9\n", 'The update still replaces the project file.');
    $this->assertFileContainsString($registry, '## 2.0.0 to 2.1.0');
    $this->assertFileContainsString($registry, '### phpstan.neon');
    $this->assertFileContainsString($registry, '-  level: 5');
    $this->assertFileContainsString($registry, '+  level: 8');
    $this->assertFileContainsString($registry, '+  level: 9');
  }

  public function testCopyFilesReportsEveryStatus(): void {
    $src = self::$sut . '/src_report';
    $dst = self::$sut . '/dst_report';
    File::dump(File::mkdir($src) . '/added.txt', 'added');
    File::dump($src . '/unchanged.txt', 'same');
    File::dump($src . '/updated.txt', 'next');
    File::dump($src . '/overwritten.txt', 'next');
    File::dump($src . '/removed.txt', 'installed');
    File::dump($src . '/kept.txt', 'installed');
    File::dump($src . '/.env.local.example', 'EXAMPLE=1');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $config->set(Config::VERSION, '2.1.0', TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($dst) . '/unchanged.txt', 'same');
    File::dump($dst . '/updated.txt', 'installed');
    File::dump($dst . '/overwritten.txt', 'project');
    File::dump($dst . '/removed.txt', 'installed');
    File::dump($dst . '/kept.txt', 'project');
    File::dump(File::mkdir($dst . '/scripts/vortex') . '/legacy.sh', 'legacy');
    $this->stubPreviousTemplate($fm, $dst, [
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

    $fm->copyFiles();

    $this->assertSame([
      InstallReport::STATUS_ADDED => 3,
      InstallReport::STATUS_UPDATED => 1,
      InstallReport::STATUS_UNCHANGED => 1,
      InstallReport::STATUS_OVERWRITTEN => 1,
      InstallReport::STATUS_REMOVED => 2,
      InstallReport::STATUS_KEPT => 1,
    ], $fm->getReportSummary());

    $report = (string) $fm->getReportFile();

    $this->assertStringStartsWith($dst . '/' . InstallReport::DIR . '/' . InstallReport::PREFIX, $report);
    $this->assertFileContainsString($report, '- **From:** 2.0.0');
    $this->assertFileContainsString($report, '- **To:** 2.1.0');

    // Status, whether the file is still in the project, and whether it has a
    // diff, keyed by path.
    $expected = [
      '.env.local' => [InstallReport::STATUS_ADDED, TRUE, FALSE],
      '.env.local.example' => [InstallReport::STATUS_ADDED, TRUE, FALSE],
      'added.txt' => [InstallReport::STATUS_ADDED, TRUE, FALSE],
      'unchanged.txt' => [InstallReport::STATUS_UNCHANGED, TRUE, FALSE],
      'updated.txt' => [InstallReport::STATUS_UPDATED, TRUE, TRUE],
      'overwritten.txt' => [InstallReport::STATUS_OVERWRITTEN, TRUE, TRUE],
      'removed.txt' => [InstallReport::STATUS_REMOVED, FALSE, TRUE],
      'kept.txt' => [InstallReport::STATUS_KEPT, TRUE, FALSE],
      'scripts/vortex/legacy.sh' => [InstallReport::STATUS_REMOVED, FALSE, FALSE],
    ];
    $diff_dir = substr($report, 0, -strlen(InstallReport::EXTENSION));

    foreach ($expected as $path => [$status, $exists, $has_diff]) {
      $file = $exists ? sprintf('[%s](../%s)', $path, $path) : sprintf('`%s`', $path);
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

    $this->assertFileContainsString($dst . '/' . UpdateRegistry::FILE, '### overwritten.txt', 'An overwritten project change is recorded in the registry.');
    $this->assertFileNotContainsString($dst . '/' . UpdateRegistry::FILE, '### updated.txt', 'A file replaced as-is is not recorded in the registry.');
  }

  public function testCopyFilesReportsExistingFilesOfProjectThatIsNotVortex(): void {
    $src = self::$sut . '/src_report_fresh';
    $dst = self::$sut . '/dst_report_fresh';
    File::dump(File::mkdir($src) . '/composer.json', '{"name":"template"}');
    File::dump($src . '/README.md', 'readme');
    File::dump($src . '/phpcs.xml', 'phpcs');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::VERSION, '2.1.0', TRUE);
    $fm = new FileManager($config);
    $fm->snapshotTemplate();

    File::dump(File::mkdir($dst) . '/composer.json', '{"name":"project"}');
    File::dump($dst . '/README.md', 'readme');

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
    $dst = self::$sut . '/dst_report_unreadable';
    File::dump(File::mkdir($src) . '/phpstan.neon', 'next');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($dst) . '/phpstan.neon', 'installed');
    $this->stubPreviousTemplate($fm, $dst, ['phpstan.neon' => 'installed']);
    $fm->snapshotTemplate();

    // Write-only, so the copy can still replace the file.
    chmod($dst . '/phpstan.neon', 0200);

    if (is_readable($dst . '/phpstan.neon')) {
      chmod($dst . '/phpstan.neon', 0644);
      $this->markTestSkipped('File permissions are not enforced for the current user.');
    }

    try {
      $fm->copyFiles();
    }
    finally {
      chmod($dst . '/phpstan.neon', 0644);
    }

    $this->assertSame([InstallReport::STATUS_OVERWRITTEN => 1], $fm->getReportSummary(), 'A copy that cannot be read cannot be shown to be unmodified.');
    $this->assertNull($fm->getRegistryFile(), 'Content that cannot be read is not diffed.');
  }

  public function testCopyFilesReportsFilesTheCopyCouldNotWrite(): void {
    $src = self::$sut . '/src_report_failed';
    $dst = self::$sut . '/dst_report_failed';
    File::dump(File::mkdir($src) . '/phpstan.neon', 'next');
    File::dump($src . '/composer.json', '{}');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($dst) . '/phpstan.neon', 'installed');
    $this->stubPreviousTemplate($fm, $dst, ['phpstan.neon' => 'installed']);
    $fm->snapshotTemplate();

    chmod($dst . '/phpstan.neon', 0444);

    if (is_writable($dst . '/phpstan.neon')) {
      chmod($dst . '/phpstan.neon', 0644);
      $this->markTestSkipped('File permissions are not enforced for the current user.');
    }

    try {
      $fm->copyFiles();
    }
    finally {
      chmod($dst . '/phpstan.neon', 0644);
    }

    $this->assertStringEqualsFile($dst . '/phpstan.neon', 'installed', 'The read-only file kept its content.');
    $this->assertSame([InstallReport::STATUS_ADDED => 1, InstallReport::STATUS_FAILED => 1], $fm->getReportSummary());
    $this->assertFileContainsString((string) $fm->getReportFile(), '| `failed` | [phpstan.neon](../phpstan.neon) |  |', 'A file the copy did not write is not reported as updated, and has no diff.');
  }

  public function testCopyFilesReportsEnvLocalTheCopyCouldNotWrite(): void {
    $src = self::$sut . '/src_report_env_failed';
    $dst = self::$sut . '/dst_report_env_failed';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump(File::mkdir($dst) . '/.env.local.example', 'EXAMPLE=1');

    $fm = new FileManager(new Config('/tmp/root', $dst, $src));
    $fm->snapshotTemplate();

    // Write-only, so the example exists but cannot be copied.
    chmod($dst . '/.env.local.example', 0200);

    if (is_readable($dst . '/.env.local.example')) {
      chmod($dst . '/.env.local.example', 0644);
      $this->markTestSkipped('File permissions are not enforced for the current user.');
    }

    try {
      $fm->copyFiles();
    }
    finally {
      chmod($dst . '/.env.local.example', 0644);
    }

    $this->assertFileDoesNotExist($dst . '/.env.local');
    $this->assertSame([InstallReport::STATUS_ADDED => 1, InstallReport::STATUS_FAILED => 1], $fm->getReportSummary(), 'A local environment file that was not created is reported as failed.');
  }

  public function testCopyFilesRecordsNothingWithoutProjectChanges(): void {
    $src = self::$sut . '/src_no_registry';
    $dst = self::$sut . '/dst_no_registry';
    File::dump(File::mkdir($src) . '/phpstan.neon', "parameters:\n  level: 9\n");
    File::dump($src . '/rector.php', 'paths: web');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    // One file as the previous version installed it, one already updated.
    File::dump(File::mkdir($dst) . '/phpstan.neon', "parameters:\n  level: 5\n");
    File::dump($dst . '/rector.php', 'paths: web');
    $this->stubPreviousTemplate($fm, $dst, ['phpstan.neon' => "parameters:\n  level: 5\n", 'rector.php' => 'paths: docroot']);

    $fm->snapshotTemplate();
    $fm->copyFiles();

    $this->assertNull($fm->getRegistryFile());
    $this->assertFileDoesNotExist($dst . '/' . UpdateRegistry::FILE, 'An untouched file leaves nothing to reconcile.');
  }

  public function testCopyFilesKeepsPathsTheTemplateNeverShipped(): void {
    $src = self::$sut . '/src_unknown';
    $dst = self::$sut . '/dst_unknown';
    File::dump(File::mkdir($src) . '/composer.json', '{}');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);
    $fm->snapshotTemplate();

    File::dump(File::mkdir($dst) . '/phpstan.neon', 'project owned');
    File::dump(File::mkdir($dst . '/web/modules/custom/mymodule') . '/mymodule.info.yml', 'name: My module');

    $fm->copyFiles();

    $this->assertFileExists($dst . '/phpstan.neon', 'A path the template never shipped is left alone.');
    $this->assertFileExists($dst . '/web/modules/custom/mymodule/mymodule.info.yml', 'Project-authored content is left alone.');
  }

  public function testCopyFilesKeepsExcludedPathsForNonVortexProject(): void {
    $src = self::$sut . '/src_fresh';
    $dst = self::$sut . '/dst_fresh';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump($src . '/phpstan.neon', 'parameters: []');

    $config = new Config('/tmp/root', $dst, $src);
    $fm = new FileManager($config);

    File::dump(File::mkdir($dst) . '/phpstan.neon', 'parameters: []');
    $this->stubPreviousTemplate($fm, $dst, ['phpstan.neon' => 'parameters: []']);

    $fm->snapshotTemplate();
    File::remove($src . '/phpstan.neon');

    $fm->copyFiles();

    $this->assertFileExists($dst . '/phpstan.neon', 'A destination that is not a Vortex project is never pruned.');
  }

  public function testCopyFilesKeepsHarnessPaths(): void {
    $src = self::$sut . '/src_harness';
    $dst = self::$sut . '/dst_harness';
    File::dump(File::mkdir($src) . '/composer.json', '{}');
    File::dump(File::mkdir($src . '/.vortex') . '/CLAUDE.md', 'harness');

    $config = new Config('/tmp/root', $dst, $src);
    $config->set(Config::IS_VORTEX_PROJECT, TRUE, TRUE);
    $fm = new FileManager($config);

    File::dump(File::mkdir($dst . '/.vortex') . '/CLAUDE.md', 'harness');
    $this->stubPreviousTemplate($fm, $dst, ['.vortex/CLAUDE.md' => 'harness']);

    $fm->snapshotTemplate();
    File::remove($src . '/.vortex');

    $fm->copyFiles();

    $this->assertFileExists($dst . '/.vortex/CLAUDE.md', "The harness never ships, so a matching path is the project's own.");
  }

  public function testCopyFilesRemovesObsoleteScriptsVortex(): void {
    // Simulate an upgrade from a Vortex version that shipped scripts at
    // 'scripts/vortex/' before they were extracted into the
    // 'drevops/vortex-tooling' Composer package. They must be removed from
    // the destination after the copy.
    $src = self::$sut . '/src_obsolete';
    $dst = self::$sut . '/dst_obsolete';
    mkdir($src, 0777, TRUE);
    mkdir($dst . '/scripts/vortex/provision', 0777, TRUE);
    file_put_contents($dst . '/scripts/vortex/provision/before.sh', 'custom');
    file_put_contents($src . '/test.txt', 'new');
    file_put_contents($dst . '/scripts/vortex/legacy.sh', 'legacy');
    file_put_contents($dst . '/scripts/keep.sh', 'custom');

    $config = new Config('/tmp/root', $dst, $src);
    $fm = new FileManager($config);

    $fm->copyFiles();

    $this->assertFileDoesNotExist($dst . '/scripts/vortex/legacy.sh', 'Legacy scripts removed after copy.');
    $this->assertFileExists($dst . '/scripts/vortex/provision/before.sh', 'Scripts for the steps of commands preserved.');
    $this->assertFileExists($dst . '/scripts/keep.sh', 'Sibling custom scripts/ entries preserved.');
    $this->assertFileExists($dst . '/test.txt', 'New files copied from source.');
  }

  public function testRemoveObsoletePathsSilentOnMissing(): void {
    $dst = self::$sut . '/dst_no_obsolete';
    mkdir($dst, 0777, TRUE);

    $config = new Config('/tmp/root', $dst, '/tmp/tmp');
    $fm = new FileManager($config);

    // Should not throw when there is nothing to remove.
    $fm->removeObsoletePaths();

    $this->addToAssertionCount(1);
  }

  /**
   * Tests for prepareDemo().
   */
  public function testPrepareDemoNotDemoMode(): void {
    $config = new Config('/tmp/root', self::$sut, '/tmp/tmp');
    $fm = new FileManager($config);

    $downloader = $this->createStub(Downloader::class);
    $result = $fm->prepareDemo($downloader);

    $this->assertEquals('Not a demo mode.', $result);
  }

  public function testPrepareDemoWithFetchSkip(): void {
    $config = new Config('/tmp/root', self::$sut, '/tmp/tmp');
    $config->set(Config::IS_DEMO, TRUE);
    $config->set(Config::IS_DEMO_DB_FETCH_SKIP, TRUE);
    $fm = new FileManager($config);

    $downloader = $this->createStub(Downloader::class);
    $result = $fm->prepareDemo($downloader);

    $this->assertIsString($result);
    $this->assertStringContainsString('Skipping demo database fetch', $result);
  }

  public function testPrepareDemoNoUrl(): void {
    $dst = self::$sut;
    file_put_contents($dst . '/.env', '');

    $config = new Config('/tmp/root', $dst, '/tmp/tmp');
    $config->set(Config::IS_DEMO, TRUE);
    $fm = new FileManager($config);

    $downloader = $this->createStub(Downloader::class);
    $result = $fm->prepareDemo($downloader);

    $this->assertIsString($result);
    $this->assertStringContainsString('No database fetch URL provided', $result);
  }

  public function testPrepareDemoExistingDatabaseFile(): void {
    $dst = self::$sut;
    $data_dir = $dst . '/.data';
    mkdir($data_dir, 0777, TRUE);
    file_put_contents($data_dir . '/db.prod.sanitized.20261203-181500.sql', 'existing');
    file_put_contents($dst . '/.env', "VORTEX_DB_ORIGIN_URL_ADDRESS=https://example.com/db.sql\nVORTEX_DB_DIR=./.data\n");

    $config = new Config('/tmp/root', $dst, '/tmp/tmp');
    $config->set(Config::IS_DEMO, TRUE);
    $fm = new FileManager($config);

    $downloader = $this->createStub(Downloader::class);
    $result = $fm->prepareDemo($downloader);

    $this->assertIsString($result);
    $this->assertStringContainsString('already exists', $result);
  }

  public function testPrepareDemoFetchesDatabase(): void {
    $dst = self::$sut;
    file_put_contents($dst . '/.env', "VORTEX_DB_ORIGIN_URL_ADDRESS=https://example.com/db.sql\nVORTEX_DB_DIR=./.data\n");

    $config = new Config('/tmp/root', $dst, '/tmp/tmp');
    $config->set(Config::IS_DEMO, TRUE);
    $fm = new FileManager($config);

    $downloader = $this->createMock(Downloader::class);
    $downloader->expects($this->once())
      ->method('download')
      ->with('https://example.com/db.sql', $this->matchesRegularExpression('/[\/\\\\]db\.origin\.raw\.\d{8}-\d{6}\.sql$/'));

    $result = $fm->prepareDemo($downloader);

    $this->assertIsArray($result);
    $this->assertNotEmpty($result);

    $has_download_msg = FALSE;
    foreach ($result as $msg) {
      if (str_contains((string) $msg, 'Fetched demo database')) {
        $has_download_msg = TRUE;
      }
    }
    $this->assertTrue($has_download_msg);

    $files = glob($dst . '/.data/db.origin.raw.*.sql') ?: [];
    $this->assertCount(1, $files);
    $time = \DateTimeImmutable::createFromFormat('!Ymd-His', explode('.', basename($files[0]))[3], new \DateTimeZone('UTC'));
    $this->assertInstanceOf(\DateTimeImmutable::class, $time);
    $this->assertNotSame($time->getTimestamp(), filemtime($files[0]), 'The copy does not count as a local export.');
  }

  public function testPrepareDemoCreatesDataDir(): void {
    $dst = self::$sut;
    file_put_contents($dst . '/.env', "VORTEX_DB_ORIGIN_URL_ADDRESS=https://example.com/db.sql\nVORTEX_DB_DIR=./.data\n");

    $config = new Config('/tmp/root', $dst, '/tmp/tmp');
    $config->set(Config::IS_DEMO, TRUE);
    $fm = new FileManager($config);

    $downloader = $this->createStub(Downloader::class);
    $result = $fm->prepareDemo($downloader);

    $this->assertIsArray($result);
    $this->assertDirectoryExists($dst . '/.data');

    $has_created_msg = FALSE;
    foreach ($result as $msg) {
      if (str_contains((string) $msg, 'Created data directory')) {
        $has_created_msg = TRUE;
      }
    }
    $this->assertTrue($has_created_msg);
  }

  /**
   * Snapshot a stubbed download of the version the project runs.
   *
   * @param \DrevOps\VortexCustomizer\Utils\FileManager $fm
   *   The file manager to snapshot into.
   * @param string $dst
   *   The project directory.
   * @param array<string, string> $files
   *   Content the previous version installed, keyed by relative path.
   * @param callable|null $render
   *   Callback turning the download into installable content.
   */
  protected function stubPreviousTemplate(FileManager $fm, string $dst, array $files, ?callable $render = NULL): void {
    File::dump($dst . '/README.md', '[![Vortex](https://img.shields.io/badge/Vortex-2.0.0-65ACBC.svg)](https://github.com/drevops/vortex)');

    $verified = NULL;
    $downloader = $this->createStub(RepositoryDownloader::class);
    $downloader->method('download')->willReturnCallback(function (Artifact $artifact, ?string $dir = NULL, ?string $release_prefix = NULL, bool $verify = TRUE) use ($files, &$verified): string {
      $verified = $verify;
      foreach ($files as $path => $contents) {
        File::dump($dir . '/' . $path, $contents);
      }

      return $artifact->getRef();
    });

    $fm->snapshotPreviousTemplate($downloader, Artifact::create('https://github.com/drevops/vortex.git', '2.0.0'), $render);

    $this->assertNotTrue($verified, 'The previous template was downloaded with verification.');
  }

}
