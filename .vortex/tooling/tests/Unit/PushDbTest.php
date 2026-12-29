<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class PushDbTest extends UnitTestCase {

  /**
   * Path to the src directory.
   */
  protected static string $srcDir;

  protected function setUp(): void {
    parent::setUp();

    self::$srcDir = (string) realpath(__DIR__ . '/../../src');

    $this->envUnsetPrefix('VORTEX_PUSH_DB');
    $this->envUnsetPrefix('VORTEX_FETCH_DB');
    $this->envUnsetMultiple(['VORTEX_DB_INDEX', 'VORTEX_DB2_PULL_SANITIZE', 'VORTEX_PROVISION_SANITIZE_DB_SKIP']);
  }

  #[DataProvider('dataProviderSkip')]
  public function testSkip(array $env, string $expected): void {
    $this->envSetMultiple($env);

    $this->runScriptEarlyPass('src/vortex-push-db', $expected);
  }

  public static function dataProviderSkip(): array {
    return [
      'push not requested' => [['VORTEX_PUSH_DB_DESTINATIONS' => 'ftp'], 'Skipped database push as VORTEX_PUSH_DB_PROCEED is not set to 1.'],
      'push disabled' => [['VORTEX_PUSH_DB_PROCEED' => '0', 'VORTEX_PUSH_DB_DESTINATIONS' => 'ftp'], 'Skipped database push as VORTEX_PUSH_DB_PROCEED is not set to 1.'],
      'no destinations' => [['VORTEX_PUSH_DB_PROCEED' => '1', 'VORTEX_FETCH_DB_SOURCE' => 'lagoon'], 'Skipped database push as VORTEX_FETCH_DB_STORE and VORTEX_PUSH_DB_DESTINATIONS are empty.'],
      'no destinations with the default source' => [['VORTEX_PUSH_DB_PROCEED' => '1'], 'Skipped database push as VORTEX_FETCH_DB_STORE and VORTEX_PUSH_DB_DESTINATIONS are empty.'],
      'no destinations for an indexed database' => [['VORTEX_PUSH_DB_PROCEED' => '1', 'VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB_STORE' => 'ftp', 'VORTEX_PUSH_DB_DESTINATIONS' => 's3'], 'Skipped database push as VORTEX_FETCH_DB2_STORE and VORTEX_PUSH_DB2_DESTINATIONS are empty.'],
      'indexed database with real data' => [['VORTEX_PUSH_DB_PROCEED' => '1', 'VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_STORE' => 's3'], 'Skipped database 2 push as the dump holds real data.'],
      'indexed database that has to be sanitized' => [['VORTEX_PUSH_DB_PROCEED' => '1', 'VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_STORE' => 's3', 'VORTEX_DB2_PULL_SANITIZE' => '1'], 'Set VORTEX_DB2_PULL_SANITIZE to 0 to push real data.'],
    ];
  }

  #[DataProvider('dataProviderPush')]
  public function testPush(array $env, array $scripts, array $expected, array $not_expected = []): void {
    $this->envSet('VORTEX_PUSH_DB_PROCEED', '1');
    $this->envSetMultiple($env);

    $this->mockPassthruMultiple(array_map(static fn(string $script): array => ['cmd' => self::$srcDir . '/' . $script, 'result_code' => 0], $scripts));

    $output = $this->runScript('src/vortex-push-db');

    foreach ($expected as $str) {
      $this->assertStringContainsString($str, $output);
    }

    foreach ($not_expected as $str) {
      $this->assertStringNotContainsString($str, $output);
    }
  }

  public static function dataProviderPush(): array {
    return [
      'ftp store' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 'ftp'],
        ['vortex-push-db-ftp'],
        ['[INFO] Started database push.', 'Pushing to the ftp destination.', '[ OK ] Finished database push.'],
        ['Pushing to the s3 destination.', '[WARN]'],
      ],
      's3 store' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 's3'],
        ['vortex-push-db-s3'],
        ['Pushing to the s3 destination.'],
        ['Pushing to the ftp destination.'],
      ],
      'destinations with commas' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_PUSH_DB_DESTINATIONS' => 'ftp,s3'],
        ['vortex-push-db-ftp', 'vortex-push-db-s3'],
        ['Pushing to the ftp destination.', 'Pushing to the s3 destination.'],
      ],
      'destinations with spaces' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_PUSH_DB_DESTINATIONS' => 'ftp s3'],
        ['vortex-push-db-ftp', 'vortex-push-db-s3'],
        ['Pushing to the ftp destination.', 'Pushing to the s3 destination.'],
      ],
      'destinations with commas and spaces' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_PUSH_DB_DESTINATIONS' => ' ftp , s3 '],
        ['vortex-push-db-ftp', 'vortex-push-db-s3'],
        ['Pushing to the ftp destination.', 'Pushing to the s3 destination.'],
      ],
      'store listed as a destination is pushed once' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 'ftp', 'VORTEX_PUSH_DB_DESTINATIONS' => 'ftp,s3'],
        ['vortex-push-db-ftp', 'vortex-push-db-s3'],
        ['Pushing to the ftp destination.', 'Pushing to the s3 destination.'],
      ],
      'indexed database store' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_DB2_PULL_SANITIZE' => '0', 'VORTEX_FETCH_DB2_SOURCE' => 'url', 'VORTEX_FETCH_DB2_STORE' => 's3', 'VORTEX_FETCH_DB_STORE' => 'ftp', 'VORTEX_PUSH_DB_DESTINATIONS' => 'ftp', 'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '1'],
        ['vortex-push-db-s3'],
        ['[INFO] Started database 2 push.', 'Pushing to the s3 destination.', '[ OK ] Finished database 2 push.'],
        ['Pushing to the ftp destination.', '[WARN]'],
      ],
      'indexed database destinations' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_DB2_PULL_SANITIZE' => '0', 'VORTEX_FETCH_DB2_SOURCE' => 'url', 'VORTEX_FETCH_DB2_STORE' => 's3', 'VORTEX_PUSH_DB2_DESTINATIONS' => 'ftp'],
        ['vortex-push-db-s3', 'vortex-push-db-ftp'],
        ['Pushing to the s3 destination.', 'Pushing to the ftp destination.'],
      ],
      'unsanitized database' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_PUSH_DB_DESTINATIONS' => 'ftp', 'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '1'],
        ['vortex-push-db-ftp'],
        ['[WARN] Pushing a database dump that is not sanitized as VORTEX_PROVISION_SANITIZE_DB_SKIP is set to 1.', 'Pushing to the ftp destination.', '[ OK ] Finished database push.'],
      ],
    ];
  }

  #[DataProvider('dataProviderError')]
  public function testError(array $env, string $expected): void {
    $this->envSet('VORTEX_PUSH_DB_PROCEED', '1');
    $this->envSetMultiple($env);

    $this->runScriptError('src/vortex-push-db', $expected);
  }

  public static function dataProviderError(): array {
    return [
      'unsupported destination' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_PUSH_DB_DESTINATIONS' => 'ftp,gdrive'],
        'Unsupported database push destination "gdrive" in VORTEX_FETCH_DB_STORE or VORTEX_PUSH_DB_DESTINATIONS. Use one or more of: ftp, s3.',
      ],
      'unsupported indexed store' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_STORE' => 'gdrive'],
        'Unsupported database push destination "gdrive" in VORTEX_FETCH_DB2_STORE or VORTEX_PUSH_DB2_DESTINATIONS.',
      ],
      'push to the fetch source' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'ftp', 'VORTEX_PUSH_DB_DESTINATIONS' => 's3,ftp'],
        'Refused to push the database to the "ftp" fetch source, as the push would replace the dump the database was fetched from.',
      ],
    ];
  }

  public function testStopAtFirstFailure(): void {
    $this->envSetMultiple(['VORTEX_PUSH_DB_PROCEED' => '1', 'VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_PUSH_DB_DESTINATIONS' => 'ftp,s3']);

    $this->mockPassthru(['cmd' => self::$srcDir . '/vortex-push-db-ftp', 'result_code' => 1]);

    $this->runScriptError('src/vortex-push-db', 'Failed to push the database to the ftp destination.');
  }

}
