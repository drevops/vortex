<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class PushDbFtpTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envUnsetPrefix('VORTEX_PUSH_DB');
    $this->envUnsetPrefix('VORTEX_FETCH_DB');
    $this->envUnsetMultiple(['VORTEX_DB_INDEX', 'VORTEX_DB_DIR', 'VORTEX_DB_FILE', 'VORTEX_DB2_DIR', 'VORTEX_DB2_FILE']);

    $this->envSet('VORTEX_FETCH_DB_FTP_USER', 'fetch-user');
    $this->envSet('VORTEX_FETCH_DB_FTP_PASS', 'fetch-pass');
    $this->envSet('VORTEX_FETCH_DB_FTP_HOST', 'ftp.example.com');
    $this->envSet('VORTEX_FETCH_DB_FTP_PORT', '21');
    $this->envSet('VORTEX_FETCH_DB_FTP_FILE', 'db.sql');
    $this->envSet('VORTEX_DB_DIR', self::$tmp . '/data');

    $gmdate_mock = $this->getFunctionMock('DrevOps\\VortexTooling', 'gmdate');
    $gmdate_mock->expects($this->any())->willReturn('20240101-120000');
  }

  #[DataProvider('dataProviderUpload')]
  public function testUpload(array $env, string $local_file, string $url, string $name, string $auth, array $expected): void {
    $this->envSetMultiple($env);

    $local_path = self::$tmp . '/data/' . $local_file;
    mkdir(dirname($local_path), 0755, TRUE);
    file_put_contents($local_path, 'SQL DUMP DATA');

    $this->mockRequestMultiple([
      ['url' => $url, 'response' => []],
    ]);

    $output = $this->runScript('src/vortex-push-db-ftp');

    foreach ($expected as $str) {
      $this->assertStringContainsString($str, $output);
    }

    $this->assertStringContainsString('Local file:  ' . $local_path, $output);
    $this->assertStringContainsString('[ OK ] Uploaded the database dump file.', $output);
    $this->assertStringNotContainsString('timestamped copy', $output);
    $this->assertStringNotContainsString('-pass', $output);

    // The upload takes a temporary name and replaces the latest dump only
    // after it succeeds.
    $options = $this->mockRequestOptions[0];
    $this->assertSame($auth, $options[CURLOPT_USERPWD]);
    $this->assertSame(['*DELE ' . $name, 'RNFR ' . $name . '.uploading', 'RNTO ' . $name], $options[CURLOPT_POSTQUOTE]);
    $this->assertSame(CURLFTP_CREATE_DIR, $options[CURLOPT_FTP_CREATE_MISSING_DIRS]);
    $this->assertTrue($options[CURLOPT_UPLOAD]);
    $this->assertArrayNotHasKey(CURLOPT_USE_SSL, $options);
  }

  public static function dataProviderUpload(): array {
    return [
      'fetch values' => [
        [],
        'db.sql',
        'ftp://ftp.example.com:21/db.sql.uploading',
        'db.sql',
        'fetch-user:fetch-pass',
        ['[INFO] Started database dump push to FTP.', 'Remote file: db.sql', 'FTP host:    ftp.example.com:21', 'TLS:         not required', '[ OK ] Finished database dump push to FTP.'],
      ],
      'default port' => [
        ['VORTEX_FETCH_DB_FTP_PORT' => ''],
        'db.sql',
        'ftp://ftp.example.com:21/db.sql.uploading',
        'db.sql',
        'fetch-user:fetch-pass',
        ['FTP host:    ftp.example.com:21'],
      ],
      'push values with a directory in the file and a suffix' => [
        ['VORTEX_PUSH_DB_FTP_USER' => 'push-user', 'VORTEX_PUSH_DB_FTP_PASS' => 'push-pass', 'VORTEX_PUSH_DB_FTP_HOST' => 'push.example.com', 'VORTEX_PUSH_DB_FTP_PORT' => '2121', 'VORTEX_PUSH_DB_FTP_FILE' => '/backups/site/db.sql', 'VORTEX_PUSH_DB_FILE_SUFFIX' => '_gha'],
        'db.sql',
        'ftp://push.example.com:2121/backups/site/db_gha.sql.uploading',
        'db_gha.sql',
        'push-user:push-pass',
        ['Remote file: backups/site/db_gha.sql', 'FTP host:    push.example.com:2121'],
      ],
      'suffix without an extension' => [
        ['VORTEX_FETCH_DB_FTP_FILE' => 'dump', 'VORTEX_PUSH_DB_FILE_SUFFIX' => '_gha'],
        'db.sql',
        'ftp://ftp.example.com:21/dump_gha.uploading',
        'dump_gha',
        'fetch-user:fetch-pass',
        ['Remote file: dump_gha'],
      ],
      'directory' => [
        ['VORTEX_PUSH_DB_FTP_DIR' => 'nightly/gha'],
        'db.sql',
        'ftp://ftp.example.com:21/nightly/gha/db.sql.uploading',
        'db.sql',
        'fetch-user:fetch-pass',
        ['Remote file: nightly/gha/db.sql'],
      ],
      'directory with a leading slash' => [
        ['VORTEX_PUSH_DB_FTP_DIR' => '/nightly/gha'],
        'db.sql',
        'ftp://ftp.example.com:21/nightly/gha/db.sql.uploading',
        'db.sql',
        'fetch-user:fetch-pass',
        ['Remote file: nightly/gha/db.sql'],
      ],
      'directory with a trailing slash' => [
        ['VORTEX_PUSH_DB_FTP_DIR' => 'nightly/gha/'],
        'db.sql',
        'ftp://ftp.example.com:21/nightly/gha/db.sql.uploading',
        'db.sql',
        'fetch-user:fetch-pass',
        ['Remote file: nightly/gha/db.sql'],
      ],
      'directory with double slashes' => [
        ['VORTEX_PUSH_DB_FTP_DIR' => '//nightly/gha//'],
        'db.sql',
        'ftp://ftp.example.com:21/nightly/gha/db.sql.uploading',
        'db.sql',
        'fetch-user:fetch-pass',
        ['Remote file: nightly/gha/db.sql'],
      ],
      'root directory' => [
        ['VORTEX_PUSH_DB_FTP_DIR' => '/'],
        'db.sql',
        'ftp://ftp.example.com:21/db.sql.uploading',
        'db.sql',
        'fetch-user:fetch-pass',
        ['Remote file: db.sql'],
      ],
      'double slash root directory' => [
        ['VORTEX_PUSH_DB_FTP_DIR' => '//'],
        'db.sql',
        'ftp://ftp.example.com:21/db.sql.uploading',
        'db.sql',
        'fetch-user:fetch-pass',
        ['Remote file: db.sql'],
      ],
      'fetch directory' => [
        ['VORTEX_FETCH_DB_FTP_DIR' => '/shared/', 'VORTEX_FETCH_DB_FTP_FILE' => 'site/db.sql'],
        'db.sql',
        'ftp://ftp.example.com:21/shared/site/db.sql.uploading',
        'db.sql',
        'fetch-user:fetch-pass',
        ['Remote file: shared/site/db.sql'],
      ],
      'push directory overrides the fetch directory' => [
        ['VORTEX_FETCH_DB_FTP_DIR' => '/shared/', 'VORTEX_FETCH_DB_FTP_FILE' => 'site/db.sql', 'VORTEX_PUSH_DB_FTP_DIR' => 'circleci'],
        'db.sql',
        'ftp://ftp.example.com:21/circleci/site/db.sql.uploading',
        'db.sql',
        'fetch-user:fetch-pass',
        ['Remote file: circleci/site/db.sql'],
      ],
      'indexed database with its own values' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_FTP_USER' => 'db2-user', 'VORTEX_FETCH_DB2_FTP_PASS' => 'db2-pass', 'VORTEX_FETCH_DB2_FTP_HOST' => 'ftp2.example.com', 'VORTEX_FETCH_DB2_FTP_PORT' => '21', 'VORTEX_FETCH_DB2_FTP_FILE' => 'db2.sql', 'VORTEX_FETCH_DB2_FILE' => 'db2.sql'],
        'db2.sql',
        'ftp://ftp2.example.com:21/db2.sql.uploading',
        'db2.sql',
        'db2-user:db2-pass',
        ['[INFO] Started database 2 dump push to FTP.', 'Remote file: db2.sql', '[ OK ] Finished database 2 dump push to FTP.'],
      ],
      'indexed database on the primary push server' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_PUSH_DB_FTP_USER' => 'push-user', 'VORTEX_PUSH_DB_FTP_PASS' => 'push-pass', 'VORTEX_PUSH_DB_FTP_HOST' => 'push.example.com', 'VORTEX_PUSH_DB_FTP_PORT' => '2121', 'VORTEX_PUSH_DB_FTP_DIR' => 'gha', 'VORTEX_PUSH_DB_FTP_FILE' => 'db.sql', 'VORTEX_FETCH_DB2_FTP_FILE' => 'db2.sql', 'VORTEX_FETCH_DB2_FILE' => 'db2.sql'],
        'db2.sql',
        'ftp://push.example.com:2121/gha/db2.sql.uploading',
        'db2.sql',
        'push-user:push-pass',
        ['Remote file: gha/db2.sql', 'FTP host:    push.example.com:2121'],
      ],
    ];
  }

  public function testTimestampedCopy(): void {
    $this->envSet('VORTEX_PUSH_DB_TIMESTAMPED_COPY', '1');
    $this->envSet('VORTEX_PUSH_DB_FTP_DIR', 'nightly');
    mkdir(self::$tmp . '/data', 0755, TRUE);
    file_put_contents(self::$tmp . '/data/db.sql', 'SQL DUMP DATA');

    $this->mockRequestMultiple([
      ['url' => 'ftp://ftp.example.com:21/nightly/db.sql.uploading', 'response' => []],
      ['url' => 'ftp://ftp.example.com:21/nightly/db_20240101-120000.sql.uploading', 'response' => []],
    ]);

    $output = $this->runScript('src/vortex-push-db-ftp');

    $this->assertStringContainsString('[ OK ] Uploaded the database dump file.', $output);
    $this->assertStringContainsString('[ OK ] Uploaded the timestamped copy nightly/db_20240101-120000.sql.', $output);
    $this->assertStringContainsString('[ OK ] Finished database dump push to FTP.', $output);

    $this->assertSame(['*DELE db_20240101-120000.sql', 'RNFR db_20240101-120000.sql.uploading', 'RNTO db_20240101-120000.sql'], $this->mockRequestOptions[1][CURLOPT_POSTQUOTE]);
  }

  #[DataProvider('dataProviderTls')]
  public function testTls(array $env, bool $expected_tls): void {
    $this->envSetMultiple($env);
    mkdir(self::$tmp . '/data', 0755, TRUE);
    file_put_contents(self::$tmp . '/data/db.sql', 'SQL DUMP DATA');

    $this->mockRequestMultiple([
      ['url' => 'ftp://ftp.example.com:21/db.sql.uploading', 'response' => []],
    ]);

    $output = $this->runScript('src/vortex-push-db-ftp');

    $this->assertStringContainsString($expected_tls ? 'TLS:         required' : 'TLS:         not required', $output);
    $this->assertSame($expected_tls, ($this->mockRequestOptions[0][CURLOPT_USE_SSL] ?? NULL) === CURLUSESSL_ALL);
  }

  public static function dataProviderTls(): array {
    return [
      'not set' => [[], FALSE],
      'fetch value' => [['VORTEX_FETCH_DB_FTP_TLS' => '1'], TRUE],
      'push value overrides the fetch value' => [['VORTEX_FETCH_DB_FTP_TLS' => '1', 'VORTEX_PUSH_DB_FTP_TLS' => '0'], FALSE],
      'push value' => [['VORTEX_FETCH_DB_FTP_TLS' => '0', 'VORTEX_PUSH_DB_FTP_TLS' => '1'], TRUE],
      'indexed database falls back to the primary push value' => [['VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_FTP_FILE' => 'db.sql', 'VORTEX_FETCH_DB2_FTP_USER' => 'u', 'VORTEX_FETCH_DB2_FTP_PASS' => 'p', 'VORTEX_FETCH_DB2_FTP_HOST' => 'ftp.example.com', 'VORTEX_PUSH_DB_FTP_TLS' => '1'], TRUE],
    ];
  }

  #[DataProvider('dataProviderMissingValue')]
  public function testMissingValue(string $name, string $index): void {
    $this->envSet('VORTEX_DB_INDEX', $index);
    $this->envSet('VORTEX_FETCH_DB_FTP_' . $name, '');

    $this->runScriptError('src/vortex-push-db-ftp', sprintf('Missing required value for VORTEX_PUSH_DB%s_FTP_%s or VORTEX_FETCH_DB%s_FTP_%s.', $index, $name, $index, $name));
  }

  public static function dataProviderMissingValue(): array {
    return [
      'user' => ['USER', ''],
      'pass' => ['PASS', ''],
      'host' => ['HOST', ''],
      'file' => ['FILE', ''],
      'indexed user' => ['USER', '2'],
    ];
  }

  public function testMissingLocalFile(): void {
    $this->runScriptError('src/vortex-push-db-ftp', sprintf('Database dump file %s/data/db.sql does not exist.', self::$tmp));
  }

  #[DataProvider('dataProviderUploadFails')]
  public function testUploadFails(array $responses, string $expected, array $expected_output): void {
    $this->envSet('VORTEX_PUSH_DB_TIMESTAMPED_COPY', '1');
    mkdir(self::$tmp . '/data', 0755, TRUE);
    file_put_contents(self::$tmp . '/data/db.sql', 'SQL DUMP DATA');

    $this->mockRequestMultiple($responses);

    try {
      $this->runScriptError('src/vortex-push-db-ftp', $expected);
    }
    catch (QuitErrorException $e) {
      foreach ($expected_output as $str) {
        $this->assertStringContainsString($str, $e->getOutput());
      }

      $this->assertStringNotContainsString('Finished database dump push to FTP.', $e->getOutput());

      throw $e;
    }
  }

  public static function dataProviderUploadFails(): array {
    return [
      'upload fails' => [
        [['url' => 'ftp://ftp.example.com:21/db.sql.uploading', 'response' => ['ok' => FALSE, 'status' => 0, 'error' => 'Access denied']]],
        'Unable to push the database dump file to FTP. Access denied',
        [],
      ],
      'timestamped copy fails' => [
        [
          ['url' => 'ftp://ftp.example.com:21/db.sql.uploading', 'response' => []],
          ['url' => 'ftp://ftp.example.com:21/db_20240101-120000.sql.uploading', 'response' => ['ok' => FALSE, 'status' => 550]],
        ],
        'Unable to push the timestamped copy of the database dump file to FTP.',
        ['[ OK ] Uploaded the database dump file.'],
      ],
    ];
  }

}
