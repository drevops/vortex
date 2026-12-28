<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Command\FilesSanitizerTrait;
use DrevOps\VortexTooling\Command\PullFilesCommand;
use DrevOps\VortexTooling\Command\PushCommand;
use DrevOps\VortexTooling\Command\PushFilesCommand;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Files\TarReader;
use DrevOps\VortexTooling\S3Client;
use DrevOps\VortexTooling\Storage\FtpStorage;
use DrevOps\VortexTooling\Storage\S3Storage;
use DrevOps\VortexTooling\Tests\Fixtures\BucketHttpClient;
use DrevOps\VortexTooling\Tests\Traits\ArchiveTrait;
use DrevOps\VortexTooling\Tests\Traits\FilesTrait;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex push files'.
 */
#[CoversClass(FtpStorage::class)]
#[CoversClass(PushCommand::class)]
#[CoversClass(PushFilesCommand::class)]
#[CoversClass(S3Storage::class)]
#[CoversTrait(FilesSanitizerTrait::class)]
#[Group('cli')]
class PushFilesCommandTest extends CommandTestCase {

  use ArchiveTrait;
  use FilesTrait;
  use LocalServerTrait;

  const ENV = [
    'COLUMNS' => '1000',
    'VORTEX_FILES_DEPOT' => 's3',
    'VORTEX_FILES_DEPOT_S3_BUCKET' => 'first',
    'VORTEX_FILES_DEPOT_S3_REGION' => 'my-region',
    'VORTEX_FILES_DEPOT_S3_PREFIX' => 'files/',
    'VORTEX_FILES_DEPOT_S3_KEY' => 'my-key',
    'VORTEX_FILES_DEPOT_S3_SECRET' => 'SECRET',
  ];

  const SECOND = [
    'VORTEX_FILES_DEPOT2' => 's3',
    'VORTEX_FILES_DEPOT2_S3_BUCKET' => 'second',
    'VORTEX_FILES_DEPOT2_S3_REGION' => 'my-region',
    'VORTEX_FILES_DEPOT2_S3_KEY' => 'my-key',
    'VORTEX_FILES_DEPOT2_S3_SECRET' => 'SECRET',
  ];

  const URL = 'https://first.s3.my-region.amazonaws.com/files/';

  const FILES = 'web/sites/default/files';

  const EXPORT = 'files.prod.sanitized.20261225-020000';

