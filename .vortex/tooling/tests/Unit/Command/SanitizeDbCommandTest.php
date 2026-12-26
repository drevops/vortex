<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Command\DatabaseSanitizerTrait;
use DrevOps\VortexTooling\Command\SanitizeDbCommand;
use DrevOps\VortexTooling\Command\SanitizedDumpTrait;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\LoadedCopy;
use DrevOps\VortexTooling\Tests\Traits\SiteDatabaseTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex sanitize db'.
 */
#[CoversClass(SanitizeDbCommand::class)]
#[CoversTrait(DatabaseSanitizerTrait::class)]
#[CoversTrait(SanitizedDumpTrait::class)]
#[Group('cli')]
class SanitizeDbCommandTest extends CommandTestCase {

  use SiteDatabaseTrait;

  const RAW = 'db.prod.raw.20261225-091500.sql';

  const SANITIZED = 'db.prod.sanitized.20261225-091500.sql';

  const RUNNING = ['tables' => ['users'], 'copy' => self::RAW, 'pending' => LoadedCopy::PENDING];

  const LAST_LINE = CopyWriter::LAST_LINE . "2026-12-26 09:00:00\n";

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // PHP keeps the function that the first call of time() in a class found, so
    // the mock has to exist before CopyWriter runs in any test.
    self::defineFunctionMock('DrevOps\\VortexTooling', 'time');
  }

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('LAGOON_');
    self::envUnsetPrefix('DRUPAL_');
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

  #[DataProvider('dataProviderSanitize')]
  public function testSanitize(array $shell, ?string $copy, string $expected_copy): void {
    self::envSetMultiple($shell);
    file_put_contents('database.json', json_encode(['tables' => ['users'], 'copy' => $copy]));

    $tester = $this->sanitize();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringContainsString('[ OK ] sanitize-db', $tester->getDisplay());
    $this->assertStringContainsString('[ OK ] set-accounts', $tester->getDisplay());
    $database = $this->readDatabase();
    $this->assertSame(['sanitized'], $database['tables']);
    $this->assertIsString($database['copy']);
    $this->assertMatchesRegularExpression($expected_copy, $database['copy']);
    $this->assertNothingIsLeft();
  }

  public static function dataProviderSanitize(): array {
    $sanitized = '/^' . preg_quote(self::SANITIZED, '/') . '$/D';

    return [
      'raw copy' => [[], self::RAW, $sanitized],
      'sanitized copy' => [[], self::SANITIZED, $sanitized],
      'other file' => [[], 'client.sql', '/^db\.local\.sanitized\.\d{8}-\d{6}\.sql$/D'],
      'nothing remembered' => [[], NULL, '/^db\.local\.sanitized\.\d{8}-\d{6}\.sql$/D'],
      'on hosting' => [['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data'], self::RAW, $sanitized],
      'in CI' => [['CI' => 'true'], self::RAW, $sanitized],
    ];
  }

  public function testOrder(): void {
    self::envSetMultiple(['DRUPAL_ADMIN_EMAIL' => "o'admin@example.com", 'VORTEX_DB_EXPORT_STRUCTURE_TABLES' => 'cache*,watchdog']);

    $tester = $this->sanitize();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $changes = array_values(preg_grep('/^(?:sanitizer|sql:drop|mysql)/', $this->readCalls()) ?: []);
    $this->assertSame('sanitizer export db --profile=site --exclude-tables=vortex_copy --structure-tables=cache*,watchdog', $changes[0]);
    $this->assertSame('sql:drop', $changes[1]);
    $this->assertSame('mysql ["--user=drupal","--password=SEC RET","--database=site","--binary-mode","--local-infile=0","--sandbox"]', $changes[2]);
    $this->assertCount(3, $changes);
    $this->assertSame([
      "UPDATE users_field_data SET name = '', mail = '' WHERE uid = 0",
      "UPDATE users_field_data SET mail = 'o''admin@example.com' WHERE uid = 1",
    ], $this->readDatabase()['accounts']);
    $this->assertArrayNotHasKey('pending', $this->readDatabase());
    $this->assertStringNotContainsString('SEC RET', $tester->getDisplay() . $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderFailureLeavesDatabase')]
  public function testFailureLeavesDatabase(string $dump, int $exit_code, string $expected): void {
    $this->createSanitizer($dump, $exit_code);

    $tester = $this->sanitize();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] sanitize-db', $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringContainsString('The database was not changed.', $tester->getErrorOutput());
    $this->assertSame(self::RUNNING, $this->readDatabase());
    $this->assertNotContains('sql:drop', $this->readCalls());
    $this->assertNothingIsLeft();
  }

  public static function dataProviderFailureLeavesDatabase(): array {
    return [
      'fails' => ['CREATE', 2, 'sanitizer failed with exit code 2.'],
      'fails after the last line' => [self::LAST_LINE, 1, 'sanitizer failed with exit code 1.'],
      'stops early' => ['CREATE', 0, 'is not complete'],
      'writes nothing' => ['', 0, 'is empty'],
    ];
  }

  public function testClientThatCannotBeUsed(): void {
    touch('fail-help');

    $tester = $this->sanitize();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The database client cannot be used: it failed with exit code 1. Nothing was changed.', $tester->getErrorOutput());
    $this->assertSame(self::RUNNING, $this->readDatabase());
    $this->assertNothingIsLeft();
  }

  public function testDirectoryThatCannotBeWritten(): void {
    if (posix_getuid() === 0) {
      $this->markTestSkipped('Root bypasses directory permissions.');
    }

    chmod('.data', 0555);
    $tester = $this->sanitize();
    chmod('.data', 0755);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The directory "./.data" is not writable. The database was not changed.', $tester->getErrorOutput());
    $this->assertSame(self::RUNNING, $this->readDatabase());
  }

  public function testLoadThatFails(): void {
    $this->createSanitizer("BROKEN\n" . self::LAST_LINE);

    $tester = $this->sanitize();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertSame([], $this->readDatabase()['tables']);

    // The only copy of the data is kept, and nothing else.
    $files = array_values(array_diff(scandir('.data') ?: [], ['.', '..']));
    $this->assertCount(1, $files);
    $this->assertMatchesRegularExpression('/^db\.local\.sanitized\.\d{8}-\d{6}\.sql$/D', $files[0]);
    $this->assertStringEqualsFile('.data/' . $files[0], "BROKEN\n" . self::LAST_LINE);
    $this->assertStringContainsString(sprintf('the database is not complete. To load the data again, run "vortex import db ./.data/%s".', $files[0]), $tester->getErrorOutput());
  }

  public function testDumpIsPrivate(): void {
    $this->createProgram('bin/sanitizer', 'file_put_contents("mode.log", decoct(fileperms(glob(".data/.sanitize-*")[0]) & 0777)); echo ' . var_export("CREATE TABLE sanitized (id INT);\n" . self::LAST_LINE, TRUE) . ';');

    $this->assertSame(0, $this->sanitize()->getStatusCode());
    $this->assertStringEqualsFile('mode.log', '700');
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $shell, array $database, string $expected, array $expected_calls): void {
    self::envSetMultiple($shell);
    file_put_contents('database.json', json_encode($database));

    foreach ([[], ['--yes' => TRUE], ['--dry-run' => TRUE]] as $options) {
      $tester = $this->sanitize($options);

      $this->assertSame(1, $tester->getStatusCode());
      $this->assertStringContainsString($expected, $tester->getErrorOutput());
    }

    $this->assertSame($database, $this->readDatabase());
    $this->assertSame($expected_calls, array_values(array_unique($this->readCalls())));
  }

  public static function dataProviderRefused(): array {
    $lagoon = ['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_GIT_BRANCH' => 'main'];

    return [
      'Acquia Production' => [['AH_SITE_ENVIRONMENT' => 'prod'], self::RUNNING, "Production's data is never sanitized in place.", []],
      'Lagoon Production' => [$lagoon + ['LAGOON_ENVIRONMENT_TYPE' => 'production'], self::RUNNING, "Production's data is never sanitized in place.", []],
      'Production named by the project' => [$lagoon + ['LAGOON_ENVIRONMENT_TYPE' => 'development', 'VORTEX_ENVIRONMENT_PROD' => 'main'], self::RUNNING, "Production's data is never sanitized in place.", []],
      'no database' => [[], ['tables' => [], 'copy' => NULL], 'The site has no data to use.', ['sql:query']],
    ];
  }

  public function testDryRun(): void {
    $tester = $this->sanitize(['--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/Data +sanitized/', $tester->getDisplay());
    $this->assertStringContainsString('The approval level is "confirm".', $tester->getDisplay());
    $this->assertSame(self::RUNNING, $this->readDatabase());
    $this->assertSame(['sql:query'], $this->readCalls());
  }

  #[DataProvider('dataProviderScripts')]
  public function testScripts(string $name, string $script, int $expected_code, string $expected): void {
    $this->createDirectoryStructure('scripts/vortex/sanitize-db', [$name => $script]);

    $tester = $this->sanitize();

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderScripts(): array {
    $write = '<?php $database = json_decode(file_get_contents("database.json"), TRUE); $database["copy"] = getenv("VORTEX_STEP_COPY"); file_put_contents("database.json", json_encode($database));';

    return [
      'before' => ['sanitize-db.before.sh', 'echo "before: $VORTEX_STEP_COPY"', 0, 'before: ' . self::SANITIZED],
      'after' => ['sanitize-db.after.sh', 'echo "after: $VORTEX_STEP_COPY"', 0, 'after: ' . self::SANITIZED],
      'before that fails' => ['sanitize-db.before.sh', 'exit 3', 1, 'failed with exit code 3'],
      'sanitizes in another way' => ['sanitize-db.php', $write, 0, '[ OK ] sanitize-db'],
      'does not sanitize' => ['sanitize-db.sh', 'exit 0', 1, 'replaced the step "sanitize-db" and broke its contract. Expected after the step: the database has tables, and the table vortex_copy has the name of the sanitized copy.'],
    ];
  }

  public function testReplacedStepIsNotPending(): void {
    $this->createDirectoryStructure('scripts/vortex/sanitize-db', ['sanitize-db.php' => self::dataProviderScripts()['sanitizes in another way'][1]]);

    $this->assertSame(0, $this->sanitize()->getStatusCode());
    $this->assertSame('', $this->readDatabase()['pending']);
  }

  public function testOnHost(): void {
    $this->createDocker(['PATH' => self::$tmp . '/bin']);

    $tester = $this->sanitize();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(['sanitized'], $this->readDatabase()['tables']);
    $this->assertSame(self::SANITIZED, $this->readDatabase()['copy']);
    $this->assertContains(['compose', 'cp', '-L', self::$tmp . '/bin/sanitizer', 'cli:/usr/local/bin/vortex-sanitizer'], $this->getDockerCalls());
    $this->assertNothingIsLeft();

    // The container cannot see every file of the host.
    foreach ($this->getDockerCalls() as $call) {
      $this->assertStringNotContainsString('.sanitize-', (string) json_encode($call));
    }
  }

  public function testHelp(): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => 'sanitize db'])->getDisplay();

    foreach (['Never on Production', 'DRUPAL_ADMIN_EMAIL', 'VORTEX_DB_EXPORT_STRUCTURE_TABLES', 'VORTEX_SANITIZER_VERSION'] as $expected) {
      $this->assertStringContainsString($expected, $help);
    }
  }

  /**
   * Runs 'sanitize db'.
   *
   * @param array<string, mixed> $options
   *   The options.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function sanitize(array $options = []): ApplicationTester {
    return $this->runCommand(['command' => 'sanitize db'] + $options);
  }

  /**
   * Checks that the temporary dump is removed.
   */
  protected function assertNothingIsLeft(): void {
    $this->assertSame([], array_values(array_diff(scandir('.data') ?: [], ['.', '..'])));
  }

}
