<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Command\PullFilesCommand;
use DrevOps\VortexTooling\Command\PullFilesDepotCommand;
use DrevOps\VortexTooling\Command\PullFilesOriginCommand;
use DrevOps\VortexTooling\Command\PullFilesPlaceCommand;
use DrevOps\VortexTooling\Command\ReceivesCopyTrait;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Tests\Traits\ArchiveTrait;
use DrevOps\VortexTooling\Tests\Traits\FakeCliTrait;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use DrevOps\VortexTooling\Tests\Unit\S3ClientTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex pull files' from a depot and from an origin.
 */
#[CoversClass(PullFilesCommand::class)]
#[CoversClass(PullFilesDepotCommand::class)]
#[CoversClass(PullFilesOriginCommand::class)]
#[CoversClass(PullFilesPlaceCommand::class)]
#[CoversTrait(ReceivesCopyTrait::class)]
#[Group('cli')]
class PullFilesCommandTest extends CommandTestCase {

  use ArchiveTrait;
  use FakeCliTrait;
  use LocalServerTrait;
  use PromptyTestTrait;

  const ENV = [
    'COLUMNS' => '1000',
    'VORTEX_FILES_PULL_FROM' => 'depot',
    'VORTEX_FILES_DEPOT' => 's3',
    'VORTEX_FILES_DEPOT_S3_BUCKET' => 'first',
    'VORTEX_FILES_DEPOT_S3_REGION' => 'my-region',
    'VORTEX_FILES_DEPOT_S3_KEY' => 'my-key',
    'VORTEX_FILES_DEPOT_S3_SECRET' => 'SECRET',
  ];

  const OLD = 'files.prod.sanitized.20261224-020000.tar.gz';

  const NEW = 'files.prod.sanitized.20261225-020000.tar.gz';

  const RAW = 'files.prod.raw.20261226-020000.tar.gz';

  const NAMES = [self::OLD, self::NEW, self::RAW, 'db.prod.sanitized.20261226-020000.sql', 'files2.prod.sanitized.20261226-020000.tar.gz'];

  const FILES = 'web/sites/default/files';

  const PRODUCTION = ['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_ENVIRONMENT_TYPE' => 'production', 'LAGOON_GIT_BRANCH' => 'main'];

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

    Environment::reset();

