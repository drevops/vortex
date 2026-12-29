<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\HostingDumpTrait;
use DrevOps\VortexTooling\Command\PullDbCommand;
use DrevOps\VortexTooling\Command\PullDbOriginCommand;
use DrevOps\VortexTooling\Command\PullDbOriginDumpCommand;
use DrevOps\VortexTooling\Command\PullDbOriginFileCommand;
use DrevOps\VortexTooling\Command\PullDbOriginHostingCommand;
use DrevOps\VortexTooling\Command\PullDbOriginImageCommand;
use DrevOps\VortexTooling\Command\PullDbRegistryCommand;
use DrevOps\VortexTooling\Command\RegistryImageTrait;
use DrevOps\VortexTooling\Command\SpareDatabaseTrait;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\Command\InstantPullDbOriginFileCommand;
use DrevOps\VortexTooling\Tests\Fixtures\Command\InstantPullDbOriginImageCommand;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Tests\Traits\FakeCliTrait;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use DrevOps\VortexTooling\Tests\Traits\SiteDatabaseTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex pull db' from an origin.
 */
#[CoversClass(PullDbCommand::class)]
#[CoversClass(PullDbOriginCommand::class)]
#[CoversClass(PullDbOriginDumpCommand::class)]
#[CoversClass(PullDbOriginFileCommand::class)]
#[CoversClass(PullDbOriginHostingCommand::class)]
#[CoversClass(PullDbOriginImageCommand::class)]
#[CoversClass(PullDbRegistryCommand::class)]
#[CoversTrait(HostingDumpTrait::class)]
#[CoversTrait(RegistryImageTrait::class)]
#[CoversTrait(SpareDatabaseTrait::class)]
#[Group('cli')]
class PullDbOriginCommandTest extends CommandTestCase {

  use FakeCliTrait;
  use LocalServerTrait;
  use SiteDatabaseTrait;

  const ADDRESS = 'https://user:SECRET@files.example.com/dump.sql?token=SECRET';

  const URL = ['VORTEX_DB_ORIGIN' => 'url', 'VORTEX_DB_ORIGIN_URL_ADDRESS' => self::ADDRESS];

  const S3 = [
    'VORTEX_DB_ORIGIN' => 's3',
    'VORTEX_DB_ORIGIN_S3_KEY' => 'my-key',
    'VORTEX_DB_ORIGIN_S3_SECRET' => 'SECRET',
    'VORTEX_DB_ORIGIN_S3_BUCKET' => 'client',
    'VORTEX_DB_ORIGIN_S3_REGION' => 'my-region',
    'VORTEX_DB_ORIGIN_S3_PREFIX' => 'dumps',
    'VORTEX_DB_ORIGIN_S3_FILE' => 'client.sql',
  ];

  const ACQUIA = [
    'VORTEX_DB_ORIGIN' => 'acquia',
    'VORTEX_DB_ORIGIN_ACQUIA_KEY' => 'origin-key',
    'VORTEX_DB_ORIGIN_ACQUIA_SECRET' => 'SECRET',
    'VORTEX_DB_ORIGIN_ACQUIA_APP_NAME' => 'other',
    'VORTEX_DB_ORIGIN_ACQUIA_ENVIRONMENT' => 'prod',
    'VORTEX_DB_ORIGIN_ACQUIA_DB_NAME' => 'other_db',
    'VORTEX_DB_ORIGIN_ACQUIA_BACKUP_WAIT_INTERVAL' => '1',
  ];

  const LAGOON = [
    'VORTEX_DB_ORIGIN' => 'lagoon',
    'VORTEX_DB_ORIGIN_LAGOON_PROJECT' => 'other',
    'VORTEX_DB_ORIGIN_LAGOON_ENVIRONMENT' => 'main',
    'VORTEX_DB_ORIGIN_LAGOON_STATUS_INTERVAL' => '1',
  ];

  const REGISTRY = [
    'VORTEX_DB_ORIGIN' => 'registry',
    'VORTEX_DB_ORIGIN_REGISTRY_HOST' => 'ghcr.io',
    'VORTEX_DB_ORIGIN_REGISTRY_REPOSITORY' => 'client/site',
    'VORTEX_DB_DEPOT' => 'registry',
    'VORTEX_DB_DEPOT_REGISTRY_HOST' => 'ghcr.io',
    'VORTEX_DB_DEPOT_REGISTRY_REPOSITORY' => 'myorg/mysite',
    'VORTEX_DB_DEPOT_REGISTRY_BASE' => 'base',
    'VORTEX_DB_IMAGE' => 'ghcr.io/myorg/mysite',
  ];

  const DIGEST = 'sha256:1111111111111111111111111111111111111111111111111111111111111111';

  const IMAGE = 'ghcr.io/client/site@' . self::DIGEST;

  const APPLICATION = 'a47ac10b-58cc-4372-a567-0e02b2c3d470';

  const RAW = "CREATE TABLE users (mail TEXT);\nINSERT INTO users VALUES ('person@example.com');\n";

  const RAW_NAME = 'db.origin.raw.20251225-020000.sql';

  const SANITIZED_NAME = 'db.origin.sanitized.20251225-020000.sql';

  const CONTAINERS = [
    'cli' => ['Image' => 'sha256:cli', 'NetworkSettings' => ['Networks' => ['mysite_default' => []]]],
    'database' => [
      'Image' => 'sha256:database',
      'Config' => ['User' => 'mysql', 'Env' => ['PATH=/bin', 'MYSQL_USER=drupal', 'MYSQL_PASSWORD=DB=SECRET', 'MARIADB_DATABASE=drupal']],
      'NetworkSettings' => ['Networks' => ['amazeeio-network' => [], 'mysite_default' => []]],
    ],
  ];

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

