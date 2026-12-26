<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\PullDbCommand;
use DrevOps\VortexTooling\Command\PullDbFtpCommand;
use DrevOps\VortexTooling\Command\PullDbPlaceCommand;
use DrevOps\VortexTooling\Command\PullDbS3Command;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use DrevOps\VortexTooling\Tests\Unit\S3ClientTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex pull db'.
 */
#[CoversClass(PullDbCommand::class)]
#[CoversClass(PullDbFtpCommand::class)]
#[CoversClass(PullDbPlaceCommand::class)]
#[CoversClass(PullDbS3Command::class)]
#[CoversClass(VortexCommand::class)]
#[Group('cli')]
class PullDbCommandTest extends CommandTestCase {

  use LocalServerTrait;

  const ENV = [
    'VORTEX_DB_PULL_FROM' => 'depot',
    'VORTEX_DB_DEPOT' => 's3',
    'VORTEX_DB_DEPOT_S3_BUCKET' => 'first',
    'VORTEX_DB_DEPOT_S3_REGION' => 'my-region',
    'VORTEX_DB_DEPOT_S3_PREFIX' => 'dumps/',
    'VORTEX_DB_DEPOT_S3_KEY' => 'my-key',
    'VORTEX_DB_DEPOT_S3_SECRET' => 'SECRET',
    'VORTEX_DB_DEPOT2' => 's3',
    'VORTEX_DB_DEPOT2_S3_BUCKET' => 'second',
    'VORTEX_DB_DEPOT2_S3_REGION' => 'my-region',
    'VORTEX_DB_DEPOT2_S3_KEY' => 'my-key',
    'VORTEX_DB_DEPOT2_S3_SECRET' => 'SECRET',
    'VORTEX_DB_DEPOT3' => 'registry',
    'VORTEX_DB_DEPOT3_REGISTRY_HOST' => 'ghcr.io',
    'VORTEX_DB_DEPOT3_REGISTRY_REPOSITORY' => 'myorg/mysite',
    'VORTEX_DB_DEPOT3_REGISTRY_BASE' => 'base',
  ];

  const OLD = 'db.prod.sanitized.20261224-020000.sql';

  const NEW = 'db.prod.sanitized.20261225-020000.sql';

  const RAW = 'db.prod.raw.20261226-020000.sql';

  const NAMES = [
    self::OLD,
    self::NEW,
    self::RAW,
    'db.sql',
    'db2.prod.sanitized.20261226-020000.sql',
    'db.prod.sanitized.20261226-020000.tar.gz',
    'db.prod.sanitized.20261226-020000',
  ];

  const DUMP = "CREATE TABLE a;\n-- Dump completed on: 2026-12-25\n";

