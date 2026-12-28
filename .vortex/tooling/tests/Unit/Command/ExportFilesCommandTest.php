<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Command\ExportCommand;
use DrevOps\VortexTooling\Command\ExportFilesCommand;
use DrevOps\VortexTooling\Command\FilesSanitizerTrait;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Tests\Traits\FilesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex export files'.
 */
#[CoversClass(ExportCommand::class)]
#[CoversClass(ExportFilesCommand::class)]
#[CoversTrait(FilesSanitizerTrait::class)]
#[Group('cli')]
class ExportFilesCommandTest extends CommandTestCase {

  use FilesTrait;

  const FILES = 'web/sites/default/files';

  const PRODUCTION = ['AH_SITE_ENVIRONMENT' => 'prod', 'VORTEX_DB_DIR' => './' . self::FILES . '/private/copies'];

  const SANITIZED = ['.htaccess' => 'real', 'a.txt' => 'sanitized a.txt', 'private/b.txt' => 'sanitized private/b.txt'];

  const RAW = ['.htaccess' => 'real', 'a.txt' => 'real', 'private/b.txt' => 'real'];

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // PHP keeps using the global function in code that called it before the
    // mock existed, so a later test could not mock the time of CopyWriter.
    self::defineFunctionMock('DrevOps\\VortexTooling', 'time');
  }

  protected function setUp(): void {
    parent::setUp();

    Environment::reset();

    self::envUnsetPrefix('LAGOON_');
    self::envUnsetMultiple(['CIRCLECI', 'DRUPAL_PRIVATE_FILES', 'GITHUB_WORKFLOW', 'GITLAB_CI', 'WEBROOT']);
    self::envSet('COLUMNS', '1000');
    $this->createFilesSanitizer();
    $this->createFiles(self::FILES, ['a.txt', '.htaccess', 'css/a.css', 'styles/large/a.jpg', 'private/b.txt', 'private/copies/db.sql']);
  }

  protected function tearDown(): void {
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderExport')]
  public function testExport(array $variables, array $options, string $dir, string $from, bool $is_sanitized): void {
    self::envSetMultiple($variables);

    $tester = $this->export($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $paths = glob($dir . '/files.*') ?: [];
    $this->assertCount(1, $paths);
    $this->assertMatchesRegularExpression(sprintf('/^files\.%s\.%s\.\d{8}-\d{6}$/D', $from, $is_sanitized ? 'sanitized' : 'raw'), basename($paths[0]));
    $this->assertSame($is_sanitized ? self::SANITIZED : self::RAW, $this->readFiles($paths[0]));
    $this->assertTrue(Copy::isExport(basename($paths[0]), (int) filemtime($paths[0])));
    $this->assertStringContainsString('Copy: ./' . $paths[0] . PHP_EOL, $tester->getDisplay());
    $this->assertStringContainsString('Files exported: 3.', $tester->getDisplay());
    $this->assertSame([], glob($dir . '/.*.tmp'));
    $this->assertSame($is_sanitized, $this->getSanitizerCalls() !== []);

    if (!$is_sanitized) {
      $this->assertSame(0700, fileperms($paths[0]) & 0777);
    }
  }

  public static function dataProviderExport(): array {
    $copies = self::FILES . '/private/copies';

    return [
      'default' => [[], [], '.data', 'local', TRUE],
      'raw' => [[], ['--raw' => TRUE], '.data', 'local', FALSE],
      'raw as a variable' => [['VORTEX_FILES_EXPORT_SANITIZE' => '0'], [], '.data', 'local', FALSE],
      'sanitized as an option' => [['VORTEX_FILES_EXPORT_SANITIZE' => '0'], ['--sanitized' => TRUE], '.data', 'local', TRUE],
      // The copies are inside the files that are read.
      'Production' => [self::PRODUCTION, [], $copies, 'prod', TRUE],
      'raw copy of Production' => [self::PRODUCTION, ['--raw' => TRUE], $copies, 'prod', FALSE],
    ];
  }

  #[DataProvider('dataProviderTarget')]
  public function testTarget(array $options, string $expected_path): void {
    $tester = $this->export($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(isset($options['--raw']) ? self::RAW : self::SANITIZED, $this->readFiles($expected_path));
    $this->assertStringContainsString('Copy: ' . $expected_path . PHP_EOL, $tester->getDisplay());
  }

  public static function dataProviderTarget(): array {
    $name = 'files.prod.sanitized.20261225-020000';

    return [
      'path' => [['directory' => './before', '--raw' => TRUE], './before'],
      'path in a new directory' => [['directory' => 'new/before/'], 'new/before'],
      'path that only ends with a slash' => [['directory' => 'before/'], './before'],
      'name' => [['directory' => 'before'], './.data/before'],
      'name of a copy' => [['directory' => $name], './.data/' . $name],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $variables, array $options, string $expected): void {
    self::envSetMultiple($variables);
    mkdir('existing');
    symlink('web', 'link');

    $tester = $this->export($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] ' . $expected, $tester->getErrorOutput());
    $this->assertDirectoryDoesNotExist('.data');
    $this->assertSame([], $this->getSanitizerCalls());
  }

  public static function dataProviderRefused(): array {
    $served = 'which the site uses. The web server could serve the copy. Name a directory outside it.';

    return [
      'no files' => [['VORTEX_FILES_DIR' => './missing'], [], 'The site has no files to export.'],
      'both marks' => [[], ['--raw' => TRUE, '--sanitized' => TRUE], '--sanitized and --raw cannot be used together'],
      'negative age' => [['VORTEX_FILES_EXPORT_KEEP_DAYS' => '-1'], [], 'VORTEX_FILES_EXPORT_KEEP_DAYS must be 0 or more, but it is "-1".'],
      'existing directory' => [[], ['directory' => './existing'], '"./existing" exists already. Name a new directory.'],
      'root directory' => [[], ['directory' => '/'], '"/" exists already. Name a new directory.'],
      'web root' => [[], ['directory' => 'web/export'], '"web/export" is in ./web, ' . $served],
      'web root in other case' => [[], ['directory' => 'WEB/export'], '"WEB/export" is in ./web, ' . $served],
      'web root through a link' => [[], ['directory' => 'link/export'], '"link/export" is in ./web, ' . $served],
      'web root through the parent' => [[], ['directory' => 'existing/../web/export'], '"existing/../web/export" is in ./web, ' . $served],
      'other web root' => [['WEBROOT' => 'docroot', 'VORTEX_FILES_DIR' => './' . self::FILES], ['directory' => './docroot/export'], '"./docroot/export" is in ./docroot, ' . $served],
      'public files outside the web root' => [['VORTEX_FILES_DIR' => './existing'], ['directory' => './existing/export'], '"./existing/export" is in '],
      'private files outside the web root' => [['DRUPAL_PRIVATE_FILES' => '../existing'], ['directory' => './existing/export'], '"./existing/export" is in '],
      'raw files with a sanitized name' => [[], ['directory' => 'files.prod.sanitized.20261225-020000', '--raw' => TRUE], '"files.prod.sanitized.20261225-020000" is not a name for a raw copy of these files.'],
      'sanitized files with a raw name' => [[], ['directory' => 'files.prod.raw.20261225-020000'], '"files.prod.raw.20261225-020000" is not a name for a sanitized copy'],
      'name of a database' => [[], ['directory' => 'db.prod.sanitized.20261225-020000.sql'], '"db.prod.sanitized.20261225-020000.sql" is not a name'],
      'name of an archive' => [[], ['directory' => 'files.prod.sanitized.20261225-020000.tar.gz'], '"files.prod.sanitized.20261225-020000.tar.gz" is not a name'],
    ];
  }

  #[DataProvider('dataProviderFailedExportLeavesNothing')]
  public function testFailedExportLeavesNothing(int $exit_code, int $cut, string $expected): void {
    $this->createFilesSanitizer('bin/sanitizer', $exit_code, $cut);

    $tester = $this->export();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] export-files', $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringNotContainsString('Copy: ', $tester->getDisplay());
    $this->assertSame([], $this->readFiles('.data'));
    $this->assertSame([], array_values(array_diff(scandir('.data') ?: [], ['.', '..'])));
  }

  public static function dataProviderFailedExportLeavesNothing(): array {
    return [
      'fails' => [2, 0, 'sanitizer failed with exit code 2. No copy was saved.'],
      'stops early' => [0, 2048, 'The archive is not complete. No copy was saved.'],
    ];
  }

  public function testDirectoryThatCannotBeWritten(): void {
    mkdir('.data', 0555);

    $tester = $this->export();
    chmod('.data', 0755);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Unable to write to ./.data.', $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderKeepDays')]
  public function testKeepDays(?string $days, array $options, array $expected_removed): void {
    if ($days !== NULL) {
      self::envSet('VORTEX_FILES_EXPORT_KEEP_DAYS', $days);
    }

    $names = [];

    foreach (['old' => 5, 'older' => 9, 'recent' => 1] as $from => $age) {
      foreach ([TRUE, FALSE] as $is_sanitized) {
        $copy = new Copy(Dataset::Files, $from, $is_sanitized, new \DateTimeImmutable('@' . (time() - $age * 86400)));
        $names[$from . ($is_sanitized ? '' : ' raw')] = (string) $copy;
        $this->createFiles('.data/' . $copy, ['a.txt', 'private/b.txt']);
        touch('.data/' . $copy, $copy->time->getTimestamp());
      }
    }

    // The date of a directory that was not exported here is another one.
    $this->createFiles('.data', ['files.pulled.sanitized.20200101-000000/a.txt', 'client/a.txt', 'db.prod.sanitized.20200101-000000.sql']);

    $tester = $this->export($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $removed = array_values(array_intersect_key($names, array_flip($expected_removed)));

    foreach ([...array_values($names), 'files.pulled.sanitized.20200101-000000', 'client', 'db.prod.sanitized.20200101-000000.sql'] as $name) {
      $this->assertSame(!in_array($name, $removed, TRUE), file_exists('.data/' . $name), $name);
    }

    $this->assertSame(count($removed), substr_count($tester->getDisplay(), 'Removed ./.data/'));
  }

  public static function dataProviderKeepDays(): array {
    return [
      'not set' => [NULL, [], []],
      'empty' => ['', [], []],
      'some' => ['3', [], ['old', 'older']],
      'none, except the new one' => ['0', [], ['old', 'older', 'recent']],
      'a raw export keeps the newest sanitized one' => ['0', ['--raw' => TRUE], ['old', 'older']],
    ];
  }

  public function testOldCopyThatCannotBeRemoved(): void {
    self::envSet('VORTEX_FILES_EXPORT_KEEP_DAYS', '1');
    $name = 'files.prod.sanitized.20200101-000000';
    $this->createFiles('.data/' . $name, ['a.txt']);
    touch('.data/' . $name, strtotime('2020-01-01 00:00:00 UTC'));
    $this->createDirectoryStructure('scripts/vortex/export-files', ['export-files.after.php' => '<?php chmod(".data", 0555);']);

    $tester = $this->export();
    chmod('.data', 0755);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Unable to remove ./.data/' . $name, $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderScriptReplacesExport')]
  public function testScriptReplacesExport(string $script, int $expected_code, string $expected): void {
    $this->createDirectoryStructure('scripts/vortex/export-files', ['export-files.php' => '<?php $dir = (string) getenv("VORTEX_STEP_DIR"); ' . $script]);

    $tester = $this->export();
    $output = $tester->getDisplay() . $tester->getErrorOutput();

    $this->assertSame($expected_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsString($expected, $output);
    $this->assertSame([], $this->getSanitizerCalls());
    $this->assertCount($expected_code === 0 ? 1 : 0, array_diff(is_dir('.data') ? (scandir('.data') ?: []) : [], ['.', '..']));
  }

  public static function dataProviderScriptReplacesExport(): array {
    return [
      'saves the copy' => ['file_put_contents($dir . "/a.txt", "sanitized");', 0, 'Copy: ./.data/files.local.sanitized.'],
      'saves a part of the copy' => ['file_put_contents($dir . "/a.txt", "sanitized"); exit(4);', 1, 'failed with exit code 4'],
      'saves nothing' => ['', 1, 'is empty. No copy was saved.'],
    ];
  }

  public function testLinksAreLeftOut(): void {
    symlink('a.txt', self::FILES . '/link.txt');

    $this->assertStringContainsString('Links left out: 1.', $this->export(['--raw' => TRUE])->getDisplay());
  }

  public function testDryRun(): void {
    self::envSet('VORTEX_FILES_EXPORT_KEEP_DAYS', '3');

    $tester = $this->export(['--dry-run' => TRUE]);
    $display = (string) preg_replace('/ +/', ' ', $tester->getDisplay());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());

    foreach (['Command vortex export files', 'Data sanitized', 'Copy ./.data/files.local.sanitized.', 'Export the sanitized files to ./.data/files.local.sanitized.', 'Remove sanitized exports older than 3 days, but not the newest one'] as $expected) {
      $this->assertStringContainsString($expected, $display);
    }

    $this->assertDirectoryDoesNotExist('.data');
    $this->assertSame([], $this->getSanitizerCalls());
  }

  public function testHelp(): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => 'export files'])->getDisplay();

    foreach (['directory', '--sanitized', '--raw', 'VORTEX_FILES_EXPORT_SANITIZE', 'VORTEX_FILES_EXPORT_KEEP_DAYS', 'VORTEX_FILES_DIR'] as $expected) {
      $this->assertStringContainsString($expected, $help);
    }
  }

  /**
   * Runs the command.
   *
   * @param array<string, mixed> $options
   *   The options and the argument.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function export(array $options = []): ApplicationTester {
    return $this->runCommand(['command' => 'export files'] + $options);
  }

}
