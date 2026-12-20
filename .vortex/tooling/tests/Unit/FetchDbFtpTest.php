<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use AlexSkrypnyk\File\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('scripts')]
class FetchDbFtpTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envSet('VORTEX_FETCH_DB_FTP_USER', 'testuser');
    $this->envSet('VORTEX_FETCH_DB_FTP_PASS', 'testpass');
    $this->envSet('VORTEX_FETCH_DB_FTP_HOST', 'ftp.example.com');
    $this->envSet('VORTEX_FETCH_DB_FTP_PORT', '21');
    $this->envSet('VORTEX_FETCH_DB_FTP_FILE', 'backups/db.sql');
    $this->envSet('VORTEX_FETCH_DB_FTP_DB_DIR', self::$tmp . '/data');
    $this->envSet('VORTEX_FETCH_DB_FTP_DB_FILE', 'db.sql');
  }

  #[DataProvider('dataProviderSuccess')]
  public function testSuccess(?\Closure $before, array $expected, ?\Closure $after = NULL): void {
    if ($before instanceof \Closure) {
      $before($this);
    }

    $this->mockRequestMultiple([
      ['url' => 'ftp://ftp.example.com:21/backups/db.sql', 'method' => 'GET', 'response' => []],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-ftp');

    foreach ($expected as $str) {
      $this->assertStringContainsString($str, $output);
    }

    if ($after instanceof \Closure) {
      $after($this);
    }
  }

  public static function dataProviderSuccess(): array {
    return [
      'success' => [
        'before' => function (self $test): void {
          File::mkdir(self::$tmp . '/data');
        },
        'expected' => ['Started database dump download from FTP.', 'Finished database dump download from FTP.'],
        'after' => function (self $test): void {
          $test->assertFileExists(self::$tmp . '/data/db.sql');
        },
      ],
      'directory creation' => [
        'before' => NULL,
        'expected' => ['Finished database dump download from FTP.'],
        'after' => function (self $test): void {
          $test->assertDirectoryExists(self::$tmp . '/data');
        },
      ],
    ];
  }

  #[DataProvider('dataProviderTls')]
  public function testTls(array $env, bool $expected_tls): void {
    $this->envUnsetMultiple(['VORTEX_FETCH_DB_FTP_TLS', 'VORTEX_FETCH_DB2_FTP_TLS', 'VORTEX_DB_INDEX']);
    $this->envSetMultiple($env);
    File::mkdir(self::$tmp . '/data');

    $this->mockRequestMultiple([
      ['url' => 'ftp://ftp.example.com:21/backups/db.sql', 'method' => 'GET', 'response' => []],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-ftp');

    $this->assertSame($expected_tls, str_contains($output, 'TLS is required for the FTP connection.'));
    $this->assertSame($expected_tls, ($this->mockRequestOptions[0][CURLOPT_USE_SSL] ?? NULL) === CURLUSESSL_ALL);
  }

  public static function dataProviderTls(): array {
    return [
      'not set' => [[], FALSE],
      'off' => [['VORTEX_FETCH_DB_FTP_TLS' => '0'], FALSE],
      'on' => [['VORTEX_FETCH_DB_FTP_TLS' => '1'], TRUE],
      'indexed database' => [['VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_FTP_TLS' => '1'], TRUE],
    ];
  }

  #[DataProvider('dataProviderRemoteDir')]
  public function testRemoteDir(array $env, string $expected_file): void {
    $this->envUnsetMultiple(['VORTEX_FETCH_DB_FTP_DIR', 'VORTEX_FETCH_DB2_FTP_DIR', 'VORTEX_DB_INDEX']);
    $this->envSetMultiple($env);
    File::mkdir(self::$tmp . '/data');

    $this->mockRequestMultiple([
      ['url' => 'ftp://ftp.example.com:21/' . $expected_file, 'method' => 'GET', 'response' => []],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-ftp');

    $this->assertStringContainsString('Remote file: ' . $expected_file, $output);
    $this->assertStringContainsString('Finished database dump download from FTP.', $output);
  }

  public static function dataProviderRemoteDir(): array {
    return [
      'no directory' => [[], 'backups/db.sql'],
      'root directory' => [['VORTEX_FETCH_DB_FTP_DIR' => '/'], 'backups/db.sql'],
      'double slash root directory' => [['VORTEX_FETCH_DB_FTP_DIR' => '//'], 'backups/db.sql'],
      'directory' => [['VORTEX_FETCH_DB_FTP_DIR' => 'nightly/gha'], 'nightly/gha/backups/db.sql'],
      'leading slash' => [['VORTEX_FETCH_DB_FTP_DIR' => '/nightly/gha'], 'nightly/gha/backups/db.sql'],
      'trailing slash' => [['VORTEX_FETCH_DB_FTP_DIR' => 'nightly/gha/'], 'nightly/gha/backups/db.sql'],
      'both slashes' => [['VORTEX_FETCH_DB_FTP_DIR' => '//nightly/gha//'], 'nightly/gha/backups/db.sql'],
      'file with a leading slash' => [['VORTEX_FETCH_DB_FTP_DIR' => 'nightly', 'VORTEX_FETCH_DB_FTP_FILE' => '/db.sql'], 'nightly/db.sql'],
      'indexed directory' => [['VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_FTP_DIR' => '/migration/', 'VORTEX_FETCH_DB_FTP_DIR' => 'primary', 'VORTEX_FETCH_DB2_FTP_FILE' => 'db2.sql'], 'migration/db2.sql'],
      'indexed database ignores the primary directory' => [['VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB_FTP_DIR' => 'primary', 'VORTEX_FETCH_DB2_FTP_FILE' => 'db2.sql'], 'db2.sql'],
    ];
  }

  #[DataProvider('dataProviderError')]
  public function testError(\Closure $before, string $expected): void {
    $before($this);

    $this->runScriptError('src/vortex-fetch-db-ftp', $expected);
  }

  public static function dataProviderError(): array {
    return [
      'missing user' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_FETCH_DB_FTP_USER', '');
        },
        'expected' => 'Missing required value for VORTEX_FETCH_DB_FTP_USER',
      ],
      'missing pass' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_FETCH_DB_FTP_PASS', '');
        },
        'expected' => 'Missing required value for VORTEX_FETCH_DB_FTP_PASS',
      ],
      'missing host' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_FETCH_DB_FTP_HOST', '');
        },
        'expected' => 'Missing required value for VORTEX_FETCH_DB_FTP_HOST',
      ],
      'missing port' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_FETCH_DB_FTP_PORT', '');
        },
        'expected' => 'Missing required value for VORTEX_FETCH_DB_FTP_PORT',
      ],
      'missing file' => [
        'before' => function (self $test): void {
          $test->envSet('VORTEX_FETCH_DB_FTP_FILE', '');
        },
        'expected' => 'Missing required value for VORTEX_FETCH_DB_FTP_FILE',
      ],
      'request fails' => [
        'before' => function (self $test): void {
          File::mkdir(self::$tmp . '/data');
          $test->mockRequestMultiple([
            ['url' => 'ftp://ftp.example.com:21/backups/db.sql', 'method' => 'GET', 'response' => ['ok' => FALSE, 'status' => 550]],
          ]);
        },
        'expected' => 'Failed to download database dump from FTP',
      ],
    ];
  }

}
