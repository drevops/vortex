<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\PlaceKind;
use DrevOps\VortexTooling\Provider;
use DrevOps\VortexTooling\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the settings of a place.
 */
#[CoversClass(Place::class)]
#[CoversClass(PlaceKind::class)]
#[CoversClass(Provider::class)]
#[Group('cli')]
class PlaceTest extends UnitTestCase {

  #[DataProvider('dataProviderSettings')]
  public function testSettings(Dataset $dataset, PlaceKind $kind, Provider $provider, array $required, array $defaults): void {
    $place = new Place($dataset, $kind, '2', $provider, new Variables([], [], []));
    $prefix = sprintf('VORTEX_%s_%s2_%s_', $dataset->value, $kind->value, strtoupper($provider->value));

    $this->assertTrue($provider->supports($kind));
    $this->assertSame($required, $provider->getRequired($kind, $dataset));
    $this->assertEqualsCanonicalizing(array_keys($defaults), array_keys($provider->getDefaults($kind, $dataset)));

    foreach ($required as $setting) {
      $this->assertNull($place->find($setting));
      $this->assertSame($prefix . $setting, $place->settingVariable($setting));
    }

    foreach ($defaults as $setting => $default) {
      $this->assertSame($default, $place->find($setting)?->value);
    }
  }

  public static function dataProviderSettings(): array {
    $ssh = ['SSH_FILE' => NULL, 'SSH_FINGERPRINT' => '', 'SSH_KEY' => ''];
    $lagoon = $ssh + ['INSTANCE' => 'amazeeio', 'INSTANCE_GRAPHQL' => 'https://api.lagoon.amazeeio.cloud/graphql', 'SSH_HOST' => 'ssh.lagoon.amazeeio.cloud', 'SSH_PORT' => '32222'];
    $ftp = ['PORT' => '21', 'TLS' => '1', 'DIR' => ''];

    return [
      'acquia origin, database' => [Dataset::Db, PlaceKind::Origin, Provider::Acquia, ['KEY', 'SECRET', 'APP_NAME', 'ENVIRONMENT', 'DB_NAME'], $ssh + ['BACKUP_WAIT_INTERVAL' => '10', 'BACKUP_MAX_WAIT' => '600']],
      'acquia origin, files' => [Dataset::Files2, PlaceKind::Origin, Provider::Acquia, ['KEY', 'SECRET', 'APP_NAME', 'ENVIRONMENT', 'REMOTE_DIR'], $ssh],
      'lagoon origin, database' => [Dataset::Db2, PlaceKind::Origin, Provider::Lagoon, ['PROJECT', 'ENVIRONMENT'], $lagoon + ['REUSE_MAX_AGE' => '86400', 'STATUS_RETRIES' => '600', 'STATUS_INTERVAL' => '10', 'DOWNLOAD_TIMEOUT' => '600']],
      'lagoon origin, files' => [Dataset::Files, PlaceKind::Origin, Provider::Lagoon, ['PROJECT', 'ENVIRONMENT'], $lagoon + ['REMOTE_DIR' => '/app/web/sites/default/files']],
      'ftp origin' => [Dataset::Db, PlaceKind::Origin, Provider::Ftp, ['HOST', 'USER', 'PASS', 'FILE'], $ftp],
      'ftp depot' => [Dataset::Files, PlaceKind::Depot, Provider::Ftp, ['HOST', 'USER', 'PASS'], $ftp],
      's3 origin' => [Dataset::Files2, PlaceKind::Origin, Provider::S3, ['KEY', 'SECRET', 'BUCKET', 'REGION', 'FILE'], ['PREFIX' => '']],
      's3 depot' => [Dataset::Db, PlaceKind::Depot, Provider::S3, ['KEY', 'SECRET', 'BUCKET', 'REGION'], ['PREFIX' => '', 'STORAGE_CLASS' => 'STANDARD']],
      'registry origin' => [Dataset::Db, PlaceKind::Origin, Provider::Registry, ['HOST', 'REPOSITORY', 'USER', 'PASS'], []],
      'registry depot' => [Dataset::Db, PlaceKind::Depot, Provider::Registry, ['HOST', 'REPOSITORY', 'USER', 'PASS', 'BASE'], []],
      'url origin' => [Dataset::Db, PlaceKind::Origin, Provider::Url, ['ADDRESS'], ['UNZIP_PASSWORD' => '']],
    ];
  }

  #[DataProvider('dataProviderGet')]
  public function testGet(string $setting, array $env, string $expected): void {
    $this->assertSame($expected, $this->createDepot(Provider::S3, $env)->get($setting));
  }

  public static function dataProviderGet(): array {
    return [
      'set' => ['BUCKET', ['VORTEX_DB_DEPOT_S3_BUCKET' => 'mysite'], 'mysite'],
      'default' => ['STORAGE_CLASS', [], 'STANDARD'],
      'over the default' => ['STORAGE_CLASS', ['VORTEX_DB_DEPOT_S3_STORAGE_CLASS' => 'GLACIER'], 'GLACIER'],
      'empty hides the default' => ['STORAGE_CLASS', ['VORTEX_DB_DEPOT_S3_STORAGE_CLASS' => ''], ''],
      'setting of another place is not used' => ['PREFIX', ['VORTEX_DB_DEPOT2_S3_PREFIX' => 'db/', 'VORTEX_DB_ORIGIN_S3_PREFIX' => 'db/'], ''],
    ];
  }

