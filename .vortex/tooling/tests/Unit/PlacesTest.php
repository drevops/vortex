<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Places;
use DrevOps\VortexTooling\Provider;
use DrevOps\VortexTooling\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests finding places and checking their rules.
 */
#[CoversClass(Places::class)]
#[CoversClass(Dataset::class)]
#[CoversClass(EnvironmentName::class)]
#[Group('cli')]
class PlacesTest extends UnitTestCase {

  const S3 = ['VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT_S3_BUCKET' => 'mysite', 'VORTEX_DB_DEPOT_S3_REGION' => 'ap-southeast-2'];

  const REGISTRY = ['VORTEX_DB_DEPOT2' => 'registry', 'VORTEX_DB_DEPOT2_REGISTRY_HOST' => 'ghcr.io', 'VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY' => 'myorg/mysite', 'VORTEX_DB_DEPOT2_REGISTRY_BASE' => 'base:1'];

  #[DataProvider('dataProviderDiscovery')]
  public function testDiscovery(Dataset $dataset, array $env, array $expected): void {
    $places = new Places(new Variables([], [], $env), $dataset);

    $this->assertSame($expected, array_map(static fn(Place $place): string => $place->variable . '=' . $place->provider->value, $places->all()));
    $this->assertSame(array_values(array_filter(array_keys($expected), static fn(string $name): bool => str_starts_with($name, 'depot'))), array_keys($places->getDepots()));
  }

  public static function dataProviderDiscovery(): array {
    return [
      'none' => [Dataset::Db, [], []],
      'empty is none' => [Dataset::Db, ['VORTEX_DB_DEPOT' => ''], []],
      'without a number' => [Dataset::Db, ['VORTEX_DB_ORIGIN' => 'url', 'VORTEX_DB_DEPOT' => 'ftp'], ['depot' => 'VORTEX_DB_DEPOT=ftp', 'origin' => 'VORTEX_DB_ORIGIN=url']],
      'with numbers, in their order' => [
        Dataset::Db,
        ['VORTEX_DB_DEPOT10' => 's3', 'VORTEX_DB_DEPOT2' => 'registry', 'VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_ORIGIN2' => 'lagoon'],
        ['depot' => 'VORTEX_DB_DEPOT=s3', 'depot2' => 'VORTEX_DB_DEPOT2=registry', 'depot10' => 'VORTEX_DB_DEPOT10=s3', 'origin2' => 'VORTEX_DB_ORIGIN2=lagoon'],
      ],
      'settings are not places' => [Dataset::Db, self::S3 + ['VORTEX_DB_DEPOT_KEEP_DAYS' => '3'], ['depot' => 'VORTEX_DB_DEPOT=s3']],
      'datasets are separate' => [Dataset::Db2, ['VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB2_ORIGIN' => 's3', 'VORTEX_FILES2_DEPOT' => 's3'], ['origin' => 'VORTEX_DB2_ORIGIN=s3']],
      'files' => [Dataset::Files, ['VORTEX_FILES_DEPOT' => 's3', 'VORTEX_FILES2_DEPOT' => 'ftp'], ['depot' => 'VORTEX_FILES_DEPOT=s3']],
    ];
  }

  public function testDiscoveryUsesFirstSource(): void {
    $places = new Places(new Variables(['VORTEX_DB_DEPOT' => 'ftp'], ['VORTEX_DB_DEPOT2' => ''], ['VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT2' => 's3']), Dataset::Db);

    $this->assertSame(['depot'], array_keys($places->all()));
    $this->assertSame(Provider::Ftp, $places->all()['depot']->provider);
  }

  #[DataProvider('dataProviderFind')]
  public function testFind(string $word, string $expected_class, ?bool $expected_role): void {
    $found = (new Places(new Variables([], [], self::S3 + self::REGISTRY + ['VORTEX_DB_ORIGIN' => 'url']), Dataset::Db))->find($word);

    $this->assertSame($expected_class, $found::class);
    $this->assertSame($word, $found->name);
    $this->assertSame($expected_role, $found instanceof EnvironmentName ? $found->isRole() : NULL);
  }

