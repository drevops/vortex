<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\ScriptVariables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the variables that the scripts receive from the project's ones.
 */
#[CoversClass(ScriptVariables::class)]
#[Group('helpers')]
class ScriptVariablesTest extends UnitTestCase {

  #[DataProvider('dataProviderDerive')]
  public function testDerive(array $variables, array $expected): void {
    $derived = ScriptVariables::derive($variables);

    foreach ($expected as $name => $value) {
      $this->assertSame($value, $derived[$name] ?? NULL, $name);
    }
  }

  public static function dataProviderDerive(): array {
    $url = ['VORTEX_DB_PULL_FROM' => 'origin', 'VORTEX_DB_ORIGIN' => 'url', 'VORTEX_DB_ORIGIN_URL_ADDRESS' => 'https://example.com/db.sql'];
    $lagoon = ['VORTEX_HOSTING' => 'lagoon', 'VORTEX_HOSTING_LAGOON_PROJECT' => 'mysite', 'VORTEX_DB_PULL_FROM' => 'prod'];
    $acquia = ['VORTEX_HOSTING' => 'acquia', 'VORTEX_HOSTING_ACQUIA_APP_NAME' => 'app', 'VORTEX_HOSTING_ACQUIA_KEY' => 'key', 'VORTEX_HOSTING_ACQUIA_SECRET' => 'secret', 'VORTEX_HOSTING_ACQUIA_DB_NAME' => 'mydb', 'VORTEX_DB_PULL_FROM' => 'prod'];
    $registry = ['VORTEX_DB_STORAGE' => 'image', 'VORTEX_DB_DEPOT2' => 'registry', 'VORTEX_DB_DEPOT2_REGISTRY_HOST' => 'ghcr.io', 'VORTEX_DB_DEPOT2_REGISTRY_USER' => 'user', 'VORTEX_DB_DEPOT2_REGISTRY_PASS' => 'pass', 'VORTEX_DB_PULL_FROM' => 'depot2'];

    return [
      'url' => [$url, [
        'VORTEX_FETCH_DB_SOURCE' => 'url',
        'VORTEX_FETCH_DB_STORE' => '',
        'VORTEX_FETCH_DB_URL' => 'https://example.com/db.sql',
        'VORTEX_FETCH_DB_FILE' => 'db.sql',
        'VORTEX_FETCH_DB2_SOURCE' => NULL,
        'VORTEX_FETCH_FILES_SOURCE' => NULL,
        'VORTEX_PROVISION_SANITIZE_DB_SKIP' => NULL,
      ]],
      'ftp' => [
        ['VORTEX_DB_PULL_FROM' => 'origin', 'VORTEX_DB_ORIGIN' => 'ftp', 'VORTEX_DB_ORIGIN_FTP_HOST' => 'ftp.example.com', 'VORTEX_DB_ORIGIN_FTP_FILE' => 'client.sql'],
        ['VORTEX_FETCH_DB_SOURCE' => 'ftp', 'VORTEX_FETCH_DB_FTP_HOST' => 'ftp.example.com', 'VORTEX_FETCH_DB_FTP_FILE' => 'client.sql', 'VORTEX_FETCH_DB_FTP_PORT' => '21', 'VORTEX_FETCH_DB_FTP_TLS' => '1'],
      ],
      's3' => [
        ['VORTEX_DB_PULL_FROM' => 'origin', 'VORTEX_DB_ORIGIN' => 's3', 'VORTEX_DB_ORIGIN_S3_KEY' => 'key', 'VORTEX_DB_ORIGIN_S3_SECRET' => 'secret', 'VORTEX_DB_ORIGIN_S3_FILE' => 'client.sql'],
        ['VORTEX_FETCH_DB_SOURCE' => 's3', 'VORTEX_FETCH_DB_S3_ACCESS_KEY' => 'key', 'VORTEX_FETCH_DB_S3_SECRET_KEY' => 'secret', 'VORTEX_FETCH_DB_S3_DB_FILE' => 'client.sql'],
      ],
      'lagoon' => [$lagoon + ['VORTEX_HOSTING_LAGOON_SSH_FILE' => '/key', 'VORTEX_HOSTING_LAGOON_SSH_HOST' => 'ssh.example.com'], [
        'LAGOON_PROJECT' => 'mysite',
        'VORTEX_FETCH_DB_SOURCE' => 'lagoon',
        'VORTEX_FETCH_DB_ENVIRONMENT' => 'main',
        'VORTEX_FETCH_DB_SSH_FILE' => '/key',
        'VORTEX_FETCH_DB_LAGOON_SSH_HOST' => 'ssh.example.com',
        'VORTEX_FETCH_FILES_LAGOON_SSH_HOST' => 'ssh.example.com',
      ]],
      'lagoon with its own production branch' => [$lagoon + ['VORTEX_ENVIRONMENT_PROD' => 'release/*, live'], ['VORTEX_FETCH_DB_ENVIRONMENT' => 'live']],
      'lagoon branch' => [['VORTEX_DB_PULL_FROM' => 'feature/a'] + $lagoon, ['VORTEX_FETCH_DB_ENVIRONMENT' => 'feature/a']],
      'acquia' => [$acquia, [
        'VORTEX_FETCH_DB_SOURCE' => 'acquia',
        'VORTEX_FETCH_DB_ENVIRONMENT' => 'prod',
        'VORTEX_FETCH_DB_ACQUIA_DB_NAME' => 'mydb',
        'VORTEX_ACQUIA_APP_NAME' => 'app',
        'VORTEX_ACQUIA_KEY' => 'key',
        'VORTEX_ACQUIA_SECRET' => 'secret',
      ]],
      'acquia and an s3 depot' => [['VORTEX_DB_PULL_FROM' => 'depot', 'VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT_S3_BUCKET' => 'bucket', 'VORTEX_DB_PUSH_TO' => 'depot'] + $acquia, [
        'VORTEX_FETCH_DB_SOURCE' => 'acquia',
        'VORTEX_FETCH_DB_STORE' => 's3',
        'VORTEX_FETCH_DB_ENVIRONMENT' => 'prod',
        'VORTEX_FETCH_DB_S3_BUCKET' => 'bucket',
        'VORTEX_PUSH_DB_DESTINATIONS' => '',
      ]],
      'other hosting' => [['VORTEX_HOSTING' => 'acquia', 'VORTEX_DB_PULL_FROM' => 'origin', 'VORTEX_DB_ORIGIN' => 'lagoon', 'VORTEX_DB_ORIGIN_LAGOON_PROJECT' => 'client', 'VORTEX_DB_ORIGIN_LAGOON_ENVIRONMENT' => 'live'], [
        'VORTEX_FETCH_DB_SOURCE' => 'lagoon',
        'VORTEX_FETCH_DB_LAGOON_PROJECT' => 'client',
        'VORTEX_FETCH_DB_ENVIRONMENT' => 'live',
      ]],
      '2 depots' => [['VORTEX_DB_DEPOT' => 'ftp', 'VORTEX_DB_DEPOT_FTP_HOST' => 'ftp.example.com', 'VORTEX_DB_DEPOT2' => 's3', 'VORTEX_DB_DEPOT2_S3_BUCKET' => 'bucket', 'VORTEX_DB_PUSH_TO' => 'depot, depot2', 'VORTEX_DB_PULL_FROM' => 'depot'] + $url, [
        'VORTEX_FETCH_DB_SOURCE' => 'url',
        'VORTEX_FETCH_DB_STORE' => 'ftp',
        'VORTEX_PUSH_DB_DESTINATIONS' => 's3',
        'VORTEX_PUSH_DB_S3_BUCKET' => 'bucket',
        'VORTEX_FETCH_DB_FTP_HOST' => 'ftp.example.com',
        'VORTEX_FETCH_DB_FTP_FILE' => 'db.sql',
      ]],
      'origin and depot on 2 servers' => [
        [
          'VORTEX_DB_PULL_FROM' => 'origin',
          'VORTEX_DB_ORIGIN' => 'ftp',
          'VORTEX_DB_ORIGIN_FTP_HOST' => 'client.example.com',
          'VORTEX_DB_ORIGIN_FTP_TLS' => '0',
          'VORTEX_DB_DEPOT' => 'ftp',
          'VORTEX_DB_DEPOT_FTP_HOST' => 'ftp.example.com',
          'VORTEX_DB_DEPOT_FTP_USER' => 'user',
          'VORTEX_DB_DEPOT_FTP_PASS' => 'pass',
        ],
        [
          'VORTEX_FETCH_DB_FTP_HOST' => 'client.example.com',
          'VORTEX_FETCH_DB_FTP_TLS' => '0',
          'VORTEX_FETCH_DB_FTP_USER' => NULL,
          'VORTEX_FETCH_DB_FTP_PASS' => NULL,
          'VORTEX_PUSH_DB_FTP_HOST' => 'ftp.example.com',
          'VORTEX_PUSH_DB_FTP_USER' => 'user',
          'VORTEX_PUSH_DB_FTP_PASS' => 'pass',
          'VORTEX_PUSH_DB_FTP_TLS' => '1',
          'VORTEX_PUSH_DB_FTP_FILE' => 'db.sql',
        ],
      ],
      '2 depots with 1 provider' => [
        ['VORTEX_DB_PULL_FROM' => 'depot', 'VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT_S3_BUCKET' => 'first', 'VORTEX_DB_DEPOT2' => 's3', 'VORTEX_DB_DEPOT2_S3_BUCKET' => 'second', 'VORTEX_DB_DEPOT2_S3_KEY' => 'key'],
        ['VORTEX_FETCH_DB_S3_BUCKET' => 'first', 'VORTEX_FETCH_DB_S3_ACCESS_KEY' => NULL, 'VORTEX_PUSH_DB_S3_BUCKET' => 'first', 'VORTEX_PUSH_DB_S3_ACCESS_KEY' => NULL],
      ],
      'second depot with the same provider' => [
        ['VORTEX_DB_PULL_FROM' => 'depot2', 'VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT_S3_BUCKET' => 'first', 'VORTEX_DB_DEPOT2' => 's3', 'VORTEX_DB_DEPOT2_S3_BUCKET' => 'second'],
        ['VORTEX_FETCH_DB_STORE' => 's3', 'VORTEX_FETCH_DB_S3_BUCKET' => 'second', 'VORTEX_PUSH_DB_S3_BUCKET' => 'second'],
      ],
      'push to the second depot with the same provider' => [
        ['VORTEX_DB_PULL_FROM' => 'origin', 'VORTEX_DB_ORIGIN' => 'url', 'VORTEX_DB_PUSH_TO' => 'depot2', 'VORTEX_DB_DEPOT' => 'ftp', 'VORTEX_DB_DEPOT_FTP_HOST' => 'first.example.com', 'VORTEX_DB_DEPOT2' => 'ftp', 'VORTEX_DB_DEPOT2_FTP_HOST' => 'second.example.com'],
        ['VORTEX_PUSH_DB_DESTINATIONS' => 'ftp', 'VORTEX_PUSH_DB_FTP_HOST' => 'second.example.com'],
      ],
      'databases in 2 registries' => [
        ['VORTEX_DB_PULL_FROM' => 'depot', 'VORTEX_DB_DEPOT' => 'registry', 'VORTEX_DB_DEPOT_REGISTRY_HOST' => 'docker.io', 'VORTEX_DB2_PULL_FROM' => 'depot', 'VORTEX_DB2_DEPOT' => 'registry', 'VORTEX_DB2_DEPOT_REGISTRY_HOST' => 'ghcr.io', 'VORTEX_DB2_DEPOT_REGISTRY_USER' => 'user', 'VORTEX_DB2_DEPOT_REGISTRY_PASS' => 'pass'],
        ['VORTEX_CONTAINER_REGISTRY' => 'docker.io', 'VORTEX_CONTAINER_REGISTRY_USER' => '', 'VORTEX_CONTAINER_REGISTRY_PASS' => ''],
      ],
      'environment of a project with an origin' => [
        ['VORTEX_DB_PULL_FROM' => 'stage', 'VORTEX_DB_ORIGIN' => 'url'] + $lagoon,
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_ENVIRONMENT' => 'stage'],
      ],
      'image' => [$registry, [
        'VORTEX_FETCH_DB_SOURCE' => 'container_registry',
        'VORTEX_FETCH_DB_STORE' => '',
        'VORTEX_CONTAINER_REGISTRY' => 'ghcr.io',
        'VORTEX_CONTAINER_REGISTRY_USER' => 'user',
        'VORTEX_CONTAINER_REGISTRY_PASS' => 'pass',
        'VORTEX_REFRESH_DB_SOURCE' => 'none',
        'VORTEX_REFRESH_DB_PROCEED' => '',
      ]],
      'image filled from a url' => [['VORTEX_DB_ORIGIN' => 'url', 'VORTEX_DB_PUSH_TO' => 'depot2'] + $registry, ['VORTEX_FETCH_DB_SOURCE' => 'container_registry', 'VORTEX_REFRESH_DB_SOURCE' => 'url', 'VORTEX_REFRESH_DB_PROCEED' => '1']],
      'nothing to pull' => [['VORTEX_HOSTING' => 'lagoon', 'VORTEX_DB_PULL_FROM' => ''], ['VORTEX_FETCH_DB_SOURCE' => 'none']],
      'second database' => [['VORTEX_DB2_PULL_FROM' => 'origin', 'VORTEX_DB2_ORIGIN' => 'url', 'VORTEX_DB2_ORIGIN_URL_ADDRESS' => 'https://example.com/db2.sql'], [
        'VORTEX_FETCH_DB2_SOURCE' => 'url',
        'VORTEX_FETCH_DB2_URL' => 'https://example.com/db2.sql',
        'VORTEX_FETCH_DB2_FILE' => 'db2.sql',
        'VORTEX_FETCH_DB_SOURCE' => NULL,
      ]],
      'files from a url' => [['VORTEX_FILES_PULL_FROM' => 'origin', 'VORTEX_FILES_ORIGIN' => 'url', 'VORTEX_FILES_ORIGIN_URL_ADDRESS' => 'https://example.com/files.tar.gz'], [
        'VORTEX_FETCH_FILES_SOURCE' => 'url',
        'VORTEX_FETCH_FILES_URL' => 'https://example.com/files.tar.gz',
      ]],
      'files from the hosting' => [['VORTEX_FILES_PULL_FROM' => 'prod'] + $acquia, ['VORTEX_FETCH_FILES_SOURCE' => 'acquia', 'VORTEX_FETCH_FILES_ENVIRONMENT' => 'prod']],
      'sanitizing is off' => [['VORTEX_PROVISION_SANITIZE' => '0'], ['VORTEX_PROVISION_SANITIZE_DB_SKIP' => '1']],
      'sanitizing is on' => [['VORTEX_PROVISION_SANITIZE' => '1'], ['VORTEX_PROVISION_SANITIZE_DB_SKIP' => NULL]],
    ];
  }

