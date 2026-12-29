<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Command\ExportDb2Command;
use DrevOps\VortexTooling\Command\ExportFiles2Command;
use DrevOps\VortexTooling\Command\ImportDb2Command;
use DrevOps\VortexTooling\Command\MigrationConnectionTrait;
use DrevOps\VortexTooling\Command\PullDb2Command;
use DrevOps\VortexTooling\Command\PullFiles2Command;
use DrevOps\VortexTooling\Command\PushDb2Command;
use DrevOps\VortexTooling\Command\PushFiles2Command;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\BucketHttpClient;
use DrevOps\VortexTooling\Tests\Fixtures\Command\InstantPullDbOriginFileCommand;
use DrevOps\VortexTooling\Tests\Fixtures\Command\InstantPullDbOriginImageCommand;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Tests\Traits\ArchiveTrait;
use DrevOps\VortexTooling\Tests\Traits\FilesTrait;
use DrevOps\VortexTooling\Tests\Traits\SiteDatabaseTrait;
use DrevOps\VortexTooling\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests the commands for the data that a migration reads.
 */
#[CoversClass(Dataset::class)]
#[CoversClass(ExportDb2Command::class)]
#[CoversClass(ExportFiles2Command::class)]
#[CoversClass(FilesLayout::class)]
#[CoversClass(ImportDb2Command::class)]
#[CoversClass(PullDb2Command::class)]
#[CoversClass(PullFiles2Command::class)]
#[CoversClass(PushDb2Command::class)]
#[CoversClass(PushFiles2Command::class)]
#[CoversTrait(MigrationConnectionTrait::class)]
#[Group('cli')]
class MigrationDataTest extends CommandTestCase {

  use ArchiveTrait;
  use FilesTrait;
  use SiteDatabaseTrait;

  const SITE = ['tables' => ['site'], 'copy' => NULL];

  const DUMP = "CREATE TABLE old (id INT);\n" . CopyWriter::LAST_LINE . "2026-12-26 09:00:00\n";

  const SANITIZED = 'db2.origin.sanitized.20261225-020000.sql';

  const RAW = 'db2.origin.raw.20261225-020000.sql';

  const CONNECTION = ['driver' => 'mysql', 'database' => 'drupal', 'username' => 'drupal', 'password' => 'SEC RET', 'host' => 'database2', 'port' => '3306', 'prefix' => ''];

  const ORIGIN = ['VORTEX_DB2_PULL_FROM' => 'origin', 'VORTEX_DB2_ORIGIN' => 'url', 'VORTEX_DB2_ORIGIN_URL_ADDRESS' => 'https://example.com/old.sql'];

  const DEPOT = [
    'VORTEX_DB2_DEPOT' => 's3',
    'VORTEX_DB2_DEPOT_S3_BUCKET' => 'second',
    'VORTEX_DB2_DEPOT_S3_REGION' => 'my-region',
    'VORTEX_DB2_DEPOT_S3_KEY' => 'my-key',
    'VORTEX_DB2_DEPOT_S3_SECRET' => 'SECRET',
  ];

  const FILES_DEPOT = [
    'VORTEX_FILES2_DEPOT' => 's3',
    'VORTEX_FILES2_DEPOT_S3_BUCKET' => 'files2',
    'VORTEX_FILES2_DEPOT_S3_REGION' => 'my-region',
    'VORTEX_FILES2_DEPOT_S3_KEY' => 'my-key',
    'VORTEX_FILES2_DEPOT_S3_SECRET' => 'SECRET',
  ];

  const IMAGE = 'ghcr.io/myorg/legacy';

  const DIGEST = 'sha256:1111111111111111111111111111111111111111111111111111111111111111';

  const REGISTRY = [
    'VORTEX_DB_DEPOT' => 'registry',
    'VORTEX_DB_DEPOT_REGISTRY_HOST' => 'ghcr.io',
    'VORTEX_DB_DEPOT_REGISTRY_REPOSITORY' => 'myorg/mysite',
    'VORTEX_DB_DEPOT_REGISTRY_BASE' => 'base',
    'VORTEX_DB2_DEPOT' => 'registry',
    'VORTEX_DB2_DEPOT_REGISTRY_HOST' => 'ghcr.io',
    'VORTEX_DB2_DEPOT_REGISTRY_REPOSITORY' => 'myorg/legacy',
    'VORTEX_DB2_IMAGE' => self::IMAGE,
    'VORTEX_DB2_STORAGE' => 'image',
  ];

