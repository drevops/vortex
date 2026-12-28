<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\PullDbCommand;
use DrevOps\VortexTooling\Command\PushDbCommand;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Storage\FtpStorage;
use DrevOps\VortexTooling\Storage\S3Storage;
use DrevOps\VortexTooling\Storage\Storage;
use DrevOps\VortexTooling\Tests\Fixtures\BucketHttpClient;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex push db'.
 */
#[CoversClass(FtpStorage::class)]
#[CoversClass(PushDbCommand::class)]
#[CoversClass(S3Storage::class)]
#[CoversClass(Storage::class)]
#[Group('cli')]
class PushDbCommandTest extends CommandTestCase {

  use LocalServerTrait;

  const S3 = [
    'VORTEX_DB_DEPOT' => 's3',
    'VORTEX_DB_DEPOT_S3_BUCKET' => 'first',
    'VORTEX_DB_DEPOT_S3_REGION' => 'my-region',
    'VORTEX_DB_DEPOT_S3_PREFIX' => 'dumps/',
    'VORTEX_DB_DEPOT_S3_KEY' => 'my-key',
    'VORTEX_DB_DEPOT_S3_SECRET' => 'SECRET',
  ];

  const S3_SECOND = [
    'VORTEX_DB_DEPOT2' => 's3',
    'VORTEX_DB_DEPOT2_S3_BUCKET' => 'second',
    'VORTEX_DB_DEPOT2_S3_REGION' => 'my-region',
    'VORTEX_DB_DEPOT2_S3_KEY' => 'my-key',
    'VORTEX_DB_DEPOT2_S3_SECRET' => 'SECRET',
  ];

  const REGISTRY = [
    'VORTEX_DB_DEPOT3' => 'registry',
    'VORTEX_DB_DEPOT3_REGISTRY_HOST' => 'ghcr.io',
    'VORTEX_DB_DEPOT3_REGISTRY_REPOSITORY' => 'myorg/mysite',
    'VORTEX_DB_DEPOT3_REGISTRY_BASE' => 'base',
    'VORTEX_DB_DEPOT3_REGISTRY_USER' => 'user',
    'VORTEX_DB_DEPOT3_REGISTRY_PASS' => 'pass',
  ];

  const FIRST_URL = 'https://first.s3.my-region.amazonaws.com/dumps/';

  const SECOND_URL = 'https://second.s3.my-region.amazonaws.com/';

  const DUMP = "CREATE TABLE a;\n-- Dump completed on: 2026-12-25\n";

  /**
   * The HTTP client.
   */
  protected BucketHttpClient $http;

  /**
   * The time that the ages of copies count from.
   */
  protected int $now;

  protected function setUp(): void {
    parent::setUp();

    $this->http = new BucketHttpClient();
    $this->now = time();
    self::envSetMultiple(self::S3);
    mkdir('.data');
  }

  #[DataProvider('dataProviderDepots')]
  public function testDepots(array $variables, array $options, array $expected): void {
    self::envSetMultiple($variables);
    $name = $this->export();

    $tester = $this->push($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(array_fill_keys(array_map(static fn(string $url): string => $url . $name, $expected), self::DUMP), $this->http->objects);
    $this->assertStringContainsString($name, $tester->getDisplay());
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay());
  }

  public static function dataProviderDepots(): array {
    $all = self::S3_SECOND + self::REGISTRY;

    return [
      'only depot' => [[], [], [self::FIRST_URL]],
      'every depot that holds dumps' => [$all, [], [self::FIRST_URL, self::SECOND_URL]],
      'depot without keys is left out' => [['VORTEX_DB_DEPOT2_S3_SECRET' => ''] + $all, [], [self::FIRST_URL]],
      'depot as an option' => [$all, ['--to' => ['depot2']], [self::SECOND_URL]],
      'depots as options' => [$all, ['--to' => ['depot', 'depot2']], [self::FIRST_URL, self::SECOND_URL]],
      'depots as a variable' => [$all + ['VORTEX_DB_PUSH_TO' => 'depot2, depot'], [], [self::SECOND_URL, self::FIRST_URL]],
      'option wins over the variable' => [$all + ['VORTEX_DB_PUSH_TO' => 'depot'], ['--to' => ['depot2']], [self::SECOND_URL]],
      'hosting leaves registries out' => [$all + ['LAGOON_ENVIRONMENT_TYPE' => 'production', 'VORTEX_DB_DIR' => '.data'], [], [self::FIRST_URL, self::SECOND_URL]],
    ];
  }

