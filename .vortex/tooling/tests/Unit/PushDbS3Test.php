<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class PushDbS3Test extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envUnsetPrefix('VORTEX_PUSH_DB');
    $this->envUnsetPrefix('VORTEX_FETCH_DB');
    $this->envUnsetMultiple(['VORTEX_DB_INDEX', 'VORTEX_DB_DIR', 'VORTEX_DB_FILE', 'VORTEX_DB2_DIR', 'VORTEX_DB2_FILE']);

    $this->envSet('VORTEX_PUSH_DB_S3_ACCESS_KEY', 'AKIAIOSFODNN7EXAMPLE');
    $this->envSet('VORTEX_PUSH_DB_S3_SECRET_KEY', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');
    $this->envSet('VORTEX_PUSH_DB_S3_BUCKET', 'mybucket');
    $this->envSet('VORTEX_PUSH_DB_S3_REGION', 'us-east-1');
    $this->envSet('VORTEX_PUSH_DB_S3_DB_DIR', self::$tmp . '/data');
    $this->envSet('VORTEX_PUSH_DB_S3_DB_FILE', 'db.sql');

    $gmdate_mock = $this->getFunctionMock('DrevOps\\VortexTooling', 'gmdate');
    $gmdate_mock->expects($this->any())->willReturnCallback(fn(string $format): string => match ($format) {
      'Ymd' => '20240101',
      'Ymd-His' => '20240101-120000',
      default => '20240101T120000Z',
    });
  }

  #[DataProvider('dataProviderMissingValue')]
  public function testMissingValue(string $name): void {
    $this->envSet('VORTEX_PUSH_DB_S3_' . $name, '');
    $this->envUnset('S3_' . $name);

    $this->runScriptError('src/vortex-push-db-s3', 'Missing required value for VORTEX_PUSH_DB_S3_' . $name . ', VORTEX_FETCH_DB_S3_' . $name . ', S3_' . $name);
  }

  public static function dataProviderMissingValue(): array {
    return [
      'access key' => ['ACCESS_KEY'],
      'secret key' => ['SECRET_KEY'],
      'bucket' => ['BUCKET'],
      'region' => ['REGION'],
    ];
  }

  public function testMissingLocalFile(): void {
    mkdir(self::$tmp . '/data', 0755, TRUE);

    $this->runScriptError('src/vortex-push-db-s3', sprintf('Database dump file %s/data/db.sql does not exist.', self::$tmp));
  }

  #[DataProvider('dataProviderUpload')]
  public function testUpload(array $env, string $local_file, string $url, array $expected): void {
    $this->envSetMultiple($env);

    $local_path = self::$tmp . '/' . $local_file;
    mkdir(dirname($local_path), 0755, TRUE);
    file_put_contents($local_path, 'SQL DUMP DATA');

    // Relative dump directories resolve against the temporary directory.
    foreach ($env as $name => $value) {
      if (str_ends_with($name, '_DIR') && $value !== '') {
        $this->envSet($name, self::$tmp . '/' . $value);
      }
    }

    $this->mockRequestMultiple([
      ['url' => $url, 'method' => 'PUT', 'response' => ['body' => '']],
    ]);

    $output = $this->runScript('src/vortex-push-db-s3', NULL, self::$tmp);

    foreach ($expected as $str) {
      $this->assertStringContainsString($str, $output);
    }

    $this->assertStringContainsString('[ OK ] Uploaded the database dump file.', $output);
    $this->assertStringNotContainsString('Copying the database dump file', $output);
    $this->assertStringNotContainsString('wJalrXUtnFEMI', $output);

    $options = $this->mockRequestOptions[0];
    $this->assertTrue($options[CURLOPT_UPLOAD]);
    $this->assertArrayNotHasKey(CURLOPT_POSTFIELDS, $options);
    $this->assertTrue(is_array($options[CURLOPT_HTTPHEADER]) && in_array('x-amz-server-side-encryption: AES256', $options[CURLOPT_HTTPHEADER], TRUE));
  }

  public static function dataProviderUpload(): array {
    return [
      'default' => [
        [],
        'data/db.sql',
        'https://mybucket.s3.us-east-1.amazonaws.com/db.sql',
        ['[INFO] Started database dump push to S3.', 'Remote file:    db.sql', 'S3 bucket:      mybucket', 'S3 region:      us-east-1', 'Storage class:  STANDARD', '[ OK ] Finished database dump push to S3.'],
      ],
      'default dump directory and file' => [
        ['VORTEX_PUSH_DB_S3_DB_DIR' => '', 'VORTEX_PUSH_DB_S3_DB_FILE' => ''],
        '.data/db.sql',
        'https://mybucket.s3.us-east-1.amazonaws.com/db.sql',
        ['Local file:     ./.data/db.sql', 'Remote file:    db.sql'],
      ],
      'shortcut variables' => [
        ['VORTEX_PUSH_DB_S3_ACCESS_KEY' => '', 'VORTEX_PUSH_DB_S3_SECRET_KEY' => '', 'VORTEX_PUSH_DB_S3_BUCKET' => '', 'VORTEX_PUSH_DB_S3_REGION' => '', 'S3_ACCESS_KEY' => 'shortcut-access-key', 'S3_SECRET_KEY' => 'shortcut-secret-key', 'S3_BUCKET' => 'shortcut-bucket', 'S3_REGION' => 'ap-southeast-2'],
        'data/db.sql',
        'https://shortcut-bucket.s3.ap-southeast-2.amazonaws.com/db.sql',
        ['S3 bucket:      shortcut-bucket', 'S3 region:      ap-southeast-2'],
      ],
      'custom remote file' => [
        ['VORTEX_PUSH_DB_S3_REMOTE_FILE' => 'backup/db_latest.sql'],
        'data/db.sql',
        'https://mybucket.s3.us-east-1.amazonaws.com/backup/db_latest.sql',
        ['Remote file:    backup/db_latest.sql'],
      ],
      'prefix' => [
        ['VORTEX_PUSH_DB_S3_PREFIX' => 'backups/daily/'],
        'data/db.sql',
        'https://mybucket.s3.us-east-1.amazonaws.com/backups/daily/db.sql',
        ['Remote file:    backups/daily/db.sql', 'S3 prefix:      backups/daily/'],
      ],
      'prefix without a trailing slash' => [
        ['VORTEX_PUSH_DB_S3_PREFIX' => 'backups/daily'],
        'data/db.sql',
        'https://mybucket.s3.us-east-1.amazonaws.com/backups/daily/db.sql',
        ['Remote file:    backups/daily/db.sql', 'S3 prefix:      backups/daily/'],
      ],
      'encoded remote file' => [
        ['VORTEX_PUSH_DB_S3_REMOTE_FILE' => 'my backups/db+1.sql'],
        'data/db.sql',
        'https://mybucket.s3.us-east-1.amazonaws.com/my%20backups/db%2B1.sql',
        ['Remote file:    my backups/db+1.sql'],
      ],
      'file name suffix' => [
        ['VORTEX_PUSH_DB_FILE_SUFFIX' => '_gha', 'VORTEX_PUSH_DB_S3_REMOTE_FILE' => 'site/db.sql'],
        'data/db.sql',
        'https://mybucket.s3.us-east-1.amazonaws.com/site/db_gha.sql',
        ['Remote file:    site/db_gha.sql'],
      ],
      'file name suffix without an extension' => [
        ['VORTEX_PUSH_DB_FILE_SUFFIX' => '_gha', 'VORTEX_PUSH_DB_S3_REMOTE_FILE' => 'dump'],
        'data/db.sql',
        'https://mybucket.s3.us-east-1.amazonaws.com/dump_gha',
        ['Remote file:    dump_gha'],
      ],
      'fetch values' => [
        ['VORTEX_PUSH_DB_S3_ACCESS_KEY' => '', 'VORTEX_PUSH_DB_S3_SECRET_KEY' => '', 'VORTEX_PUSH_DB_S3_BUCKET' => '', 'VORTEX_PUSH_DB_S3_REGION' => '', 'VORTEX_PUSH_DB_S3_DB_FILE' => 'db2.sql', 'VORTEX_FETCH_DB_S3_ACCESS_KEY' => 'fetch-access-key', 'VORTEX_FETCH_DB_S3_SECRET_KEY' => 'fetch-secret-key', 'VORTEX_FETCH_DB_S3_BUCKET' => 'fetch-bucket', 'VORTEX_FETCH_DB_S3_REGION' => 'eu-west-1', 'VORTEX_FETCH_DB_S3_PREFIX' => 'store'],
        'data/db2.sql',
        'https://fetch-bucket.s3.eu-west-1.amazonaws.com/store/db2.sql',
        ['Remote file:    store/db2.sql', 'S3 bucket:      fetch-bucket', 'S3 prefix:      store/'],
      ],
      'fetch remote file' => [
        ['VORTEX_FETCH_DB_S3_DB_FILE' => 'remote.sql'],
        'data/db.sql',
        'https://mybucket.s3.us-east-1.amazonaws.com/remote.sql',
        ['Remote file:    remote.sql'],
      ],
      'fetch dump file name' => [
        ['VORTEX_PUSH_DB_S3_DB_DIR' => '', 'VORTEX_PUSH_DB_S3_DB_FILE' => '', 'VORTEX_FETCH_DB_FILE' => 'db_fetched.sql'],
        '.data/db_fetched.sql',
        'https://mybucket.s3.us-east-1.amazonaws.com/db_fetched.sql',
        ['Local file:     ./.data/db_fetched.sql', 'Remote file:    db_fetched.sql'],
      ],
      'indexed database' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_PUSH_DB_S3_DB_DIR' => '', 'VORTEX_PUSH_DB_S3_DB_FILE' => '', 'VORTEX_FETCH_DB2_S3_ACCESS_KEY' => 'db2-access-key', 'VORTEX_FETCH_DB2_S3_SECRET_KEY' => 'db2-secret-key', 'VORTEX_FETCH_DB2_S3_BUCKET' => 'db2-bucket', 'VORTEX_FETCH_DB2_S3_REGION' => 'eu-west-1', 'VORTEX_FETCH_DB2_FILE' => 'db2.sql', 'VORTEX_FETCH_DB2_DIR' => 'data/db2', 'VORTEX_PUSH_DB_FILE_SUFFIX' => '_circleci'],
        'data/db2/db2.sql',
        'https://db2-bucket.s3.eu-west-1.amazonaws.com/db2_circleci.sql',
        ['[INFO] Started database 2 dump push to S3.', 'Remote file:    db2_circleci.sql', 'S3 bucket:      db2-bucket', '[ OK ] Finished database 2 dump push to S3.'],
      ],
      'indexed database on the primary push bucket' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_PUSH_DB_S3_DB_DIR' => '', 'VORTEX_PUSH_DB_S3_DB_FILE' => '', 'VORTEX_PUSH_DB_S3_BUCKET' => 'push-bucket', 'VORTEX_PUSH_DB_S3_PREFIX' => 'gha', 'VORTEX_FETCH_DB_S3_BUCKET' => 'primary-fetch-bucket', 'VORTEX_FETCH_DB2_FILE' => 'db2.sql'],
        '.data/db2.sql',
        'https://push-bucket.s3.us-east-1.amazonaws.com/gha/db2.sql',
        ['Local file:     ./.data/db2.sql', 'Remote file:    gha/db2.sql', 'S3 bucket:      push-bucket'],
      ],
    ];
  }

  public function testTimestampedCopy(): void {
    $this->envSet('VORTEX_PUSH_DB_S3_PREFIX', 'backups');
    $this->envSet('VORTEX_PUSH_DB_TIMESTAMPED_COPY', '1');
    mkdir(self::$tmp . '/data', 0755, TRUE);
    file_put_contents(self::$tmp . '/data/db.sql', 'SQL DUMP DATA');

    $this->mockRequestMultiple([
      ['url' => 'https://mybucket.s3.us-east-1.amazonaws.com/backups/db.sql', 'method' => 'PUT', 'response' => ['body' => '']],
      ['url' => 'https://mybucket.s3.us-east-1.amazonaws.com/backups/db_20240101-120000.sql', 'method' => 'PUT', 'response' => ['body' => '<CopyObjectResult></CopyObjectResult>']],
    ]);

    $output = $this->runScript('src/vortex-push-db-s3');

    $this->assertStringContainsString('[ OK ] Uploaded the database dump file.', $output);
    $this->assertStringContainsString('[ OK ] Copied the database dump file to backups/db_20240101-120000.sql.', $output);
    $this->assertStringContainsString('[ OK ] Finished database dump push to S3.', $output);

    // The copy names the latest dump as its source and sends an empty body.
    $copy_options = $this->mockRequestOptions[1];
    $this->assertTrue(is_array($copy_options[CURLOPT_HTTPHEADER]) && in_array('x-amz-copy-source: /mybucket/backups/db.sql', $copy_options[CURLOPT_HTTPHEADER], TRUE));
    $this->assertSame('', $copy_options[CURLOPT_POSTFIELDS]);
    $this->assertArrayNotHasKey(CURLOPT_UPLOAD, $copy_options);
    $this->assertArrayNotHasKey(CURLOPT_POSTFIELDS, $this->mockRequestOptions[0]);
  }

  #[DataProvider('dataProviderFailure')]
  public function testFailure(array $env, array $responses, string $expected, array $expected_output = []): void {
    $this->envSetMultiple($env);
    mkdir(self::$tmp . '/data', 0755, TRUE);
    file_put_contents(self::$tmp . '/data/db.sql', 'SQL DUMP DATA');

    $this->mockRequestMultiple($responses);

    try {
      $this->runScriptError('src/vortex-push-db-s3', $expected);
    }
    catch (QuitErrorException $e) {
      $output = $e->getOutput();
      foreach ($expected_output as $str) {
        $this->assertStringContainsString($str, $output);
      }

      $this->assertStringNotContainsString('Finished database dump push to S3.', $output);

      throw $e;
    }
  }

  public static function dataProviderFailure(): array {
    $upload = ['url' => 'https://mybucket.s3.us-east-1.amazonaws.com/db.sql', 'method' => 'PUT', 'response' => ['body' => '']];
    $copy_url = 'https://mybucket.s3.us-east-1.amazonaws.com/db_20240101-120000.sql';

    return [
      'upload status' => [
        [],
        [['url' => $upload['url'], 'method' => 'PUT', 'response' => ['ok' => FALSE, 'status' => 403, 'body' => 'AccessDenied']]],
        'Unable to push to S3: HTTP status 403.',
        ['Response: AccessDenied'],
      ],
      'upload request error' => [
        [],
        [['url' => $upload['url'], 'method' => 'PUT', 'response' => ['ok' => FALSE, 'status' => 0, 'error' => 'Could not resolve host']]],
        'S3 push request failed: Could not resolve host',
      ],
      'copy error with a 200 status' => [
        ['VORTEX_PUSH_DB_TIMESTAMPED_COPY' => '1'],
        [$upload, ['url' => $copy_url, 'method' => 'PUT', 'response' => ['body' => '<Error><Code>InternalError</Code></Error>']]],
        'Unable to copy the database dump file to the timestamped copy: HTTP status 200.',
        ['[ OK ] Uploaded the database dump file.', 'Response: <Error><Code>InternalError'],
      ],
      'copy status' => [
        ['VORTEX_PUSH_DB_TIMESTAMPED_COPY' => '1'],
        [$upload, ['url' => $copy_url, 'method' => 'PUT', 'response' => ['ok' => FALSE, 'status' => 403, 'body' => '<Error><Code>AccessDenied</Code></Error>']]],
        'Unable to copy the database dump file to the timestamped copy: HTTP status 403.',
        ['Response: <Error><Code>AccessDenied'],
      ],
      'copy status with a copy result' => [
        ['VORTEX_PUSH_DB_TIMESTAMPED_COPY' => '1'],
        [$upload, ['url' => $copy_url, 'method' => 'PUT', 'response' => ['ok' => FALSE, 'status' => 500, 'body' => '<CopyObjectResult>']]],
        'Unable to copy the database dump file to the timestamped copy: HTTP status 500.',
      ],
      'copy with an empty body' => [
        ['VORTEX_PUSH_DB_TIMESTAMPED_COPY' => '1'],
        [$upload, ['url' => $copy_url, 'method' => 'PUT', 'response' => ['body' => '']]],
        'Unable to copy the database dump file to the timestamped copy: HTTP status 200.',
      ],
      'copy request error' => [
        ['VORTEX_PUSH_DB_TIMESTAMPED_COPY' => '1'],
        [$upload, ['url' => $copy_url, 'method' => 'PUT', 'response' => ['ok' => FALSE, 'status' => 0, 'error' => 'Operation timed out']]],
        'S3 copy request failed: Operation timed out',
      ],
    ];
  }

}
