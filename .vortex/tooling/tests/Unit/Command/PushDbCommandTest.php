<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\PullDbCommand;
use DrevOps\VortexTooling\Command\PushDbCommand;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\DockerImages;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Storage\FtpStorage;
use DrevOps\VortexTooling\Storage\S3Storage;
use DrevOps\VortexTooling\Storage\Storage;
use DrevOps\VortexTooling\Tests\Fixtures\BucketHttpClient;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex push db'.
 */
#[CoversClass(DockerImages::class)]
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

  const IMAGE = 'ghcr.io/myorg/mysite';

  const COPY = 'prod.sanitized.20261225-020000';

  const SENT = self::IMAGE . ':' . self::COPY;

  const VERSIONS_URL = 'https://api.github.com/orgs/myorg/packages/container/mysite/versions';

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
      'no depot' => [$without_depot, [], ['There is no depot to send to. Set VORTEX_DB_DEPOT to ftp, s3 or registry.']],
      'no keys' => [['VORTEX_DB_DEPOT_S3_KEY' => ''], [], [$key]],
      'no keys for a named depot' => [['VORTEX_DB_DEPOT_S3_KEY' => ''] + self::S3_SECOND, ['--to' => ['depot', 'depot2']], [$key]],
      'empty list' => [['VORTEX_DB_PUSH_TO' => ''], [], ['VORTEX_DB_PUSH_TO is empty, so there is no depot to send to.']],
      'missing depot' => [[], ['--to' => ['depot4']], ['"depot4" is not configured: VORTEX_DB_DEPOT4 is not set.']],
      'environment' => [[], ['--to' => ['prod']], ['"prod" is not a depot.']],
      'only a registry without Docker' => [self::REGISTRY + $without_depot, [], ['Database images need Docker, which is not available here.']],
      'registry by name without Docker' => [self::REGISTRY, ['--to' => ['depot3']], ['Database images need Docker, which is not available here.']],
      'registry without a login' => [['VORTEX_DB_DEPOT3_REGISTRY_PASS' => ''] + self::REGISTRY, ['--to' => ['depot3']], ['VORTEX_DB_DEPOT3_REGISTRY_PASS is required, but it is empty in shell.']],
      'registry with a wrong name' => [['VORTEX_DB_DEPOT3_REGISTRY_REPOSITORY' => 'myorg/mysite:latest'] + self::REGISTRY, ['--to' => ['depot3']], ['VORTEX_DB_DEPOT3_REGISTRY_HOST and VORTEX_DB_DEPOT3_REGISTRY_REPOSITORY have to name an image without a tag']],
      'image without a registry' => [[], ['copy' => self::SENT], ['There is no depot that takes an image. Set VORTEX_DB_DEPOT, or a numbered one, to registry.']],
      'dump without a dump depot' => [self::REGISTRY + $without_depot, ['copy' => './a.sql'], ['There is no depot that takes a dump.']],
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

  #[DataProvider('dataProviderImage')]
  public function testImage(array $local, array $options, string $expected): void {
    self::envSetMultiple(['VORTEX_DB_DEPOT3_KEEP_DAYS' => ''] + self::REGISTRY);
    $this->createDockerWithImages(['local' => $local, 'remote' => []]);

    $tester = $this->push($options + ['--to' => ['depot3']]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame([self::IMAGE . ':' . $expected, self::IMAGE . ':latest'], array_keys((array) $this->readImages()['remote']));
    $this->assertSame($local, $this->readImages()['local'], 'The images on this machine do not change.');
    $this->assertStringNotContainsString('pass', $tester->getDisplay());
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderImage(): array {
    $images = self::createImages(self::COPY, 'prod.sanitized.20261224-020000', 'local.raw.20261226-020000');
    $pulled = [self::IMAGE . ':latest' => ['digest' => 'pulled', 'copy' => 'db.prod.sanitized.20261227-020000']];
    $other = ['ghcr.io/myorg/other:prod.sanitized.20261228-020000' => ['digest' => 'other', 'copy' => 'db.prod.sanitized.20261228-020000']];

    return [
      'newest export, and never a pulled image' => [$images + $pulled + $other, [], self::COPY],
      'raw' => [$images, ['--raw' => TRUE], 'local.raw.20261226-020000'],
      'by name' => [$images, ['copy' => self::IMAGE . ':prod.sanitized.20261224-020000'], 'prod.sanitized.20261224-020000'],
    ];
  }

  #[DataProvider('dataProviderRawImageDepot')]
  public function testRawImageDepot(string $from, bool $is_warned): void {
    self::envSetMultiple(['VORTEX_DB_PULL_FROM' => $from, 'VORTEX_DB_DEPOT3_KEEP_DAYS' => ''] + self::REGISTRY);
    $this->createDockerWithImages(['local' => self::createImages('local.raw.20261226-020000')]);

    $tester = $this->push(['--raw' => TRUE, '--to' => ['depot3']]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($is_warned, preg_match('/Warning \(depot-raw\) +Real data can be sent to depot3 \(registry\), which developers read\./', $tester->getDisplay()) === 1, $tester->getDisplay());
  }

  public static function dataProviderRawImageDepot(): array {
    return [
      'registry that developers read' => ['depot3', TRUE],
      'registry that nobody pulls from' => ['depot', FALSE],
    ];
  }

  public function testImageCalls(): void {
    self::envSetMultiple(self::REGISTRY + ['VORTEX_DB_DEPOT3_KEEP_DAYS' => '']);
    $this->createDockerWithImages(['local' => self::createImages(self::COPY)]);

    $this->assertSame(0, $this->push(['--to' => ['depot3']])->getStatusCode());

    $inspect = '--config DIR buildx imagetools inspect --format {{json .}} ';
    $this->assertSame([
      'image ls --format {{.Repository}}:{{.Tag}}',
      'image inspect ' . self::SENT,
      'image inspect ' . self::SENT,
      '--config DIR push ' . self::SENT,
      '--config DIR buildx imagetools create --prefer-index=false --tag ' . self::IMAGE . ':latest ' . self::SENT,
      $inspect . self::SENT,
      $inspect . self::IMAGE . ':latest',
    ], $this->getImageCalls());
    $this->assertSame([], glob('.artifacts/tmp/*'), 'The login is removed.');
  }

  public function testImageForSecondRegistry(): void {
    $second = ['VORTEX_DB_DEPOT4' => 'registry', 'VORTEX_DB_DEPOT4_REGISTRY_HOST' => 'registry.example.com', 'VORTEX_DB_DEPOT4_REGISTRY_REPOSITORY' => 'mysite', 'VORTEX_DB_DEPOT4_REGISTRY_BASE' => 'base', 'VORTEX_DB_DEPOT4_REGISTRY_USER' => 'user', 'VORTEX_DB_DEPOT4_REGISTRY_PASS' => 'pass'];
    self::envSetMultiple(self::REGISTRY + $second);
    $this->createDockerWithImages(['local' => self::createImages(self::COPY)]);

    $tester = $this->push(['--to' => ['depot4']]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['registry.example.com/mysite:' . self::COPY, 'registry.example.com/mysite:latest'], array_keys((array) $this->readImages()['remote']));
    $this->assertStringContainsString('stay in depot4 (registry), because Vortex can remove them only from GitHub and Docker Hub', (string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
    $this->assertStringNotContainsString('remove-old-from-depot4', $tester->getDisplay());
  }

  public function testDumpAndImage(): void {
    self::envSetMultiple(self::REGISTRY + ['VORTEX_DB_DEPOT3_KEEP_DAYS' => '']);
    $this->createDockerWithImages(['local' => self::createImages(self::COPY)]);
    $name = $this->export();

    $tester = $this->push();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertArrayHasKey(self::FIRST_URL . $name, $this->http->objects);
    $this->assertArrayHasKey(self::SENT, (array) $this->readImages()['remote']);
    $this->assertStringContainsString('./.data/' . $name . ', ' . self::SENT, $tester->getDisplay());
  }

  #[DataProvider('dataProviderNamedCopyChoosesDepots')]
  public function testNamedCopyChoosesDepots(bool $is_image): void {
    self::envSetMultiple(self::REGISTRY + ['VORTEX_DB_DEPOT3_KEEP_DAYS' => '']);
    $this->createDockerWithImages(['local' => self::createImages(self::COPY)]);
    $name = $this->export();

    $tester = $this->push(['copy' => $is_image ? self::SENT : $name]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertCount($is_image ? 0 : 1, $this->http->objects);
    $this->assertCount($is_image ? 2 : 0, (array) ($this->readImages()['remote'] ?? []));
  }

  public static function dataProviderNamedCopyChoosesDepots(): array {
    return [
      'image' => [TRUE],
      'dump' => [FALSE],
    ];
  }

  #[DataProvider('dataProviderRefusedImage')]
  public function testRefusedImage(array $local, array $options, string $expected): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createDockerWithImages(['local' => $local]);
    self::envSet('COLUMNS', '1000');
    $this->createCopy('db.local.sanitized.20261225-020000.sql');

    $tester = $this->push($options);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
    $this->assertStringNotContainsString('"push"', (string) @file_get_contents('docker.log'));
  }

  public static function dataProviderRefusedImage(): array {
    $to = ['--to' => ['depot3']];
    $none = 'There is no sanitized image that was exported on this machine for depot3 (registry). A pulled image is never sent. Run "vortex export db image" first';
    $images = self::createImages(self::COPY);
    $raw = self::createImages('prod.raw.20261225-020000');
    $pulled = [self::IMAGE . ':latest' => ['digest' => 'pulled', 'copy' => 'db.' . self::COPY]];
    $dump = 'db.local.sanitized.20261225-020000.sql';

    return [
      'nothing here' => [[], $to, $none],
      'only pulled' => [$pulled, $to, $none],
      'only pulled, next to a dump' => [$pulled, [], $none],
      'only a raw one' => [$raw, $to, $none],
      'nothing raw' => [$images, $to + ['--raw' => TRUE], 'Run "vortex export db image --raw" first'],
      'pulled by name' => [$pulled, $to + ['copy' => self::IMAGE . ':latest'], self::IMAGE . ':latest is not a file, and the tag of an image that was exported here is the name of its copy'],
      'missing by name' => [[], $to + ['copy' => self::SENT], 'There is no image ' . self::SENT . ' on this machine.'],
      'raw by name' => [$raw, $to + ['copy' => self::IMAGE . ':prod.raw.20261225-020000'], 'The image ' . self::IMAGE . ':prod.raw.20261225-020000 is raw, but a sanitized copy was asked for.'],
      'image of another repository' => [$images, $to + ['copy' => 'ghcr.io/myorg/other:' . self::COPY], 'The image ghcr.io/myorg/other:' . self::COPY . ' is not of a registry depot. Their images are ' . self::IMAGE . '.'],
      'tag that does not match the label' => [[self::SENT => ['digest' => 'x', 'copy' => 'db.prod.raw.20261225-020000']], $to, 'The image ' . self::SENT . ' does not say that it was made from db.' . self::COPY],
      'tag without a label' => [[self::SENT => ['digest' => 'x']], $to, 'does not say that it was made from'],
      'image for a dump depot' => [$images, ['--to' => ['depot'], 'copy' => self::SENT], self::SENT . ' is an image, but depot (s3) only takes a dump.'],
      'dump for a registry' => [$images, $to + ['copy' => $dump], $dump . ' is a dump, but depot3 (registry) only takes an image.'],
    ];
  }

  #[DataProvider('dataProviderImageDockerFails')]
  public function testImageDockerFails(string $failing, string $expected): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createDockerWithImages(['local' => self::createImages(self::COPY), 'fail' => [$failing]]);
    self::envSet('COLUMNS', '1000');

    $tester = $this->push(['--to' => ['depot3']]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertSame([], $this->http->requests, 'Nothing is removed.');
  }

  public static function dataProviderImageDockerFails(): array {
    return [
      'list' => ['image ls', 'Docker cannot list the images: denied'],
      'push' => ['push', 'Docker cannot send the image ' . self::SENT . ': it failed with exit code 7.'],
      'latest' => ['buildx imagetools create', 'The registry cannot tag the image ' . self::SENT . ' as ' . self::IMAGE . ':latest: it failed with exit code 7.'],
    ];
  }

  #[DataProvider('dataProviderScriptReplacesImageUpload')]
  public function testScriptReplacesImageUpload(string $script, int $expected_code, string $expected): void {
    self::envSetMultiple(self::REGISTRY + ['VORTEX_DB_DEPOT3_KEEP_DAYS' => '']);
    $this->createDockerWithImages(['local' => self::createImages(self::COPY)]);
    $this->createDirectoryStructure('scripts/vortex/push-db', ['upload-to-depot3.sh' => $script]);

    $tester = $this->push(['--to' => ['depot3']]);

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getDisplay() . $tester->getErrorOutput()));
  }

  public static function dataProviderScriptReplacesImageUpload(): array {
    $push = 'docker push "$VORTEX_STEP_TAG"';

    return [
      'sends both tags' => [$push . "\n" . 'docker buildx imagetools create --tag "${VORTEX_STEP_TAG%:*}:latest" "$VORTEX_STEP_TAG"', 0, '[ OK ] upload-to-depot3'],
      'does not move latest' => [$push, 1, 'broke its contract'],
      'sends nothing' => ['exit 0', 1, 'broke its contract'],
    ];
  }

  #[DataProvider('dataProviderRemoveOldTags')]
  public function testRemoveOldTags(array $before, array $expected_ids, array $added = []): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createDockerWithImages(['local' => self::createImages(self::COPY)]);
    $versions = [];

    foreach ($before as $id => $tags) {
      $versions[$id] = ['id' => $id, 'metadata' => ['container' => ['tags' => array_map($this->replaceDays(...), $tags)]]];
    }

    $responses = [['type' => 'Organization'], array_values($versions)];

    foreach ([...$expected_ids, ...array_keys($added)] as $id) {
      $tags = [...$versions[$id]['metadata']['container']['tags'], ...($added[$id] ?? [])];
      $responses[] = ['id' => $id, 'metadata' => ['container' => ['tags' => $tags]]];

      if (!isset($added[$id])) {
        $responses[] = [];
      }
    }

    $http = new RecordingHttpClient();
    $http->responses = array_map(static fn(array $data): HttpResponse => new HttpResponse(200, (string) json_encode($data)), $responses);

    $tester = $this->runCommand(['command' => 'push db', '--to' => ['depot3']], new PushDbCommand($http));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $removed = array_column(array_filter($http->requests, static fn(array $request): bool => $request['method'] === 'DELETE'), 'url');
    $this->assertSame(array_map(static fn(int $id): string => self::VERSIONS_URL . '/' . $id, $expected_ids), $removed);
    $this->assertSame(count($expected_ids), substr_count($tester->getDisplay(), 'Removed prod.'));
    $this->assertSame([], $http->responses);
  }

  public static function dataProviderRemoveOldTags(): array {
    return [
      'old ones' => [[1 => ['prod.sanitized.{0}', 'latest'], 2 => ['prod.sanitized.{2}'], 3 => ['prod.sanitized.{4}'], 4 => ['prod.raw.{5}'], 5 => ['prod.raw.{6}']], [3, 5]],
      'tag that was added after the list was read' => [[1 => ['prod.sanitized.{0}'], 2 => ['prod.sanitized.{9}']], [], [2 => ['latest']]],
      'same image as latest' => [[1 => ['prod.sanitized.{0}'], 2 => ['prod.sanitized.{9}', 'latest']], []],
      'other tags' => [[1 => ['prod.sanitized.{0}'], 2 => ['v1'], 3 => [], 4 => ['prod.sanitized.{9}.sql']], []],
      'the one that was just sent' => [[1 => ['prod.sanitized.{0}'], 2 => [self::COPY]], []],
    ];
  }

  public function testLoginThatCannotRemoveTags(): void {
    self::envSet('COLUMNS', '1000');
    self::envSetMultiple(self::REGISTRY);
    $this->createDockerWithImages(['local' => self::createImages(self::COPY)]);
    $http = new RecordingHttpClient();
    $http->responses = [new HttpResponse(403, '{"message":"Forbidden"}')];

    $tester = $this->runCommand(['command' => 'push db', '--to' => ['depot3']], new PushDbCommand($http));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] remove-old-from-depot3', $tester->getDisplay());
    $this->assertStringContainsString('"delete:packages"', $tester->getErrorOutput());
    $this->assertArrayHasKey(self::IMAGE . ':latest', (array) $this->readImages()['remote']);
  }

  /**
   * Creates the data of images that were exported here.
   *
   * @param string ...$tags
   *   The tags, each the name of a copy.
   *
   * @return array<string, array<string, string>>
   *   The images, as in createDockerWithImages().
   */
  protected static function createImages(string ...$tags): array {
    $images = [];

    foreach ($tags as $tag) {
      $images[self::IMAGE . ':' . $tag] = ['digest' => 'sha256:' . hash('sha256', $tag), 'copy' => 'db.' . $tag];
    }

    return $images;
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
