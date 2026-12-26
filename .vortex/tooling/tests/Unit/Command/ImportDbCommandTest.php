<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Command\ImportDbCommand;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\LoadedCopy;
use DrevOps\VortexTooling\Tests\Traits\SiteDatabaseTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex import db'.
 */
#[CoversClass(ImportDbCommand::class)]
#[CoversClass(VortexCommand::class)]
#[Group('cli')]
class ImportDbCommandTest extends CommandTestCase {

  use PromptyTestTrait;
  use SiteDatabaseTrait;

  const RAW = 'db.prod.raw.20261225-091500.sql';

  const SANITIZED = 'db.prod.sanitized.20261225-020000.sql';

  const SQL = "CREATE TABLE users (id INT);\n";

  const RUNNING = ['tables' => ['running'], 'copy' => NULL];

  const ACQUIA = ['AH_SITE_ENVIRONMENT' => 'prod', 'VORTEX_DB_DIR' => './.data'];

  const LAGOON = ['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_ENVIRONMENT_TYPE' => 'production', 'LAGOON_GIT_BRANCH' => 'main', 'VORTEX_DB_DIR' => './.data'];

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // PHP keeps the function that the first call of time() in a class found, so
    // the mock has to exist before CopyWriter runs in any test.
    self::defineFunctionMock('DrevOps\\VortexTooling', 'time');
  }

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('LAGOON_');
    self::envUnsetMultiple(['CIRCLECI', 'GITHUB_WORKFLOW', 'GITLAB_CI']);
    // Symfony wraps an exception's message at the width of the terminal.
    self::envSet('COLUMNS', '1000');
    Environment::reset();

    $this->createDatabase();
    file_put_contents('database.json', json_encode(self::RUNNING));
  }

  protected function tearDown(): void {
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderLoads')]
  public function testLoads(array $arguments, array $shell, string $expected): void {
    self::envSetMultiple($shell);
    $this->createCopies();

    $tester = $this->import($arguments);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(['tables' => ['users'], 'copy' => basename($expected)], $this->readDatabase());
    $this->assertFileEquals($expected, 'loaded.sql');
    $this->assertStringNotContainsString('SEC RET', $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderLoads(): array {
    $stage = ['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data'];
    $empty_private = ['AH_SITE_ENVIRONMENT' => 'dev', 'DRUPAL_PRIVATE_FILES' => 'private'];

    return [
      'copy pulled last' => [[], [], '.data/' . self::SANITIZED],
      'copy pulled last, with the form' => [['form' => 'dump'], [], '.data/' . self::SANITIZED],
      'named copy' => [['form' => self::RAW], [], '.data/' . self::RAW],
      'named copy, with the form' => [['form' => 'dump', 'copy' => self::RAW], [], '.data/' . self::RAW],
      'other name' => [['form' => 'dump', 'copy' => 'client.sql'], [], '.data/client.sql'],
      'path' => [['form' => 'dump', 'copy' => './client.sql'], [], './client.sql'],
      'path without the form' => [['form' => './client.sql'], [], './client.sql'],
      'directory from the settings' => [['form' => 'client.sql'], ['VORTEX_DB_DIR' => 'other/'], 'other/client.sql'],
      'in CI' => [[], ['CI' => 'true'], '.data/' . self::SANITIZED],
      'on hosting' => [[], $stage, '.data/' . self::SANITIZED],
      'on hosting, by name' => [['form' => self::RAW], $stage, '.data/' . self::RAW],
      'on hosting, by path' => [['form' => './client.sql'], $stage, './client.sql'],
      'on hosting, from the private files' => [['form' => 'client.sql'], $empty_private, './web/private/copies/client.sql'],
    ];
  }

  public function testOrder(): void {
    $this->createCopies();
    $tester = $this->import(['form' => self::RAW]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['sql:connect', 'sql:drop', 'sql:connect', 'mysql ["--user=drupal","--password=SEC RET","--database=site","--binary-mode","--local-infile=0","--sandbox"]', 'sql:query', 'sql:query', 'sql:query', 'sql:query'], file('calls.log', FILE_IGNORE_NEW_LINES));
  }

  #[DataProvider('dataProviderClient')]
  public function testClient(string $help, string $expected_arguments, string $expected_output): void {
    $this->createCopies();
    file_put_contents('client-help.txt', $help);

    $tester = $this->import(['form' => self::RAW]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('mysql ["--user=drupal","--password=SEC RET","--database=site"' . $expected_arguments . "]\n", (string) file_get_contents('calls.log'));
    $this->assertStringContainsString($expected_output, $tester->getDisplay());
  }

  public static function dataProviderClient(): array {
    return [
      'MariaDB' => ["  --binary-mode\n  --sandbox  Disallow commands\n", ',"--binary-mode","--local-infile=0","--sandbox"', 'The database client runs with --binary-mode --local-infile=0 --sandbox, so'],
      'MySQL' => ["  --binary-mode\n  --system-command  Enable or disable the system command\n", ',"--binary-mode","--local-infile=0","--system-command=OFF"', 'The database client runs with --binary-mode --local-infile=0 --system-command=OFF, so'],
      'older client' => ["  --binary-mode\n", ',"--binary-mode","--local-infile=0"', 'The database client runs with --binary-mode --local-infile=0, so'],
    ];
  }

  public function testClientWithoutProtection(): void {
    $this->createCopies();
    file_put_contents('client-help.txt', "  --sandbox\n");

    $tester = $this->import(['form' => self::RAW]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The database client has no option --binary-mode, so a dump could run shell commands.', $tester->getErrorOutput());
    $this->assertSame(self::RUNNING, $this->readDatabase());
  }

  public function testOnHost(): void {
    $this->createCopies();
    $this->createDocker(['PATH' => self::$tmp . '/bin']);

    $tester = $this->import(['form' => './client.sql']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertFileEquals('client.sql', 'loaded.sql');
    $this->assertSame(['tables' => ['users'], 'copy' => 'client.sql'], $this->readDatabase());

    // The container cannot see every file of the host.
    foreach ($this->getDockerCalls() as $call) {
      $this->assertStringNotContainsString('client.sql', (string) json_encode($call));
      $this->assertStringNotContainsString('SEC RET', (string) json_encode($call));
    }
  }

  public function testLargeDump(): void {
    $sql = self::SQL . str_repeat('-- ' . str_repeat('x', 1020) . "\n", 5000);
    file_put_contents('client.sql', $sql);

    $tester = $this->import(['form' => './client.sql']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertFileEquals('client.sql', 'loaded.sql');
  }

  #[DataProvider('dataProviderRefusesBeforeAnyChange')]
  public function testRefusesBeforeAnyChange(array $arguments, array $files, string $expected): void {
    foreach ($files as $path => $content) {
      file_put_contents($path, $content);
    }

    mkdir('directory.sql');

    $tester = $this->import($arguments);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame(self::RUNNING, $this->readDatabase());
    $this->assertFileDoesNotExist('calls.log');
  }

  public static function dataProviderRefusesBeforeAnyChange(): array {
    $sanitized = '.data/' . self::SANITIZED;

    return [
      'nothing pulled' => [[], [], 'There is no pulled copy in ./.data. Name the file to load.'],
      'only another name' => [[], ['.data/db.sql' => self::SQL], 'There is no pulled copy in ./.data.'],
      'missing name' => [['form' => 'client.sql'], ['client.sql' => self::SQL], './.data/client.sql does not exist.'],
      'missing path' => [['form' => './client.sql'], [], './client.sql does not exist.'],
      'directory' => [['form' => './directory.sql'], [], './directory.sql is not a file.'],
      'empty file' => [['form' => './client.sql'], ['client.sql' => ''], 'client.sql is empty.'],
      'incomplete sanitized copy' => [['form' => self::SANITIZED], [$sanitized => self::SQL], 'is not complete: it does not end with the last line of a sanitized dump.'],
      'incomplete copy pulled last' => [[], [$sanitized => self::SQL], 'is not complete: it does not end with the last line of a sanitized dump.'],
      'compressed file' => [['form' => './client.sql.gz'], ['client.sql.gz' => gzencode(self::SQL)], './client.sql.gz is not plain SQL. If it is compressed, unpack it first.'],
      'UTF-16' => [['form' => './client.sql'], ['client.sql' => "\xff\xfeS\0Q\0L\0"], './client.sql is not plain SQL.'],
      'HTML page' => [['form' => './client.sql'], ['client.sql' => "\n<html>Access denied</html>"], './client.sql is not plain SQL. It looks like HTML, XML or JSON.'],
      'XML with a byte order mark' => [['form' => './client.sql'], ['client.sql' => "\xEF\xBB\xBF<?xml version=\"1.0\"?><Error/>"], './client.sql is not plain SQL. It looks like HTML, XML or JSON.'],
      'JSON' => [['form' => './client.sql'], ['client.sql' => '{"error": "denied"}'], './client.sql is not plain SQL. It looks like HTML, XML or JSON.'],
      'copy of another dataset' => [['form' => 'db2.prod.raw.20261225-091500.sql'], ['.data/db2.prod.raw.20261225-091500.sql' => self::SQL], 'is a copy of "db2", not of "db".'],
      'image' => [['form' => 'image', 'copy' => 'org/image'], [], 'Only a dump can be loaded, not a database image.'],
      '2 copies' => [['form' => 'a.sql', 'copy' => 'b.sql'], [], 'Only 1 copy can be loaded, but 2 were given: a.sql and b.sql.'],
      'empty name' => [['form' => ''], [], 'The name of the copy is empty.'],
      'empty name after the form' => [['form' => 'dump', 'copy' => ''], [], 'The name of the copy is empty.'],
    ];
  }

  public function testUnreadableFile(): void {
    if (posix_getuid() === 0) {
      $this->markTestSkipped('Root bypasses file read permissions.');
    }

    file_put_contents('client.sql', self::SQL);
    chmod('client.sql', 0000);

    $tester = $this->import(['form' => './client.sql']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('client.sql cannot be read.', $tester->getErrorOutput());
    $this->assertSame(self::RUNNING, $this->readDatabase());
  }

  public function testEmptyDirectorySetting(): void {
    self::envSet('VORTEX_DB_DIR', '');

    $tester = $this->import([]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('VORTEX_DB_DIR is empty.', $tester->getErrorOutput());
  }

  public function testDryRun(): void {
    $this->createCopies();

    $tester = $this->import(['form' => self::RAW, '--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/Copy +\.\/\.data\/' . preg_quote(self::RAW, '/') . '/', $tester->getDisplay());
    $this->assertMatchesRegularExpression('/Data +from prod, raw, taken 25 Dec 2026 09:15 UTC/', $tester->getDisplay());
    $this->assertStringContainsString('The approval level is "confirm".', $tester->getDisplay());
    $this->assertSame(self::RUNNING, $this->readDatabase());
    $this->assertFileDoesNotExist('calls.log');
  }

  #[DataProvider('dataProviderFailedStep')]
  public function testFailedStep(string $failure, string $sql, string $expected, array $expected_database): void {
    file_put_contents('client.sql', $sql);

    if ($failure !== '') {
      touch($failure);
    }

    $tester = $this->import(['form' => './client.sql']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame($expected_database, $this->readDatabase());
  }

  public static function dataProviderFailedStep(): array {
    $dropped = ['tables' => [], 'copy' => NULL];

    return [
      'no connection' => ['fail-sql-connect', self::SQL, 'The database client cannot be used: it failed with exit code 4. Nothing was changed.', self::RUNNING],
      'no client' => ['fail-help', self::SQL, 'The database client cannot be used: it failed with exit code 1. Nothing was changed.', self::RUNNING],
      'drop' => ['fail-sql-drop', self::SQL, 'Drush command "sql:drop" failed with exit code 4.', self::RUNNING],
      'load' => ['', 'BROKEN', 'Loading ./client.sql failed with exit code 1. The database is not complete: load a copy again.', $dropped],
      'dump without tables' => ['', '-- Nothing', 'Expected after the step: the database has tables.', $dropped],
    ];
  }

  #[DataProvider('dataProviderSanitize')]
  public function testSanitize(array $arguments, array $shell, array $expected_steps, string $expected_table, string $expected_copy): void {
    self::envSetMultiple($shell);
    $this->createCopies();

    $tester = $this->import($arguments);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    preg_match_all('/^\[ OK \] ([\w-]+)$/m', $tester->getDisplay(), $matches);
    $this->assertSame($expected_steps, $matches[1]);
    $this->assertSame([$expected_table], $this->readDatabase()['tables']);
    $copy = $this->readDatabase()['copy'];
    $this->assertIsString($copy);
    $this->assertMatchesRegularExpression('/^' . $expected_copy . '$/D', $copy);
    $this->assertSame('', $this->readDatabase()['pending'] ?? '');
    $this->assertSame([], glob('.data/.sanitize-*'));
  }

  public static function dataProviderSanitize(): array {
    $variable = ['VORTEX_DB_IMPORT_SANITIZE' => '1'];
    $load = ['load-db', 'remember-copy'];
    $all = [...$load, 'sanitize-db', 'set-accounts'];
    $raw = preg_quote(self::RAW, '/');
    $from_raw = str_replace('raw', 'sanitized', $raw);

    return [
      'raw copy' => [['form' => self::RAW, '--sanitized' => TRUE], [], $all, 'sanitized', $from_raw],
      'other file' => [['form' => './client.sql', '--sanitized' => TRUE], [], $all, 'sanitized', 'db\.local\.sanitized\.\d{8}-\d{6}\.sql'],
      'sanitized copy' => [['form' => self::SANITIZED, '--sanitized' => TRUE], [], [...$load, 'set-accounts'], 'users', preg_quote(self::SANITIZED, '/')],
      'as a variable' => [['form' => self::RAW], $variable, $all, 'sanitized', $from_raw],
      '--raw' => [['form' => self::RAW, '--raw' => TRUE], $variable, $load, 'users', $raw],
      'default' => [['form' => self::RAW], [], $load, 'users', $raw],
    ];
  }

  #[DataProvider('dataProviderSanitizeRefused')]
  public function testSanitizeRefused(array $shell): void {
    self::envSetMultiple($shell);
    $this->createCopies();

    $tester = $this->import(['form' => self::RAW, '--sanitized' => TRUE], TRUE);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString("Production's data is never sanitized in place.", $tester->getErrorOutput());
    $this->assertSame(self::RUNNING, $this->readDatabase());
  }

  public static function dataProviderSanitizeRefused(): array {
    return [
      'Acquia' => [self::ACQUIA],
      'Lagoon' => [self::LAGOON],
    ];
  }

  #[DataProvider('dataProviderSanitizeFailure')]
  public function testSanitizeFailure(string $sql, array $scripts, string $dump, string $expected, array $expected_tables): void {
    file_put_contents('client.sql', $sql);
    $this->createDirectoryStructure('scripts/vortex/import-db', $scripts);
    $this->createSanitizer($dump, 2);

    $tester = $this->import(['form' => './client.sql', '--sanitized' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    // The next 'provision' sanitizes a database with this record.
    $this->assertSame(['tables' => $expected_tables, 'copy' => 'client.sql', 'pending' => LoadedCopy::PENDING], $this->readDatabase());
  }

  public static function dataProviderSanitizeFailure(): array {
    return [
      'sanitizing' => [self::SQL, [], 'CREATE', 'sanitizer failed with exit code 2. The database was not changed.', ['users']],
      'load' => ['BROKEN', [], '', 'Loading ./client.sql failed with exit code 1.', []],
      'script after the load' => [self::SQL, ['load-db.after.sh' => 'exit 3'], '', 'failed with exit code 3', ['users']],
    ];
  }

  public function testSanitizeLoadThatNeverStarts(): void {
    $this->createCopies();
    touch('fail-help');

    $tester = $this->import(['form' => self::RAW, '--sanitized' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Nothing was changed.', $tester->getErrorOutput());
    $this->assertSame(self::RUNNING, $this->readDatabase());
  }

  public function testSanitizeDryRun(): void {
    $this->createCopies();

    $tester = $this->import(['form' => self::RAW, '--sanitized' => TRUE, '--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/Sanitizing +after the copy is loaded/', $tester->getDisplay());
    $this->assertSame(self::RUNNING, $this->readDatabase());
  }

  public function testScriptBreaksFile(): void {
    file_put_contents('client.sql', self::SQL);
    mkdir('scripts/vortex/import-db', 0755, TRUE);
    file_put_contents('scripts/vortex/import-db/load-db.before.sh', ': > client.sql');

    $tester = $this->import(['form' => './client.sql']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('client.sql is empty.', $tester->getErrorOutput());
    $this->assertSame(self::RUNNING, $this->readDatabase());
  }

  public function testReplacedSteps(): void {
    file_put_contents('client.sql', self::SQL);
    mkdir('scripts/vortex/import-db', 0755, TRUE);
    file_put_contents('scripts/vortex/import-db/load-db.sh', 'echo "file: $VORTEX_STEP_FILE"');
    file_put_contents('scripts/vortex/import-db/remember-copy.sh', 'echo "copy: $VORTEX_STEP_COPY"');

    $tester = $this->import(['form' => './client.sql']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('file: ./client.sql', $tester->getDisplay());
    $this->assertStringContainsString('copy: client.sql', $tester->getDisplay());
    $this->assertStringContainsString('replaced the step "remember-copy" and broke its contract. Expected after the step: the table vortex_copy has the name client.sql.', $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderProduction')]
  public function testProduction(array $shell): void {
    self::envSetMultiple($shell);
    $this->createCopies();

    // Without a name, nothing approves it.
    $tester = $this->import([]);
    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString("Name the copy to replace Production's data with.", $tester->getErrorOutput());

    $refusal = 'A person has to approve this by typing "prod" in a terminal, and without --yes.';

    foreach ([self::RAW, self::SANITIZED, './client.sql'] as $name) {
      $tester = $this->import(['form' => $name]);
      $this->assertSame(1, $tester->getStatusCode());
      $this->assertStringContainsString($refusal, $tester->getErrorOutput());
      $this->assertStringContainsString("REPLACES PRODUCTION'S DATABASE", $tester->getDisplay());

      $tester = $this->import(['form' => $name, '--yes' => TRUE], TRUE);
      $this->assertSame(1, $tester->getStatusCode());
      $this->assertStringContainsString($refusal, $tester->getErrorOutput());
    }

    self::envSet('VORTEX_YES', '1');
    $tester = $this->import(['form' => self::RAW], TRUE);
    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($refusal, $tester->getErrorOutput());

    $this->assertSame(self::RUNNING, $this->readDatabase());
    $this->assertStringNotContainsString('sql:drop', (string) file_get_contents('calls.log'));

    self::envUnset('VORTEX_YES');
    $this->promptyInput('prod' . self::KEY_ENTER);
    $tester = $this->import(['form' => self::RAW], TRUE);
    $this->promptyTearDown();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/Runs on +prod/', $tester->getDisplay());
    $this->assertSame(['tables' => ['users'], 'copy' => self::RAW], $this->readDatabase());
  }

  public static function dataProviderProduction(): array {
    return [
      'Acquia' => [self::ACQUIA],
      'Lagoon' => [self::LAGOON],
      'named by the project' => [['LAGOON_ENVIRONMENT_TYPE' => 'development', 'VORTEX_ENVIRONMENT_PROD' => 'main'] + self::LAGOON],
    ];
  }

  public function testProductionWithoutDatabase(): void {
    self::envSetMultiple(self::ACQUIA);
    $this->createCopies();
    file_put_contents('database.json', json_encode(['tables' => [], 'copy' => NULL]));

    $tester = $this->import([]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['tables' => ['users'], 'copy' => self::SANITIZED], $this->readDatabase());
  }

  public function testProductionThatCannotBeRead(): void {
    self::envSetMultiple(self::ACQUIA);
    $this->createCopies();
    touch('fail-sql-query');

    $tester = $this->import(['form' => self::RAW]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Drush command "sql:query" failed with exit code 4.', $tester->getErrorOutput());
    $this->assertSame(self::RUNNING, $this->readDatabase());
  }

  #[DataProvider('dataProviderConfirm')]
  public function testConfirm(string $answer, int $expected_code, ?string $expected_copy): void {
    $this->createCopies();

    $this->promptyInput($answer . self::KEY_ENTER);
    $tester = $this->import(['form' => self::RAW], TRUE);
    $this->promptyTearDown();

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected_copy, $this->readDatabase()['copy']);
  }

  public static function dataProviderConfirm(): array {
    return [
      'yes' => ['y', 0, self::RAW],
      'no' => ['n', 1, NULL],
    ];
  }

  /**
   * Runs 'import db'.
   *
   * @param array<string, mixed> $arguments
   *   The arguments and options.
   * @param bool $has_terminal
   *   Whether a person can answer.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function import(array $arguments, bool $has_terminal = FALSE): ApplicationTester {
    $command = new class($has_terminal) extends ImportDbCommand {

      public function __construct(protected bool $hasTerminal) {
        parent::__construct('import db');
      }

      protected function hasTerminal(): bool {
        return $this->hasTerminal;
      }

    };

    return $this->runCommand(['command' => 'import db'] + $arguments, $command);
  }

  /**
   * Creates a pulled copy, an older raw one, and dumps with other names.
   */
  protected function createCopies(): void {
    foreach (['./.data', '.', 'other', 'web/private/copies'] as $dir) {
      if (!is_dir($dir)) {
        mkdir($dir, 0755, TRUE);
      }

      file_put_contents($dir . '/client.sql', self::SQL . '-- ' . $dir);
    }

    file_put_contents('.data/' . self::RAW, self::SQL . '-- raw');
    CopyWriter::savePulled('.data/' . self::SANITIZED, fn(string $path): int|false => file_put_contents($path, self::SQL . CopyWriter::LAST_LINE . "2026-12-25 02:00:00\n"));
    // An export is newer, and never the copy that was pulled last.
    CopyWriter::saveExport('.data/db.local.raw.20270101-000000.sql', fn(string $path): int|false => file_put_contents($path, self::SQL . '-- export'));

    $this->assertSame(self::SANITIZED, (string) Copy::findPulledLast('.data', Dataset::Db));
  }

}
