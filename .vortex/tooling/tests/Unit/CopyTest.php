<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reading, writing and picking the names of copies.
 */
#[CoversClass(Copy::class)]
#[Group('cli')]
class CopyTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('AH_');
    self::envUnsetMultiple(['CI', 'CIRCLECI', 'GITHUB_WORKFLOW', 'GITLAB_CI']);
    Environment::reset();
  }

  protected function tearDown(): void {
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderParse')]
  public function testParse(string $name, array $expected): void {
    $copy = Copy::parse($name);

    $this->assertInstanceOf(Copy::class, $copy);
    $this->assertSame($expected, [$copy->dataset, $copy->from, $copy->sanitized, $copy->time->format('c'), $copy->extension]);
    $this->assertSame($name, (string) $copy);
  }

  public static function dataProviderParse(): array {
    $time = '2026-12-25T02:00:00+00:00';

    return [
      'sanitized dump' => ['db.prod.sanitized.20261225-020000.sql', [Dataset::Db, 'prod', TRUE, $time, 'sql']],
      'raw dump' => ['db.prod.raw.20261225-020000.sql', [Dataset::Db, 'prod', FALSE, $time, 'sql']],
      'second database from an origin' => ['db2.origin.sanitized.20261225-020000.sql', [Dataset::Db2, 'origin', TRUE, $time, 'sql']],
      'files directory' => ['files.prod.sanitized.20261225-020000', [Dataset::Files, 'prod', TRUE, $time, '']],
      'files archive' => ['files2.origin2.raw.20261225-020000.tar.gz', [Dataset::Files2, 'origin2', FALSE, $time, 'tar.gz']],
      'pull request' => ['db.pr-123.raw.20261225-020000.sql', [Dataset::Db, 'pr-123', FALSE, $time, 'sql']],
      'dots in a branch' => ['db.release-1.2.raw.20261225-020000.sql', [Dataset::Db, 'release-1.2', FALSE, $time, 'sql']],
      'branch that looks like a mark' => ['db.a.sanitized.20200101-000000.raw.20261225-020000.sql', [Dataset::Db, 'a.sanitized.20200101-000000', FALSE, $time, 'sql']],
    ];
  }

  #[DataProvider('dataProviderTag')]
  public function testTag(?string $tag, ?string $expected): void {
    $copy = Copy::parseTag($tag);

    $this->assertSame((string) $expected, (string) $copy);
    $this->assertSame($expected === NULL ? NULL : $tag, $copy?->toTag());
  }

  public static function dataProviderTag(): array {
    return [
      'sanitized' => ['prod.sanitized.20261225-020000', 'db.prod.sanitized.20261225-020000'],
      'raw' => ['pr-1.raw.20261225-020000', 'db.pr-1.raw.20261225-020000'],
      'latest' => ['latest', NULL],
      'none' => [NULL, NULL],
      'name of a dump' => ['prod.sanitized.20261225-020000.sql', NULL],
    ];
  }

  public function testTagOfDump(): void {
    $this->assertSame('origin.raw.20261225-020000', Copy::parse('db2.origin.raw.20261225-020000.sql')?->toTag());
  }

  #[DataProvider('dataProviderParseOtherName')]
  public function testParseOtherName(string $name): void {
    $this->assertNull(Copy::parse($name));
  }

  public static function dataProviderParseOtherName(): array {
    return [
      'empty' => [''],
      'client file' => ['client.sql'],
      'export of a script' => ['export_db_20261225_020000.sql'],
      'unknown dataset' => ['cache.prod.sanitized.20261225-020000.sql'],
      'dataset with another number' => ['db3.prod.sanitized.20261225-020000.sql'],
      'no source' => ['db.sanitized.20261225-020000.sql'],
      'empty source' => ['db..sanitized.20261225-020000.sql'],
      'unknown mark' => ['db.prod.clean.20261225-020000.sql'],
      'mark in upper case' => ['db.prod.SANITIZED.20261225-020000.sql'],
      'date that does not exist' => ['db.prod.sanitized.20260230-020000.sql'],
      'time that does not exist' => ['db.prod.sanitized.20261225-250000.sql'],
      'other extension' => ['db.prod.sanitized.20261225-020000.sql.bak'],
      'temporary name' => ['.db.prod.sanitized.20261225-020000.sql.0a1b2c3d.tmp'],
      'path' => ['copies/db.prod.sanitized.20261225-020000.sql'],
      'path in the source' => ['db.../prod.sanitized.20261225-020000.sql'],
      'newline at the end' => ["db.prod.sanitized.20261225-020000.sql\n"],
    ];
  }

  #[DataProvider('dataProviderCreate')]
  public function testCreate(string $from, string $time, string $expected): void {
    $this->assertSame($expected, (string) new Copy(Dataset::Db, $from, TRUE, new \DateTimeImmutable($time), 'sql'));
  }

  public static function dataProviderCreate(): array {
    return [
      'UTC' => ['prod', '2026-12-25 02:00:00 UTC', 'db.prod.sanitized.20261225-020000.sql'],
      'other time zone' => ['prod', '2026-12-25 02:00:00 +11:00', 'db.prod.sanitized.20261224-150000.sql'],
      'branch with a slash' => ['feature/login', '2026-12-25 02:00:00 UTC', 'db.feature-login.sanitized.20261225-020000.sql'],
      'branch with other characters' => ["../a b'\n", '2026-12-25 02:00:00 UTC', 'db...-a-b--.sanitized.20261225-020000.sql'],
    ];
  }

  #[DataProvider('dataProviderCreateInvalid')]
  public function testCreateInvalid(string $from, string $extension): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('is not a valid name for a copy.');

    new Copy(Dataset::Db, $from, TRUE, new \DateTimeImmutable(), $extension);
  }

  public static function dataProviderCreateInvalid(): array {
    return [
      'source' => ['', 'sql'],
      'extension' => ['prod', 'zip'],
    ];
  }

  #[DataProvider('dataProviderAsSanitized')]
  public function testAsSanitized(string $name): void {
    $this->assertSame('db.prod.sanitized.20261225-020000.sql', (string) Copy::parse($name)?->asSanitized());
  }

  public static function dataProviderAsSanitized(): array {
    return [
      'raw' => ['db.prod.raw.20261225-020000.sql'],
      'sanitized' => ['db.prod.sanitized.20261225-020000.sql'],
    ];
  }

  #[DataProvider('dataProviderFindNewest')]
  public function testFindNewest(array $names, Dataset $dataset, bool $sanitized, ?string $expected): void {
    $this->assertSame((string) $expected, (string) Copy::findNewest($names, $dataset, $sanitized));
  }

  public static function dataProviderFindNewest(): array {
    $names = [
      'db.prod.sanitized.20261224-020000.sql',
      'db.stage.sanitized.20261225-020000.sql',
      'db.prod.sanitized.20261223-020000.sql',
      'db.prod.raw.20261226-020000.sql',
      'db2.origin.sanitized.20261227-020000.sql',
      'files.prod.sanitized.20261228-020000.tar.gz',
      'zzz.sql',
    ];

    return [
      'sanitized' => [$names, Dataset::Db, TRUE, 'db.stage.sanitized.20261225-020000.sql'],
      'raw' => [$names, Dataset::Db, FALSE, 'db.prod.raw.20261226-020000.sql'],
      'second database' => [$names, Dataset::Db2, TRUE, 'db2.origin.sanitized.20261227-020000.sql'],
      'files' => [$names, Dataset::Files, TRUE, 'files.prod.sanitized.20261228-020000.tar.gz'],
      'other mark only' => [$names, Dataset::Files, FALSE, NULL],
      'same time in any order' => [['db.b.raw.20261225-020000.sql', 'db.a.raw.20261225-020000.sql'], Dataset::Db, FALSE, 'db.b.raw.20261225-020000.sql'],
      'none' => [[], Dataset::Db, TRUE, NULL],
    ];
  }

  #[DataProvider('dataProviderFindOld')]
  public function testFindOld(array $names, array $expected): void {
    $this->assertSame($expected, array_map(strval(...), Copy::findOld(array_values($names), Dataset::Db, new \DateTimeImmutable('2026-12-24 02:00:00 UTC'))));
  }

  public static function dataProviderFindOld(): array {
    $sanitized = ['db.prod.sanitized.20261220-020000.sql', 'db.prod.sanitized.20261224-015959.sql', 'db.prod.sanitized.20261224-020000.sql', 'db.prod.sanitized.20261225-020000.sql'];
    $raw = ['db.prod.raw.20261219-020000.sql', 'db.stage.raw.20261218-020000.sql'];

    return [
      'older than the time' => [$sanitized, [$sanitized[0], $sanitized[1]]],
      'newest of each mark stays' => [[...$sanitized, ...$raw], [$sanitized[0], $sanitized[1], $raw[1]]],
      'only an old one' => [[$sanitized[0]], []],
      'other datasets and names' => [['client.sql', 'db2.origin.raw.20261201-020000.sql', 'db2.origin.raw.20261202-020000.sql', 'files.prod.raw.20261201-020000.tar.gz'], []],
      'none' => [[], []],
    ];
  }

  #[DataProvider('dataProviderFindPath')]
  public function testFindPath(string $name, string $expected): void {
    $this->assertSame($expected, Copy::findPath(new Variables(['VORTEX_DB_DIR' => '/data', 'VORTEX_DB2_DIR' => '/'], [], []), $name));
  }

  public static function dataProviderFindPath(): array {
    return [
      'name' => ['db.sql', '/data/db.sql'],
      'path' => ['./db.sql', './db.sql'],
    ];
  }

  #[DataProvider('dataProviderPick')]
  public function testPick(array $copies, Dataset $dataset, ?string $pulled_last, ?string $for_push): void {
    $dir = self::$tmp . '/copies';
    mkdir($dir);

    foreach ($copies as $name => $date) {
      str_ends_with($name, '/') ? mkdir($dir . '/' . $name) : file_put_contents($dir . '/' . $name, 'data');
      touch($dir . '/' . $name, (int) strtotime($date . ' UTC'));
    }

    $this->assertSame((string) $pulled_last, (string) Copy::findPulledLast($dir, $dataset));
    $this->assertSame((string) $for_push, (string) Copy::findForPush($dir, $dataset, TRUE));
  }

  public static function dataProviderPick(): array {
    $exported = '2026-12-25 02:00:00';

    return [
      'nothing here' => [[], Dataset::Db, NULL, NULL],
      'pulled last wins over the latest name' => [
        ['db.prod.sanitized.20261220-020000.sql' => '2026-12-26 10:00:00', 'db.prod.raw.20261225-020000.sql' => '2026-12-26 09:00:00'],
        Dataset::Db, 'db.prod.sanitized.20261220-020000.sql', NULL,
      ],
      'pulled in the same second' => [
        ['db.prod.raw.20261225-020000.sql' => '2026-12-26 09:00:00', 'db.prod.sanitized.20261220-020000.sql' => '2026-12-26 09:00:00'],
        Dataset::Db, 'db.prod.raw.20261225-020000.sql', NULL,
      ],
      'export is pushed and never loaded' => [
        ['db.local.sanitized.20261225-020000.sql' => $exported, 'db.prod.sanitized.20261220-020000.sql' => '2026-12-21 09:00:00'],
        Dataset::Db, 'db.prod.sanitized.20261220-020000.sql', 'db.local.sanitized.20261225-020000.sql',
      ],
      'only an export' => [
        ['db.local.sanitized.20261225-020000.sql' => $exported],
        Dataset::Db, NULL, 'db.local.sanitized.20261225-020000.sql',
      ],
      'local export of a colleague is loaded and not pushed' => [
        ['db.local.sanitized.20261225-020000.sql' => '2026-12-26 09:00:00'],
        Dataset::Db, 'db.local.sanitized.20261225-020000.sql', NULL,
      ],
      'pulled from an origin is loaded and pushed' => [
        ['db2.origin2.sanitized.20261225-020000.sql' => '2026-12-26 09:00:00'],
        Dataset::Db2, 'db2.origin2.sanitized.20261225-020000.sql', 'db2.origin2.sanitized.20261225-020000.sql',
      ],
      'raw export is not pushed as sanitized' => [
        ['db.local.raw.20261225-020000.sql' => $exported],
        Dataset::Db, NULL, NULL,
      ],
      'other names are left out' => [
        ['client.sql' => '2026-12-26 09:00:00', '.db.prod.sanitized.20261225-020000.sql.0a1b2c3d.tmp' => $exported, 'db.prod.sanitized.20261225-020000.sql/' => $exported, 'db.prod.sanitized.20261225-020000' => $exported],
        Dataset::Db, NULL, NULL,
      ],
      'files are directories' => [
        ['files.prod.sanitized.20261225-020000/' => $exported, 'files.origin.sanitized.20261226-020000' => '2026-12-26 09:00:00', 'files.origin.sanitized.20261226-020000.tar.gz' => '2026-12-26 09:00:00'],
        Dataset::Files, NULL, 'files.prod.sanitized.20261225-020000',
      ],
    ];
  }

  public function testPickWithoutDirectory(): void {
    $this->assertNotInstanceOf(Copy::class, Copy::findPulledLast(self::$tmp . '/missing', Dataset::Db));
    $this->assertNotInstanceOf(Copy::class, Copy::findForPush(self::$tmp . '/missing', Dataset::Db, TRUE));
  }

  #[DataProvider('dataProviderGetDir')]
  public function testGetDir(array $platform, array $variables, Dataset $dataset, string $expected): void {
    self::envSetMultiple($platform);

    $this->assertSame($expected, Copy::getDir(new Variables($variables, [], []), $dataset));
  }

  public static function dataProviderGetDir(): array {
    $acquia = ['AH_SITE_ENVIRONMENT' => 'prod', 'AH_SITE_GROUP' => 'mysite'];
    $lagoon = ['LAGOON_KUBERNETES' => 'cluster'];

    return [
      'local' => [[], [], Dataset::Db, './.data'],
      'CI' => [['GITHUB_WORKFLOW' => 'Test'], [], Dataset::Db, './.data'],
      'Lagoon' => [$lagoon, [], Dataset::Db, './web/sites/default/files/private/copies'],
      'Lagoon with another web root' => [$lagoon, ['WEBROOT' => 'docroot'], Dataset::Db, './docroot/sites/default/files/private/copies'],
      'Acquia' => [$acquia, $acquia, Dataset::Db, '/mnt/gfs/mysite.prod/nobackup/copies'],
      'Acquia, files' => [$acquia, $acquia, Dataset::Files, '/mnt/gfs/mysite.prod/nobackup/copies'],
      'Acquia, private files in another place' => [$acquia, $acquia + ['DRUPAL_PRIVATE_FILES' => '/mnt/files/private'], Dataset::Db, '/mnt/gfs/mysite.prod/nobackup/copies'],
      'Acquia, variable' => [$acquia, $acquia + ['VORTEX_DB_DIR' => '/data'], Dataset::Db, '/data'],
      'other private files directory' => [$lagoon, ['DRUPAL_PRIVATE_FILES' => 'sites/default/private/'], Dataset::Db, './web/sites/default/private/copies'],
      'absolute private files directory' => [$lagoon, ['DRUPAL_PRIVATE_FILES' => '/mnt/files/private'], Dataset::Db, '/mnt/files/private/copies'],
      'variable' => [$lagoon, ['VORTEX_DB_DIR' => '/data/'], Dataset::Db, '/data'],
      'root directory' => [[], ['VORTEX_DB_DIR' => '/'], Dataset::Db, '/'],
      'files are kept with the database' => [[], ['VORTEX_DB_DIR' => '/data'], Dataset::Files, '/data'],
      'second database has its own variable' => [[], ['VORTEX_DB_DIR' => '/data', 'VORTEX_DB2_DIR' => '/data2'], Dataset::Db2, '/data2'],
      'second database does not fall back' => [[], ['VORTEX_DB_DIR' => '/data'], Dataset::Db2, './.data'],
    ];
  }

  #[DataProvider('dataProviderGetAcquiaDirUnknown')]
  public function testGetAcquiaDirUnknown(array $variables): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage('AH_SITE_GROUP and AH_SITE_ENVIRONMENT have to name the environment on Acquia');

    Copy::getAcquiaDir(new Variables($variables, [], []));
  }

  public static function dataProviderGetAcquiaDirUnknown(): array {
    return [
      'no group' => [['AH_SITE_ENVIRONMENT' => 'prod']],
      'no environment' => [['AH_SITE_GROUP' => 'mysite']],
    ];
  }

  public function testGetDirEmpty(): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage('VORTEX_DB_DIR is empty.');

    Copy::getDir(new Variables(['VORTEX_DB_DIR' => ''], [], []));
  }

}
