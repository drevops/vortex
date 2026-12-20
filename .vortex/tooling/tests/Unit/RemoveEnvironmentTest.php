<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class RemoveEnvironmentTest extends UnitTestCase {

  /**
   * Path to the src directory.
   */
  protected static string $srcDir;

  protected function setUp(): void {
    parent::setUp();

    self::$srcDir = (string) realpath(__DIR__ . '/../../src');

    $this->envUnsetMultiple(['VORTEX_PLATFORM', 'VORTEX_REMOVE_ENVIRONMENT_PLATFORM']);
  }

  public function testMissingPlatform(): void {
    $this->runScriptError('src/vortex-remove-environment', 'Missing hosting platform. Set VORTEX_PLATFORM or VORTEX_REMOVE_ENVIRONMENT_PLATFORM.');
  }

  public function testUnsupportedPlatform(): void {
    $this->envSet('VORTEX_PLATFORM', 'acquia');

    $this->runScriptError('src/vortex-remove-environment', 'Unsupported hosting platform "acquia". Use one of: lagoon.');
  }

  public function testRoutesToPlatform(): void {
    $this->envSet('VORTEX_PLATFORM', 'lagoon');

    $this->mockPassthru(['cmd' => self::$srcDir . '/vortex-remove-environment-lagoon', 'output' => 'Lagoon removal output', 'result_code' => 0]);

    $output = $this->runScript('src/vortex-remove-environment');

    $this->assertStringContainsString('Lagoon removal output', $output);
  }

  public function testPlatformOverride(): void {
    $this->envSetMultiple([
      'VORTEX_PLATFORM' => 'acquia',
      'VORTEX_REMOVE_ENVIRONMENT_PLATFORM' => 'lagoon',
    ]);

    $this->mockPassthru(['cmd' => self::$srcDir . '/vortex-remove-environment-lagoon', 'result_code' => 0]);

    $this->runScript('src/vortex-remove-environment');

    $this->mockPassthruAssertAllMocksConsumed();
  }

  public function testPlatformScriptFails(): void {
    $this->envSet('VORTEX_PLATFORM', 'lagoon');

    $this->mockPassthru(['cmd' => self::$srcDir . '/vortex-remove-environment-lagoon', 'result_code' => 3]);

    $this->mockQuit(3);
    $this->expectException(QuitErrorException::class);

    $this->runScript('src/vortex-remove-environment');
  }

}