    self::envUnsetPrefix('LAGOON_');
    self::envUnset('DRUPAL_PRIVATE_FILES');
    self::envUnset('WEBROOT');
    self::envSetMultiple(self::ENV);
    $this->http = new RecordingHttpClient();
  }

  protected function tearDown(): void {
    $this->promptyTearDown();
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderPull')]
  public function testPull(array $variables, array $options, string $expected_name, array $expected_files): void {
    self::envSetMultiple($variables);
    $this->createSite();
    $this->respondWithDepot();

    $tester = $this->pull($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame('https://first.s3.my-region.amazonaws.com/' . $expected_name, $this->http->requests[1]['url']);
    $this->assertStringContainsString('Files added: ', $tester->getDisplay());
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay());

    foreach ($expected_files as $path => $content) {
      $this->assertStringEqualsFile(self::FILES . '/' . $path, $content);
    }

    $this->assertSame([], glob('.data/.files-*'), 'The archive is removed.');
  }

  public static function dataProviderPull(): array {
    $usual = ['a.txt' => 'theirs', 'only-here.txt' => 'mine', 'css/a.css' => 'mine', 'media/b.txt' => 'B', 'private/c.txt' => 'C', 'private/copies/db.sql' => 'mine'];

    return [
      'usual place' => [[], [], self::NEW, $usual],
      'as an option' => [['VORTEX_FILES_PULL_FROM' => 'prod'], ['--from' => 'depot'], self::NEW, $usual],
      'raw' => [[], ['--raw' => TRUE], self::RAW, $usual],
      'raw as a variable' => [['VORTEX_FILES_PULL_SANITIZE' => '0'], [], self::RAW, $usual],
      'other exclude' => [[], ['--exclude' => 'media'], self::NEW, ['css/a.css' => 'theirs'] + array_diff_key($usual, ['media/b.txt' => ''])],
      'young enough' => [[], ['--max-age-hours' => '1000000'], self::NEW, $usual],
      'other copies directory' => [['VORTEX_DB_DIR' => './' . self::FILES . '/private/copies'], [], self::NEW, $usual],
    ];
  }

  public function testExcludedFilesAreNotCreated(): void {
    $this->respondWithDepot();

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Files added: 3, replaced: 0, the same already: 0.', $tester->getDisplay());
    $this->assertDirectoryDoesNotExist(self::FILES . '/css');
    $this->assertDirectoryDoesNotExist(self::FILES . '/private/copies');
  }

  public function testCustomCopiesDirectoryIsNeverWritten(): void {
    self::envSet('VORTEX_DB_DIR', './' . self::FILES . '/backups');
    $this->createFile(self::FILES . '/backups/db.sql', 'mine');
    $this->respondWithList();
    $this->respond(['backups/db.sql' => 'theirs', 'a.txt' => 'A']);

    $tester = $this->pull(['--exclude' => '']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile(self::FILES . '/backups/db.sql', 'mine');
    $this->assertFileExists(self::FILES . '/a.txt');
  }

  #[DataProvider('dataProviderDamagedArchiveChangesNothing')]
  public function testDamagedArchiveChangesNothing(HttpResponse $response, string $expected): void {
    $this->createSite();
    $this->respondWithList();
    $this->http->responses[] = $response;

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringEqualsFile(self::FILES . '/a.txt', 'mine');
    $this->assertSame([], glob('.data/.files-*'));
  }

  public static function dataProviderDamagedArchiveChangesNothing(): array {
    $archive = self::createTar(['a.txt' => 'theirs', 'b.txt' => random_bytes(5000)]);

    return [
      'refused' => [new HttpResponse(403, '<Code>AccessDenied</Code>'), 'HTTP status 403'],
      'cut' => [new HttpResponse(200, substr((string) gzencode($archive), 0, -20)), 'The gzip data is not complete.'],
      'unsafe path at the end' => [new HttpResponse(200, (string) gzencode(self::createTar(['a.txt' => 'theirs', '../b' => 'B']))), 'The archive has an unsafe path'],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $names, array $options, string $expected): void {
    $this->respondWithList(array_values(array_filter($names, is_string(...))));

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] ' . $expected, $tester->getErrorOutput());
    $this->assertCount(1, $this->http->requests, 'Nothing is downloaded.');
    $this->assertDirectoryDoesNotExist(self::FILES);
  }

  public static function dataProviderRefused(): array {
    return [
      'empty depot' => [[], [], 'There is no sanitized copy of the files in depot (s3).'],
      'raw is not given for sanitized' => [[self::RAW], [], 'There is no sanitized copy of the files in depot (s3), only raw ones.'],
      'sanitized is not given for raw' => [[self::NEW], ['--raw' => TRUE], 'There is no raw copy of the files in depot (s3), only sanitized ones.'],
      'too old' => [[self::OLD], ['--max-age-hours' => '1'], 'The newest sanitized copy in depot (s3) is older than 1 hours: ' . self::OLD . '.'],
    ];
  }

  #[DataProvider('dataProviderProblems')]
  public function testProblems(array $variables, array $options, string $expected): void {
    self::envSetMultiple($variables);

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] ' . $expected, $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderProblems(): array {
    $url = ['VORTEX_FILES_ORIGIN' => 'url', 'VORTEX_FILES_PULL_FROM' => 'origin'];

    return [
      'no usual place' => [['VORTEX_FILES_PULL_FROM' => ''], [], 'VORTEX_FILES_PULL_FROM is required, but it is empty in shell.'],
      'missing depot' => [[], ['--from' => 'depot4'], '"depot4" is not configured: VORTEX_FILES_DEPOT4 is not set.'],
      'missing setting' => [['VORTEX_FILES_DEPOT_S3_BUCKET' => ''], [], 'VORTEX_FILES_DEPOT_S3_BUCKET is required'],
      'new export from a depot' => [[], ['--new' => TRUE], '--new needs an environment, but "depot" is a depot.'],
      'new export from an origin' => [$url + ['VORTEX_FILES_ORIGIN_URL_ADDRESS' => 'https://example.com/a'], ['--new' => TRUE], '--new needs an environment, but "origin" is an origin.'],
      'negative age' => [[], ['--max-age-hours' => '-1'], 'VORTEX_FILES_PULL_MAX_AGE_HOURS must be 0 or more, but it is "-1".'],
      'origin without an address' => [$url, [], 'VORTEX_FILES_ORIGIN_URL_ADDRESS is required'],
      'origin without HTTPS' => [$url + ['VORTEX_FILES_ORIGIN_URL_ADDRESS' => 'http://example.com/a'], [], 'VORTEX_FILES_ORIGIN_URL_ADDRESS must begin with "https://".'],
    ];
  }

  public function testProduction(): void {
    self::envSetMultiple(self::PRODUCTION + ['VORTEX_DB_DIR' => './.data']);
    $this->createSite();

    // Without a name, nothing approves it.
    $this->respondWithList();
    $tester = $this->pull([], TRUE);
    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('--from', $tester->getErrorOutput());

    $refusal = 'A person has to approve this by typing "prod" in a terminal, and without --yes.';

    foreach ([[[], FALSE], [['--yes' => TRUE], TRUE]] as [$options, $has_terminal]) {
      $this->respondWithList();
      $tester = $this->pull(['--from' => 'depot'] + $options, $has_terminal);
      $this->assertSame(1, $tester->getStatusCode());
      $this->assertStringContainsString($refusal, $tester->getErrorOutput());
      $this->assertStringContainsString("REPLACES PRODUCTION'S FILES", $tester->getDisplay());
    }

    $this->respondWithList();
    $this->promptyInput('main' . self::KEY_ENTER);
    $this->assertSame(1, $this->pull(['--from' => 'depot'], TRUE)->getStatusCode());
    $this->promptyTearDown();
    $this->assertStringEqualsFile(self::FILES . '/a.txt', 'mine');

    $this->respondWithDepot();
    $this->promptyInput('prod' . self::KEY_ENTER);
    $tester = $this->pull(['--from' => 'depot'], TRUE);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile(self::FILES . '/a.txt', 'theirs');
    $this->assertStringEqualsFile(self::FILES . '/only-here.txt', 'mine');
  }

  public function testProductionWithoutFiles(): void {
    self::envSetMultiple(self::PRODUCTION + ['VORTEX_DB_DIR' => './' . self::FILES . '/private/copies']);
    // Files that are never touched do not count.
    $this->createFile(self::FILES . '/css/a.css', 'mine');
    $this->createFile(self::FILES . '/private/copies/db.sql', 'mine');
    $this->respondWithDepot();

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile(self::FILES . '/a.txt', 'theirs');
  }

  #[DataProvider('dataProviderStaleCopy')]
  public function testStaleCopy(int $age, array $variables, bool $is_stale): void {
    self::envSetMultiple($variables);
    $this->respondWithList([(string) new Copy(Dataset::Files, 'prod', TRUE, new \DateTimeImmutable('@' . (time() - $age)), 'tar.gz')]);
    $this->respond(['a.txt' => 'theirs']);

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($is_stale, str_contains($tester->getDisplay(), 'Warning (copy-stale)'), $tester->getDisplay());
  }

  public static function dataProviderStaleCopy(): array {
    return [
      'older than 2 days' => [3 * 86400 + 60, [], TRUE],
      'younger than 2 days' => [2 * 86400 - 60, [], FALSE],
      'ignored' => [3 * 86400 + 60, ['VORTEX_CHECK_IGNORE' => 'copy-stale'], FALSE],
    ];
  }

  #[DataProvider('dataProviderUnclearProduction')]
  public function testUnclearProduction(string $name, bool $is_unclear): void {
    self::envSetMultiple(self::PRODUCTION + ['VORTEX_ENVIRONMENT_PROD' => $name]);
    $this->respondWithDepot();

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($is_unclear, str_contains($tester->getDisplay(), 'Warning (production-unclear)'), $tester->getDisplay());
  }

  public static function dataProviderUnclearProduction(): array {
    return [
      'other name' => ['live', TRUE],
      'same name' => ['main', FALSE],
    ];
  }

  public function testDryRun(): void {
    $this->respondWithList();

    $tester = $this->pull(['--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/Copy +' . preg_quote(self::NEW, '/') . '/', $tester->getDisplay());
    $this->assertMatchesRegularExpression('#Add and replace files in \S+/web/sites/default/files with those from depot \(s3\)#', $tester->getDisplay());
    $this->assertDirectoryDoesNotExist(self::FILES);
    $this->assertDirectoryDoesNotExist('.data');
  }

  public function testFtp(): void {
    mkdir('ftp');
    file_put_contents('ftp/' . self::NEW, gzencode(self::createTar(['a.txt' => 'theirs'])));
    $port = (string) self::findFreePort();
    $server = self::startFtpServer('127.0.0.1:' . $port, self::$tmp . '/ftp');
    self::envSetMultiple([
      'VORTEX_FILES_DEPOT' => 'ftp',
      'VORTEX_FILES_DEPOT_FTP_HOST' => '127.0.0.1',
      'VORTEX_FILES_DEPOT_FTP_PORT' => $port,
      'VORTEX_FILES_DEPOT_FTP_USER' => 'user',
      'VORTEX_FILES_DEPOT_FTP_PASS' => 'pass',
      'VORTEX_FILES_DEPOT_FTP_TLS' => '0',
    ]);

    try {
      $tester = $this->pull();
    }
    finally {
      $server->stop(0);
    }

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile(self::FILES . '/a.txt', 'theirs');
  }

  #[DataProvider('dataProviderOriginUrl')]
  public function testOriginUrl(array $options, bool $is_zip, string $expected): void {
    $this->useOrigin('url', ['ADDRESS' => 'https://user:HIDDEN@example.com/a?token=HIDDEN', 'UNZIP_PASSWORD' => $is_zip ? 'pass' : '']);
    $this->createSanitizer();
    $this->http->responses[] = new HttpResponse(200, $is_zip ? $this->createZip(['a.txt' => 'real'], 'pass') : (string) gzencode(self::createTar(['a.txt' => 'real', 'css/a.css' => 'real'])));

    $tester = $this->pull($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile(self::FILES . '/a.txt', $expected);
    $this->assertDirectoryDoesNotExist(self::FILES . '/css');
    $this->assertStringNotContainsString('HIDDEN', $tester->getDisplay());
    $this->assertStringContainsString('with those from origin (url)', $tester->getDisplay());
    $this->assertSame($expected === 'real', !file_exists('sanitizer.log'));
    $this->assertSame([], glob('.data/.files-*'), 'The real files are removed.');
  }

  public static function dataProviderOriginUrl(): array {
    return [
      'sanitized' => [[], FALSE, 'sanitized'],
      'raw' => [['--raw' => TRUE], FALSE, 'real'],
      'zip with a password' => [[], TRUE, 'sanitized'],
      'raw zip' => [['--raw' => TRUE], TRUE, 'real'],
    ];
  }

  public function testSanitizerFails(): void {
    $this->useOrigin('url', ['ADDRESS' => 'https://example.com/a']);
    $this->createSanitizer(2);
    $this->respond(['a.txt' => 'real']);

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('sanitizer failed with exit code 2. The files of the site were not changed.', $tester->getErrorOutput());
    $this->assertDirectoryDoesNotExist(self::FILES);
    $this->assertSame([], glob('.data/.files-*'), 'The real files are removed.');
  }

  public function testOriginUrlFails(): void {
    $this->useOrigin('url', ['ADDRESS' => 'https://example.com/HIDDEN']);
    $this->http->responses[] = new HttpResponse(404, 'Missing');

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The download from VORTEX_FILES_ORIGIN_URL_ADDRESS failed: HTTP status 404', $tester->getErrorOutput());
    $this->assertStringNotContainsString('HIDDEN', $tester->getErrorOutput() . $tester->getDisplay());
  }

  #[DataProvider('dataProviderOriginS3')]
  public function testOriginS3(string $file, array $options, string $expected): void {
    $this->useOrigin('s3', ['BUCKET' => 'client', 'REGION' => 'my-region', 'KEY' => 'my-key', 'SECRET' => 'SECRET', 'FILE' => $file]);
    $this->respond(['a.txt' => 'real']);

    $tester = $this->pull(['--raw' => TRUE] + $options);

    $this->assertSame($expected === '' ? 0 : 1, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame($expected === '', file_exists(self::FILES . '/a.txt'));
  }

  public static function dataProviderOriginS3(): array {
    return [
      'any name' => ['exports/client.tar.gz', [], ''],
      'any name has no age' => ['exports/client.tar.gz', ['--max-age-hours' => '1'], ''],
      'name of a copy that is too old' => ['files.origin.raw.20201225-020000.tar.gz', ['--max-age-hours' => '1'], 'is older than 1 hours'],
    ];
  }

  #[DataProvider('dataProviderOriginSite')]
  public function testOriginSite(string $provider, array $settings, string $expected_address, string $expected_dir): void {
    $this->createFile('remote/a.txt', 'real');
    $this->useOrigin($provider, $settings + ['SSH_FILE' => '']);
    $this->createFakeCli('bin/acli', [['uuid' => '6e6d2a0b-0c0f-4f4e-9a4e-1f2a3b4c5d6e', 'name' => 'Client', 'hosting' => ['id' => 'prod:client']]], [['id' => 'id-prod', 'name' => 'prod', 'vcs' => ['path' => 'main'], 'ssh_url' => 'client.prod@client.ssh.prod.acquia-sites.com']]);
    $this->createSanitizer();
    $this->createSsh(self::createTar(['./a.txt' => 'real', './css/a.css' => 'real']));

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile(self::FILES . '/a.txt', 'sanitized');
    $call = (string) file_get_contents('ssh.log');
    $this->assertStringContainsString($expected_address . ' cd ' . escapeshellarg($expected_dir) . ' && printf ', $call);
    $this->assertStringContainsString("tar -czf - --exclude='./css' --exclude='./js' --exclude='./php' --exclude='./styles' --exclude='./private/copies' .", $call);
  }

  public static function dataProviderOriginSite(): array {
    return [
      'Lagoon' => ['lagoon', ['PROJECT' => 'client', 'ENVIRONMENT' => 'release/1'], '-p 32222 client-release-1@ssh.lagoon.amazeeio.cloud', '/app/web/sites/default/files'],
      'Acquia' => ['acquia', ['KEY' => 'my-key', 'SECRET' => 'SECRET', 'APP_NAME' => 'client', 'ENVIRONMENT' => 'prod', 'REMOTE_DIR' => '/mnt/files/client.prod/files'], 'client.prod@client.ssh.prod.acquia-sites.com', '/mnt/files/client.prod/files'],
    ];
  }

  public function testPatternInOriginSite(): void {
    $this->useOrigin('lagoon', ['PROJECT' => 'client', 'ENVIRONMENT' => 'main', 'SSH_FILE' => '']);
    $this->createSsh(self::createTar(['./images/a.jpg' => 'real', './images/archive/b.jpg' => 'real']));

    $tester = $this->pull(['--raw' => TRUE, '--exclude' => 'css,images/*.jpg']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertFileDoesNotExist(self::FILES . '/images/a.jpg');
    $this->assertFileExists(self::FILES . '/images/archive/b.jpg');
    $this->assertStringContainsString("tar -czf - --exclude='./css' --exclude='./private/copies' .", (string) file_get_contents('ssh.log'));
  }

  public function testOriginSiteThatFails(): void {
    $this->useOrigin('lagoon', ['PROJECT' => 'client', 'ENVIRONMENT' => 'main', 'SSH_FILE' => '']);
    $this->createSsh(self::createTar(['a.txt' => 'real']), 2);

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The command failed in "main" with exit code 2.', $tester->getErrorOutput());
    $this->assertDirectoryDoesNotExist(self::FILES);
  }

  public function testOriginWithoutEnvironment(): void {
    $this->useOrigin('acquia', ['KEY' => 'my-key', 'SECRET' => 'SECRET', 'APP_NAME' => 'client', 'ENVIRONMENT' => 'other', 'REMOTE_DIR' => '/files', 'SSH_FILE' => '']);
    $this->createFakeCli('bin/acli', [['uuid' => '6e6d2a0b-0c0f-4f4e-9a4e-1f2a3b4c5d6e', 'name' => 'Client', 'hosting' => ['id' => 'prod:client']]], [['id' => 'id-prod', 'name' => 'prod', 'vcs' => ['path' => 'main'], 'ssh_url' => 'a@b']]);

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The Acquia application has no environment "other". Change VORTEX_FILES_ORIGIN_ACQUIA_ENVIRONMENT.', $tester->getErrorOutput());
  }

  public function testExecutableFilesAreLeftOut(): void {
    $this->createFile(self::FILES . '/.htaccess', 'mine');
    $this->respondWithList();
    $this->respond(['.htaccess' => 'theirs', 'a.php' => 'theirs', 'a.txt' => 'theirs']);

    $tester = $this->pull(['--exclude' => '']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile(self::FILES . '/.htaccess', 'mine');
    $this->assertFileDoesNotExist(self::FILES . '/a.php');
    $this->assertStringContainsString('such as .htaccess and .php: 2.', $tester->getDisplay());
  }

  public function testLinksAreLeftOut(): void {
    $this->respondWithList();
    $this->http->responses[] = new HttpResponse(200, self::createEntry('link', '', '2') . self::createTar(['a.txt' => 'A']));

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Links left out: 1.', $tester->getDisplay());
  }

  public function testFilesDirectoryThatCannotBeCreated(): void {
    $this->createFile('web', 'a file');
    $this->respondWithDepot();

    $tester = $this->pull();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Unable to create the directory', $tester->getErrorOutput());
  }

  public function testHelp(): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => 'pull files'])->getDisplay();

    foreach (['--from', '--sanitized', '--raw', '--new', '--max-age-hours', '--exclude', 'VORTEX_FILES_PULL_FROM', 'VORTEX_FILES_PULL_EXCLUDE', 'css,js,php,styles'] as $expected) {
      $this->assertStringContainsString($expected, $help);
    }

    $list = $this->runCommand(['command' => 'list'])->getDisplay();
    $this->assertStringContainsString('pull files', $list);
    $this->assertStringNotContainsString('pull files depot', $list);
    $this->assertStringNotContainsString('serve files', $list);
  }

  /**
   * Runs the command.
   *
   * @param array<string, mixed> $options
   *   The options.
   * @param bool $has_terminal
   *   Whether a person can answer.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function pull(array $options = [], bool $has_terminal = FALSE): ApplicationTester {
    $command = new class($this->http, $has_terminal) extends PullFilesCommand {

      public function __construct(RecordingHttpClient $http, protected bool $hasTerminal) {
        parent::__construct($http);
        $this->setName('pull files');
      }

      protected function hasTerminal(): bool {
        return $this->hasTerminal;
      }

    };

    return $this->runCommand(['command' => 'pull files'] + $options, $command);
  }

  /**
   * Creates the files of the site.
   */
  protected function createSite(): void {
    foreach (['a.txt', 'only-here.txt', 'css/a.css', 'private/copies/db.sql'] as $path) {
      $this->createFile(self::FILES . '/' . $path, 'mine');
    }
  }

  /**
   * Creates a file and its directory.
   *
   * @param string $path
   *   The path.
   * @param string $content
   *   The content.
   */
  protected function createFile(string $path, string $content): void {
    if (!is_dir(dirname($path))) {
      mkdir(dirname($path), 0755, TRUE);
    }

    file_put_contents($path, $content);
  }

  /**
   * Sets an origin and makes it the usual place.
   *
   * @param string $provider
   *   The provider.
   * @param array<string, string> $settings
   *   The settings of the provider.
   */
  protected function useOrigin(string $provider, array $settings): void {
    self::envSetMultiple(['VORTEX_FILES_PULL_FROM' => 'origin', 'VORTEX_FILES_ORIGIN' => $provider]);

    foreach ($settings as $name => $value) {
      self::envSet(sprintf('VORTEX_FILES_ORIGIN_%s_%s', strtoupper($provider), $name), $value);
    }
  }

  /**
   * Prepares the list of the depot.
   *
   * @param list<string> $names
   *   The names in the depot.
   */
  protected function respondWithList(array $names = self::NAMES): void {
    $this->http->responses = [new HttpResponse(200, S3ClientTest::createList($names))];
  }

  /**
   * Prepares an archive.
   *
   * @param array<string, string> $files
   *   Contents keyed by path.
   */
  protected function respond(array $files): void {
    $this->http->responses[] = new HttpResponse(200, (string) gzencode(self::createTar($files)));
  }

  /**
   * Prepares the list of the depot and its archive.
   */
  protected function respondWithDepot(): void {
    $this->respondWithList();
    $this->respond(['a.txt' => 'theirs', 'css/a.css' => 'theirs', 'media/b.txt' => 'B', 'private/c.txt' => 'C', 'private/copies/db.sql' => 'theirs']);
    $this->http->requests = [];
  }

  /**
   * Creates a zip archive.
   *
   * @param array<string, string> $files
   *   Contents keyed by path.
   * @param string $password
   *   The password.
   *
   * @return string
   *   The archive.
   */
  protected function createZip(array $files, string $password): string {
    $archive = new \ZipArchive();
    $archive->open('a.zip', \ZipArchive::CREATE);

    foreach ($files as $name => $content) {
      $archive->addFromString($name, $content);
      $archive->setEncryptionName($name, \ZipArchive::EM_AES_256, $password);
    }

    $archive->close();

    return (string) file_get_contents('a.zip');
  }

  /**
   * Creates a 'sanitizer' that replaces 'a.txt' in a directory.
   *
   * @param int $exit_code
   *   Its exit code.
   */
  protected function createSanitizer(int $exit_code = 0): void {
    $code = 'if (array_slice($argv, 1, 4) !== ["export", "files", "--profile=site", "--in-place"]) { exit(9); } touch("sanitizer.log"); file_put_contents($argv[5] . "/a.txt", "sanitized"); exit(%d);';
    $this->createFile('bin/sanitizer', sprintf("#!%s\n<?php\n%s\n", PHP_BINARY, sprintf($code, $exit_code)));
    chmod('bin/sanitizer', 0755);
  }

  /**
   * Creates an SSH client that sends an archive.
   *
   * @param string $archive
   *   The archive, not compressed.
   * @param int $exit_code
   *   Its exit code.
   */
  protected function createSsh(string $archive, int $exit_code = 0): void {
    file_put_contents('archive', gzencode($archive));
    $code = <<<'PHP'
    if ($argv[1] === "-Q") {
      echo "mlkem768x25519-sha256\n";
      exit(0);
    }
    file_put_contents("ssh.log", implode(" ", $argv));
    preg_match("/printf '[^']*' '([^']*)'/", $argv[count($argv) - 1], $matches);
    echo "Welcome\n" . $matches[1] . "\n" . file_get_contents("archive") . "Bye\n";
    exit(%d);
    PHP;
    $this->createFile('bin/ssh', sprintf("#!%s\n<?php\n%s\n", PHP_BINARY, sprintf($code, $exit_code)));
    chmod('bin/ssh', 0755);
    $this->createFile('bin/ssh-keygen', sprintf("#!%s\n<?php\necho \"found\\n\";\n", PHP_BINARY));
    chmod('bin/ssh-keygen', 0755);
  }

}