  public static function dataProviderFind(): array {
    return [
      'depot' => ['depot', Place::class, NULL],
      'numbered depot' => ['depot2', Place::class, NULL],
      'origin' => ['origin', Place::class, NULL],
      'prod' => ['prod', EnvironmentName::class, TRUE],
      'stage' => ['stage', EnvironmentName::class, TRUE],
      'uat' => ['uat', EnvironmentName::class, TRUE],
      'dev' => ['dev', EnvironmentName::class, TRUE],
      'pull request' => ['pr-123', EnvironmentName::class, FALSE],
      'branch' => ['feature/new-thing', EnvironmentName::class, FALSE],
      'branch that starts like a depot' => ['depot-2', EnvironmentName::class, FALSE],
      'branch that starts like a role' => ['production', EnvironmentName::class, FALSE],
      'branch that starts like a provider' => ['s3-upload', EnvironmentName::class, FALSE],
    ];
  }

  #[DataProvider('dataProviderFindRefused')]
  public function testFindRefused(string $word, array $env, string $expected): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage($expected);

    (new Places(new Variables([], [], $env), Dataset::Db))->find($word);
  }

  public static function dataProviderFindRefused(): array {
    $cases = [
      'unset' => ['origin', self::S3, '"origin" is not configured: VORTEX_DB_ORIGIN is not set.'],
      'unset with a number' => ['depot2', self::S3, '"depot2" is not configured: VORTEX_DB_DEPOT2 is not set.'],
      'empty' => ['depot', ['VORTEX_DB_DEPOT' => ''], '"depot" is not configured: VORTEX_DB_DEPOT is empty in .env.'],
      'configured wrongly' => ['depot', ['VORTEX_DB_DEPOT' => 'acquia'], 'VORTEX_DB_DEPOT must be 1 of ftp, registry, s3, but it is "acquia" (.env).'],
      'number 1' => ['depot1', self::S3, 'depot1 has a wrong number: the first one is depot and the next one is depot2.'],
      'number with a zero' => ['origin02', self::S3, 'origin02 has a wrong number'],
      'no word' => ['', self::S3, 'The place to pull from is empty.'],
      'provider in capitals' => ['S3', self::S3, '"S3" is a provider, not a place.'],
    ];

    foreach (Provider::cases() as $provider) {
      $cases['provider ' . $provider->value] = [$provider->value, self::S3 + self::REGISTRY, sprintf('"%s" is a provider, not a place. Name the place, such as "depot", and set its provider in VORTEX_DB_DEPOT.', $provider->value)];
    }

    return $cases;
  }

  #[DataProvider('dataProviderFindEnvironmentOfMigration')]
  public function testFindEnvironmentOfMigration(Dataset $dataset, string $expected): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage($expected);

    (new Places(new Variables([], [], []), $dataset))->find('prod');
  }

  public static function dataProviderFindEnvironmentOfMigration(): array {
    return [
      'database' => [Dataset::Db2, '"prod" is not a place for db2, which only comes from an origin or a depot.'],
      'files' => [Dataset::Files2, '"prod" is not a place for files2, which only comes from an origin or a depot.'],
    ];
  }

  #[DataProvider('dataProviderFindDepotsRefused')]
  public function testFindDepotsRefused(string $word, string $expected): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage($expected);

    (new Places(new Variables([], [], self::S3 + ['VORTEX_DB_ORIGIN' => 'url']), Dataset::Db))->findDepots(['depot', $word]);
  }

  public static function dataProviderFindDepotsRefused(): array {
    return [
      'origin' => ['origin', '"origin" is not a depot.'],
      'role' => ['prod', '"prod" is not a depot. Name a depot that VORTEX_DB_DEPOT or a numbered variable like it configures'],
      'nothing' => ['', '"" is not a depot.'],
      'URL credentials stay hidden' => ['ftp://u:p@host', '"ftp://[redacted]@host" is not a depot.'],
      'provider' => ['s3', '"s3" is a provider, not a place.'],
      'not configured' => ['depot2', 'VORTEX_DB_DEPOT2 is not set.'],
    ];
  }

  #[DataProvider('dataProviderProblems')]
  public function testProblems(Dataset $dataset, array $env, array $expected): void {
    $this->assertSame($expected, (new Places(new Variables([], [], $env), $dataset))->findProblems());
  }

  public static function dataProviderProblems(): array {
    $image = ['VORTEX_DB_STORAGE' => 'image', 'VORTEX_DB_PULL_FROM' => 'depot2'];
    $image_problem = 'VORTEX_DB_STORAGE is "image", so 1 depot has to be a registry. Set VORTEX_DB_DEPOT, or a numbered one, to "registry". [image-no-registry]';
    $db2_origin = ['VORTEX_DB2_ORIGIN' => 'url', 'VORTEX_DB2_ORIGIN_URL_ADDRESS' => 'https://example.com/a.sql', 'VORTEX_DB2_PULL_FROM' => 'origin'];
    $db2_depot = ['VORTEX_DB2_DEPOT' => 'ftp', 'VORTEX_DB2_DEPOT_FTP_HOST' => 'ftp.example.com'];
    $files2 = ['VORTEX_FILES2_PULL_FROM' => 'origin'];

    return [
      'nothing configured' => [Dataset::Db, [], []],
      'depot' => [Dataset::Db, self::S3 + ['VORTEX_DB_PULL_FROM' => 'depot'], []],

      'provider: unknown' => [Dataset::Db, ['VORTEX_DB_ORIGIN' => 'gcs'], ['VORTEX_DB_ORIGIN must be 1 of acquia, ftp, lagoon, registry, s3, url, but it is "gcs" (.env).']],
      'provider: 2 of them' => [Dataset::Db, ['VORTEX_DB_DEPOT' => 's3,ftp'], ['VORTEX_DB_DEPOT must be 1 of ftp, registry, s3, but it is "s3,ftp" (.env).']],
      'provider: only an origin' => [Dataset::Files, ['VORTEX_FILES_DEPOT' => 'url'], ['VORTEX_FILES_DEPOT must be 1 of ftp, s3, but it is "url" (.env).']],
      'provider: credentials stay hidden' => [Dataset::Files, ['VORTEX_FILES_DEPOT' => 'ftp://u:p@host'], ['VORTEX_FILES_DEPOT must be 1 of ftp, s3, but it is "ftp://[redacted]@host" (.env).']],
      'number: 1' => [Dataset::Db, ['VORTEX_DB_DEPOT1' => 's3'], ['VORTEX_DB_DEPOT1 has a wrong number: the first one is VORTEX_DB_DEPOT and the next one is VORTEX_DB_DEPOT2.']],

      'registry: database' => [Dataset::Db, self::REGISTRY, []],
      'registry: files depot' => [Dataset::Files, ['VORTEX_FILES_DEPOT2' => 'registry'], ['VORTEX_FILES_DEPOT2 is "registry" (.env), but a registry only holds databases.']],
      'registry: files origin' => [Dataset::Files2, ['VORTEX_FILES2_ORIGIN' => 'registry'], ['VORTEX_FILES2_ORIGIN is "registry" (.env), but a registry only holds databases.']],

      'image storage: registry depot' => [Dataset::Db, $image + self::S3 + self::REGISTRY, []],
      'image storage: no depot' => [Dataset::Db, $image, [$image_problem]],
      'image storage: other depot' => [Dataset::Db, $image + self::S3, [$image_problem]],
      'image storage: registry is an origin' => [Dataset::Db, ['VORTEX_DB_STORAGE' => 'image', 'VORTEX_DB_ORIGIN' => 'registry'], [$image_problem]],
      'dump storage: no registry' => [Dataset::Db, ['VORTEX_DB_STORAGE' => 'dump'] + self::S3, []],

      'numbered dataset: both have a depot' => [Dataset::Db2, self::S3 + $db2_origin + $db2_depot, []],
      'numbered dataset: neither has a depot' => [Dataset::Db2, $db2_origin, []],
      'numbered dataset: does not exist' => [Dataset::Db2, self::S3, []],
      'numbered dataset: no depot' => [Dataset::Db2, self::S3 + $db2_origin, ['VORTEX_DB2_DEPOT is required, because VORTEX_DB_DEPOT is set.']],
      'numbered dataset: empty depot' => [Dataset::Db2, self::S3 + $db2_origin + ['VORTEX_DB2_DEPOT' => ''], ['VORTEX_DB2_DEPOT is required, because VORTEX_DB_DEPOT is set.']],
      'numbered dataset: files without a depot' => [Dataset::Files2, $files2 + ['VORTEX_FILES_DEPOT' => 's3'], ['VORTEX_FILES2_DEPOT is required, because VORTEX_FILES_DEPOT is set.']],
      'unnumbered dataset: only the numbered one has a depot' => [Dataset::Db, $db2_depot + ['VORTEX_DB_PULL_FROM' => 'prod'], []],

      'settings: missing' => [Dataset::Db, ['VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT_S3_REGION' => '', 'VORTEX_DB_PULL_FROM' => 'depot'], ['VORTEX_DB_DEPOT_S3_BUCKET is required, but it is not set.', 'VORTEX_DB_DEPOT_S3_REGION is required, but it is empty in .env.']],
      'settings: missing in a dataset that does not exist' => [Dataset::Db, ['VORTEX_DB_DEPOT' => 's3'], []],

      'all at once' => [Dataset::Db, ['VORTEX_DB_DEPOT01' => 's3', 'VORTEX_DB_STORAGE' => 'image', 'VORTEX_DB_PULL_FROM' => 'origin', 'VORTEX_DB_ORIGIN' => 'url'], [
        'VORTEX_DB_DEPOT01 has a wrong number: the first one is VORTEX_DB_DEPOT and the next one is VORTEX_DB_DEPOT2.',
        $image_problem,
        'VORTEX_DB_ORIGIN_URL_ADDRESS is required, but it is not set.',
      ],
      ],
    ];
  }

  #[DataProvider('dataProviderSharedLocations')]
  public function testSharedLocations(array $env, array $expected): void {
    $places = new Places(new Variables([], [], $env), Dataset::Db);

    $this->assertSame($expected, $places->findSharedLocations($places->all()['depot']));
  }

  public static function dataProviderSharedLocations(): array {
    $ftp = ['VORTEX_DB_DEPOT' => 'ftp', 'VORTEX_DB_DEPOT_FTP_HOST' => 'ftp.example.com', 'VORTEX_DB_DEPOT_FTP_DIR' => 'dumps'];
    $registry = ['VORTEX_DB_DEPOT' => 'registry', 'VORTEX_DB_DEPOT_REGISTRY_HOST' => 'ghcr.io', 'VORTEX_DB_DEPOT_REGISTRY_REPOSITORY' => 'myorg/mysite'];
    $problem = static fn(string $other): string => sprintf('VORTEX_DB_DEPOT and %s have the same location. Change VORTEX_DB_DEPOT_S3_BUCKET or VORTEX_DB_DEPOT_S3_PREFIX.', $other);

    return [
      'only 1 place' => [self::S3, []],
      's3: other bucket' => [self::S3 + ['VORTEX_DB_DEPOT2' => 's3', 'VORTEX_DB_DEPOT2_S3_BUCKET' => 'agency'], []],
      's3: other prefix' => [self::S3 + ['VORTEX_DB_DEPOT2' => 's3', 'VORTEX_DB_DEPOT2_S3_BUCKET' => 'mysite', 'VORTEX_DB_DEPOT2_S3_PREFIX' => 'db2/'], []],
      's3: same bucket' => [self::S3 + ['VORTEX_DB_DEPOT2' => 's3', 'VORTEX_DB_DEPOT2_S3_BUCKET' => 'mysite'], [$problem('VORTEX_DB_DEPOT2')]],
      's3: same prefix without a slash' => [
        self::S3 + ['VORTEX_DB_DEPOT_S3_PREFIX' => 'db/', 'VORTEX_DB_DEPOT2' => 's3', 'VORTEX_DB_DEPOT2_S3_BUCKET' => 'mysite', 'VORTEX_DB_DEPOT2_S3_PREFIX' => 'db'],
        [$problem('VORTEX_DB_DEPOT2')],
      ],
      's3: prefix with a slash in front' => [
        self::S3 + ['VORTEX_DB_DEPOT_S3_PREFIX' => '/db', 'VORTEX_DB_DEPOT2' => 's3', 'VORTEX_DB_DEPOT2_S3_BUCKET' => 'mysite', 'VORTEX_DB_DEPOT2_S3_PREFIX' => 'db'],
        [],
      ],
      's3: origin' => [self::S3 + ['VORTEX_DB_ORIGIN' => 's3', 'VORTEX_DB_ORIGIN_S3_BUCKET' => 'mysite'], [$problem('VORTEX_DB_ORIGIN')]],
      's3: other datasets' => [
        self::S3 + ['VORTEX_DB2_DEPOT' => 's3', 'VORTEX_DB2_DEPOT_S3_BUCKET' => 'mysite', 'VORTEX_FILES_DEPOT' => 's3', 'VORTEX_FILES_DEPOT_S3_BUCKET' => 'mysite'],
        [$problem('VORTEX_DB2_DEPOT'), $problem('VORTEX_FILES_DEPOT')],
      ],
      's3: buckets not set' => [['VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT2' => 's3'], []],
      'ftp: other directory' => [$ftp + ['VORTEX_DB_DEPOT2' => 'ftp', 'VORTEX_DB_DEPOT2_FTP_HOST' => 'ftp.example.com'], []],
      'ftp: same directory' => [
        $ftp + ['VORTEX_DB_DEPOT2' => 'ftp', 'VORTEX_DB_DEPOT2_FTP_HOST' => 'FTP.example.com', 'VORTEX_DB_DEPOT2_FTP_DIR' => '/dumps/'],
        ['VORTEX_DB_DEPOT and VORTEX_DB_DEPOT2 have the same location. Change VORTEX_DB_DEPOT_FTP_HOST or VORTEX_DB_DEPOT_FTP_DIR.'],
      ],
      'registry: other repository' => [$registry + ['VORTEX_DB2_DEPOT' => 'registry', 'VORTEX_DB2_DEPOT_REGISTRY_HOST' => 'ghcr.io', 'VORTEX_DB2_DEPOT_REGISTRY_REPOSITORY' => 'myorg/legacy'], []],
      'registry: same repository' => [
        $registry + ['VORTEX_DB2_DEPOT' => 'registry', 'VORTEX_DB2_DEPOT_REGISTRY_HOST' => 'ghcr.io', 'VORTEX_DB2_DEPOT_REGISTRY_REPOSITORY' => 'myorg/mysite'],
        ['VORTEX_DB_DEPOT and VORTEX_DB2_DEPOT have the same location. Change VORTEX_DB_DEPOT_REGISTRY_HOST or VORTEX_DB_DEPOT_REGISTRY_REPOSITORY.'],
      ],
      'different providers' => [self::S3 + ['VORTEX_DB_DEPOT2' => 'ftp', 'VORTEX_DB_DEPOT2_FTP_HOST' => 'mysite'], []],
    ];
  }

}