  /**
   * The HTTP client.
   */
  protected BucketHttpClient $http;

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
    self::envSetMultiple(self::ENV);
    $this->http = new BucketHttpClient();
    $this->createFilesSanitizer();
    $this->createFiles(self::FILES, ['a.txt', '.htaccess', 'css/a.css', 'styles/large/a.jpg', 'private/b.txt', 'private/copies/db.sql']);
  }

  protected function tearDown(): void {
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderPush')]
  public function testPush(array $variables, array $options, string $expected_name, array $expected_files): void {
    self::envSetMultiple($variables);
    $before = $this->readFiles('web');

    $tester = $this->push($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertCount(1, $this->http->objects);
    $this->assertMatchesRegularExpression('#^' . preg_quote(self::URL, '#') . $expected_name . '$#D', (string) array_key_first($this->http->objects));
    $this->assertSame($expected_files, $this->readArchive((string) reset($this->http->objects)));
    $this->assertSame($before, $this->readFiles('web'));
    $this->assertDirectoryDoesNotExist('.data');
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay());
  }

  public static function dataProviderPush(): array {
    $sanitized = ['.htaccess' => 'real', 'a.txt' => 'sanitized a.txt', 'private/b.txt' => 'sanitized private/b.txt'];
    $raw = ['.htaccess' => 'real', 'a.txt' => 'real', 'private/b.txt' => 'real'];
    $time = '\d{8}-\d{6}\.tar\.gz';

    return [
      'default' => [[], [], 'files\.local\.sanitized\.' . $time, $sanitized],
      'raw' => [[], ['--raw' => TRUE], 'files\.local\.raw\.' . $time, $raw],
      'raw as a variable' => [['VORTEX_FILES_PUSH_SANITIZE' => '0'], [], 'files\.local\.raw\.' . $time, $raw],
      'sanitized as an option' => [['VORTEX_FILES_PUSH_SANITIZE' => '0'], ['--sanitized' => TRUE], 'files\.local\.sanitized\.' . $time, $sanitized],
      'Production' => [['AH_SITE_ENVIRONMENT' => 'prod', 'VORTEX_DB_DIR' => './' . self::FILES . '/private/copies'], [], 'files\.prod\.sanitized\.' . $time, $sanitized],
    ];
  }

  #[DataProvider('dataProviderRawDepot')]
  public function testRawDepot(array $variables, array $options, bool $is_warned): void {
    self::envSetMultiple($variables);

    $tester = $this->push($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($is_warned, preg_match('/Warning \(depot-raw\) +Real data can be sent to files depot \(s3\), which developers read\..+VORTEX_FILES_PUSH_SANITIZE to 1/', $tester->getDisplay()) === 1, $tester->getDisplay());
  }

  public static function dataProviderRawDepot(): array {
    $read = ['VORTEX_FILES_PULL_FROM' => 'depot'];

    return [
      'raw to the depot that is read' => [$read, ['--raw' => TRUE], TRUE],
      'raw to a depot that nobody reads' => [['VORTEX_FILES_PULL_FROM' => 'prod'], ['--raw' => TRUE], FALSE],
      'sanitized' => [$read, [], FALSE],
    ];
  }

  public function testReportOfSanitizerIsPrinted(): void {
    $this->assertStringContainsString('report of sanitizer', $this->push()->getDisplay());
  }

  #[DataProvider('dataProviderDepots')]
  public function testDepots(array $options, array $expected): void {
    self::envSetMultiple(self::SECOND);

    $tester = $this->push($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected, array_map(static fn(string $url): string => explode('.', (string) parse_url($url, PHP_URL_HOST))[0], array_keys($this->http->objects)));
    $this->assertCount(1, array_unique(array_map(basename(...), array_keys($this->http->objects))), 'Every depot has the same name.');
  }

  public static function dataProviderDepots(): array {
    return [
      'every depot' => [[], ['first', 'second']],
      '1 depot' => [['--to' => ['depot2']], ['second']],
    ];
  }

  #[DataProvider('dataProviderNothingIsSaved')]
  public function testNothingIsSaved(array $options): void {
    // The archive is larger than 1 part of an upload.
    file_put_contents(self::FILES . '/large.bin', random_bytes(S3Client::PART_SIZE + 5000000));
    $before = $this->measure();
    $sizes = [];
    $this->http->onRequest = function () use (&$sizes): void {
      $sizes[] = $this->measure();
    };

    // The stand-in replaces a file with a short text.
    $tester = $this->push($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertGreaterThanOrEqual(isset($options['--raw']) ? 4 : 1, count($sizes));
    $this->assertLessThan($before + 100000, max([0, ...$sizes]));
    $this->assertSame([], $this->http->uploads);
  }

  public static function dataProviderNothingIsSaved(): array {
    return ['sanitized' => [[]], 'raw' => [['--raw' => TRUE]]];
  }

  #[DataProvider('dataProviderFailedSanitizer')]
  public function testFailedSanitizer(int $exit_code, int $cut, string $expected): void {
    $this->createFilesSanitizer('bin/sanitizer', $exit_code, $cut);
    $this->http->objects[self::URL . 'files.prod.sanitized.20200101-020000.tar.gz'] = 'data';
    $this->http->objects[self::URL . 'files.prod.sanitized.20200102-020000.tar.gz'] = 'data';
    $before = $this->http->objects;

    $tester = $this->push();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame($before, $this->http->objects, 'Nothing is sent or removed.');
  }

  public static function dataProviderFailedSanitizer(): array {
    return [
      'fails' => [2, 0, 'sanitizer failed with exit code 2.'],
      'stops early' => [0, 512, 'The archive of sanitizer is not complete.'],
    ];
  }

  #[DataProvider('dataProviderDirectory')]
  public function testDirectory(string $dir, array $options, string $expected_name): void {
    // Everything in an exported directory is sent, whatever its name.
    $this->createFiles($dir, ['a.txt', 'css/a.css', 'private/b.txt'], 'exported');

    $tester = $this->push($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame([self::URL . $expected_name], array_keys($this->http->objects));
    $this->assertSame(['a.txt' => 'exported', 'css/a.css' => 'exported', 'private/b.txt' => 'exported'], $this->readArchive((string) reset($this->http->objects)));
    $this->assertSame([], $this->getSanitizerCalls());
  }

  public static function dataProviderDirectory(): array {
    return [
      'name' => ['.data/' . self::EXPORT, ['directory' => self::EXPORT], self::EXPORT . '.tar.gz'],
      'path' => ['other/' . self::EXPORT, ['directory' => './other/' . self::EXPORT . '/'], self::EXPORT . '.tar.gz'],
      'other name' => ['other', ['directory' => './other', '--raw' => TRUE], 'other.tar.gz'],
      'path that only ends with a slash' => ['other', ['directory' => 'other/', '--raw' => TRUE], 'other.tar.gz'],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $variables, array $dirs, array $options, string $expected): void {
    self::envSetMultiple($variables);

    foreach ($dirs as $dir) {
      $this->createFiles('.data/' . $dir, ['a.txt']);
    }

    $tester = $this->push($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] ' . $expected, $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderRefused(): array {
    $raw = 'files.prod.raw.20261225-020000';

    return [
      'no files' => [['VORTEX_FILES_DIR' => './missing'], [], [], 'The site has no files to send.'],
      'raw directory' => [[], [$raw], ['directory' => $raw], './.data/' . $raw . ' counts as real data, because its name does not say that it is sanitized. Use --raw to send real data.'],
      'other name counts as raw' => [[], ['other'], ['directory' => 'other'], './.data/other counts as real data'],
      'sanitized directory for raw' => [[], [self::EXPORT], ['directory' => self::EXPORT, '--raw' => TRUE], './.data/' . self::EXPORT . ' is sanitized, but a raw copy was asked for.'],
      'missing' => [[], [], ['directory' => self::EXPORT], './.data/' . self::EXPORT . ' does not exist.'],
      'file' => [[], [], ['directory' => './bin/sanitizer'], './bin/sanitizer is not a directory.'],
      'empty name' => [[], [], ['directory' => '/'], 'The name of the directory is empty.'],
      'other dataset' => [[], ['files2.origin.sanitized.20261225-020000'], ['directory' => 'files2.origin.sanitized.20261225-020000'], './.data/files2.origin.sanitized.20261225-020000 is a copy of "files2", not of "files".'],
      'no depot' => [['VORTEX_FILES_DEPOT' => ''], [], [], 'There is no depot to send to. Set VORTEX_FILES_DEPOT to ftp or s3.'],
      'empty list' => [['VORTEX_FILES_PUSH_TO' => ''], [], [], 'VORTEX_FILES_PUSH_TO is empty, so there is no depot to send to.'],
      'no keys' => [['VORTEX_FILES_DEPOT_S3_KEY' => ''], [], [], 'VORTEX_FILES_DEPOT_S3_KEY is required, but it is empty in shell.'],
      'registry' => [['VORTEX_FILES_DEPOT' => 'registry'], [], [], 'VORTEX_FILES_DEPOT is "registry" (shell), but a registry only holds databases.'],
    ];
  }

  #[DataProvider('dataProviderRemoveOldArchives')]
  public function testRemoveOldArchives(?string $days, array $expected_left): void {
    if ($days !== NULL) {
      self::envSet('VORTEX_FILES_DEPOT_KEEP_DAYS', $days);
    }

    $names = [];

    foreach (['recent' => [TRUE, 2], 'old' => [TRUE, 5], 'older' => [TRUE, 9], 'newest-raw' => [FALSE, 6], 'old-raw' => [FALSE, 8]] as $from => [$is_sanitized, $age]) {
      $names[$from] = (string) new Copy(Dataset::Files, $from, $is_sanitized, new \DateTimeImmutable('@' . (time() - $age * 86400)), 'tar.gz');
    }

    $names['other'] = 'client.tar.gz';
    $names['database'] = 'db.prod.sanitized.20200101-020000.sql';
    $names['files2'] = 'files2.origin.sanitized.20200101-020000.tar.gz';

    foreach ($names as $name) {
      $this->http->objects[self::URL . $name] = 'data';
    }

    $tester = $this->push();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $left = array_filter($names, fn(string $name): bool => isset($this->http->objects[self::URL . $name]));
    $this->assertSame([...$expected_left, 'other', 'database', 'files2'], array_keys($left));
    $this->assertSame(count($names) - count($left), substr_count($tester->getDisplay(), 'Removed files.'));
  }

  public static function dataProviderRemoveOldArchives(): array {
    return [
      'default' => [NULL, ['recent', 'newest-raw']],
      'longer' => ['6', ['recent', 'old', 'newest-raw']],
      '0 days' => ['0', ['newest-raw']],
      'never' => ['', ['recent', 'old', 'older', 'newest-raw', 'old-raw']],
    ];
  }

  public function testPullOnAnotherMachine(): void {
    $this->assertSame(0, $this->push()->getStatusCode());
    $this->assertPulled();
  }

  public function testFtp(): void {
    mkdir('ftp');
    $port = (string) self::findFreePort();
    $server = self::startFtpServer('127.0.0.1:' . $port, self::$tmp . '/ftp');
    self::envSetMultiple([
      'VORTEX_FILES_DEPOT' => 'ftp',
      'VORTEX_FILES_DEPOT_FTP_HOST' => '127.0.0.1',
      'VORTEX_FILES_DEPOT_FTP_PORT' => $port,
      'VORTEX_FILES_DEPOT_FTP_USER' => 'user',
      'VORTEX_FILES_DEPOT_FTP_PASS' => 'pass',
      'VORTEX_FILES_DEPOT_FTP_DIR' => 'my/files',
      'VORTEX_FILES_DEPOT_FTP_TLS' => '0',
    ]);

    try {
      $tester = $this->push();
      $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
      $this->assertCount(1, glob('ftp/my/files/files.local.sanitized.*.tar.gz') ?: []);
      $this->assertPulled();

      $before = $this->readFiles('ftp');
      $this->createFilesSanitizer('bin/sanitizer', 2);
      $tester = $this->push();
      $this->assertSame(1, $tester->getStatusCode());
      $this->assertStringContainsString('sanitizer failed with exit code 2.', $tester->getErrorOutput());
      $this->assertSame($before, $this->readFiles('ftp'), 'No part of an archive is left.');
    }
    finally {
      $server->stop(0);
    }
  }

  public function testLinksAreLeftOut(): void {
    symlink('a.txt', self::FILES . '/link.txt');

    $tester = $this->push(['--raw' => TRUE]);

    $this->assertStringContainsString('Links left out: 1.', $tester->getDisplay());
    $this->assertArrayNotHasKey('link.txt', $this->readArchive((string) reset($this->http->objects)));
  }

  public function testDryRun(): void {
    $tester = $this->push(['--dry-run' => TRUE]);
    $display = (string) preg_replace('/ +/', ' ', $tester->getDisplay());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());

    foreach (['Command vortex push files', 'Data sanitized', '/' . self::FILES, 'To depot (s3)', 'upload-to-depot Send files.local.sanitized.', 'Remove copies older than 3 days from depot (s3), but not the newest ones', 'The approval level is "confirm".'] as $expected) {
      $this->assertStringContainsString($expected, $display);
    }

    $this->assertSame([], $this->http->requests);
    $this->assertSame([], $this->getSanitizerCalls());
  }

  #[DataProvider('dataProviderScriptReplacesUpload')]
  public function testScriptReplacesUpload(bool $is_uploaded, int $expected_code, string $expected): void {
    $this->createFiles('.data/' . self::EXPORT, ['a.txt']);
    $this->createDirectoryStructure('scripts/vortex/push-files', ['upload-to-depot.sh' => 'echo "$VORTEX_STEP_DEPOT gets $VORTEX_STEP_COPY from $VORTEX_STEP_DIR"']);

    if ($is_uploaded) {
      $this->http->objects[self::URL . self::EXPORT . '.tar.gz'] = 'data';
    }

    $tester = $this->push(['directory' => self::EXPORT]);
    $output = $tester->getDisplay() . $tester->getErrorOutput();

    $this->assertSame($expected_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsString('depot gets ' . self::EXPORT . '.tar.gz from ./.data/' . self::EXPORT, $output);
    $this->assertStringContainsString($expected, $output);
  }

  public static function dataProviderScriptReplacesUpload(): array {
    return [
      'sends the archive' => [TRUE, 0, '[ OK ] upload-to-depot'],
      'sends nothing' => [FALSE, 1, 'broke its contract'],
    ];
  }

  public function testHelp(): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => 'push files'])->getDisplay();

    foreach (['directory', '--to', '--sanitized', '--raw', 'VORTEX_FILES_PUSH_TO', 'VORTEX_FILES_PUSH_SANITIZE', 'VORTEX_FILES_DIR', 'VORTEX_SANITIZER_VERSION'] as $expected) {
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
    return $this->runCommand(['command' => 'push files'] + $options, new PushFilesCommand($this->http));
  }

  /**
   * Pulls the files into another project, and checks that they are sanitized.
   */
  protected function assertPulled(): void {
    mkdir('other');
    chdir('other');
    $tester = $this->runCommand(['command' => 'pull files', '--from' => 'depot'], new PullFilesCommand($this->http));
    chdir('..');

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['a.txt' => 'sanitized a.txt', 'private/b.txt' => 'sanitized private/b.txt'], $this->readFiles('other/' . self::FILES));
  }

  /**
   * Reads the files of an archive.
   *
   * @param string $data
   *   The archive.
   *
   * @return array<string, string>
   *   Contents keyed by path, in the order of the paths.
   */
  protected function readArchive(string $data): array {
    file_put_contents('archive', $data);
    $files = self::readSource(new TarReader('archive'));
    ksort($files);
    unlink('archive');

    return $files;
  }

  /**
   * Counts the bytes of every file in the test's directory.
   *
   * @return int
   *   The bytes.
   */
  protected function measure(): int {
    clearstatcache();
    $bytes = 0;

    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::$tmp, \FilesystemIterator::SKIP_DOTS)) as $file) {
      $bytes += $file instanceof \SplFileInfo && !$file->isLink() ? $file->getSize() : 0;
    }

    return $bytes;
  }

}