  /**
   * The HTTP client.
   */
  protected RecordingHttpClient $http;

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // PHP keeps using the global function in code that called it before the
    // mock existed, so a later test could not mock the time of CopyWriter.
    self::defineFunctionMock('DrevOps\\VortexTooling', 'time');
  }

  protected function setUp(): void {
    parent::setUp();

    $this->http = new RecordingHttpClient();
    self::envSetMultiple(self::ENV);
  }

  #[DataProvider('dataProviderPull')]
  public function testPull(array $variables, array $options, string $expected_name, string $expected_url): void {
    self::envSetMultiple($variables);
    $prefix = str_contains($expected_url, '/dumps/') ? 'dumps/' : '';
    $this->respondWithList($prefix);
    $this->http->responses[] = new HttpResponse(200, self::DUMP);

    $tester = $this->pull($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Copy: ./.data/' . $expected_name, $tester->getDisplay());
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay());
    $this->assertSame($expected_url . $expected_name, $this->http->requests[1]['url']);
    $this->assertStringContainsString('prefix=' . rawurlencode($prefix . 'db.'), $this->http->requests[0]['url']);
    $this->assertSame([$expected_name], $this->findFiles());
    $this->assertStringEqualsFile('.data/' . $expected_name, self::DUMP);
    $this->assertSame($expected_name, (string) Copy::findPulledLast('.data', Dataset::Db));
  }

  public static function dataProviderPull(): array {
    $first = 'https://first.s3.my-region.amazonaws.com/dumps/';
    $second = 'https://second.s3.my-region.amazonaws.com/';

    return [
      'usual place' => [[], [], self::NEW, $first],
      'prefix without a slash' => [['VORTEX_DB_DEPOT_S3_PREFIX' => 'dumps'], [], self::NEW, $first],
      'second depot as an option' => [[], ['--from' => 'depot2'], self::NEW, $second],
      'second depot as a variable' => [['VORTEX_DB_PULL_FROM' => 'depot2'], [], self::NEW, $second],
      'raw as an option' => [[], ['--raw' => TRUE], self::RAW, $first],
      'raw as a variable' => [['VORTEX_DB_PULL_SANITIZE' => '0'], [], self::RAW, $first],
      'sanitized as an option' => [['VORTEX_DB_PULL_SANITIZE' => '0'], ['--sanitized' => TRUE], self::NEW, $first],
      'young enough' => [[], ['--max-age-hours' => '1000000'], self::NEW, $first],
      'no age check' => [['VORTEX_DB_PULL_MAX_AGE_HOURS' => ''], [], self::NEW, $first],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $names, array $options, string $expected): void {
    $this->respondWithList('dumps/', array_values(array_filter($names, is_string(...))));

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] ' . $expected, $tester->getErrorOutput());
    $this->assertCount(1, $this->http->requests, 'Nothing is downloaded.');
    $this->assertSame([], $this->findFiles());
  }

  public static function dataProviderRefused(): array {
    return [
      'empty depot' => [[], [], 'There is no sanitized copy of the database in depot (s3).'],
      'only other files' => [['db.sql'], ['--raw' => TRUE], 'There is no raw copy of the database in depot (s3).'],
      'raw is not given for sanitized' => [[self::RAW], [], 'There is no sanitized copy of the database in depot (s3), only raw ones.'],
      'sanitized is not given for raw' => [[self::NEW], ['--raw' => TRUE], 'There is no raw copy of the database in depot (s3), only sanitized ones.'],
      'too old' => [[self::OLD], ['--max-age-hours' => '1'], 'The newest sanitized copy in depot (s3) is older than 1 hours: ' . self::OLD . '.'],
      'too old in a dry run' => [[self::OLD], ['--max-age-hours' => '1', '--dry-run' => TRUE], 'The newest sanitized copy in depot (s3) is older than 1 hours'],
    ];
  }

  #[DataProvider('dataProviderMaxAge')]
  public function testMaxAge(int $age, int $expected_code): void {
    $name = (string) new Copy(Dataset::Db, 'prod', TRUE, new \DateTimeImmutable('@' . (time() - $age)), 'sql');
    $this->respondWithList('dumps/', [$name]);

    $this->assertSame($expected_code, $this->pull(['--max-age-hours' => '24', '--dry-run' => TRUE])->getStatusCode());
  }

  public static function dataProviderMaxAge(): array {
    return [
      'younger' => [24 * 3600 - 60, 0],
      'older' => [24 * 3600 + 60, 1],
    ];
  }

  #[DataProvider('dataProviderProblems')]
  public function testProblems(array $variables, array $options, array $expected): void {
    self::envSetMultiple($variables);

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertSame([], $this->http->requests);

    foreach ($expected as $problem) {
      $this->assertSame(1, substr_count($tester->getErrorOutput(), '[FAIL] ' . $problem), $tester->getErrorOutput());
    }
  }

  public static function dataProviderProblems(): array {
    $not_yet = '"vortex pull db" cannot pull from "%s" yet. Name a depot on ftp or s3.';

    return [
      'no usual place' => [['VORTEX_DB_PULL_FROM' => ''], [], ['VORTEX_DB_PULL_FROM is required, but it is empty in shell.']],
      'missing depot' => [[], ['--from' => 'depot4'], ['"depot4" is not configured: VORTEX_DB_DEPOT4 is not set.']],
      'wrong provider' => [['VORTEX_DB_DEPOT' => 'gcs'], [], ['VORTEX_DB_DEPOT must be 1 of ftp, registry, s3, but it is "gcs" (shell).']],
      'provider as the place' => [[], ['--from' => 's3'], ['"s3" is a provider, not a place.']],
      'environment' => [[], ['--from' => 'prod'], [sprintf($not_yet, 'prod')]],
      'registry' => [[], ['--from' => 'depot3'], [sprintf($not_yet, 'depot3')]],
      'origin' => [
        [
          'VORTEX_DB_ORIGIN' => 's3',
          'VORTEX_DB_ORIGIN_S3_BUCKET' => 'client',
          'VORTEX_DB_ORIGIN_S3_REGION' => 'my-region',
          'VORTEX_DB_ORIGIN_S3_FILE' => 'client.sql',
        ],
        ['--from' => 'origin'],
        [sprintf($not_yet, 'origin')],
      ],
      'missing settings' => [
        ['VORTEX_DB_DEPOT_S3_BUCKET' => '', 'VORTEX_DB_DEPOT_S3_KEY' => '', 'VORTEX_DB_DEPOT_S3_SECRET' => ''],
        [],
        ['VORTEX_DB_DEPOT_S3_BUCKET is required', 'VORTEX_DB_DEPOT_S3_KEY is required', 'VORTEX_DB_DEPOT_S3_SECRET is required'],
      ],
      'both marks' => [[], ['--raw' => TRUE, '--sanitized' => TRUE], ['--sanitized and --raw cannot be used together']],
      'age that is not a number' => [[], ['--max-age-hours' => 'day'], ['VORTEX_DB_PULL_MAX_AGE_HOURS must be a whole number, but it is "day" (command line).']],
      'negative age' => [[], ['--max-age-hours' => '-1'], ['VORTEX_DB_PULL_MAX_AGE_HOURS must be 0 or more, but it is "-1".']],
      'TLS that is not 0 or 1' => [
        ['VORTEX_DB_DEPOT' => 'ftp', 'VORTEX_DB_DEPOT_FTP_HOST' => 'localhost', 'VORTEX_DB_DEPOT_FTP_USER' => 'user', 'VORTEX_DB_DEPOT_FTP_PASS' => 'pass', 'VORTEX_DB_DEPOT_FTP_TLS' => 'yes'],
        [],
        ['VORTEX_DB_DEPOT_FTP_TLS must be 0 or 1, but it is "yes".'],
      ],
      'empty TLS' => [
        ['VORTEX_DB_DEPOT' => 'ftp', 'VORTEX_DB_DEPOT_FTP_HOST' => 'localhost', 'VORTEX_DB_DEPOT_FTP_USER' => 'user', 'VORTEX_DB_DEPOT_FTP_PASS' => 'pass', 'VORTEX_DB_DEPOT_FTP_TLS' => ''],
        [],
        ['VORTEX_DB_DEPOT_FTP_TLS must be 0 or 1, but it is "".'],
      ],
    ];
  }

  public function testCopyThatIsAlreadyHere(): void {
    $date = time() - 1000;
    mkdir('.data');
    file_put_contents('.data/' . self::NEW, self::DUMP);
    touch('.data/' . self::NEW, $date - 1000);
    file_put_contents('.data/' . self::RAW, 'raw');
    touch('.data/' . self::RAW, $date);
    $this->assertSame(self::RAW, (string) Copy::findPulledLast('.data', Dataset::Db));
    $this->respondWithList('dumps/');

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Use ' . self::NEW . ', which is already here', $tester->getDisplay());
    $this->assertCount(1, $this->http->requests, 'Nothing is downloaded.');
    $this->assertSame(self::NEW, (string) Copy::findPulledLast('.data', Dataset::Db));
  }

  public function testCopyThatIsHereButNotComplete(): void {
    mkdir('.data');
    file_put_contents('.data/' . self::NEW, 'CREATE');
    $this->respondWithList('dumps/');
    $this->http->responses[] = new HttpResponse(200, self::DUMP);

    $this->assertSame(0, $this->pull()->getStatusCode());
    $this->assertStringEqualsFile('.data/' . self::NEW, self::DUMP);
  }

  #[DataProvider('dataProviderFailedDownload')]
  public function testFailedDownload(HttpResponse $response, string $expected): void {
    $this->respondWithList('dumps/');
    $this->http->responses[] = $response;

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] download-copy', $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertSame([], $this->findFiles());
    $this->assertNull(Copy::findPulledLast('.data', Dataset::Db));
  }

  public static function dataProviderFailedDownload(): array {
    return [
      'interrupted' => [new HttpResponse(200, 'CREATE', 'transfer closed'), 'HTTP status 200 (transfer closed)'],
      'refused' => [new HttpResponse(403, '<Code>AccessDenied</Code>'), 'HTTP status 403 AccessDenied'],
      'without the last line' => [new HttpResponse(200, 'CREATE'), 'is not complete'],
      'empty' => [new HttpResponse(200), 'is empty'],
    ];
  }

  #[DataProvider('dataProviderScriptReplacesDownload')]
  public function testScriptReplacesDownload(string $script, int $expected_code, string $expected): void {
    mkdir('.data');
    $this->createDirectoryStructure('scripts/vortex/pull-db', ['download-copy.sh' => $script]);
    $this->respondWithList('dumps/');

    $tester = $this->pull();
    $output = $tester->getDisplay() . $tester->getErrorOutput();

    $this->assertSame($expected_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $output));
    $this->assertCount(1, $this->http->requests, 'Nothing is downloaded.');
  }

  public static function dataProviderScriptReplacesDownload(): array {
    return [
      'saves the copy' => ['echo "-- Dump completed on: 2026-12-25" > "$VORTEX_STEP_FILE"', 0, '[ OK ] download-copy'],
      'saves a part of the copy' => ['echo "CREATE" > "$VORTEX_STEP_FILE"', 1, 'broke its contract'],
      'saves nothing' => ['exit 0', 1, 'broke its contract'],
    ];
  }

  public function testDryRun(): void {
    $this->respondWithList('dumps/');

    $tester = $this->pull(['--dry-run' => TRUE]);
    $display = (string) preg_replace('/ +/', ' ', $tester->getDisplay());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());

    foreach (['Command vortex pull db', 'From depot (s3)', 'Copy ' . self::NEW, 'Data sanitized', 'Download ' . self::NEW . ' from depot (s3)', 'The approval level is "none".'] as $expected) {
      $this->assertStringContainsString($expected, $display);
    }

    $this->assertCount(1, $this->http->requests);
    $this->assertDirectoryDoesNotExist('.data');
  }

  #[DataProvider('dataProviderBreakGlass')]
  public function testBreakGlass(string $env, array $variables, array $options, string $expected): void {
    file_put_contents('.env', $env);
    self::envSetMultiple($variables);
    $this->respondWithList('dumps/');

    $tester = $this->pull(['--dry-run' => TRUE] + $options);
    $display = (string) preg_replace('/ +/', ' ', $tester->getDisplay());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $expected === '' ? $this->assertStringNotContainsString('Break glass', $display) : $this->assertStringContainsString('Break glass yes, this pull is not part of the data flow (' . $expected . ')', $display);
  }

  public static function dataProviderBreakGlass(): array {
    $deploy = ['CI' => 'true', 'GITHUB_JOB' => 'deploy'];
    $production = ['LAGOON_ENVIRONMENT_TYPE' => 'production'];

    return [
      'sanitized copy from the depot' => ['', [], [], ''],
      'raw copy from the depot' => ['', [], ['--raw' => TRUE], 'sanitized push'],
      'depot of a project that pulls from Production' => ["VORTEX_DB_PULL_FROM=prod\n", [], ['--from' => 'depot'], 'sanitized pull'],
      'setting of a person' => ["VORTEX_DB_PULL_FROM=prod\nVORTEX_DB_PULL_SANITIZE=0\n", ['VORTEX_DB_PULL_FROM' => 'depot'], [], 'raw pull'],
      'dump instead of the image on a machine' => ["VORTEX_DB_PULL_FROM=depot3\n", [], ['--from' => 'depot'], 'sanitized push with an image'],
      'dump for the image in CI' => ["VORTEX_DB_PULL_FROM=depot3\n", ['CI' => 'true', 'GITHUB_JOB' => 'build'], ['--from' => 'depot'], ''],
      'CI job without data' => ['', $deploy, [], 'sanitized push'],
      'Production' => ['', $production, [], 'sanitized push'],
    ];
  }

  public function testFtp(): void {
    mkdir('ftp/dumps', 0755, TRUE);

    foreach (self::NAMES as $name) {
      file_put_contents('ftp/dumps/' . $name, self::DUMP);
    }

    $port = (string) self::findFreePort();
    $server = self::startFtpServer('127.0.0.1:' . $port, self::$tmp . '/ftp');
    self::envSetMultiple([
      'VORTEX_DB_DEPOT' => 'ftp',
      'VORTEX_DB_DEPOT_FTP_HOST' => '127.0.0.1',
      'VORTEX_DB_DEPOT_FTP_PORT' => $port,
      'VORTEX_DB_DEPOT_FTP_USER' => 'user',
      'VORTEX_DB_DEPOT_FTP_PASS' => 'pass',
      'VORTEX_DB_DEPOT_FTP_DIR' => 'dumps',
      'VORTEX_DB_DEPOT_FTP_TLS' => '0',
    ]);

    try {
      $tester = $this->pull();

      $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
      $this->assertStringContainsString('Download ' . self::NEW . ' from depot (ftp)', $tester->getDisplay());
      $this->assertSame([self::NEW], $this->findFiles());
      $this->assertStringEqualsFile('.data/' . self::NEW, self::DUMP);

      file_put_contents('ftp/dumps/' . self::RAW . '.cut', '');
      $tester = $this->pull(['--raw' => TRUE]);

      $this->assertSame(1, $tester->getStatusCode());
      $this->assertStringContainsString('[FAIL] download-copy', $tester->getDisplay());
      $this->assertSame([self::NEW], $this->findFiles(), 'An interrupted download leaves nothing.');
    }
    finally {
      $server->stop(0);
    }
  }

  public function testHelp(): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => 'pull db'])->getDisplay();

    foreach (['--from', '--sanitized', '--raw', '--max-age-hours', 'VORTEX_DB_PULL_FROM', 'VORTEX_DB_PULL_SANITIZE', 'VORTEX_DB_PULL_MAX_AGE_HOURS'] as $expected) {
      $this->assertStringContainsString($expected, $help);
    }
  }

  public function testPlaceCommandsAreInternal(): void {
    $list = $this->runCommand(['command' => 'list'])->getDisplay();

    $this->assertStringContainsString('pull db', $list);
    $this->assertStringNotContainsString('pull db s3', $list);
    $this->assertStringNotContainsString('pull db ftp', $list);
  }

  /**
   * Runs the command.
   *
   * @param array<string, mixed> $options
   *   The options.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function pull(array $options = []): ApplicationTester {
    return $this->runCommand(['command' => 'pull db'] + $options, new PullDbCommand($this->http));
  }

  /**
   * Prepares the list of a bucket.
   *
   * @param string $prefix
   *   The prefix of the depot.
   * @param list<string> $names
   *   The names in the depot.
   */
  protected function respondWithList(string $prefix, array $names = self::NAMES): void {
    $this->http->responses[] = new HttpResponse(200, S3ClientTest::createList(array_map(static fn(string $name): string => $prefix . $name, $names)));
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

}
