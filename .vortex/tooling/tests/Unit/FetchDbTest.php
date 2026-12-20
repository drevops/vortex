<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use AlexSkrypnyk\File\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('scripts')]
class FetchDbTest extends UnitTestCase {

  /**
   * Path to the src directory.
   */
  protected static string $srcDir;

  protected function setUp(): void {
    parent::setUp();

    self::$srcDir = (string) realpath(__DIR__ . '/../../src');

    $this->envSet('VORTEX_FETCH_DB_SOURCE', 'url');
    $this->envSet('VORTEX_FETCH_DB_FORCE', '');
    $this->envSet('VORTEX_FETCH_DB_PROCEED', '1');
    $this->envSet('VORTEX_FETCH_DB_FILE', 'db.sql');
    $this->envSet('VORTEX_FETCH_DB_DIR', self::$tmp . '/data');
    $this->envSet('VORTEX_FETCH_DB_SEMAPHORE', '');
  }

  #[DataProvider('dataProviderEarlyPass')]
  public function testEarlyPass(\Closure $before, string $expected): void {
    $before($this);

    $this->runScriptEarlyPass('src/vortex-fetch-db', $expected);
  }

  public static function dataProviderEarlyPass(): array {
    return [
      'proceed not set' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_FETCH_DB_PROCEED', '0');
        },
        'expected' => 'Skipped database download',
      ],
      'proceed not set skips source validation' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_FETCH_DB_PROCEED', '0');
          $test->envSet('VORTEX_FETCH_DB_SOURCE', 'VORTEX_CONTAINER_REGISTRY');
        },
        'expected' => 'Skipped database download',
      ],
      'existing dump skips download' => [
        'before' => function (self $test): void {
          $db_dir = self::$tmp . '/data';
          File::mkdir($db_dir);
          File::dump($db_dir . '/db.sql', 'fake-dump');
          $test->mockPassthru([
            'cmd' => 'ls -Alh ' . escapeshellarg($db_dir) . ' 2>/dev/null || true',
            'result_code' => 0,
          ]);
        },
        'expected' => 'Download will not proceed',
      ],
      'existing dump names indexed force variable' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_DB_INDEX', '2');
          $db_dir = self::$tmp . '/data';
          File::mkdir($db_dir);
          File::dump($db_dir . '/db.sql', 'fake-dump');
          $test->mockPassthru([
            'cmd' => 'ls -Alh ' . escapeshellarg($db_dir) . ' 2>/dev/null || true',
            'result_code' => 0,
          ]);
        },
        'expected' => 'set VORTEX_FETCH_DB2_FORCE value to 1 to force download',
      ],
    ];
  }

  #[DataProvider('dataProviderSuccess')]
  public function testSuccess(\Closure $before, array $expected, ?\Closure $after = NULL): void {
    $before($this);

    $output = $this->runScript('src/vortex-fetch-db');

    foreach ($expected as $str) {
      $this->assertStringContainsString($str, $output);
    }

    if ($after instanceof \Closure) {
      $after($this);
    }
  }

  public static function dataProviderSuccess(): array {
    return [
      'default url source' => [
        'before' => function (self $test): void {
          $db_dir = self::$tmp . '/data';
          $test->mockPassthruMultiple([
            ['cmd' => self::$srcDir . '/vortex-fetch-db-url', 'result_code' => 0],
            ['cmd' => 'ls -Alh ' . escapeshellarg($db_dir) . ' || true', 'result_code' => 0],
          ]);
        },
        'expected' => ['Started database download.', 'Finished database download.'],
        'after' => NULL,
      ],
      'ftp source' => [
        'before' => function (self $test): void {
          $db_dir = self::$tmp . '/data';
          $test->envSet('VORTEX_FETCH_DB_SOURCE', 'ftp');
          $test->mockPassthruMultiple([
            ['cmd' => self::$srcDir . '/vortex-fetch-db-ftp', 'result_code' => 0],
            ['cmd' => 'ls -Alh ' . escapeshellarg($db_dir) . ' || true', 'result_code' => 0],
          ]);
        },
        'expected' => ['Finished database download.'],
        'after' => NULL,
      ],
      'acquia source' => self::sourceRoute('acquia', 'vortex-fetch-db-acquia'),
      'lagoon source' => self::sourceRoute('lagoon', 'vortex-fetch-db-lagoon'),
      'container_registry source' => self::sourceRoute('container_registry', 'vortex-fetch-db-container-registry'),
      's3 source' => self::sourceRoute('s3', 'vortex-fetch-db-s3'),
      'none source' => [
        'before' => function (self $test): void {
          $db_dir = self::$tmp . '/data';
          $test->envSet('VORTEX_FETCH_DB_SOURCE', 'none');
          $test->envSet('VORTEX_FETCH_DB_SEMAPHORE', self::$tmp . '/sem');
          $test->mockPassthruMultiple([
            ['cmd' => 'ls -Alh ' . escapeshellarg($db_dir) . ' || true', 'result_code' => 0],
          ]);
        },
        'expected' => ['Started database download.', 'Skipped fetching as VORTEX_FETCH_DB_SOURCE is set to "none".', 'Finished database download.'],
        'after' => function (self $test): void {
          $test->assertFileExists(self::$tmp . '/sem');
        },
      ],
      'existing dump force override' => [
        'before' => function (self $test): void {
          $db_dir = self::$tmp . '/data';
          File::mkdir($db_dir);
          File::dump($db_dir . '/db.sql', 'fake-dump');
          $test->envSet('VORTEX_FETCH_DB_FORCE', '1');
          $test->mockPassthruMultiple([
            ['cmd' => 'ls -Alh ' . escapeshellarg($db_dir) . ' 2>/dev/null || true', 'result_code' => 0],
            ['cmd' => self::$srcDir . '/vortex-fetch-db-url', 'result_code' => 0],
            ['cmd' => 'ls -Alh ' . escapeshellarg($db_dir) . ' || true', 'result_code' => 0],
          ]);
        },
        'expected' => ['Will download a fresh copy', 'Finished database download.'],
        'after' => NULL,
      ],
      'semaphore created' => [
        'before' => function (self $test): void {
          $db_dir = self::$tmp . '/data';
          $test->envSet('VORTEX_FETCH_DB_SEMAPHORE', self::$tmp . '/sem');
          $test->mockPassthruMultiple([
            ['cmd' => self::$srcDir . '/vortex-fetch-db-url', 'result_code' => 0],
            ['cmd' => 'ls -Alh ' . escapeshellarg($db_dir) . ' || true', 'result_code' => 0],
          ]);
        },
        'expected' => ['Finished database download.'],
        'after' => function (self $test): void {
          $test->assertFileExists(self::$tmp . '/sem');
        },
      ],
    ];
  }

  #[DataProvider('dataProviderStore')]
  public function testStore(array $env, string $script, array $expected, array $not_expected = []): void {
    $this->envUnsetMultiple(['VORTEX_PUSH_DB_PROCEED', 'VORTEX_FETCH_DB_STORE', 'VORTEX_FETCH_DB_FRESH', 'VORTEX_DB_INDEX']);
    $this->envSetMultiple($env);

    $db_dir = self::$tmp . '/data';
    if (isset($env['VORTEX_FETCH_DB3_DIR'])) {
      $db_dir = self::$tmp . '/' . $env['VORTEX_FETCH_DB3_DIR'];
      $this->envSet('VORTEX_FETCH_DB3_DIR', $db_dir);
    }

    $this->mockPassthruMultiple([
      ['cmd' => self::$srcDir . '/' . $script, 'result_code' => 0],
      ['cmd' => 'ls -Alh ' . escapeshellarg($db_dir) . ' || true', 'result_code' => 0],
    ]);

    $output = $this->runScript('src/vortex-fetch-db');

    foreach ($expected as $str) {
      $this->assertStringContainsString($str, $output);
    }

    foreach ($not_expected as $str) {
      $this->assertStringNotContainsString($str, $output);
    }
  }

  public static function dataProviderStore(): array {
    return [
      'ftp store without a push' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 'ftp'],
        'vortex-fetch-db-ftp',
        ['Fetching from the ftp store in VORTEX_FETCH_DB_STORE.', 'Fetched database from the "ftp" source.', 'Finished database download.'],
        ['last refresh'],
      ],
      's3 store without a push' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 's3', 'VORTEX_PUSH_DB_PROCEED' => '0'],
        'vortex-fetch-db-s3',
        ['Fetching from the s3 store in VORTEX_FETCH_DB_STORE.', 'Fetched database from the "s3" source.'],
      ],
      'ftp store with a push' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 'ftp', 'VORTEX_PUSH_DB_PROCEED' => '1'],
        'vortex-fetch-db-lagoon',
        ['Fetching from the lagoon source to refresh the ftp store as VORTEX_PUSH_DB_PROCEED is set to 1.', 'Fetched database from the "lagoon" source.'],
      ],
      's3 store with a push' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'url', 'VORTEX_FETCH_DB_STORE' => 's3', 'VORTEX_PUSH_DB_PROCEED' => '1'],
        'vortex-fetch-db-url',
        ['Fetching from the url source to refresh the s3 store as VORTEX_PUSH_DB_PROCEED is set to 1.', 'Fetched database from the "url" source.'],
      ],
      'indexed store' => [
        ['VORTEX_DB_INDEX' => '3', 'VORTEX_FETCH_DB3_SOURCE' => 'url', 'VORTEX_FETCH_DB3_STORE' => 's3', 'VORTEX_FETCH_DB_STORE' => 'ftp', 'VORTEX_FETCH_DB3_DIR' => 'db3'],
        'vortex-fetch-db-s3',
        ['Fetching from the s3 store in VORTEX_FETCH_DB3_STORE.', 'Fetched database from the "s3" source.'],
      ],
      'fresh fetch from the store' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 'ftp', 'VORTEX_FETCH_DB_FRESH' => '1'],
        'vortex-fetch-db-ftp',
        ['The ftp store holds the database from its last refresh. Run the database refresh in CI to store a fresh database first.', 'Fetched database from the "ftp" source.'],
      ],
      'no store' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'ftp', 'VORTEX_PUSH_DB_PROCEED' => '1', 'VORTEX_FETCH_DB_STORE' => ''],
        'vortex-fetch-db-ftp',
        ['Fetched database from the "ftp" source.'],
        ['Fetching from the'],
      ],
    ];
  }

  #[DataProvider('dataProviderStoreError')]
  public function testStoreError(array $env, string $expected): void {
    $this->envUnsetMultiple(['VORTEX_PUSH_DB_PROCEED', 'VORTEX_DB_INDEX']);
    $this->envSet('VORTEX_FETCH_DB_SEMAPHORE', self::$tmp . '/sem');
    $this->envSetMultiple($env);

    try {
      $this->runScriptError('src/vortex-fetch-db', $expected);
    }
    finally {
      $this->assertFileDoesNotExist(self::$tmp . '/sem');
    }
  }

  public static function dataProviderStoreError(): array {
    $message = 'The database store in VORTEX_FETCH_DB_STORE is refreshed from a database dump file, but VORTEX_FETCH_DB_SOURCE is "%s". Set the source to another source of the dump file: url, ftp, acquia, lagoon or s3.';

    return [
      'unsupported store' => [['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 'gdrive'], 'Unsupported database store "gdrive" in VORTEX_FETCH_DB_STORE. Use one of: ftp, s3.'],
      'source is the store' => [['VORTEX_FETCH_DB_SOURCE' => 'ftp', 'VORTEX_FETCH_DB_STORE' => 'ftp'], sprintf($message, 'ftp')],
      'container registry source' => [['VORTEX_FETCH_DB_SOURCE' => 'container_registry', 'VORTEX_FETCH_DB_STORE' => 'ftp'], sprintf($message, 'container_registry')],
      'none source' => [['VORTEX_FETCH_DB_SOURCE' => 'none', 'VORTEX_FETCH_DB_STORE' => 'ftp', 'VORTEX_PUSH_DB_PROCEED' => '1'], sprintf($message, 'none')],
      'indexed source is the store' => [['VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_SOURCE' => 's3', 'VORTEX_FETCH_DB2_STORE' => 's3'], 'The database store in VORTEX_FETCH_DB2_STORE is refreshed from a database dump file, but VORTEX_FETCH_DB2_SOURCE is "s3".'],
    ];
  }

  #[DataProvider('dataProviderError')]
  public function testError(\Closure $before, string $expected): void {
    $before($this);

    $this->runScriptError('src/vortex-fetch-db', $expected);
  }

  public static function dataProviderError(): array {
    return [
      'invalid source' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_FETCH_DB_SOURCE', 'VORTEX_CONTAINER_REGISTRY');
        },
        'expected' => 'Unsupported database source "VORTEX_CONTAINER_REGISTRY" in VORTEX_FETCH_DB_SOURCE. Use one of: url, ftp, acquia, lagoon, container_registry, s3, none.',
      ],
      'invalid source with an existing dump' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_FETCH_DB_SOURCE', 'VORTEX_CONTAINER_REGISTRY');
          $db_dir = self::$tmp . '/data';
          File::mkdir($db_dir);
          File::dump($db_dir . '/db.sql', 'fake-dump');
        },
        'expected' => 'Unsupported database source "VORTEX_CONTAINER_REGISTRY" in VORTEX_FETCH_DB_SOURCE.',
      ],
      'invalid indexed source' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_DB_INDEX', '2');
          $test->envSet('VORTEX_FETCH_DB2_SOURCE', 'sftp');
        },
        'expected' => 'Unsupported database source "sftp" in VORTEX_FETCH_DB2_SOURCE. Use one of: url, ftp, acquia, lagoon, container_registry, s3, none.',
      ],
      'source script fails' => [
        'before' => function (self $test): void {
          $test->mockPassthru([
            'cmd' => self::$srcDir . '/vortex-fetch-db-url',
            'result_code' => 1,
          ]);
        },
        'expected' => 'Failed to download database',
      ],
    ];
  }

  /**
   * Build a success case that routes a source to its fetch script.
   */
  protected static function sourceRoute(string $source, string $script): array {
    return [
      'before' => function (self $test) use ($source, $script): void {
        $db_dir = self::$tmp . '/data';
        $test->envSet('VORTEX_FETCH_DB_SOURCE', $source);
        $test->mockPassthruMultiple([
          ['cmd' => self::$srcDir . '/' . $script, 'result_code' => 0],
          ['cmd' => 'ls -Alh ' . escapeshellarg($db_dir) . ' || true', 'result_code' => 0],
        ]);
      },
      'expected' => [sprintf('Fetched database from the "%s" source.', $source), 'Finished database download.'],
      'after' => NULL,
    ];
  }

}