  #[DataProvider('dataProviderChoice')]
  public function testChoice(array $variables, array $options, string $expected): void {
    self::envSetMultiple($variables);
    $this->createChoice();

    $tester = $this->push($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertArrayHasKey(self::FIRST_URL . $expected, $this->http->objects);
    $this->assertCount(1, $this->http->objects);
  }

  public static function dataProviderChoice(): array {
    $raw = ['VORTEX_DB_PUSH_SANITIZE' => '0'];
    $exported = 'db.local.sanitized.20261224-020000.sql';

    return [
      'newest export' => [[], [], $exported],
      'newest raw one is from an origin' => [[], ['--raw' => TRUE], 'db.origin.raw.20261225-020000.sql'],
      'raw as a variable' => [$raw, [], 'db.origin.raw.20261225-020000.sql'],
      'sanitized as an option' => [$raw, ['--sanitized' => TRUE], $exported],
      'copy from an environment by name' => [[], ['copy' => 'db.pr-1.sanitized.20261226-020000.sql'], 'db.pr-1.sanitized.20261226-020000.sql'],
      'path' => [[], ['copy' => './.data/db.local.sanitized.20261223-020000.sql'], 'db.local.sanitized.20261223-020000.sql'],
      'other name' => [[], ['copy' => 'client file.sql', '--raw' => TRUE], 'client%20file.sql'],
    ];
  }

  #[DataProvider('dataProviderRefusedCopy')]
  public function testRefusedCopy(array $files, array $options, string $expected): void {
    foreach ($files as $name) {
      $this->createCopy($name);
    }

    $tester = $this->push($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] ' . $expected, $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderRefusedCopy(): array {
    $sanitized = 'db.local.sanitized.20261225-020000.sql';
    $raw = 'db.local.raw.20261225-020000.sql';

    return [
      'nothing here' => [[], [], 'There is no sanitized copy in ./.data that was exported here or pulled from an origin. Run "vortex export db" first, or name a copy.'],
      'nothing raw here' => [[], ['--raw' => TRUE], 'There is no raw copy in ./.data that was exported here or pulled from an origin. Run "vortex export db --raw" first, or name a copy.'],
      'only raw ones' => [[$raw], [], 'There is no sanitized copy to send in ./.data, only raw ones.'],
      'only sanitized ones' => [[$sanitized], ['--raw' => TRUE], 'There is no raw copy to send in ./.data, only sanitized ones.'],
      'raw by name' => [[$raw], ['copy' => $raw], './.data/' . $raw . ' counts as real data, because its name does not say that it is sanitized. Use --raw to send real data.'],
      'raw by name with --yes' => [[$raw], ['copy' => $raw, '--yes' => TRUE], './.data/' . $raw . ' counts as real data'],
      'other name counts as raw' => [['client.sql'], ['copy' => 'client.sql'], './.data/client.sql counts as real data'],
      'sanitized by name for raw' => [[$sanitized], ['copy' => $sanitized, '--raw' => TRUE], './.data/' . $sanitized . ' is sanitized, but a raw copy was asked for.'],
      'missing' => [[], ['copy' => $sanitized], './.data/' . $sanitized . ' does not exist.'],
      'empty name' => [[$sanitized], ['copy' => ''], 'The name of the copy is empty.'],
      'directory' => [[], ['copy' => './.data'], './.data is not a file.'],
      'other database' => [['db2.origin.sanitized.20261225-020000.sql'], ['copy' => 'db2.origin.sanitized.20261225-020000.sql'], './.data/db2.origin.sanitized.20261225-020000.sql is a copy of "db2", not of "db".'],
      'archive' => [['db.local.raw.20261225-020000.tar.gz'], ['copy' => 'db.local.raw.20261225-020000.tar.gz', '--raw' => TRUE], './.data/db.local.raw.20261225-020000.tar.gz is not a dump.'],
    ];
  }

  #[DataProvider('dataProviderRawDepot')]
  public function testRawDepot(array $variables, array $options, bool $is_warned): void {
    self::envSetMultiple($variables);
    $this->createChoice();

    $tester = $this->push($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($is_warned, preg_match('/Warning \(depot-raw\) +Real data can be sent to depot \(s3\), which developers read\./', $tester->getDisplay()) === 1, $tester->getDisplay());
  }

  public static function dataProviderRawDepot(): array {
    $read = ['VORTEX_DB_PULL_FROM' => 'depot'];
    $raw = ['--raw' => TRUE];

    return [
      'raw to the depot that is read' => [$read, $raw, TRUE],
      'raw as a variable' => [$read + ['VORTEX_DB_PUSH_SANITIZE' => '0'], [], TRUE],
      'raw to a depot that only the image is built from' => [['VORTEX_DB_PULL_FROM' => 'depot3'] + self::REGISTRY, $raw, FALSE],
      'sanitized' => [$read, [], FALSE],
      'ignored' => [$read + ['VORTEX_CHECK_IGNORE' => 'depot-raw'], $raw, FALSE],
    ];
  }

  public function testCopyThatIsNotComplete(): void {
    $name = $this->export();
    $date = (int) filemtime('.data/' . $name);
    file_put_contents('.data/' . $name, 'CREATE');
    touch('.data/' . $name, $date);

    $tester = $this->push();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($name . ' is not complete', $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
  }

  #[DataProvider('dataProviderProblems')]
  public function testProblems(array $variables, array $options, array $expected): void {
    self::envSetMultiple($variables);
    $this->export();

    $tester = $this->push($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertSame([], $this->http->requests);

    foreach ($expected as $problem) {
      $this->assertSame(1, substr_count($tester->getErrorOutput(), '[FAIL] ' . $problem), $tester->getErrorOutput());
    }
  }

  public static function dataProviderProblems(): array {
    $without_depot = array_fill_keys(array_keys(self::S3), '');
    $key = 'VORTEX_DB_DEPOT_S3_KEY is required, but it is empty in shell.';

    return [
      'no depot' => [$without_depot, [], ['There is no depot to send to. Set VORTEX_DB_DEPOT to ftp or s3.']],
      'no keys' => [['VORTEX_DB_DEPOT_S3_KEY' => ''], [], [$key]],
      'no keys for a named depot' => [['VORTEX_DB_DEPOT_S3_KEY' => ''] + self::S3_SECOND, ['--to' => ['depot', 'depot2']], [$key]],
      'empty list' => [['VORTEX_DB_PUSH_TO' => ''], [], ['VORTEX_DB_PUSH_TO is empty, so there is no depot to send to.']],
      'missing depot' => [[], ['--to' => ['depot4']], ['"depot4" is not configured: VORTEX_DB_DEPOT4 is not set.']],
      'environment' => [[], ['--to' => ['prod']], ['"prod" is not a depot.']],
      'only a registry' => [self::REGISTRY + $without_depot, [], ['"vortex push db" cannot send to depot3 (registry) yet. Name a depot on ftp or s3.']],
      'registry by name' => [self::REGISTRY, ['--to' => ['depot3']], ['"vortex push db" cannot send to depot3 (registry) yet.']],
      'registry on hosting' => [self::REGISTRY + ['LAGOON_ENVIRONMENT_TYPE' => 'production', 'VORTEX_DB_DIR' => '.data'], ['--to' => ['depot3']], ['Nothing can be sent to depot3 (registry). Hosting cannot use database images.']],
      'missing bucket' => [['VORTEX_DB_DEPOT_S3_BUCKET' => '', 'VORTEX_DB_PULL_FROM' => 'depot'], [], ['VORTEX_DB_DEPOT_S3_BUCKET is required']],
      'wrong days' => [['VORTEX_DB_DEPOT_KEEP_DAYS' => 'week'], [], ['VORTEX_DB_DEPOT_KEEP_DAYS must be a whole number of days, but it is "week" (shell).']],
      'both marks' => [[], ['--raw' => TRUE, '--sanitized' => TRUE], ['--sanitized and --raw cannot be used together']],
      'shared location' => [
        ['VORTEX_DB_DEPOT2_S3_BUCKET' => 'first', 'VORTEX_DB_DEPOT2_S3_PREFIX' => 'dumps'] + self::S3_SECOND,
        ['--to' => ['depot']],
        ['VORTEX_DB_DEPOT and VORTEX_DB_DEPOT2 have the same location.'],
      ],
      'TLS that is not 0 or 1' => [
        ['VORTEX_DB_DEPOT' => 'ftp', 'VORTEX_DB_DEPOT_FTP_HOST' => 'localhost', 'VORTEX_DB_DEPOT_FTP_USER' => 'user', 'VORTEX_DB_DEPOT_FTP_PASS' => 'pass', 'VORTEX_DB_DEPOT_FTP_TLS' => 'yes'],
        [],
        ['VORTEX_DB_DEPOT_FTP_TLS must be 0 or 1, but it is "yes".'],
      ],
      'every problem at once' => [['VORTEX_DB_DEPOT_KEEP_DAYS' => '-1'], ['copy' => 'missing.sql'], ['VORTEX_DB_DEPOT_KEEP_DAYS must be', './.data/missing.sql does not exist.']],
    ];
  }

  #[DataProvider('dataProviderRemoveOldCopies')]
  public function testRemoveOldCopies(array $variables, array $before, array $expected): void {
    self::envSetMultiple($variables);
    $pushed = $this->export();

    foreach ($before as $name) {
      $this->http->objects[self::FIRST_URL . $this->replaceDays($name)] = 'data';
    }

    $tester = $this->push();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $left = array_map(static fn(string $url): string => substr($url, strlen(self::FIRST_URL)), array_keys($this->http->objects));
    $this->assertEqualsCanonicalizing([...array_map($this->replaceDays(...), $expected), $pushed], $left);

    foreach (array_diff($before, $expected) as $name) {
      $this->assertStringContainsString('Removed ' . $this->replaceDays($name), $tester->getDisplay());
    }
  }

  public static function dataProviderRemoveOldCopies(): array {
    $copies = ['db.prod.sanitized.{2}.sql', 'db.prod.sanitized.{4}.sql', 'db.prod.sanitized.{9}.sql', 'db.prod.raw.{5}.sql', 'db.prod.raw.{8}.sql'];
    $newest_raw = 'db.prod.raw.{5}.sql';
    $others = ['client.sql', 'db.prod.sanitized.{9}.sql.uploading', 'db.prod.sanitized.{9}.tar.gz', 'db2.origin.sanitized.{9}.sql', 'files.prod.sanitized.{9}.tar.gz'];

    return [
      'default' => [[], $copies, [$copies[0], $newest_raw]],
      'longer' => [['VORTEX_DB_DEPOT_KEEP_DAYS' => '6'], $copies, [$copies[0], $copies[1], $newest_raw]],
      '0 days' => [['VORTEX_DB_DEPOT_KEEP_DAYS' => '0'], $copies, [$newest_raw]],
      'never removed' => [['VORTEX_DB_DEPOT_KEEP_DAYS' => ''], $copies, $copies],
      'other names are left alone' => [['VORTEX_DB_DEPOT_KEEP_DAYS' => '0'], $others, $others],
      'nothing there' => [[], [], []],
    ];
  }

  public function testOldCopyThatWasJustSentStays(): void {
    $newer = $this->replaceDays('db.prod.sanitized.{1}.sql');
    $old = $this->replaceDays('db.prod.sanitized.{9}.sql');
    $older = $this->replaceDays('db.prod.sanitized.{10}.sql');
    $this->http->objects = [self::FIRST_URL . $newer => 'data', self::FIRST_URL . $older => 'data'];
    $this->createCopy($old);

    $this->assertSame(0, $this->push(['copy' => $old])->getStatusCode());
    $this->assertSame([self::FIRST_URL . $newer, self::FIRST_URL . $old], array_keys($this->http->objects));
  }

  public function testFailedUpload(): void {
    self::envSetMultiple(self::S3_SECOND);
    $this->export();
    $this->http->objects[self::FIRST_URL . 'db.prod.sanitized.20200101-020000.sql'] = 'data';
    $this->http->refused['PUT'] = 'AccessDenied';

    $tester = $this->push();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] upload-to-depot', $tester->getDisplay());
    $this->assertStringContainsString('HTTP status 403 AccessDenied', (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertSame(['PUT'], array_column($this->http->requests, 'method'), 'Nothing is removed.');
  }

  public function testKeyThatCannotRemove(): void {
    self::envSetMultiple(self::S3_SECOND);
    $name = $this->export();
    $this->http->objects[self::FIRST_URL . 'db.prod.sanitized.20200101-020000.sql'] = 'data';
    $this->http->refused['DELETE'] = 'AccessDenied';

    $tester = $this->push();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] remove-old-from-depot', $tester->getDisplay());
    $this->assertArrayHasKey(self::FIRST_URL . $name, $this->http->objects);
    $this->assertArrayHasKey(self::SECOND_URL . $name, $this->http->objects, 'Every upload comes first.');
  }

  public function testStorageClass(): void {
    self::envSet('VORTEX_DB_DEPOT_S3_STORAGE_CLASS', 'STANDARD_IA');
    $this->export();

    $this->assertSame(0, $this->push()->getStatusCode());
    $this->assertContains('x-amz-storage-class: STANDARD_IA', $this->http->requests[0]['headers']);
  }

  public function testDryRun(): void {
    self::envSetMultiple(self::S3_SECOND);
    $name = $this->export();

    $tester = $this->push(['--dry-run' => TRUE]);
    $display = (string) preg_replace('/ +/', ' ', $tester->getDisplay());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());

    foreach (['Command vortex push db', 'Data sanitized', 'Copy ./.data/' . $name, 'To depot (s3), depot2 (s3)', 'upload-to-depot2 Send ' . $name . ' to depot2 (s3)', 'Remove copies older than 3 days from depot (s3), but not the newest ones', 'The approval level is "confirm".'] as $expected) {
      $this->assertStringContainsString($expected, $display);
    }

    $this->assertSame([], $this->http->requests);
  }

  #[DataProvider('dataProviderScriptReplacesUpload')]
  public function testScriptReplacesUpload(bool $is_uploaded, int $expected_code, string $expected): void {
    $name = $this->export();
    $this->createDirectoryStructure('scripts/vortex/push-db', ['upload-to-depot.sh' => 'echo "$VORTEX_STEP_DEPOT gets $VORTEX_STEP_FILE"']);

    if ($is_uploaded) {
      $this->http->objects[self::FIRST_URL . $name] = self::DUMP;
    }

    $tester = $this->push();
    $output = $tester->getDisplay() . $tester->getErrorOutput();

    $this->assertSame($expected_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsString('depot gets ./.data/' . $name, $output);
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $output));
    $this->assertNotContains('PUT', array_column($this->http->requests, 'method'));
  }

  public static function dataProviderScriptReplacesUpload(): array {
    return [
      'sends the copy' => [TRUE, 0, '[ OK ] upload-to-depot'],
      'sends nothing' => [FALSE, 1, 'broke its contract'],
    ];
  }

  public function testCopyChangedByScript(): void {
    $name = $this->export();
    $this->createDirectoryStructure('scripts/vortex/push-db', ['before.sh' => 'echo CREATE > .data/' . $name]);

    $tester = $this->push();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('is not complete', $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
  }

  public function testPullOnAnotherMachine(): void {
    $name = $this->export();
    $this->assertSame(0, $this->push()->getStatusCode());

    $this->assertPulled($name);
  }

  public function testFtp(): void {
    mkdir('ftp');
    $port = (string) self::findFreePort();
    $server = self::startFtpServer('127.0.0.1:' . $port, self::$tmp . '/ftp');
    self::envSetMultiple([
      'VORTEX_DB_DEPOT' => 'ftp',
      'VORTEX_DB_DEPOT_FTP_HOST' => '127.0.0.1',
      'VORTEX_DB_DEPOT_FTP_PORT' => $port,
      'VORTEX_DB_DEPOT_FTP_USER' => 'user',
      'VORTEX_DB_DEPOT_FTP_PASS' => 'pass',
      'VORTEX_DB_DEPOT_FTP_DIR' => 'my/dumps',
      'VORTEX_DB_DEPOT_FTP_TLS' => '0',
    ]);

    try {
      $first = $this->replaceDays('db.prod.sanitized.{9}.sql');
      $this->createCopy($first);
      $tester = $this->push(['copy' => $first]);
      $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
      $this->assertStringEqualsFile('ftp/my/dumps/' . $first, self::DUMP);

      $name = $this->export();
      $tester = $this->push();
      $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
      $this->assertStringContainsString('Removed ' . $first, $tester->getDisplay());
      $this->assertSame([$name], array_values(array_diff(scandir('ftp/my/dumps') ?: [], ['.', '..'])));

      $this->assertPulled($name);
    }
    finally {
      $server->stop(0);
    }
  }

  public function testHelp(): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => 'push db'])->getDisplay();

    foreach (['--to', '--sanitized', '--raw', 'VORTEX_DB_PUSH_TO', 'VORTEX_DB_PUSH_SANITIZE'] as $expected) {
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
  protected function push(array $options = []): ApplicationTester {
    return $this->runCommand(['command' => 'push db'] + $options, new PushDbCommand($this->http));
  }

  /**
   * Checks that a pull gets a copy where there are none yet.
   *
   * @param string $name
   *   The name of the copy.
   */
  protected function assertPulled(string $name): void {
    self::envSetMultiple(['VORTEX_DB_PULL_FROM' => 'depot', 'VORTEX_DB_DIR' => './other-machine']);

    $tester = $this->runCommand(['command' => 'pull db'], new PullDbCommand($this->http));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile('other-machine/' . $name, self::DUMP);
  }

  /**
   * Creates a sanitized copy as an export of this moment does.
   *
   * @return string
   *   The name.
   */
  protected function export(): string {
    $name = (string) new Copy(Dataset::Db, 'local', TRUE, new \DateTimeImmutable(), 'sql');
    $this->createCopy($name);

    return $name;
  }

  /**
   * Creates copies of every kind, some pulled and some exported.
   */
  protected function createChoice(): void {
    foreach (['db.local.sanitized.20261223-020000.sql', 'db.local.sanitized.20261224-020000.sql', 'db.local.raw.20261222-020000.sql', 'client file.sql'] as $name) {
      $this->createCopy($name);
    }

    foreach (['db.pr-1.sanitized.20261226-020000.sql', 'db.pr-1.raw.20261226-020000.sql', 'db.origin.raw.20261225-020000.sql'] as $name) {
      $this->createCopy($name);
      touch('.data/' . $name, strtotime('2026-12-26 10:00:00 UTC'));
    }
  }

  /**
   * Creates a file, with the date of an export if it has a copy's name.
   *
   * @param string $name
   *   The name.
   */
  protected function createCopy(string $name): void {
    file_put_contents('.data/' . $name, self::DUMP);
    touch('.data/' . $name, Copy::parse($name)?->time->getTimestamp() ?? time());
  }

  /**
   * Replaces a number of days in braces with the time that long ago.
   *
   * @param string $name
   *   The name, such as 'db.prod.raw.{2}.sql'.
   *
   * @return string
   *   The name with a time.
   */
  protected function replaceDays(string $name): string {
    $now = $this->now;

    return (string) preg_replace_callback('/{(\d+)}/', static fn(array $matches): string => gmdate(Copy::TIME_FORMAT, $now - (int) $matches[1] * 86400), $name);
  }

}