  #[DataProvider('dataProviderCommittedSanitize')]
  public function testCommittedSanitize(array $committed, ?string $expected): void {
    $derived = ScriptVariables::derive(['VORTEX_PROVISION_SANITIZE' => '0'], $committed);

    $this->assertSame($expected, $derived['VORTEX_PROVISION_SANITIZE_DB_SKIP'] ?? NULL);
  }

  public static function dataProviderCommittedSanitize(): array {
    return [
      'not committed' => [[], '1'],
      'on in the committed file' => [['VORTEX_PROVISION_SANITIZE' => '1'], '1'],
      'off in the committed file' => [['VORTEX_PROVISION_SANITIZE' => '0'], NULL],
      'empty in the committed file' => [['VORTEX_PROVISION_SANITIZE' => ''], NULL],
    ];
  }

  public function testDeriveKeepsWhatIsSet(): void {
    $derived = ScriptVariables::derive([
      'VORTEX_DB_PULL_FROM' => 'depot',
      'VORTEX_DB_DEPOT' => 's3',
      'VORTEX_FETCH_DB_STORE' => '',
      'VORTEX_FETCH_DB_SOURCE' => 'ftp',
    ]);

    $this->assertArrayNotHasKey('VORTEX_FETCH_DB_STORE', $derived);
    $this->assertArrayNotHasKey('VORTEX_FETCH_DB_SOURCE', $derived);
  }

}