    self::envUnsetPrefix('LAGOON_');
    self::envSetMultiple(['COLUMNS' => '1000', 'HOME' => self::$tmp, 'VORTEX_DB_PULL_FROM' => 'origin']);
    $this->http = new RecordingHttpClient();
    $this->createDatabase();
    file_put_contents('database.json', '{"tables":["site"],"copy":null}');
  }

  #[DataProvider('dataProviderRawFile')]
  public function testRawFile(array $variables, array $responses, ?string $expected_name, array $expected_urls): void {
    self::envSetMultiple($variables);
    $this->respond(...$responses);

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $name = $this->findOnlyFile();
    $this->assertMatchesRegularExpression('/^db\.origin\.raw\.\d{8}-\d{6}\.sql$/', $name);
    $this->assertSame($expected_name === NULL ? gmdate('Y') : '2025', substr($name, 14, 4));
    $this->assertSame($expected_name ?? $name, $name);
    $this->assertStringEqualsFile('.data/' . $name, self::RAW);
    $this->assertSame(0600, fileperms('.data/' . $name) & 0777);
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertStringContainsString('Break glass', $this->pullDry(['--raw' => TRUE], ...$responses));
    $this->assertStringNotContainsString('copy-stale', $tester->getDisplay());
    $this->assertSame($expected_urls, array_map(static fn(array $request): string => $request['method'] . ' ' . $request['url'], array_slice($this->http->requests, 0, 2)));
    $this->assertSame([], $this->getDockerCalls());
  }

  public static function dataProviderRawFile(): array {
    $dated = new HttpResponse(200, time: new \DateTimeImmutable('2025-12-25T02:00:00Z'));
    $raw = new HttpResponse(200, self::RAW);
    $urls = ['HEAD ' . self::ADDRESS, 'GET ' . self::ADDRESS];
    $object = 'https://client.s3.my-region.amazonaws.com/dumps/client.sql';

    return [
      'URL' => [self::URL, [$dated, $raw], self::RAW_NAME, $urls],
      'URL without a time' => [self::URL, [new HttpResponse(200), $raw], NULL, $urls],
      'URL that refuses to say' => [self::URL, [new HttpResponse(405), $raw], NULL, $urls],
      'URL with a time in the future' => [self::URL, [new HttpResponse(200, time: new \DateTimeImmutable('+1 day')), $raw], NULL, $urls],
      'compressed' => [self::URL, [$dated, new HttpResponse(200, (string) gzencode(self::RAW))], self::RAW_NAME, $urls],
      'S3' => [self::S3, [$dated, $raw], self::RAW_NAME, ['HEAD ' . $object, 'GET ' . $object]],
    ];
  }

  public function testZipWithPassword(): void {
    $zip = new \ZipArchive();
    $zip->open(self::$tmp . '/dump.zip', \ZipArchive::CREATE);
    $zip->addFromString('dump.sql', self::RAW);
    $zip->setEncryptionName('dump.sql', \ZipArchive::EM_AES_256, 'PASSWORD');
    $zip->close();
    self::envSetMultiple(self::URL + ['VORTEX_DB_ORIGIN_URL_UNZIP_PASSWORD' => 'PASSWORD']);
    $this->respond(new HttpResponse(200), new HttpResponse(200, (string) file_get_contents('dump.zip')));

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile('.data/' . $this->findOnlyFile(), self::RAW);
  }

  #[DataProvider('dataProviderFtp')]
  public function testFtp(bool $has_time): void {
    mkdir('ftp/dumps', 0755, TRUE);
    file_put_contents('ftp/dumps/client.sql', self::RAW);
    touch('ftp/dumps/client.sql', 1766628000);
    if (!$has_time) {
      touch('ftp/dumps/client.sql.timeless');
    }
    $port = (string) self::findFreePort();
    $server = self::startFtpServer('127.0.0.1:' . $port, self::$tmp . '/ftp');
    self::envSetMultiple([
      'VORTEX_DB_ORIGIN' => 'ftp',
      'VORTEX_DB_ORIGIN_FTP_HOST' => '127.0.0.1',
      'VORTEX_DB_ORIGIN_FTP_PORT' => $port,
      'VORTEX_DB_ORIGIN_FTP_USER' => 'user',
      'VORTEX_DB_ORIGIN_FTP_PASS' => 'pass',
      'VORTEX_DB_ORIGIN_FTP_DIR' => 'dumps',
      'VORTEX_DB_ORIGIN_FTP_FILE' => 'client.sql',
      'VORTEX_DB_ORIGIN_FTP_TLS' => '0',
    ]);

    try {
      $tester = $this->pull(['--raw' => TRUE]);
    }
    finally {
      $server->stop(0);
    }

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($has_time, $this->findOnlyFile() === self::RAW_NAME);
    $this->assertStringEqualsFile('.data/' . $this->findOnlyFile(), self::RAW);
  }

  public static function dataProviderFtp(): array {
    return [
      'server that says the time' => [TRUE],
      'server that does not' => [FALSE],
    ];
  }

  #[DataProvider('dataProviderHosting')]
  public function testHosting(array $variables, string $program, array $responses, ?string $expected_name, string $expected_login): void {
    self::envSetMultiple($variables);
    $this->createFakeCli($program, ...$responses);
    $this->http->responses = [new HttpResponse(200, (string) gzencode(self::RAW))];

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $name = $this->findOnlyFile();
    $this->assertSame($expected_name ?? $name, $name);
    $this->assertStringEqualsFile('.data/' . $name, self::RAW);
    $this->assertStringContainsString($expected_login, (string) json_encode($this->getCliCalls()));
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame($expected_name === NULL, str_contains($tester->getDisplay(), 'Asking the hosting for a new dump.'));
  }

  public static function dataProviderHosting(): array {
    $time = time() - 3600;
    $url = 'https://files.example.com/dump.gz?signature=SECRET';
    $dump = ['data' => [['id' => 7, 'name' => 'Drush sql-dump', 'status' => 'complete', 'created' => gmdate('Y-m-d H:i:s', $time)]]];
    $file = ['taskById' => ['files' => [['download' => $url]]]];
    $applications = [['uuid' => self::APPLICATION, 'name' => 'Other', 'hosting' => ['id' => 'prod:other']]];
    $environments = [['id' => 'id-dev', 'name' => 'dev', 'vcs' => ['path' => 'main']], ['id' => 'id-prod', 'name' => 'prod', 'vcs' => ['path' => 'tags/1.0']]];
    $backup = ['id' => 1, 'completed_at' => '2025-12-25T02:00:00+00:00'];
    $started = ['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/2343b683-b194-4217-982a-6a95c72ad9a8']]];

    return [
      'Lagoon dump' => [self::LAGOON, 'bin/lagoon', [$dump, $file, $file], sprintf('db.origin.raw.%s.sql', gmdate('Ymd-His', $time)), '"other"'],
      'new Lagoon dump' => [self::LAGOON, 'bin/lagoon', [['data' => []], ['data' => ['id' => 42]], ['data' => [['id' => 42, 'status' => 'complete']]], $file], NULL, '"other"'],
      'Acquia backup' => [self::ACQUIA, 'bin/acli', [$applications, $environments, [$backup], ['url' => $url]], self::RAW_NAME, 'origin-key'],
      'new Acquia backup' => [self::ACQUIA, 'bin/acli', [$applications, $environments, [], [], $started, [['id' => 2] + $backup], ['url' => $url]], NULL, 'origin-key'],
    ];
  }

  public function testMissingAcquiaEnvironment(): void {
    self::envSetMultiple(['VORTEX_DB_ORIGIN_ACQUIA_ENVIRONMENT' => 'live'] + self::ACQUIA);
    $this->createFakeCli('bin/acli', [['uuid' => self::APPLICATION, 'name' => 'Other', 'hosting' => ['id' => 'prod:other']]], [['id' => 'id-dev', 'name' => 'dev', 'vcs' => ['path' => 'main']]]);

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('VORTEX_DB_ORIGIN_ACQUIA_ENVIRONMENT is "live", but the application has: dev.', $tester->getErrorOutput());
  }

  public function testSanitized(): void {
    $this->createSite();
    $this->respondWithDump();

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(self::SANITIZED_NAME, $this->findOnlyFile());
    $this->assertStringContainsString('CREATE TABLE sanitized', (string) file_get_contents('.data/' . self::SANITIZED_NAME));
    $this->assertStringEqualsFile('loaded.sql', self::RAW);
    $this->assertSame(['tables' => ['site'], 'copy' => NULL], $this->readDatabase(), "The site's database is not changed.");
    $this->assertFileDoesNotExist('spare.json');

    $calls = $this->getImageCalls();
    $run = array_values(preg_grep('/^run /', $calls) ?: []);
    $this->assertCount(1, $run);
    $this->assertMatchesRegularExpression('/^run --detach --rm --name (vortex-spare-\w{16}) --hostname \1 --network mysite_default --user mysql --env MYSQL_USER --env MYSQL_PASSWORD --env MARIADB_DATABASE sha256:database$/', $run[0]);
    $this->assertMatchesRegularExpression('/^rm --force --volumes vortex-spare-\w{16}$/', (string) end($calls));
    $this->assertSame(['MYSQL_USER' => 'drupal', 'MYSQL_PASSWORD' => 'DB=SECRET', 'MARIADB_DATABASE' => 'drupal'], $this->readImages()['variables']);
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay() . $tester->getErrorOutput() . implode("\n", $calls));

    // The copy has the time of the origin, so it is not made again.
    $this->http->responses = [new HttpResponse(200, time: new \DateTimeImmutable('2025-12-25T02:00:00Z'))];
    $tester = $this->pull();
    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Use ' . self::SANITIZED_NAME . ', which is already here', $tester->getDisplay());
  }

  public function testUnknownTimeIsDownloadedEveryTime(): void {
    self::envSetMultiple(self::URL);

    for ($i = 0; $i < 2; $i++) {
      $this->respond(new HttpResponse(200), new HttpResponse(200, self::RAW));
      $tester = $this->pull(['--raw' => TRUE]);
      $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
      $this->assertStringContainsString('Download db.origin.raw.', $tester->getDisplay());
      sleep(1);
    }

    $this->assertCount(2, $this->findFiles());
  }

  /**
   * Tests that nothing with real data stays when a sanitized pull fails.
   */
  #[DataProvider('dataProviderSanitizedFails')]
  public function testSanitizedFails(\Closure $break, string $expected, bool $is_started = TRUE): void {
    $this->createSite();
    $this->respondWithDump();
    $break($this);

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertSame([], $this->findFiles());
    $this->assertFileDoesNotExist('spare.json');
    $this->assertSame($is_started ? 1 : 0, count(preg_grep('/^run /', $this->getImageCalls()) ?: []));
    $this->assertCount(count(preg_grep('/^(run|compose ps) /', $this->getImageCalls()) ?: []) > 0 ? 1 : 0, preg_grep('/^rm /', $this->getImageCalls()) ?: []);
    $this->assertSame(['tables' => ['site'], 'copy' => NULL], $this->readDatabase());
  }

  public static function dataProviderSanitizedFails(): array {
    $fail = static fn(string $command): \Closure => static fn(self $test) => $test->changeDocker(['fail' => [$command]]);
    $change = static fn(string $service, array $values): \Closure => static fn(self $test) => $test->changeDocker(['containers' => [$service => $values] + self::CONTAINERS]);
    $download = static fn(HttpResponse $response): \Closure => static fn(self $test) => $test->respondWithDump($response);
    $touch = static fn(string $name, string $content = ''): \Closure => static fn(): int|false => file_put_contents($name, $content);

    return [
      'refused download' => [$download(new HttpResponse(403, 'SECRET')), 'Unable to download the file at VORTEX_DB_ORIGIN_URL_ADDRESS: HTTP status 403', FALSE],
      'error page' => [$download(new HttpResponse(200, '<html>')), 'It looks like HTML, XML or JSON.', FALSE],
      'cut archive' => [$download(new HttpResponse(200, substr((string) gzencode(self::RAW), 0, -5))), 'The gzip data is not complete.', FALSE],
      'client without protection' => [$touch('client-help.txt'), 'The database client has no option --binary-mode', FALSE],
      'site that does not run' => [static fn(self $test) => $test->changeDocker(['containers' => []]), 'The container "database" is not running. Start the site\'s containers with "ahoy up" first.', FALSE],
      'container without an image' => [$change('database', []), 'Docker did not describe the container "database".', FALSE],
      'no common network' => [$change('cli', ['Image' => 'sha256:cli']), 'have no network in common', FALSE],
      'container that does not start' => [$fail('run'), 'The spare database did not start: Docker failed with exit code 7.'],
      'settings that ignore the host' => [$touch('host-ignored'), 'Drush does not use the spare database, so nothing was loaded.'],
      'database that never answers' => [$touch('fail-start', '1000000'), 'The spare database did not start in 0 seconds.'],
      'drop' => [$touch('fail-sql-drop'), 'Drush command "sql:drop" failed with exit code 4.'],
      'load' => [$download(new HttpResponse(200, 'BROKEN')), 'Loading the dump into the spare database failed with exit code 1.'],
      'dump without tables' => [$download(new HttpResponse(200, "-- nothing\n")), 'The dump has no tables.'],
      'sanitizer' => [static fn(self $test) => $test->createSanitizer("CREATE TABLE sanitized;\n", 5), 'sanitizer failed with exit code 5.'],
      'sanitizer that stops early' => [static fn(self $test) => $test->createSanitizer("CREATE TABLE sanitized;\n"), 'it does not end with the last line of a sanitized dump'],
    ];
  }

  public function testSpareDatabaseThatStartsLater(): void {
    $this->createSite();
    $this->respondWithDump();
    file_put_contents('fail-start', '2');

    $tester = $this->pull(timeout: 60);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(self::SANITIZED_NAME, $this->findOnlyFile());
  }

  #[DataProvider('dataProviderRemovalOfSpareDatabase')]
  public function testRemovalOfSpareDatabase(string $error, bool $is_reported): void {
    $this->createSite();
    $this->respondWithDump();
    $this->changeDocker(['fail' => ['rm']]);
    file_put_contents('bin/docker', str_replace('"denied: "', var_export($error, TRUE), (string) file_get_contents('bin/docker')));

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($is_reported, preg_match('/was not removed, and it can hold real data\. Remove it with "docker rm --force --volumes vortex-spare-\w{16}"/', $tester->getErrorOutput()) === 1);
  }

  public static function dataProviderRemovalOfSpareDatabase(): array {
    return [
      'failed' => ['denied: ', TRUE],
      'not there' => ['Error: No such container: ', FALSE],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $variables, array $options, string $expected, bool $has_docker = FALSE): void {
    self::envSetMultiple($variables);

    if ($has_docker) {
      $this->createDockerWithImages();
    }

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertStringNotContainsString('SECRET', $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
    $this->assertSame([], $this->findFiles());
  }

  public static function dataProviderRefused(): array {
    $hosting = ['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data'];
    $needs_docker = 'Sanitizing a database from an origin needs Docker. Use --raw to get the real data.';

    return [
      'no origin' => [[], [], '"origin" is not configured: VORTEX_DB_ORIGIN is not set.'],
      'no second origin' => [self::URL, ['--from' => 'origin2'], '"origin2" is not configured: VORTEX_DB_ORIGIN2 is not set.'],
      'new copy' => [self::URL, ['--new' => TRUE], '--new needs an environment, but "origin" is an origin.'],
      'sanitized without Docker' => [self::URL, [], $needs_docker],
      'sanitized on hosting' => [self::URL + $hosting, [], $needs_docker, TRUE],
      'sanitized hosting on hosting' => [self::ACQUIA + $hosting, [], $needs_docker, TRUE],
      'URL without an address' => [['VORTEX_DB_ORIGIN' => 'url'], ['--raw' => TRUE], 'VORTEX_DB_ORIGIN_URL_ADDRESS is required'],
      'other protocol' => [['VORTEX_DB_ORIGIN' => 'url', 'VORTEX_DB_ORIGIN_URL_ADDRESS' => 'file:///SECRET'], ['--raw' => TRUE], 'VORTEX_DB_ORIGIN_URL_ADDRESS must start with "https://" or "http://".'],
      'S3 without a file' => [['VORTEX_DB_ORIGIN_S3_FILE' => ''] + self::S3, ['--raw' => TRUE], 'VORTEX_DB_ORIGIN_S3_FILE is required'],
      'Acquia without a key' => [['VORTEX_DB_ORIGIN_ACQUIA_KEY' => ''] + self::ACQUIA, ['--raw' => TRUE], 'VORTEX_DB_ORIGIN_ACQUIA_KEY is required'],
      'Lagoon with a wrong number' => [['VORTEX_DB_ORIGIN_LAGOON_STATUS_INTERVAL' => 'often'] + self::LAGOON, ['--raw' => TRUE], 'VORTEX_DB_ORIGIN_LAGOON_STATUS_INTERVAL must be a whole number, but it is "often".'],
      'sanitized image on hosting' => [self::REGISTRY + $hosting, [], 'Hosting cannot use database images.', TRUE],
      'sanitized image without Docker' => [self::REGISTRY, [], 'Database images need Docker, which is not available here.'],
      'sanitized image that is not there' => [self::REGISTRY, [], 'There is no image ghcr.io/client/site:latest in origin (registry).', TRUE],
      'sanitized image without a host' => [['VORTEX_DB_ORIGIN_REGISTRY_REPOSITORY' => ''] + self::REGISTRY, [], 'VORTEX_DB_ORIGIN_REGISTRY_REPOSITORY is required', TRUE],
      'sanitized image with a tag' => [['VORTEX_DB_ORIGIN_REGISTRY_REPOSITORY' => 'client/site:1'] + self::REGISTRY, [], 'have to name an image without a tag', TRUE],
      'sanitized image with a half of a login' => [['VORTEX_DB_ORIGIN_REGISTRY_USER' => 'me'] + self::REGISTRY, [], 'have to be set together', TRUE],
      'image on hosting' => [self::REGISTRY + $hosting, ['--raw' => TRUE], 'Hosting cannot use database images.'],
      'image without Docker' => [self::REGISTRY, ['--raw' => TRUE], 'Database images need Docker, which is not available here.'],
      'image that is not there' => [self::REGISTRY, ['--raw' => TRUE], 'There is no image ghcr.io/client/site:latest in origin (registry).', TRUE],
      'image without a depot' => [['VORTEX_DB_DEPOT' => ''] + self::REGISTRY, ['--raw' => TRUE], 'VORTEX_DB_IMAGE needs a registry depot.', TRUE],
    ];
  }

  public function testRawOnHosting(): void {
    self::envSetMultiple(self::URL + ['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data']);
    $this->respondWithDump();

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(self::RAW_NAME, $this->findOnlyFile());
  }

  public function testTooOld(): void {
    self::envSetMultiple(self::URL);
    $this->respondWithDump();

    $tester = $this->pull(['--raw' => TRUE, '--max-age-hours' => '1']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('older than 1 hours: ' . self::RAW_NAME, $tester->getErrorOutput());
    $this->assertCount(1, $this->http->requests);
  }

  #[DataProvider('dataProviderImage')]
  public function testImage(array $image, bool $is_changed): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createDockerWithImages(['remote' => ['ghcr.io/client/site:latest' => $image + ['digest' => self::DIGEST]]]);

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Download the image from origin (registry) and tag it as ghcr.io/myorg/mysite:latest', $tester->getDisplay());
    $local = $this->readLocalImage('ghcr.io/myorg/mysite:latest');
    $this->assertSame('', $local['copy'] ?? '', 'Later commands do not see the claim of the origin.');
    $this->assertSame($is_changed, $local['digest'] !== self::DIGEST);
    $this->assertSame(['ghcr.io/client/site@' . self::DIGEST, 'ghcr.io/myorg/mysite:latest'], array_keys((array) $this->readImages()['local']));
    $this->assertArrayNotHasKey('created', $this->readImages());
    $this->assertMatchesRegularExpression('/Copy +an image from an origin, so it counts as real data/', $this->pullDry(['--raw' => TRUE]));

    $tester = $this->pull(['--raw' => TRUE]);
    $this->assertSame(0, $tester->getStatusCode(), 'The same image can be pulled again. ' . $tester->getErrorOutput());
  }

  public static function dataProviderImage(): array {
    return [
      'image that says it is sanitized' => [['copy' => 'db.prod.sanitized.20251225-020000'], TRUE],
      'image that says it is raw' => [['copy' => 'db.prod.raw.20251225-020000'], TRUE],
      'image without a label' => [[], FALSE],
    ];
  }

  /**
   * Tests that a sanitized copy of an image is a dump.
   */
  #[DataProvider('dataProviderSanitizedImage')]
  public function testSanitizedImage(array $image, array $expected_login, ?string $expected_name): void {
    $this->createImageOrigin($image);

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $name = $this->findOnlyFile();
    $this->assertMatchesRegularExpression('/^db\.origin\.sanitized\.\d{8}-\d{6}\.sql$/', $name);
    $this->assertSame($expected_name ?? $name, $name);
    $this->assertStringContainsString('CREATE TABLE sanitized', (string) file_get_contents('.data/' . $name));
    $this->assertSame($expected_login, json_decode((string) file_get_contents('login.json'), TRUE));
    $this->assertSame(['tables' => ['site'], 'copy' => NULL], $this->readDatabase(), "The site's database is not changed.");
    $this->assertFileDoesNotExist('loaded.sql');
    $this->assertFileDoesNotExist('spare.json');
    $this->assertSame([], $this->readImages()['local'], 'No image with real data stays.');

    $calls = $this->getImageCalls();
    $run = array_values(preg_grep('/^run /', $calls) ?: []);
    $this->assertCount(1, $run);
    $this->assertMatchesRegularExpression('/^run --detach --rm --name (vortex-spare-\w{16}) --hostname \1 --network (vortex-spare-\w{16}) --security-opt=no-new-privileges --pids-limit=2048 --cap-drop=ALL( --cap-add=[A-Z_]+){5} ' . preg_quote(self::IMAGE, '/') . '$/', $run[0], 'The image gets no variables of the site.');
    $network = explode(' ', explode('--network ', $run[0])[1])[0];
    $this->assertSame(['network create --internal --opt=com.docker.network.bridge.gateway_mode_ipv4=isolated --opt=com.docker.network.bridge.gateway_mode_ipv6=isolated ' . $network, 'network connect ' . $network . ' cli-id', 'network disconnect --force ' . $network . ' cli-id', 'network rm ' . $network], array_values(preg_grep('/^network /', $calls) ?: []));
    $this->assertSame([], $this->readImages()['networks']);
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay() . $tester->getErrorOutput() . file_get_contents('docker.log'));
  }

  public static function dataProviderSanitizedImage(): array {
    $time = ['time' => '2025-12-25T02:00:00.123456789Z'];
    $login = ['drupal', 'drupal', 'drupal'];

    return [
      'login of a MySQL image' => [$time + ['env' => ['PATH=/bin', 'MYSQL_DATABASE=client', 'MYSQL_USER=owner', 'MYSQL_PASSWORD=SE=CRET']], ['client', 'owner', 'SE=CRET'], self::SANITIZED_NAME],
      'login of a MariaDB image' => [$time + ['env' => ['MARIADB_DATABASE=client', 'MYSQL_DATABASE=other', 'MARIADB_USER=owner', 'MARIADB_PASSWORD=SECRET']], ['client', 'owner', 'SECRET'], self::SANITIZED_NAME],
      'empty name of a MariaDB image' => [$time + ['env' => ['MARIADB_DATABASE=', 'MYSQL_DATABASE=client', 'MYSQL_USER=owner', 'MYSQL_PASSWORD=pass']], ['client', 'owner', 'pass'], self::SANITIZED_NAME],
      'password that is 0' => [$time + ['env' => ['MARIADB_DATABASE=client', 'MARIADB_USER=owner', 'MARIADB_PASSWORD=0', 'MYSQL_PASSWORD=other']], ['client', 'owner', '0'], self::SANITIZED_NAME],
      'image that says it is sanitized' => [$time + ['copy' => 'db.prod.sanitized.20251224-020000'], $login, self::SANITIZED_NAME],
      'image without a real time' => [['time' => '1970-01-01T00:00:00Z'], $login, NULL],
    ];
  }

  public function testSanitizedImageDetails(): void {
    $this->createImageOrigin();

    $display = $this->pullDry([]);

    $this->assertMatchesRegularExpression('/Copy +' . preg_quote(self::SANITIZED_NAME, '/') . '/', $display);
    $this->assertMatchesRegularExpression('/Image +' . preg_quote(self::IMAGE, '/') . '/', $display);
    $this->assertStringContainsString('Download the image from origin (registry), and make ' . self::SANITIZED_NAME . ' from it in a spare database', $display);
    $this->assertSame([], $this->findFiles());
  }

  public function testSanitizedImageIsNotMadeAgain(): void {
    $this->createImageOrigin();
    $this->assertSame(0, $this->pull()->getStatusCode());

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Use ' . self::SANITIZED_NAME . ', which is already here', $tester->getDisplay());
    $this->assertCount(1, preg_grep('/^pull /', $this->getImageCalls()) ?: []);
  }

  public function testSanitizedImageServerIsNotTrusted(): void {
    $this->createImageOrigin();
    $this->createProgram('bin/sanitizer', 'fwrite(STDERR, "\e[31mfrom the server\n"); exit(5);');

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('from the server', $tester->getDisplay());
    $this->assertStringNotContainsString("\e", $tester->getDisplay());
    $queries = preg_grep('/ sql:query /', array_map(static fn(array $call): string => implode(' ', array_filter($call, is_string(...))), $this->getDockerCalls())) ?: [];
    $this->assertNotSame([], $queries);
    $this->assertSame([], preg_grep('/ --extra=--loose-disable-ssl --loose-local-infile=0$/', $queries, PREG_GREP_INVERT));
  }

  public function testSanitizedImageThatIsTooOld(): void {
    $this->createImageOrigin();

    $tester = $this->pull(['--max-age-hours' => '1']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('older than 1 hours: ' . self::SANITIZED_NAME, $tester->getErrorOutput());
    $this->assertSame([], preg_grep('/^pull /', $this->getImageCalls()));
  }

  public function testSanitizedImageKeepsEarlierImage(): void {
    $this->createImageOrigin(state: ['local' => [self::IMAGE => ['digest' => self::DIGEST]]]);

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame([self::IMAGE], array_keys((array) $this->readImages()['local']));
  }

  public function testSanitizedImageWithLogin(): void {
    self::envSetMultiple(['VORTEX_DB_ORIGIN_REGISTRY_USER' => 'me', 'VORTEX_DB_ORIGIN_REGISTRY_PASS' => 'SECRET']);
    $this->createImageOrigin();

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertCount(1, preg_grep('/^--config DIR pull /', $this->getImageCalls()) ?: []);
    $this->assertStringContainsString(base64_encode('me:SECRET'), (string) file_get_contents('docker-config.json'));
  }

  /**
   * Tests that nothing with real data stays when an image is not sanitized.
   */
  #[DataProvider('dataProviderSanitizedImageFails')]
  public function testSanitizedImageFails(\Closure $break, string $expected, bool $is_pulled = TRUE, bool $is_removed = TRUE): void {
    $this->createImageOrigin();
    $break($this);

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertSame([], $this->findFiles());
    $this->assertFileDoesNotExist('spare.json');
    $this->assertSame($is_pulled ? 1 : 0, count(preg_grep('/^pull /', $this->getImageCalls()) ?: []));
    $this->assertSame($is_removed ? [] : [self::IMAGE], array_keys((array) ($this->readImages()['local'] ?? [])));
    $this->assertSame(!$is_removed, str_contains($tester->getErrorOutput(), 'The image was not removed'));
    $this->assertSame(['tables' => ['site'], 'copy' => NULL], $this->readDatabase());
  }

  public static function dataProviderSanitizedImageFails(): array {
    $change = static fn(array $state): \Closure => static fn(self $test) => $test->createImageOrigin(state: $state);
    $login = static fn(string ...$env): \Closure => static fn(self $test) => $test->createImageOrigin(['env' => $env]);
    $unsafe = 'The image names a login that cannot be used: ';
    $touch = static fn(string $name, string $content = ''): \Closure => static fn(): int|false => file_put_contents($name, $content);

    return [
      'site that does not run' => [$change(['containers' => []]), 'The container "cli" is not running.', FALSE],
      'no login' => [$login('PATH=/bin'), 'The image does not name the login of its database: MARIADB_DATABASE or MYSQL_DATABASE has to be set in it.'],
      'part of a login' => [$login('MYSQL_DATABASE=client', 'MYSQL_USER=me', 'MYSQL_PASSWORD'), 'MARIADB_PASSWORD or MYSQL_PASSWORD has to be set in it.'],
      'line break in the login' => [$login('MYSQL_DATABASE=client', "MYSQL_USER=me\nlocal-infile=1", 'MYSQL_PASSWORD=pass'), $unsafe . 'USER'],
      'line break at the end of the login' => [$login('MYSQL_DATABASE=client', "MYSQL_USER=me\n", 'MYSQL_PASSWORD=pass'), $unsafe . 'USER'],
      'quote in the login' => [$login('MYSQL_DATABASE=client', 'MYSQL_USER=me', 'MYSQL_PASSWORD=pa"ss'), $unsafe . 'PASSWORD'],
      'backslash in the login' => [$login('MYSQL_DATABASE=cli\\ent', 'MYSQL_USER=me', 'MYSQL_PASSWORD=pass'), $unsafe . 'DATABASE'],
      'network that is not created' => [$change(['fail' => ['network create']]), 'Docker cannot prepare a network for the spare database: denied: network create'],
      'network that the tools cannot join' => [$change(['fail' => ['network connect']]), 'Docker cannot prepare a network for the spare database: denied: network connect'],
      'network that is not removed' => [$change(['fail' => ['run', 'network rm']]), 'The network of the spare database was not removed. Remove it with "docker network disconnect --force vortex-spare-'],
      'pull' => [$change(['fail' => ['pull']]), 'Docker cannot download the image ' . self::IMAGE],
      'container that does not start' => [$change(['fail' => ['run']]), 'The spare database did not start: Docker failed with exit code 7.'],
      'settings that ignore the host' => [$touch('host-ignored'), 'Drush does not use the spare database, so nothing was loaded.'],
      'database that never answers' => [$touch('fail-start', '1000000'), 'The spare database did not start in 0 seconds. The image has to start a MySQL or MariaDB server'],
      'image without tables' => [static fn(self $test) => $test->createSpareTables([]), 'The database in the image has no tables.'],
      'sanitizer' => [static fn(self $test) => $test->createSanitizer("CREATE TABLE sanitized;\n", 5), 'sanitizer failed with exit code 5.'],
      'sanitizer that stops early' => [static fn(self $test) => $test->createSanitizer("CREATE TABLE sanitized;\n"), 'it does not end with the last line of a sanitized dump'],
      'image that is not removed' => [$change(['fail' => ['run', 'image rm']]), 'The image was not removed, and it can hold real data. Remove it with "docker image rm ' . self::IMAGE . '".', TRUE, FALSE],
    ];
  }

  #[DataProvider('dataProviderImageFailure')]
  public function testImageFailure(string $command): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createDockerWithImages(['fail' => [$command], 'remote' => ['ghcr.io/client/site:latest' => ['digest' => self::DIGEST, 'copy' => 'db.prod.sanitized.20251225-020000']]]);

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertArrayNotHasKey('created', $this->readImages());
    $this->assertSame([], $this->readLocalImage('ghcr.io/myorg/mysite:latest'));
  }

  public static function dataProviderImageFailure(): array {
    return [
      'no container' => ['create'],
      'no new image' => ['commit'],
    ];
  }

  #[DataProvider('dataProviderScriptForImage')]
  public function testScriptForImage(array $local, bool $is_accepted): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createDockerWithImages(['local' => $local, 'remote' => ['ghcr.io/client/site:latest' => ['digest' => self::DIGEST]]]);
    mkdir('scripts/vortex/pull-db', 0755, TRUE);
    file_put_contents('scripts/vortex/pull-db/pull-image.sh', 'true');

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame($is_accepted ? 0 : 1, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
  }

  public static function dataProviderScriptForImage(): array {
    $name = 'ghcr.io/myorg/mysite:latest';

    return [
      'no image' => [[], FALSE],
      'the earlier image' => [[$name => ['digest' => 'sha256:' . str_repeat('b', 64)]], FALSE],
      'the image with its label' => [[$name => ['digest' => self::DIGEST, 'copy' => 'db.prod.sanitized.20251225-020000']], FALSE],
      'the image' => [[$name => ['digest' => self::DIGEST]], TRUE],
    ];
  }

  #[DataProvider('dataProviderConnection')]
  public function testConnection(string $address, bool $is_reported): void {
    self::envSetMultiple(['VORTEX_DB_ORIGIN_URL_ADDRESS' => $address] + self::URL);

    $this->assertSame($is_reported, preg_match('/Connection +not encrypted/', $this->pullDry(['--raw' => TRUE], new HttpResponse(200))) === 1);
  }

  public static function dataProviderConnection(): array {
    return [
      'encrypted' => ['https://example.com/dump.sql', FALSE],
      'not encrypted' => ['HTTP://example.com/dump.sql', TRUE],
    ];
  }

  /**
   * Runs the command.
   *
   * @param array<string, mixed> $options
   *   The options.
   * @param int $timeout
   *   Seconds that the spare database has to start in.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function pull(array $options = [], int $timeout = 0): ApplicationTester {
    $command = new #[AsCommand('pull db')] class($this->http, $timeout) extends PullDbCommand {

      public function __construct(RecordingHttpClient $http, int $timeout) {
        parent::__construct($http);

        $this->originCommands['url'] = new InstantPullDbOriginFileCommand($http, $timeout);
        $this->originImageCommand = new InstantPullDbOriginImageCommand($http, $timeout);
      }

    };

    return $this->runCommand(['command' => 'pull db'] + $options, $command);
  }

  /**
   * Gets the preview of the command.
   *
   * @param array<string, mixed> $options
   *   The options.
   * @param \DrevOps\VortexTooling\HttpResponse ...$responses
   *   The responses.
   *
   * @return string
   *   The output.
   */
  protected function pullDry(array $options, HttpResponse ...$responses): string {
    $this->http->responses = array_values($responses);
    $tester = $this->pull($options + ['--dry-run' => TRUE]);
    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());

    return $tester->getDisplay();
  }

  /**
   * Prepares the responses.
   */
  protected function respond(HttpResponse ...$responses): void {
    $this->http->responses = array_values($responses);
  }

  /**
   * Prepares a dump that was changed at a known time.
   */
  protected function respondWithDump(HttpResponse $download = new HttpResponse(200, self::RAW)): void {
    $this->respond(new HttpResponse(200, time: new \DateTimeImmutable('2025-12-25T02:00:00Z')), $download);
  }

  /**
   * Creates a site that runs in containers, with an origin at a URL.
   */
  protected function createSite(): void {
    self::envSetMultiple(self::URL);
    $this->createDocker(['PATH' => self::$tmp . '/bin']);
    $this->changeDocker([]);
  }

  /**
   * Changes the state of the Docker client.
   *
   * @param array<string, array<mixed>> $state
   *   The state, as in createDocker().
   */
  protected function changeDocker(array $state): void {
    file_put_contents('docker.json', json_encode($state + ['containers' => self::CONTAINERS], JSON_THROW_ON_ERROR));
  }

  /**
   * Creates a site that runs in containers, with an origin in a registry.
   *
   * @param array<string, mixed> $image
   *   Values of the image, as in createDockerWithImages().
   * @param array<string, array<mixed>> $state
   *   The state of the Docker client, as in createDocker().
   */
  protected function createImageOrigin(array $image = [], array $state = []): void {
    self::envSetMultiple(self::REGISTRY);
    // A sanitized copy is a dump, so it needs no name for an image.
    self::envUnset('VORTEX_DB_IMAGE');
    $this->createDocker(['PATH' => self::$tmp . '/bin']);
    $this->changeDocker($state + ['remote' => ['ghcr.io/client/site:latest' => $image + ['digest' => self::DIGEST, 'time' => '2025-12-25T02:00:00Z', 'env' => ['MYSQL_DATABASE=drupal', 'MYSQL_USER=drupal', 'MYSQL_PASSWORD=drupal']]]]);
  }

  /**
   * Sets the tables that a spare database starts with.
   *
   * @param list<string> $tables
   *   The names.
   */
  protected function createSpareTables(array $tables): void {
    file_put_contents('bin/docker', str_replace('["from_image"]', (string) json_encode($tables), (string) file_get_contents('bin/docker')));
  }

  /**
   * Lists every file in the directory with the copies, hidden ones included.
   *
   * @return list<string>
   *   The names.
   */
  protected function findFiles(): array {
    return array_values(array_diff(scandir('.data') ?: [], ['.', '..']));
  }

  /**
   * Finds the only file in the directory with the copies.
   *
   * @return string
   *   The name.
   */
  protected function findOnlyFile(): string {
    $files = $this->findFiles();
    $this->assertCount(1, $files);

    return $files[0];
  }

}