  /**
   * Tests the settings that cannot be read.
   *
   * @param string $setting
   *   The setting.
   * @param array<string, string> $env
   *   The variables.
   * @param class-string<\Throwable> $exception
   *   The expected exception.
   * @param string $expected
   *   The expected message.
   */
  #[DataProvider('dataProviderGetRefused')]
  public function testGetRefused(string $setting, array $env, string $exception, string $expected): void {
    $this->expectException($exception);
    $this->expectExceptionMessage($expected);

    $this->createDepot(Provider::S3, $env)->get($setting);
  }

  public static function dataProviderGetRefused(): array {
    return [
      'credential not set' => ['KEY', [], \UnexpectedValueException::class, 'VORTEX_DB_DEPOT_S3_KEY is required, but it is not set.'],
      'credential empty' => ['SECRET', ['VORTEX_DB_DEPOT_S3_SECRET' => ''], \UnexpectedValueException::class, 'VORTEX_DB_DEPOT_S3_SECRET is required, but it is empty in .env.'],
      'setting of another provider' => ['HOST', [], \LogicException::class, 'VORTEX_DB_DEPOT_S3_HOST is not a setting of VORTEX_DB_DEPOT.'],
      'setting of an origin' => ['FILE', [], \LogicException::class, 'VORTEX_DB_DEPOT_S3_FILE is not a setting of VORTEX_DB_DEPOT.'],
    ];
  }

  public function testFindMissingLeavesOutCredentials(): void {
    $this->assertSame([
      'VORTEX_DB_DEPOT_S3_BUCKET is required, but it is not set.',
      'VORTEX_DB_DEPOT_S3_REGION is required, but it is not set.',
    ], $this->createDepot(Provider::S3, [])->findMissing());
  }

  #[DataProvider('dataProviderKeepDays')]
  public function testKeepDays(array $env, ?int $expected): void {
    $this->assertSame($expected, $this->createDepot(Provider::S3, $env)->getKeepDays());
  }

  public static function dataProviderKeepDays(): array {
    return [
      'default' => [[], 3],
      'set' => [['VORTEX_DB_DEPOT_KEEP_DAYS' => '14'], 14],
      'zero' => [['VORTEX_DB_DEPOT_KEEP_DAYS' => '0'], 0],
      'empty keeps every copy' => [['VORTEX_DB_DEPOT_KEEP_DAYS' => ''], NULL],
    ];
  }

  #[DataProvider('dataProviderKeepDaysRefused')]
  public function testKeepDaysRefused(string $value): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage(sprintf('VORTEX_DB_DEPOT_KEEP_DAYS must be a whole number of days, but it is "%s" (.env).', $value));

    $this->createDepot(Provider::S3, ['VORTEX_DB_DEPOT_KEEP_DAYS' => $value])->getKeepDays();
  }

  public static function dataProviderKeepDaysRefused(): array {
    return [
      'negative' => ['-1'],
      'text' => ['week'],
    ];
  }

  public function testKeepDaysOfOrigin(): void {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('VORTEX_DB_ORIGIN is not a depot.');

    (new Place(Dataset::Db, PlaceKind::Origin, '', Provider::S3, new Variables([], [], [])))->getKeepDays();
  }

  #[DataProvider('dataProviderBaseFallback')]
  public function testBaseFallback(Dataset $dataset, array $env, ?string $expected): void {
    $place = new Place($dataset, PlaceKind::Depot, '', Provider::Registry, new Variables([], [], $env));

    $this->assertSame($expected, $place->find('BASE')?->value);
  }

  public static function dataProviderBaseFallback(): array {
    $db = ['VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT2' => 'registry', 'VORTEX_DB_DEPOT2_REGISTRY_BASE' => 'base:db', 'VORTEX_DB_DEPOT3' => 'registry', 'VORTEX_DB_DEPOT3_REGISTRY_BASE' => 'base:other'];

    return [
      'own value' => [Dataset::Db2, $db + ['VORTEX_DB2_DEPOT_REGISTRY_BASE' => 'base:db2'], 'base:db2'],
      'first registry depot of the unnumbered database' => [Dataset::Db2, $db, 'base:db'],
      'empty does not fall back' => [Dataset::Db2, $db + ['VORTEX_DB2_DEPOT_REGISTRY_BASE' => ''], ''],
      'no registry depot to fall back to' => [Dataset::Db2, ['VORTEX_DB_DEPOT' => 's3'], NULL],
      'unnumbered database has no fallback' => [Dataset::Db, $db, NULL],
    ];
  }

  /**
   * Creates the first depot of the database.
   */
  protected function createDepot(Provider $provider, array $env): Place {
    return new Place(Dataset::Db, PlaceKind::Depot, '', $provider, new Variables([], [], $env));
  }

}
