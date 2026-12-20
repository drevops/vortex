<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class PushDbImageTest extends UnitTestCase {

  /**
   * Path to the src directory.
   */
  protected static string $srcDir;

  protected function setUp(): void {
    parent::setUp();

    self::$srcDir = (string) realpath(__DIR__ . '/../../src');

    $this->envSet('VORTEX_EXPORT_DB_IMAGE', 'myorg/mydb');
    $this->envUnset('VORTEX_DB_IMAGE');
    $this->envSet('VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED', '1');
    $this->envUnset('VORTEX_PROVISION_SANITIZE_DB_SKIP');
  }

  public function testSkipWhenPushNotRequested(): void {
    $this->envSet('VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED', '0');

    $this->runScriptEarlyPass('src/vortex-push-db-image', 'Skipped database container image push');
  }

  public function testFailureWhenImageNotSpecified(): void {
    $this->envSet('VORTEX_EXPORT_DB_IMAGE', '');

    $this->runScriptError('src/vortex-push-db-image', 'Container image name is not specified');
  }

  public function testSuccessfulPush(): void {
    $this->mockPassthru([
      'cmd' => self::$srcDir . '/vortex-push-container-registry',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-push-db-image');

    $this->assertStringContainsString('Started database container image push.', $output);
    $this->assertStringContainsString('Finished database container image push.', $output);
    $this->assertStringNotContainsString('[WARN]', $output);
  }

  public function testWarningWhenSanitizationSkipped(): void {
    $this->envSet('VORTEX_PROVISION_SANITIZE_DB_SKIP', '1');

    $this->mockPassthru([
      'cmd' => self::$srcDir . '/vortex-push-container-registry',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-push-db-image');

    $this->assertStringContainsString('[WARN] Pushing a database container image that is not sanitized as VORTEX_PROVISION_SANITIZE_DB_SKIP is set to 1.', $output);
    $this->assertStringContainsString('Finished database container image push.', $output);
  }

  #[DataProvider('dataProviderIndexedPush')]
  public function testIndexedPush(array $env, string $expected_map, bool $expected_warning): void {
    $this->envUnsetMultiple(['VORTEX_EXPORT_DB_IMAGE', 'VORTEX_EXPORT_DB2_IMAGE', 'VORTEX_DB2_IMAGE']);
    $this->envSet('VORTEX_DB_INDEX', '2');
    $this->envSet('VORTEX_DB_IMAGE', 'myorg/primary');
    $this->envSetMultiple($env);

    $this->mockPassthru([
      'cmd' => self::$srcDir . '/vortex-push-container-registry',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-push-db-image');

    $this->assertSame($expected_map, getenv('VORTEX_PUSH_CONTAINER_REGISTRY_MAP'));
    $this->assertSame($expected_warning, str_contains($output, '[WARN]'));
    $this->assertStringContainsString('Finished database container image push.', $output);
  }

  public static function dataProviderIndexedPush(): array {
    return [
      'indexed image' => [['VORTEX_DB2_IMAGE' => 'myorg/migration'], 'database2=myorg/migration', FALSE],
      'indexed export image wins' => [['VORTEX_DB2_IMAGE' => 'myorg/migration', 'VORTEX_EXPORT_DB2_IMAGE' => 'myorg/migration-export'], 'database2=myorg/migration-export', FALSE],
      'sanitization skip does not apply' => [['VORTEX_DB2_IMAGE' => 'myorg/migration', 'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '1'], 'database2=myorg/migration', FALSE],
    ];
  }

  public function testIndexedFailureWhenImageNotSpecified(): void {
    $this->envUnsetMultiple(['VORTEX_EXPORT_DB2_IMAGE', 'VORTEX_DB2_IMAGE']);
    $this->envSet('VORTEX_DB_INDEX', '2');
    $this->envSet('VORTEX_DB_IMAGE', 'myorg/primary');

    $this->runScriptError('src/vortex-push-db-image', 'Container image name is not specified. Please provide container image as a variable VORTEX_EXPORT_DB2_IMAGE in a format <org>/<repository>.');
  }

  public function testFailureWhenPushFails(): void {
    $this->mockPassthru([
      'cmd' => self::$srcDir . '/vortex-push-container-registry',
      'result_code' => 1,
    ]);

    $this->runScriptError('src/vortex-push-db-image', 'Failed to push database container image');
  }

}
