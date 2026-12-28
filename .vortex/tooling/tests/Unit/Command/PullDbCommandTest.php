<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\DatabaseImageTrait;
use DrevOps\VortexTooling\Command\PullDbCommand;
use DrevOps\VortexTooling\Command\PullDbConfiguredCommand;
use DrevOps\VortexTooling\Command\PullDbDumpCommand;
use DrevOps\VortexTooling\Command\PullDbFtpCommand;
use DrevOps\VortexTooling\Command\PullDbPlaceCommand;
use DrevOps\VortexTooling\Command\PullDbRegistryCommand;
use DrevOps\VortexTooling\Command\PullDbS3Command;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\DockerImages;
use DrevOps\VortexTooling\DockerLogin;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\ImageDetails;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use DrevOps\VortexTooling\Tests\Unit\S3ClientTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex pull db'.
 */
#[CoversClass(PullDbCommand::class)]
#[CoversClass(PullDbConfiguredCommand::class)]
#[CoversClass(PullDbDumpCommand::class)]
#[CoversClass(PullDbFtpCommand::class)]
#[CoversClass(PullDbPlaceCommand::class)]
#[CoversClass(PullDbRegistryCommand::class)]
#[CoversClass(PullDbS3Command::class)]
#[CoversClass(DockerImages::class)]
#[CoversClass(DockerLogin::class)]
#[CoversClass(ImageDetails::class)]
#[CoversTrait(DatabaseImageTrait::class)]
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

  const IMAGE = 'ghcr.io/myorg/mysite';

  const DIGEST = 'sha256:' . self::HASH;

  const HASH = '1111111111111111111111111111111111111111111111111111111111111111';

  const OLD_DIGEST = 'sha256:2222222222222222222222222222222222222222222222222222222222222222';

  const PULLED = [
    'image inspect ' . self::IMAGE . ':latest',
    'tag ' . self::IMAGE . '@' . self::DIGEST . ' ' . self::IMAGE . ':latest',
    'image inspect ' . self::IMAGE . ':latest',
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
    return [
      'no usual place' => [['VORTEX_DB_PULL_FROM' => ''], [], ['VORTEX_DB_PULL_FROM is required, but it is empty in shell.']],
      'missing depot' => [[], ['--from' => 'depot4'], ['"depot4" is not configured: VORTEX_DB_DEPOT4 is not set.']],
      'wrong provider' => [['VORTEX_DB_DEPOT' => 'gcs'], [], ['VORTEX_DB_DEPOT must be 1 of ftp, registry, s3, but it is "gcs" (shell).']],
      'provider as the place' => [[], ['--from' => 's3'], ['"s3" is a provider, not a place.']],
      'new copy from a depot' => [[], ['--new' => TRUE], ['--new needs an environment, but "depot" is a depot.']],
      'registry without the image' => [[], ['--from' => 'depot3'], ['VORTEX_DB_IMAGE is empty. Set it to "ghcr.io/myorg/mysite".']],
      'registry with another image' => [['VORTEX_DB_IMAGE' => 'ghcr.io/myorg/other'], ['--from' => 'depot3'], ['VORTEX_DB_IMAGE is "ghcr.io/myorg/other", but VORTEX_DB_DEPOT3_REGISTRY_HOST and VORTEX_DB_DEPOT3_REGISTRY_REPOSITORY name "ghcr.io/myorg/mysite".']],
      'registry with a tag' => [['VORTEX_DB_IMAGE' => self::IMAGE . ':1.0'], ['--from' => 'depot3'], ['VORTEX_DB_IMAGE is "ghcr.io/myorg/mysite:1.0", but its tag has to be "latest".']],
      'registry with a digest' => [['VORTEX_DB_IMAGE' => self::IMAGE . '@' . self::DIGEST], ['--from' => 'depot3'], ['VORTEX_DB_IMAGE is "ghcr.io/myorg/mysite@' . self::DIGEST . '", but only CI can use a digest.']],
      'registry with a digest in CI' => [['CI' => 'true', 'VORTEX_DB_IMAGE' => self::IMAGE . '@' . self::DIGEST], ['--from' => 'depot3'], ['VORTEX_DB_IMAGE has a digest, so a pulled image cannot get its name. Set it to "ghcr.io/myorg/mysite".']],
      'registry with a user only' => [['VORTEX_DB_IMAGE' => self::IMAGE, 'VORTEX_DB_DEPOT3_REGISTRY_USER' => 'user'], ['--from' => 'depot3'], ['VORTEX_DB_DEPOT3_REGISTRY_USER and VORTEX_DB_DEPOT3_REGISTRY_PASS have to be set together.']],
      'registry without a repository' => [['VORTEX_DB_DEPOT3_REGISTRY_REPOSITORY' => ''], ['--from' => 'depot3'], ['VORTEX_DB_DEPOT3_REGISTRY_REPOSITORY is required']],
      'missing origin' => [[], ['--from' => 'origin'], ['"origin" is not configured: VORTEX_DB_ORIGIN is not set.']],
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

  #[DataProvider('dataProviderStaleCopy')]
  public function testStaleCopy(int $age, array $variables, bool $is_stale): void {
    self::envSetMultiple($variables);
    $this->respondWithList('dumps/', [(string) new Copy(Dataset::Db, 'prod', TRUE, new \DateTimeImmutable('@' . (time() - $age)), 'sql')]);
    $this->http->responses[] = new HttpResponse(200, self::DUMP);

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($is_stale, str_contains($tester->getDisplay(), 'Warning (copy-stale)'), $tester->getDisplay());
    $this->assertSame($is_stale, str_contains($tester->getDisplay(), 'The newest copy in depot (s3) is 3 days old.'));
  }

  public static function dataProviderStaleCopy(): array {
    return [
      'older than 2 days' => [3 * 86400 + 60, [], TRUE],
      'younger than 2 days' => [2 * 86400 - 60, [], FALSE],
      'ignored' => [3 * 86400 + 60, ['VORTEX_CHECK_IGNORE' => 'copy-stale'], FALSE],
    ];
  }

  #[DataProvider('dataProviderPublicCache')]
  public function testPublicCache(string $event, array $variables, array $options, int $expected_code): void {
    file_put_contents('event.json', $event);
    self::envSetMultiple($variables + ['CI' => 'true', 'GITHUB_EVENT_PATH' => 'event.json']);
    $this->respondWithList('dumps/');
    $this->http->responses[] = new HttpResponse(200, self::DUMP);

    $tester = $this->pull($options);

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected_code === 1, str_contains($tester->getErrorOutput(), '[FAIL] The cache of CI would hold real data'));
    $this->assertCount($expected_code === 1 ? 0 : 1, $this->findFiles());
  }

  public static function dataProviderPublicCache(): array {
    $public = '{"repository": {"private": false}}';
    $raw = ['--raw' => TRUE];

    return [
      'raw, public' => [$public, [], $raw, 1],
      'raw as a variable, public' => [$public, ['VORTEX_DB_PULL_SANITIZE' => '0'], [], 1],
      'raw, private' => ['{"repository": {"private": true}}', [], $raw, 0],
      'sanitized, public' => [$public, [], [], 0],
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

  #[DataProvider('dataProviderPullImage')]
  public function testPullImage(array $variables, array $options, array $image, array $local, array $expected_calls, string $expected_copy): void {
    file_put_contents('event.json', '{"repository": {"private": false}}');
    self::envSetMultiple($variables + ['COLUMNS' => '1000', 'VORTEX_DB_PULL_FROM' => 'depot3', 'VORTEX_DB_IMAGE' => self::IMAGE]);
    $this->createDockerWithImages(['local' => $local, 'remote' => [self::IMAGE . ':latest' => $image + ['digest' => self::DIGEST]]]);

    $start = time();
    $tester = $this->pull($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected_calls, $this->getImageCalls());
    $this->assertStringContainsString($expected_copy, $tester->getDisplay());
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay() . json_encode($this->getDockerCalls()));

    $pulled = $this->readLocalImage(self::IMAGE . ':latest');
    $this->assertSame(self::DIGEST, $pulled['digest']);
    $this->assertGreaterThanOrEqual($start, strtotime($pulled['time']), 'A pull sets the time of the image.');
    $this->assertSame([], glob('.artifacts/tmp/docker-config-*'), 'The login is removed.');
  }

  public static function dataProviderPullImage(): array {
    $user = ['VORTEX_DB_DEPOT3_REGISTRY_USER' => 'user', 'VORTEX_DB_DEPOT3_REGISTRY_PASS' => 'SECRET'];
    $sanitized = ['copy' => 'db.prod.sanitized.20261225-020000'];
    $raw = ['copy' => 'db.prod.raw.20261225-020000'];
    $inspect = 'buildx imagetools inspect --format {{json .}} ' . self::IMAGE . ':latest';
    $pull = 'pull ' . self::IMAGE . '@' . self::DIGEST;
    $name = 'Download db.prod.sanitized.20261225-020000 from depot3 (registry) and tag it as ghcr.io/myorg/mysite:latest';
    $temporary = self::IMAGE . ':' . DockerImages::TEMPORARY_TAG;
    $source = self::IMAGE . '@' . self::DIGEST;

    return [
      'new image' => [[], [], $sanitized, [], [$inspect, $pull, ...self::PULLED], $name],
      'image name with the tag' => [['VORTEX_DB_IMAGE' => self::IMAGE . ':latest'], [], $sanitized, [], [$inspect, $pull, ...self::PULLED], $name],
      'several platforms' => [[], [], $sanitized + ['platforms' => 2], [], [$inspect, $pull, ...self::PULLED], $name],
      'newer image' => [
        [],
        [],
        $sanitized,
        [self::IMAGE . ':latest' => ['digest' => self::OLD_DIGEST, 'time' => '2026-12-01T00:00:00Z']],
        [$inspect, $pull, self::PULLED[0], 'image inspect ' . $source, ...array_slice(self::PULLED, 1)],
        $name,
      ],
      'same image' => [
        [],
        [],
        $sanitized,
        [self::IMAGE . ':latest' => ['digest' => self::DIGEST, 'time' => '2026-12-01T00:00:00Z']],
        [
          $inspect,
          $pull,
          self::PULLED[0],
          'image inspect ' . $source,
          'tag ' . $source . ' ' . $temporary,
          'image rm ' . self::IMAGE . ':latest',
          'tag ' . $temporary . ' ' . self::IMAGE . ':latest',
          'image rm ' . $temporary,
          self::PULLED[2],
        ],
        $name,
      ],
      'with the login of the depot' => [$user, [], $sanitized, [], ['--config DIR ' . $inspect, '--config DIR ' . $pull, ...self::PULLED], $name],
      'raw' => [[], ['--raw' => TRUE], $raw, [], [$inspect, $pull, ...self::PULLED], 'Download db.prod.raw.20261225-020000 from'],
      'raw, in CI of a public repository' => [
        ['CI' => 'true', 'GITHUB_EVENT_PATH' => 'event.json'],
        ['--raw' => TRUE],
        $raw,
        [],
        [$inspect, $pull, ...self::PULLED],
        'Download db.prod.raw.20261225-020000 from',
      ],
      'without a name' => [[], ['--raw' => TRUE], [], [], [$inspect, $pull, ...self::PULLED], 'Download the image from depot3'],
      'young enough' => [[], ['--max-age-hours' => '1000000'], $sanitized, [], [$inspect, $pull, ...self::PULLED], $name],
    ];
  }

  public function testLoginOfDepot(): void {
    mkdir('home/contexts', 0755, TRUE);
    file_put_contents('home/contexts/marker', 'kept');
    file_put_contents('home/config.json', json_encode(['auths' => ['other.io' => ['auth' => 'b3RoZXI=']], 'credsStore' => 'desktop', 'currentContext' => 'my-context']));
    self::envSetMultiple([
      'DOCKER_CONFIG' => self::$tmp . '/home',
      'VORTEX_DB_IMAGE' => 'myorg/mysite',
      'VORTEX_DB_DEPOT3_REGISTRY_HOST' => 'docker.io',
      'VORTEX_DB_DEPOT3_REGISTRY_USER' => 'user',
      'VORTEX_DB_DEPOT3_REGISTRY_PASS' => 'SECRET',
    ]);
    $this->createDockerWithImages(['remote' => ['docker.io/myorg/mysite:latest' => ['digest' => self::DIGEST, 'copy' => 'db.prod.sanitized.20261225-020000']]]);

    $tester = $this->pull(['--from' => 'depot3']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(
      ['auths' => ['https://index.docker.io/v1/' => ['auth' => base64_encode('user:SECRET')]], 'currentContext' => 'my-context'],
      json_decode((string) file_get_contents('docker-config.json'), TRUE),
    );
    $this->assertStringEqualsFile('home/contexts/marker', 'kept');
  }

  #[DataProvider('dataProviderImageRefused')]
  public function testImageRefused(array $shell, array $images, array $options, string $expected, bool $has_docker = TRUE): void {
    self::envSetMultiple($shell + ['COLUMNS' => '1000', 'VORTEX_DB_PULL_FROM' => 'depot3', 'VORTEX_DB_IMAGE' => self::IMAGE]);

    if ($has_docker) {
      $this->createDockerWithImages($images);
    }

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertStringNotContainsString('pull ', implode("\n", $this->getImageCalls()));
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderImageRefused(): array {
    $remote = static fn(array $image): array => ['remote' => [self::IMAGE . ':latest' => $image + ['digest' => self::DIGEST]]];
    $sanitized = ['copy' => 'db.prod.sanitized.20261225-020000'];
    $old = ['copy' => 'db.prod.sanitized.20201225-020000'];
    $no_dumps = ['VORTEX_DB_DEPOT' => '', 'VORTEX_DB_DEPOT2' => ''];

    return [
      'no image' => [[], [], [], 'There is no image ghcr.io/myorg/mysite:latest in depot3 (registry).'],
      'raw is not given for sanitized' => [[], $remote(['copy' => 'db.prod.raw.20261225-020000']), [], 'There is no sanitized copy of the database in depot3 (registry), only raw ones.'],
      'an image without a name is raw' => [[], $remote([]), [], 'There is no sanitized copy of the database in depot3 (registry), only raw ones.'],
      'sanitized is not given for raw' => [[], $remote($sanitized), ['--raw' => TRUE], 'There is no raw copy of the database in depot3 (registry), only sanitized ones.'],
      'too old' => [[], $remote($old), ['--max-age-hours' => '1'], 'The newest sanitized copy in depot3 (registry) is older than 1 hours: db.prod.sanitized.20201225-020000.'],
      'too old without a name' => [[], $remote(['time' => '2020-12-25T02:00:00Z']), ['--raw' => TRUE, '--max-age-hours' => '1'], 'The image in depot3 (registry) was created more than 1 hours ago.'],
      'registry that refuses' => [[], ['fail' => ['buildx']], [], 'The registry did not describe the image ghcr.io/myorg/mysite:latest: denied: buildx'],
      'without Docker' => [[], [], [], 'Database images need Docker, which is not available here.', FALSE],
      'named on hosting' => [['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data'], [], ['--from' => 'depot3'], 'Hosting cannot use database images.'],
      'hosting without dumps' => [$no_dumps + ['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data'], [], [], 'Hosting cannot use database images.'],
    ];
  }

  #[DataProvider('dataProviderFailedImage')]
  public function testFailedImage(string $failing, string $expected): void {
    self::envSetMultiple(['COLUMNS' => '1000', 'VORTEX_DB_PULL_FROM' => 'depot3', 'VORTEX_DB_IMAGE' => self::IMAGE]);
    $this->createDockerWithImages(['fail' => [$failing], 'remote' => [self::IMAGE . ':latest' => ['digest' => self::DIGEST, 'copy' => 'db.prod.sanitized.20261225-020000']]]);

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] pull-image', $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
  }

  public static function dataProviderFailedImage(): array {
    return [
      'download' => ['pull', 'Docker cannot download the image ' . self::IMAGE . '@' . self::DIGEST . ': it failed with exit code 7.'],
      'tag' => ['tag', 'Docker cannot tag the image'],
      'inspect' => ['image inspect', 'Docker cannot read the image ' . self::IMAGE . ':latest: denied: image inspect'],
    ];
  }

  #[DataProvider('dataProviderScriptReplacesImage')]
  public function testScriptReplacesImage(string $script, int $expected_code, string $expected): void {
    self::envSetMultiple(['COLUMNS' => '1000', 'VORTEX_DB_PULL_FROM' => 'depot3', 'VORTEX_DB_IMAGE' => self::IMAGE]);
    $this->createDirectoryStructure('scripts/vortex/pull-db', ['pull-image.sh' => $script]);
    $this->createDockerWithImages(['remote' => [self::IMAGE . ':latest' => ['digest' => self::DIGEST, 'copy' => 'db.prod.sanitized.20261225-020000']]]);

    $tester = $this->pull();
    $output = $tester->getDisplay() . $tester->getErrorOutput();

    $this->assertSame($expected_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $output));
  }

  public static function dataProviderScriptReplacesImage(): array {
    return [
      'pulls the image' => ["docker pull \"\$VORTEX_STEP_IMAGE\"\ndocker tag \"\$VORTEX_STEP_IMAGE\" \"\$VORTEX_STEP_TAG\"", 0, '[ OK ] pull-image'],
      'pulls nothing' => ['exit 0', 1, 'broke its contract'],
    ];
  }

  public function testDumpInsteadOfImageOnHosting(): void {
    self::envSetMultiple(['VORTEX_DB_PULL_FROM' => 'depot3', 'AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data', 'VORTEX_DB_DEPOT_S3_KEY' => '']);
    $this->respondWithList('');
    $this->http->responses[] = new HttpResponse(200, self::DUMP);

    $tester = $this->pull(['--sanitized' => TRUE, '--max-age-hours' => '1000000']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('vendor/bin/vortex pull db --from=depot2 --sanitized --max-age-hours=1000000', $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertStringContainsString('Database images cannot be used there, so this will use a dump instead.', $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame([self::NEW], $this->findFiles());
  }

  public function testHelp(): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => 'pull db'])->getDisplay();

    foreach (['--from', '--sanitized', '--raw', '--new', '--max-age-hours', 'VORTEX_DB_PULL_FROM', 'VORTEX_DB_PULL_SANITIZE', 'VORTEX_DB_PULL_MAX_AGE_HOURS'] as $expected) {
      $this->assertStringContainsString($expected, $help);
    }
  }

  public function testPlaceCommandsAreInternal(): void {
    $list = $this->runCommand(['command' => 'list'])->getDisplay();

    $this->assertStringContainsString('pull db', $list);
    $this->assertStringNotContainsString('pull db s3', $list);
    $this->assertStringNotContainsString('pull db ftp', $list);
    $this->assertStringNotContainsString('pull db registry', $list);
    $this->assertStringNotContainsString('pull db origin', $list);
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
