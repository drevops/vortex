<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\ExportDbCommand;
use DrevOps\VortexTooling\Command\SanitizedDumpTrait;
use DrevOps\VortexTooling\Command\SanitizerTrait;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex export db'.
 */
#[CoversClass(ExportDbCommand::class)]
#[CoversClass(VortexCommand::class)]
#[CoversTrait(SanitizedDumpTrait::class)]
#[CoversTrait(SanitizerTrait::class)]
#[Group('cli')]
class ExportDbCommandTest extends CommandTestCase {

  const SANITIZED = "CREATE TABLE a;\n-- Dump completed on: 2026-12-25\n";

  // Has a tag that the console would format, and bytes that are not UTF-8.
  const RAW = "INSERT INTO a VALUES ('<info>real</info>', '\xff\x00\r\n');\n";

  const PATTERN = '/^db\.%s\.%s\.\d{8}-\d{6}\.sql$/D';

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // PHP keeps using the global function in code that called it before the
    // mock existed, so a later test could not mock the time of CopyWriter.
    self::defineFunctionMock('DrevOps\\VortexTooling', 'time');
  }

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('LAGOON_');
    mkdir('vendor/bin', 0755, TRUE);
    $this->createDrush();
    $this->createSanitizer();
  }

  #[DataProvider('dataProviderExport')]
  public function testExport(array $variables, array $input, string $from, bool $is_sanitized): void {
    self::envSetMultiple($variables);

    $tester = $this->export($input);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $name = $this->findOnlyFile();
    $this->assertMatchesRegularExpression(sprintf(self::PATTERN, $from, $is_sanitized ? 'sanitized' : 'raw'), $name);
    $this->assertStringEqualsFile('.data/' . $name, $is_sanitized ? self::SANITIZED : self::RAW);
    $this->assertStringContainsString('Copy: ./.data/' . $name . PHP_EOL, $tester->getDisplay());
    $this->assertStringContainsString('vendor/bin/vortex import db dump ' . $name . PHP_EOL, $tester->getDisplay());
    $this->assertStringNotContainsString('INSERT INTO', $tester->getDisplay());
    $this->assertNotInstanceOf(Copy::class, Copy::findPulledLast('.data', Dataset::Db));
    $this->assertSame($name, (string) Copy::findForPush('.data', Dataset::Db, $is_sanitized));
    $this->assertCount($is_sanitized ? 1 : 0, $this->readLog('sanitizer.log'));
    $this->assertSame($is_sanitized ? ['sql:query'] : ['sql:query', 'sql:dump'], array_column($this->readLog('drush.log'), 1), 'Drush writes no raw data for a sanitized copy.');
  }

  public static function dataProviderExport(): array {
    $dir = ['VORTEX_DB_DIR' => './.data'];
    $lagoon = $dir + ['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_ENVIRONMENT_TYPE' => 'development'];

    return [
      'default' => [[], [], 'local', TRUE],
      'dump' => [[], ['form' => 'dump'], 'local', TRUE],
      'raw as an option' => [[], ['--raw' => TRUE], 'local', FALSE],
      'raw as a variable' => [['VORTEX_DB_EXPORT_SANITIZE' => '0'], [], 'local', FALSE],
      'sanitized as an option' => [['VORTEX_DB_EXPORT_SANITIZE' => '0'], ['--sanitized' => TRUE], 'local', TRUE],
      'dump of a project with image storage' => [['VORTEX_DB_STORAGE' => 'image'], ['form' => 'dump'], 'local', TRUE],
      'CI' => [['CI' => 'true'], [], 'ci', TRUE],
      'Production on Acquia' => [$dir + ['AH_SITE_ENVIRONMENT' => 'prod'], [], 'prod', TRUE],
      'backup of Production' => [$dir + ['AH_SITE_ENVIRONMENT' => 'prod'], ['form' => 'dump', '--raw' => TRUE], 'prod', FALSE],
      'pull request on Lagoon' => [$lagoon + ['LAGOON_GIT_BRANCH' => 'pr-123'], [], 'pr-123', TRUE],
      'branch on Lagoon' => [$lagoon + ['LAGOON_GIT_BRANCH' => 'feature/login'], [], 'feature-login', TRUE],
      'hosting never uses the image storage' => [$lagoon + ['LAGOON_GIT_BRANCH' => 'dev', 'VORTEX_DB_STORAGE' => 'image'], [], 'dev', TRUE],
    ];
  }

  #[DataProvider('dataProviderStructureTables')]
  public function testStructureTables(?string $value, array $expected_sanitizer, string $expected_drush): void {
    if ($value !== NULL) {
      self::envSet('VORTEX_DB_EXPORT_STRUCTURE_TABLES', $value);
    }

    $this->assertSame(0, $this->export()->getStatusCode());
    $this->assertSame(0, $this->export(['--raw' => TRUE])->getStatusCode());

    $this->assertSame([['export', 'db', '--profile=site', '--exclude-tables=vortex_copy', ...$expected_sanitizer]], $this->readLog('sanitizer.log'));
    $this->assertContains(['-y', 'sql:dump', '--skip-tables-key=common', '--skip-tables-list=vortex_copy', '--structure-tables-list=' . $expected_drush], $this->readLog('drush.log'));
  }

  public static function dataProviderStructureTables(): array {
    return [
      'default' => [NULL, ['--structure-tables=cache*'], 'cache*'],
      'list' => ['cache*, watchdog', ['--structure-tables=cache*,watchdog'], 'cache*,watchdog'],
      'none' => ['', [], ''],
    ];
  }

  #[DataProvider('dataProviderTarget')]
  public function testTarget(array $input, string $expected_path, string $expected_argument): void {
    $tester = $this->export($input);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile($expected_path, isset($input['--raw']) ? self::RAW : self::SANITIZED);
    $this->assertStringContainsString('Copy: ' . $expected_path . PHP_EOL, $tester->getDisplay());
    $this->assertStringContainsString('import db dump ' . $expected_argument . PHP_EOL, $tester->getDisplay());
  }

  public static function dataProviderTarget(): array {
    $sanitized = 'db.prod.sanitized.20261225-020000.sql';

    return [
      'path' => [['form' => 'dump', 'target' => './before.sql', '--raw' => TRUE], './before.sql', './before.sql'],
      'path in a new directory' => [['form' => 'dump', 'target' => 'new/before.sql'], 'new/before.sql', 'new/before.sql'],
      'path without a form' => [['form' => './before.sql'], './before.sql', './before.sql'],
      'name' => [['form' => 'dump', 'target' => 'before.sql'], './.data/before.sql', 'before.sql'],
      'name of a copy' => [['form' => 'dump', 'target' => $sanitized], './.data/' . $sanitized, $sanitized],
      'name that the shell would split' => [['form' => 'dump', 'target' => './before it.sql'], './before it.sql', "'./before it.sql'"],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $variables, array $input, string $expected): void {
    self::envSetMultiple($variables);
    mkdir('existing');

    $tester = $this->export($input);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] ' . $expected, $tester->getErrorOutput());
    $this->assertDirectoryDoesNotExist('.data');
    $this->assertSame([], $this->readLog('sanitizer.log'));
  }

  public static function dataProviderRefused(): array {
    $not_yet = '"vortex export db" cannot export an image yet. Use "vortex export db dump".';
    $acquia = ['AH_SITE_ENVIRONMENT' => 'prod', 'VORTEX_DB_DIR' => './.data'];

    return [
      'both marks' => [[], ['--raw' => TRUE, '--sanitized' => TRUE], '--sanitized and --raw cannot be used together'],
      'image' => [[], ['form' => 'image'], $not_yet],
      'image as a setting' => [['VORTEX_DB_STORAGE' => 'image'], [], $not_yet],
      'raw image on hosting' => [$acquia, ['form' => 'image', '--raw' => TRUE], 'Hosting cannot use database images.'],
      'unknown form' => [[], ['form' => 'tar', 'target' => 'a.sql'], 'The form of the copy must be dump or image, but it is "tar".'],
      'unknown storage' => [['VORTEX_DB_STORAGE' => 'tar'], [], 'VORTEX_DB_STORAGE must be dump or image, but it is "tar".'],
      'negative age' => [['VORTEX_DB_EXPORT_KEEP_DAYS' => '-1'], [], 'VORTEX_DB_EXPORT_KEEP_DAYS must be 0 or more, but it is "-1".'],
      'no directory' => [['VORTEX_DB_DIR' => ''], [], 'VORTEX_DB_DIR is empty.'],
      'directory' => [[], ['form' => './existing'], '"./existing" is a directory. Name a file.'],
      'directory that does not exist' => [[], ['form' => 'new/'], '"new/" is a directory. Name a file.'],
      'raw data with a sanitized name' => [[], ['form' => './db.prod.sanitized.20261225-020000.sql', '--raw' => TRUE], '"./db.prod.sanitized.20261225-020000.sql" is not a name for a raw dump of this database.'],
      'sanitized data with a raw name' => [[], ['form' => 'db.prod.raw.20261225-020000.sql'], '"db.prod.raw.20261225-020000.sql" is not a name for a sanitized dump'],
      'name of another database' => [[], ['form' => 'db2.prod.sanitized.20261225-020000.sql'], '"db2.prod.sanitized.20261225-020000.sql" is not a name'],
      'name of an archive' => [[], ['form' => 'db.prod.sanitized.20261225-020000.tar.gz'], '"db.prod.sanitized.20261225-020000.tar.gz" is not a name'],
    ];
  }

  public function testImageOnHostingIsCorrected(): void {
    self::envSetMultiple(['AH_SITE_ENVIRONMENT' => 'prod', 'VORTEX_DB_DIR' => './.data', 'VORTEX_CORRECTION_DELAY' => '0']);

    $tester = $this->export(['form' => 'image', 'target' => 'ghcr.io/myorg/mysite:latest', '--sanitized' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('  vendor/bin/vortex export db dump --sanitized' . PHP_EOL, $tester->getDisplay());
    $this->assertMatchesRegularExpression(sprintf(self::PATTERN, 'prod', 'sanitized'), $this->findOnlyFile());
  }

  public function testSiteWithoutDatabase(): void {
    $this->createDrush(tables: "\n");

    $tester = $this->export();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] The site has no database to export.', $tester->getErrorOutput());
  }

  public function testDatabaseThatCannotBeRead(): void {
    $this->createDrush(exit_code: 3);

    $tester = $this->export();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('drush failed', $tester->getDisplay(), 'The error of Drush is printed.');
    $this->assertStringContainsString('Drush command "sql:query" failed with exit code 3.', $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderFailedExportLeavesNothing')]
  public function testFailedExportLeavesNothing(string $dump, int $exit_code, bool $is_raw, string $expected): void {
    $is_raw ? $this->createDrush(dump: $dump, dump_exit_code: $exit_code) : $this->createSanitizer($dump, $exit_code);

    $tester = $this->export($is_raw ? ['--raw' => TRUE] : []);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] export-db', $tester->getDisplay());
    $this->assertStringContainsString($expected, $this->flatten($tester->getErrorOutput()));
    $this->assertStringNotContainsString('import db', $tester->getDisplay());
    $this->assertSame([], $this->findFiles());
  }

  public static function dataProviderFailedExportLeavesNothing(): array {
    return [
      'sanitizing fails' => ['CREATE', 2, FALSE, 'sanitizer failed with exit code 2. No copy was saved.'],
      'sanitizing fails after the last line' => [self::SANITIZED, 1, FALSE, 'sanitizer failed with exit code 1. No copy was saved.'],
      'sanitizing stops early' => ['CREATE', 0, FALSE, 'is not complete'],
      'sanitizing writes nothing' => ['', 0, FALSE, 'is empty'],
      'dump fails' => [self::RAW, 1, TRUE, 'Drush command "sql:dump" failed with exit code 1. No copy was saved.'],
      'dump writes nothing' => ['', 0, TRUE, 'is empty'],
    ];
  }

  public function testDirectoryThatCannotBeWritten(): void {
    mkdir('.data', 0555);

    $tester = $this->export();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Unable to write to ./.data.', $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderKeepDays')]
  public function testKeepDays(?string $days, array $input, array $expected_removed): void {
    if ($days !== NULL) {
      self::envSet('VORTEX_DB_EXPORT_KEEP_DAYS', $days);
    }

    mkdir('.data');
    $names = [];

    foreach (['old' => 5, 'older' => 9, 'recent' => 1] as $from => $age) {
      foreach ([TRUE, FALSE] as $is_sanitized) {
        $copy = new Copy(Dataset::Db, $from, $is_sanitized, new \DateTimeImmutable('@' . (time() - $age * 86400)), 'sql');
        $names[$from . ($is_sanitized ? '' : ' raw')] = (string) $copy;
        file_put_contents('.data/' . $copy, 'data');
        touch('.data/' . $copy, $copy->time->getTimestamp());
      }
    }

    $pulled = 'db.pulled.sanitized.20200101-000000.sql';
    file_put_contents('.data/' . $pulled, 'data');
    file_put_contents('.data/client.sql', 'data');
    touch('.data/client.sql', 1);

    $tester = $this->export($input);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $removed = array_values(array_intersect_key($names, array_flip($expected_removed)));
    $this->assertSame([], array_intersect($removed, $this->findFiles()));
    $this->assertSame([], array_diff([$pulled, 'client.sql', ...array_diff($names, $removed)], $this->findFiles()));
    $this->assertSame(count($removed), substr_count($tester->getDisplay(), 'Removed ./.data/'));
    $this->assertSame($days !== NULL && $days !== '', str_contains($tester->getDisplay(), 'remove-old-copies'));
  }

  public static function dataProviderKeepDays(): array {
    return [
      'not set' => [NULL, [], []],
      'empty' => ['', [], []],
      'some' => ['3', [], ['old', 'older']],
      'longer than any' => ['30', [], []],
      'none, except the new one' => ['0', [], ['old', 'older', 'recent']],
      'a raw export keeps the newest sanitized one' => ['0', ['--raw' => TRUE], ['old', 'older']],
    ];
  }

  public function testOldCopyThatCannotBeRemoved(): void {
    self::envSet('VORTEX_DB_EXPORT_KEEP_DAYS', '1');
    mkdir('.data');
    $name = 'db.prod.sanitized.20200101-000000.sql';
    file_put_contents('.data/' . $name, 'data');
    touch('.data/' . $name, strtotime('2020-01-01 00:00:00 UTC'));
    $this->createDirectoryStructure('scripts/vortex/export-db', ['export-db.after.php' => '<?php chmod(".data", 0555);']);

    $tester = $this->export();
    chmod('.data', 0755);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Unable to remove ./.data/' . $name, $this->flatten($tester->getErrorOutput()));
  }

  #[DataProvider('dataProviderScriptReplacesExport')]
  public function testScriptReplacesExport(string $script, array $input, int $expected_code, string $expected): void {
    mkdir('.data');
    $this->createDirectoryStructure('scripts/vortex/export-db', ['export-db.php' => '<?php $file = (string) getenv("VORTEX_STEP_FILE"); ' . $script]);

    $tester = $this->export($input);
    $output = $this->flatten($tester->getDisplay() . $tester->getErrorOutput());

    $this->assertSame($expected_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsString($expected, $output);
    $this->assertSame([], $this->readLog('sanitizer.log'));
    $this->assertCount($expected_code === 0 && $input === [] ? 1 : 0, $this->findFiles());
  }

  public static function dataProviderScriptReplacesExport(): array {
    $write = 'file_put_contents($file, "-- Dump completed on: 2026-12-25\n"); ';

    return [
      'saves the copy' => [$write, [], 0, 'To restore it: vendor/bin/vortex import db dump db.local.sanitized.'],
      'saves the copy with another date' => [$write . 'touch($file, 1);', [], 0, 'To restore it: '],
      'saves another file' => [$write, ['form' => './before.sql'], 0, 'To restore it: vendor/bin/vortex import db dump ./before.sql'],
      'saves a part of the copy' => ['file_put_contents($file, "CREATE");', [], 1, 'is not complete'],
      'saves nothing' => ['', [], 1, 'does not exist'],
      'fails after a part of the copy' => ['file_put_contents($file, "CREATE"); exit(4);', [], 1, 'failed with exit code 4'],
      'saves nothing instead of real data' => ['', ['--raw' => TRUE], 1, 'is empty'],
    ];
  }

  public function testFailedScriptKeepsExistingFile(): void {
    file_put_contents('before.sql', 'earlier backup');
    $this->createDirectoryStructure('scripts/vortex/export-db', ['export-db.php' => '<?php file_put_contents((string) getenv("VORTEX_STEP_FILE"), "part"); exit(1);']);

    $tester = $this->export(['form' => './before.sql', '--raw' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringEqualsFile('before.sql', 'earlier backup');
    $this->assertSame([], glob('.before.sql.*'));
  }

  public function testScriptAfterExportGetsSavedFile(): void {
    $this->createDirectoryStructure('scripts/vortex/export-db', ['export-db.after.php' => '<?php copy((string) getenv("VORTEX_STEP_FILE"), "second.sql");']);

    $this->assertSame(0, $this->export()->getStatusCode());
    $this->assertStringEqualsFile('second.sql', self::SANITIZED);
  }

  public function testRawCopyIsPrivate(): void {
    $umask = umask(0022);

    try {
      $this->assertSame(0, $this->export(['form' => './raw.sql', '--raw' => TRUE])->getStatusCode());
    }
    finally {
      umask($umask);
    }

    $this->assertSame(0600, fileperms('raw.sql') & 0777);
  }

  public function testDryRun(): void {
    self::envSet('VORTEX_DB_EXPORT_KEEP_DAYS', '3');

    $tester = $this->export(['--dry-run' => TRUE]);
    $display = (string) preg_replace('/ +/', ' ', $tester->getDisplay());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());

    foreach (['Command vortex export db', 'Data sanitized', 'Copy ./.data/db.local.sanitized.', 'Export the sanitized database to ./.data/db.local.sanitized.', 'Remove sanitized exports older than 3 days, but not the newest one', 'The approval level is "none".'] as $expected) {
      $this->assertStringContainsString($expected, $display);
    }

    $this->assertDirectoryDoesNotExist('.data');
    $this->assertSame([], $this->readLog('sanitizer.log'));
  }

  public function testHost(): void {
    $this->createDocker();

    $this->assertSame(0, $this->export()->getStatusCode());
    $this->assertStringEqualsFile('.data/' . $this->findOnlyFile(), self::SANITIZED);

    $calls = $this->getDockerCalls();
    $this->assertCount(3, $calls);
    $this->assertSame('exec', $calls[0][1]);
    $this->assertSame(['compose', 'cp', '-L', self::$tmp . '/bin/sanitizer', 'cli:/usr/local/bin/vortex-sanitizer'], $calls[1]);
    $this->assertSame(['exec', '-T'], array_slice($calls[2], 1, 2));
    $this->assertSame(['cli', '/usr/local/bin/vortex-sanitizer', 'export', 'db'], array_slice($calls[2], (int) array_search('cli', $calls[2], TRUE), 4));
  }

  public function testHostWhereCopyingFails(): void {
    $this->createDocker();
    self::envSet('TEST_CP_EXIT_CODE', '1');

    $tester = $this->export();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Cannot copy sanitizer into the container: Docker failed with exit code 1.', $this->flatten($tester->getErrorOutput()));
    $this->assertSame([], $this->findFiles());
  }

  public function testHelp(): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => 'export db'])->getDisplay();

    foreach (['form', 'target', '--sanitized', '--raw', 'VORTEX_DB_EXPORT_SANITIZE', 'VORTEX_DB_EXPORT_STRUCTURE_TABLES', 'VORTEX_DB_EXPORT_KEEP_DAYS', 'VORTEX_DB_STORAGE', 'VORTEX_SANITIZER_VERSION'] as $expected) {
      $this->assertStringContainsString($expected, $help);
    }
  }

  /**
   * Runs the command.
   *
   * @param array<string, mixed> $input
   *   The arguments and options.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function export(array $input = []): ApplicationTester {
    return $this->runCommand(['command' => 'export db'] + $input);
  }

  /**
   * Creates a Drush that writes its arguments to 'drush.log'.
   *
   * @param string $tables
   *   The tables of the database.
   * @param int $exit_code
   *   The exit code of a query.
   * @param string $dump
   *   The dump.
   * @param int $dump_exit_code
   *   The exit code of a dump.
   */
  protected function createDrush(string $tables = "node\nusers\n", int $exit_code = 0, string $dump = self::RAW, int $dump_exit_code = 0): void {
    $this->createProgram('vendor/bin/drush', 'drush.log', sprintf('$is_dump = in_array("sql:dump", $argv, TRUE); echo base64_decode($is_dump ? %s : %s); $code = $is_dump ? %d : %d;', var_export(base64_encode($dump), TRUE), var_export(base64_encode($tables), TRUE), $dump_exit_code, $exit_code));
  }

  /**
   * Creates a 'sanitizer' that writes its arguments to 'sanitizer.log'.
   *
   * @param string $dump
   *   The dump.
   * @param int $exit_code
   *   The exit code.
   */
  protected function createSanitizer(string $dump = self::SANITIZED, int $exit_code = 0): void {
    $this->createProgram('bin/sanitizer', 'sanitizer.log', sprintf('echo base64_decode(%s); $code = %d;', var_export(base64_encode($dump), TRUE), $exit_code));
  }

  /**
   * Creates a program that logs its arguments.
   *
   * @param string $path
   *   The path of the program.
   * @param string $log
   *   The path of the log.
   * @param string $code
   *   The PHP code, which sets '$code' to the exit code.
   */
  protected function createProgram(string $path, string $log, string $code): void {
    $name = basename($path);
    file_put_contents($path, sprintf("#!%s\n<?php\nfile_put_contents('%s', json_encode(array_slice(\$argv, 1)) . \"\\n\", FILE_APPEND);\n%s\nif (\$code) { fwrite(STDERR, '%s failed'); }\nexit(\$code);\n", PHP_BINARY, $log, $code, $name));
    chmod($path, 0755);
  }

  /**
   * Reads the arguments that a program was called with.
   *
   * @param string $path
   *   The path of the log.
   *
   * @return list<array<mixed>>
   *   The arguments of each call.
   */
  protected function readLog(string $path): array {
    $lines = file_exists($path) ? file($path, FILE_IGNORE_NEW_LINES) : [];

    return array_map(static fn(string $line): array => (array) json_decode($line, TRUE, flags: JSON_THROW_ON_ERROR), $lines ?: []);
  }

  /**
   * Lists every file in the directory with the copies, hidden ones included.
   *
   * @return list<string>
   *   The names.
   */
  protected function findFiles(): array {
    return is_dir('.data') ? array_values(array_diff(scandir('.data') ?: [], ['.', '..'])) : [];
  }

  /**
   * Gets the only file in the directory with the copies.
   *
   * @return string
   *   The name.
   */
  protected function findOnlyFile(): string {
    $names = $this->findFiles();
    $this->assertCount(1, $names);

    return $names[0];
  }

  /**
   * Puts wrapped output on 1 line.
   *
   * @param string $output
   *   The output.
   *
   * @return string
   *   The output with single spaces.
   */
  protected function flatten(string $output): string {
    return (string) preg_replace('/\s+/', ' ', $output);
  }

}