  const LAGOON = ['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_ENVIRONMENT_TYPE' => 'production', 'LAGOON_GIT_BRANCH' => 'main'];

  const CONTAINERS = [
    'cli' => ['Image' => 'sha256:cli', 'NetworkSettings' => ['Networks' => ['mysite_default' => []]]],
    'database2' => [
      'Image' => 'sha256:database2',
      'Config' => ['User' => 'mysql', 'Env' => ['MYSQL_USER=drupal', 'MYSQL_PASSWORD=DB=SECRET', 'MYSQL_DATABASE=drupal']],
      'NetworkSettings' => ['Networks' => ['mysite_default' => []]],
    ],
  ];

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // PHP keeps using the global function in code that called it before the
    // mock existed, so a later test could not mock the time of CopyWriter.
    self::defineFunctionMock('DrevOps\\VortexTooling', 'time');
  }

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('LAGOON_');
    self::envUnsetMultiple(['CIRCLECI', 'DRUPAL_PRIVATE_FILES', 'GITHUB_WORKFLOW', 'GITLAB_CI', 'WEBROOT']);
    self::envSetMultiple(['COLUMNS' => '1000', 'HOME' => self::$tmp]);
    Environment::reset();

    $this->createDatabase();
    file_put_contents('database.json', json_encode(self::SITE));
    file_put_contents('database2.json', json_encode(['tables' => [], 'copy' => NULL]));
    $this->setConnections(['migrate' => self::CONNECTION]);
  }

  protected function tearDown(): void {
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderImport')]
  public function testImport(array $variables, array $arguments, string $expected): void {
    self::envSetMultiple($variables + ['VORTEX_DB2_DIR' => './.data']);
    $this->createCopies();

    $tester = $this->runCommand(['command' => 'import db2'] + $arguments);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(self::SITE, $this->readDatabase(), "The site's database is not changed.");
    $this->assertSame(['tables' => ['old'], 'copy' => $expected], array_intersect_key($this->readMigrationDatabase(), ['tables' => '', 'copy' => '']));
    $this->assertStringNotContainsString('SEC RET', $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderImport(): array {
    return [
      'copy pulled last' => [[], [], self::SANITIZED],
      'named copy' => [[], ['form' => self::RAW], self::RAW],
      'directory of the site is not used' => [['VORTEX_DB_DIR' => './other'], [], self::SANITIZED],
      'Lagoon' => [['LAGOON_ENVIRONMENT_TYPE' => 'development'] + self::LAGOON, ['--yes' => TRUE], self::SANITIZED],
      // Every deployment to Production loads it, with nobody to ask.
      'Production on Lagoon' => [self::LAGOON, ['--yes' => TRUE], self::SANITIZED],
      'Production on Acquia' => [['AH_SITE_ENVIRONMENT' => 'prod'], ['--yes' => TRUE], self::SANITIZED],
      'image storage on hosting' => [self::LAGOON + ['VORTEX_DB2_STORAGE' => 'image'], [], self::SANITIZED],
    ];
  }

  #[DataProvider('dataProviderImportSanitized')]
  public function testImportSanitized(array $connection, array $expected_login): void {
    $this->createDocker(['PATH' => self::$tmp . '/bin']);
    self::envSetMultiple(['SANITIZER_DB_HOST' => 'site', 'SANITIZER_DB_PASSWORD' => 'site', 'SANITIZER_DB_SOCKET' => '/site.sock']);
    $this->setConnections(['migrate' => $connection]);
    $this->createCopies();

    $tester = $this->runCommand(['command' => 'import db2', 'form' => self::RAW, '--sanitized' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(['sanitized'], $this->readMigrationDatabase()['tables']);
    $this->assertArrayNotHasKey('accounts', $this->readMigrationDatabase());
    $this->assertSame(self::SITE, $this->readDatabase());
    $this->assertCount(1, preg_grep('/^sanitizer export db --profile=migration /', $this->readCalls()) ?: []);
    $this->assertEquals($expected_login, $this->readSanitizerLogin());
    $this->assertStringNotContainsString('SEC RET', json_encode($this->getDockerCalls()) . $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderImportSanitized(): array {
    $login = ['SANITIZER_DB_DATABASE' => 'drupal', 'SANITIZER_DB_USER' => 'drupal', 'SANITIZER_DB_PASSWORD' => 'SEC RET'];

    return [
      'host' => [self::CONNECTION, $login + ['SANITIZER_DB_HOST' => 'database2', 'SANITIZER_DB_PORT' => '3306']],
      'port as a number' => [['port' => 3307] + self::CONNECTION, $login + ['SANITIZER_DB_HOST' => 'database2', 'SANITIZER_DB_PORT' => '3307']],
      'socket' => [['unix_socket' => '/run/db.sock'] + self::CONNECTION, $login + ['SANITIZER_DB_SOCKET' => '/run/db.sock']],
      'without a password' => [
        ['password' => ''] + self::CONNECTION,
        array_diff_key($login, ['SANITIZER_DB_PASSWORD' => '']) + ['SANITIZER_DB_HOST' => 'database2', 'SANITIZER_DB_PORT' => '3306'],
      ],
    ];
  }

  /**
   * Tests that the site's own database is never replaced.
   */
  #[DataProvider('dataProviderImportRefused')]
  public function testImportRefused(array $connections, array $files, string $expected): void {
    $this->createCopies();
    $this->setConnections($connections);

    foreach ($files as $file) {
      touch($file);
    }

    $tester = $this->runCommand(['command' => 'import db2', '--yes' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringNotContainsString('SEC RET', $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame(self::SITE, $this->readDatabase());
    $this->assertSame([], $this->readMigrationDatabase()['tables']);
    $this->assertFileDoesNotExist('loaded.sql');
  }

  public static function dataProviderImportRefused(): array {
    $same = 'The database connection "migrate" is the database of the site itself';
    $site = ['host' => 'database'] + self::CONNECTION;
    $socket = ['unix_socket' => '/run/db.sock'] + self::CONNECTION;

    return [
      'no connection' => [[], [], 'The site has no database connection "migrate"'],
      'connection without a database' => [['migrate' => ['database' => ''] + self::CONNECTION], [], 'The site has no database connection "migrate"'],
      'same settings' => [['migrate' => $site], [], $same],
      'same host in capitals, default port' => [['migrate' => ['host' => 'DATABASE', 'port' => ''] + $site], [], $same],
      'same socket, other host' => [['default' => $socket, 'migrate' => ['host' => 'other'] + $socket], [], $same],
      'same server under another name' => [['migrate' => self::CONNECTION], ['same-server'], $same],
      'server that does not run' => [['migrate' => self::CONNECTION], ['fail-sql-query'], 'The database connection "migrate" does not work'],
      'Drush that fails' => [['migrate' => self::CONNECTION], ['fail-sql-conf'], 'Drush did not return the database connections of the site: it stopped with exit code 4.'],
    ];
  }

  public function testImportWithoutCopy(): void {
    self::envSet('VORTEX_DB2_DIR', './old');
    file_put_contents('.data/db.prod.sanitized.20261225-020000.sql', self::DUMP);

    $tester = $this->runCommand(['command' => 'import db2']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('There is no pulled copy in ./old.', $tester->getErrorOutput());
  }

  public function testImportImage(): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createDockerWithImages(['local' => [
      self::IMAGE . ':latest' => ['digest' => self::DIGEST, 'copy' => 'db2.origin.sanitized.20261225-020000'],
    ]]);
    $command = new #[AsCommand('import db2')] class() extends ImportDb2Command {

      const DATABASE_TIMEOUT = 2;

      protected function waitForDatabase(): void {
      }

    };

    $tester = $this->runCommand(['command' => 'import db2'], $command);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(self::DIGEST, $this->readImages()['running']);
    $this->assertContains('compose up --detach database2', $this->getImageCalls());
    $this->assertSame([], preg_grep('/^compose .* database$/', $this->getImageCalls()));
  }

  #[DataProvider('dataProviderPullRaw')]
  public function testPullRaw(array $variables, string $expected_dir): void {
    self::envSetMultiple($variables + self::ORIGIN);
    $http = new RecordingHttpClient();
    $http->responses = [new HttpResponse(200, time: new \DateTimeImmutable('2026-12-25T02:00:00Z')), new HttpResponse(200, self::DUMP)];

    $tester = $this->runCommand(['command' => 'pull db2', '--from' => 'origin', '--raw' => TRUE, '--yes' => TRUE], new PullDb2Command($http));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringEqualsFile($expected_dir . '/' . self::RAW, self::DUMP);
    $this->assertSame([], $this->readCalls(), 'A pull does not load the copy.');
  }

  public static function dataProviderPullRaw(): array {
    return [
      'local' => [[], '.data'],
      'other directory' => [['VORTEX_DB_DIR' => './site', 'VORTEX_DB2_DIR' => './old'], 'old'],
      'Production on Lagoon' => [self::LAGOON, 'web/sites/default/files/private/copies'],
      'Production on Acquia' => [['AH_SITE_ENVIRONMENT' => 'prod'], 'gfs/mysite.prod/nobackup/copies'],
      'Development on Acquia' => [['AH_SITE_ENVIRONMENT' => 'dev'], 'gfs/mysite.dev/nobackup/copies'],
    ];
  }

  #[DataProvider('dataProviderBreakGlass')]
  public function testBreakGlass(array $variables, bool $is_break_glass): void {
    self::envSetMultiple($variables + self::ORIGIN);
    $http = new RecordingHttpClient();
    $http->responses = [new HttpResponse(200)];

    $tester = $this->runCommand(['command' => 'pull db2', '--raw' => TRUE, '--dry-run' => TRUE], new PullDb2Command($http));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($is_break_glass, str_contains($tester->getDisplay(), 'Break glass'), $tester->getDisplay());
  }

  public static function dataProviderBreakGlass(): array {
    return [
      'local' => [[], TRUE],
      'Production on Lagoon' => [self::LAGOON, FALSE],
      'Production on Acquia' => [['AH_SITE_ENVIRONMENT' => 'prod'], FALSE],
      'Development on Lagoon' => [['LAGOON_ENVIRONMENT_TYPE' => 'development'] + self::LAGOON, FALSE],
      'Development on Acquia' => [['AH_SITE_ENVIRONMENT' => 'dev'], FALSE],
    ];
  }

  public function testPullSanitized(): void {
    self::envSetMultiple(self::ORIGIN);
    $this->createDockerWithImages(['containers' => self::CONTAINERS]);
    $http = new RecordingHttpClient();
    $http->responses = [new HttpResponse(200, time: new \DateTimeImmutable('2026-12-25T02:00:00Z')), new HttpResponse(200, self::DUMP)];

    $tester = $this->pullFromOrigin($http);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringContainsString('CREATE TABLE sanitized', (string) file_get_contents('.data/' . self::SANITIZED));
    $this->assertSame(self::SITE, $this->readDatabase());
    $this->assertSame([], $this->readMigrationDatabase()['tables'], 'The data is sanitized in a spare database.');
    $this->assertMatchesRegularExpression('/ sha256:database2$/', implode("\n", preg_grep('/^run /', $this->getImageCalls()) ?: []));
    $this->assertStringStartsWith('vortex-spare-', $this->readSanitizerLogin()['SANITIZER_DB_HOST']);
    $this->assertCount(1, preg_grep('/^sanitizer export db --profile=migration /', $this->readCalls()) ?: []);
  }

  public function testPullSanitizedFromImage(): void {
    self::envSetMultiple([
      'VORTEX_DB2_PULL_FROM' => 'origin',
      'VORTEX_DB2_ORIGIN' => 'registry',
      'VORTEX_DB2_ORIGIN_REGISTRY_HOST' => 'ghcr.io',
      'VORTEX_DB2_ORIGIN_REGISTRY_REPOSITORY' => 'client/old',
    ]);
    $this->createDockerWithImages([
      'containers' => self::CONTAINERS,
      'remote' => ['ghcr.io/client/old:latest' => ['digest' => self::DIGEST, 'time' => '2026-12-25T02:00:00Z', 'env' => ['MYSQL_DATABASE=old', 'MYSQL_USER=owner', 'MYSQL_PASSWORD=drupal']]],
    ]);

    $tester = $this->pullFromOrigin(new RecordingHttpClient());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertFileExists('.data/' . self::SANITIZED);
    $this->assertStringEqualsFile('login.json', '["old","owner","drupal"]');
  }

  #[DataProvider('dataProviderEnvironmentIsRefused')]
  public function testEnvironmentIsRefused(string $command, array $variables): void {
    self::envSetMultiple($variables);

    $tester = $this->runCommand(['command' => $command, '--from' => 'prod']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('"prod" is not a place for ' . substr($command, 5), $tester->getErrorOutput());
  }

  public static function dataProviderEnvironmentIsRefused(): array {
    return [
      'database' => ['pull db2', self::ORIGIN],
      'files' => ['pull files2', ['VORTEX_FILES2_PULL_FROM' => 'origin', 'VORTEX_FILES2_ORIGIN' => 'url', 'VORTEX_FILES2_ORIGIN_URL_ADDRESS' => 'https://example.com/a.zip']],
    ];
  }

  /**
   * Tests that the settings of the site's data are not a fallback.
   */
  #[DataProvider('dataProviderNoFallback')]
  public function testNoFallback(string $command, string $variable): void {
    self::envSetMultiple([
      'VORTEX_DB_PULL_FROM' => 'origin',
      'VORTEX_DB_ORIGIN' => 'url',
      'VORTEX_DB_ORIGIN_URL_ADDRESS' => 'https://example.com/a.sql',
      'VORTEX_FILES_PULL_FROM' => 'origin',
      'VORTEX_FILES_ORIGIN' => 'url',
      'VORTEX_FILES_ORIGIN_URL_ADDRESS' => 'https://example.com/a.zip',
    ]);

    $tester = $this->runCommand(['command' => $command]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($variable, $tester->getErrorOutput());
  }

  public static function dataProviderNoFallback(): array {
    return [
      'database' => ['pull db2', 'VORTEX_DB2_PULL_FROM'],
      'files' => ['pull files2', 'VORTEX_FILES2_PULL_FROM'],
    ];
  }

  public function testExport(): void {
    file_put_contents('database2.json', json_encode(['tables' => ['old'], 'copy' => NULL]));

    $tester = $this->runCommand(['command' => 'export db2']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $names = glob('.data/*.sql') ?: [];
    $this->assertCount(1, $names);
    $this->assertMatchesRegularExpression('#^\.data/db2\.local\.sanitized\.\d{8}-\d{6}\.sql$#', $names[0]);
    $this->assertStringContainsString('import db2 dump ' . basename($names[0]), $tester->getDisplay());
    $this->assertSame('database2', $this->readSanitizerLogin()['SANITIZER_DB_HOST']);
  }

  public function testExportWithoutDatabase(): void {
    $tester = $this->runCommand(['command' => 'export db2']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The site has no migration database to export.', $tester->getErrorOutput());
  }

  public function testPushAndPull(): void {
    self::envSetMultiple(self::DEPOT + ['VORTEX_DB2_PULL_FROM' => 'depot']);
    $this->createCopies();
    file_put_contents('.data/db.local.sanitized.20261227-020000.sql', self::DUMP);
    $http = new BucketHttpClient();

    $tester = $this->runCommand(['command' => 'push db2'], new PushDb2Command($http));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(['https://second.s3.my-region.amazonaws.com/' . self::SANITIZED => self::DUMP], $http->objects);

    self::envSet('VORTEX_DB2_DIR', './other-machine');
    $tester = $this->runCommand(['command' => 'pull db2'], new PullDb2Command($http));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringEqualsFile('other-machine/' . self::SANITIZED, self::DUMP);
  }

  #[DataProvider('dataProviderFiles')]
  public function testFiles(array $variables, string $expected_dir): void {
    self::envSetMultiple($variables + self::FILES_DEPOT + ['VORTEX_FILES2_PULL_FROM' => 'depot']);
    $this->createFilesSanitizer(profile: 'migration');
    $this->createFiles($expected_dir, ['a.txt', 'private/b.txt', 'css/a.css']);
    $this->createFiles('web/sites/default/files', ['site.txt']);
    $http = new BucketHttpClient();

    $tester = $this->runCommand(['command' => 'push files2', '--yes' => TRUE], new PushFiles2Command($http));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertCount(1, $http->objects);
    $this->assertMatchesRegularExpression('#^https://files2\.s3\.my-region\.amazonaws\.com/files2\.\w+\.sanitized\.\d{8}-\d{6}\.tar\.gz$#', (string) array_key_first($http->objects));

    rename($expected_dir, 'before');
    $tester = $this->runCommand(['command' => 'pull files2', '--yes' => TRUE], new PullFiles2Command($http));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(['a.txt' => 'sanitized a.txt', 'private/b.txt' => 'sanitized private/b.txt'], $this->readFiles($expected_dir));
    $this->assertSame(['site.txt'], array_values(preg_grep('/files2/', array_keys($this->readFiles('web/sites/default/files')), PREG_GREP_INVERT) ?: []));
  }

  public static function dataProviderFiles(): array {
    return [
      'local' => [[], '.data/files2'],
      'directory of the copies does not move it' => [['VORTEX_DB2_DIR' => './old'], '.data/files2'],
      'own directory' => [['VORTEX_FILES2_DIR' => './legacy/files'], 'legacy/files'],
      'Lagoon' => [['LAGOON_ENVIRONMENT_TYPE' => 'development'] + self::LAGOON, 'web/sites/default/files/private/files2'],
      'Acquia' => [['AH_SITE_ENVIRONMENT' => 'dev'], 'gfs/mysite.dev/nobackup/files2'],
    ];
  }

  public function testFilesFromOriginOnProduction(): void {
    self::envSetMultiple(self::LAGOON + ['VORTEX_FILES2_PULL_FROM' => 'depot', 'VORTEX_FILES2_ORIGIN' => 'url', 'VORTEX_FILES2_ORIGIN_URL_ADDRESS' => 'https://example.com/a.tar.gz']);
    $http = new RecordingHttpClient();
    $http->responses = [new HttpResponse(200, (string) gzencode(self::createTar(['a.txt' => 'theirs'])))];

    $tester = $this->runCommand(['command' => 'pull files2', '--from' => 'origin', '--raw' => TRUE, '--yes' => TRUE], new PullFiles2Command($http));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringEqualsFile('web/sites/default/files/private/files2/a.txt', 'theirs');
  }

  public function testExportFiles(): void {
    $this->createFilesSanitizer(profile: 'migration');
    $this->createFiles('.data/files2', ['a.txt']);

    $tester = $this->runCommand(['command' => 'export files2']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $names = glob('.data/files2.local.sanitized.*') ?: [];
    $this->assertCount(1, $names);
    $this->assertSame(['a.txt' => 'sanitized a.txt'], $this->readFiles($names[0]));
  }

  #[DataProvider('dataProviderExportFilesToDirectoryOfSite')]
  public function testExportFilesToDirectoryOfSite(string $target): void {
    self::envSetMultiple(['VORTEX_FILES_DIR' => './public', 'DRUPAL_PRIVATE_FILES' => self::$tmp . '/secret']);
    $this->createFiles('.data/files2', ['a.txt']);

    $tester = $this->runCommand(['command' => 'export files2', 'directory' => $target, '--raw' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString('which the site uses', $tester->getErrorOutput());
    $this->assertFileDoesNotExist($target);
  }

  public static function dataProviderExportFilesToDirectoryOfSite(): array {
    return [
      'public files' => ['./public/archive'],
      'private files' => ['./secret/archive'],
    ];
  }

  public function testExportFilesWithoutAny(): void {
    $tester = $this->runCommand(['command' => 'export files2']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The site has no migration files to export.', $tester->getErrorOutput());
  }

  /**
   * Tests that the commands for the site's files leave the migration's alone.
   */
  #[DataProvider('dataProviderSiteFilesLeaveMigrationAlone')]
  public function testSiteFilesLeaveMigrationAlone(array $variables): void {
    self::envSetMultiple($variables);
    $layout = FilesLayout::create(Variables::load((string) getcwd()));

    $this->assertTrue($layout->isProtected(FilesLayout::create(Variables::load((string) getcwd()), [], Dataset::Files2)->publicDir));
  }

  public static function dataProviderSiteFilesLeaveMigrationAlone(): array {
    return [
      'local' => [[]],
      'inside the public files' => [['VORTEX_FILES2_DIR' => './web/sites/default/files/old']],
      'Lagoon' => [self::LAGOON],
      'Acquia' => [['AH_SITE_ENVIRONMENT' => 'dev']],
    ];
  }

  #[DataProvider('dataProviderHelp')]
  public function testHelp(string $command, string $prefix, string $other): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => $command])->getDisplay();

    $this->assertStringContainsString($prefix, $help);
    $this->assertStringNotContainsString($other, $help);
  }

  public static function dataProviderHelp(): array {
    return [
      'pull db2' => ['pull db2', 'VORTEX_DB2_PULL_SANITIZE', 'VORTEX_DB_'],
      'import db2' => ['import db2', 'VORTEX_DB2_STORAGE', 'VORTEX_DB_'],
      'export db2' => ['export db2', 'VORTEX_DB2_EXPORT_KEEP_DAYS', 'VORTEX_DB_'],
      'push db2' => ['push db2', 'VORTEX_DB2_PUSH_TO', 'VORTEX_DB_'],
      'pull files2' => ['pull files2', 'VORTEX_FILES2_DIR', 'VORTEX_FILES_'],
      'export files2' => ['export files2', 'VORTEX_FILES2_EXPORT_SANITIZE', 'VORTEX_FILES_'],
      'push files2' => ['push files2', 'VORTEX_FILES2_PUSH_TO', 'VORTEX_FILES_'],
    ];
  }

  #[DataProvider('dataProviderVariables')]
  public function testVariables(string $env, bool $has_database, bool $has_files): void {
    file_put_contents('.env', $env);

    $display = $this->runCommand(['command' => 'show variables'])->getDisplay();

    $this->assertStringContainsString('VORTEX_DB_EXPORT_SANITIZE', $display);

    // The commands of other data declare the settings of the origin too.
    foreach (['EXPORT_SANITIZE', 'ORIGIN_LAGOON_SSH_HOST'] as $suffix) {
      $this->assertSame($has_database, str_contains($display, 'VORTEX_DB2_' . $suffix));
      $this->assertSame($has_files, str_contains($display, 'VORTEX_FILES2_' . $suffix));
    }
  }

  public static function dataProviderVariables(): array {
    return [
      'project without a migration' => ['', FALSE, FALSE],
      'migration without files' => ["VORTEX_DB2_PULL_FROM=origin\n", TRUE, FALSE],
      'migration with files' => ["VORTEX_DB2_PULL_FROM=origin\nVORTEX_FILES2_PULL_FROM=origin\n", TRUE, TRUE],
    ];
  }

  /**
   * Runs 'pull db2' without waiting for the spare database.
   *
   * @param \DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient $http
   *   The HTTP client.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function pullFromOrigin(RecordingHttpClient $http): ApplicationTester {
    $command = new #[AsCommand('pull db2')] class($http) extends PullDb2Command {

      public function __construct(RecordingHttpClient $http) {
        parent::__construct($http);

        $this->originCommands['url'] = new InstantPullDbOriginFileCommand($http, 0, $this->dataset);
        $this->originImageCommand = new InstantPullDbOriginImageCommand($http, 0, $this->dataset);
      }

    };

    return $this->runCommand(['command' => 'pull db2'], $command);
  }

  /**
   * Sets the database connections of the site.
   *
   * @param array<string, array<string, mixed>> $connections
   *   The values, keyed by connection. The site's own is added.
   */
  protected function setConnections(array $connections): void {
    $connections += ['default' => ['host' => 'database'] + self::CONNECTION];
    file_put_contents('connections.json', json_encode(array_map(static fn(array $values): array => ['default' => $values], $connections), JSON_THROW_ON_ERROR));
  }

  /**
   * Creates a sanitized copy that was pulled, and a raw one.
   */
  protected function createCopies(): void {
    file_put_contents('.data/' . self::RAW, self::DUMP);
    CopyWriter::savePulled('.data/' . self::SANITIZED, fn(string $path): int|false => file_put_contents($path, self::DUMP));
  }

  /**
   * Reads the stand-in for the migration's database.
   *
   * @return array<mixed>
   *   The tables and the name of the copy.
   */
  protected function readMigrationDatabase(): array {
    return (array) json_decode((string) file_get_contents('database2.json'), TRUE, flags: JSON_THROW_ON_ERROR);
  }

  /**
   * Reads the login that 'sanitizer' got.
   *
   * @return array<string>
   *   The values, keyed by variable.
   */
  protected function readSanitizerLogin(): array {
    return array_filter((array) json_decode((string) file_get_contents('sanitizer-login.json'), TRUE, flags: JSON_THROW_ON_ERROR), is_string(...));
  }

}
