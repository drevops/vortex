<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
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

    $this->envUnsetMultiple([
      'VORTEX_PLATFORM',
      'VORTEX_REMOVE_ENVIRONMENT_PLATFORM',
      'VORTEX_REMOVE_ENVIRONMENT_BRANCH',
      'VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES',
      'VORTEX_DEPLOY_SKIP',
      'VORTEX_DEPLOY_SKIP_BRANCHES',
    ]);
  }

  #[DataProvider('dataProviderBranchSkipped')]
  public function testBranchSkipped(array $env_vars, string $expected): void {
    $this->envSetMultiple(['VORTEX_PLATFORM' => 'lagoon'] + $env_vars);

    $this->runScriptEarlyPass('src/vortex-remove-environment', $expected);
  }

  public static function dataProviderBranchSkipped(): array {
    return [
      'deployments skipped' => [
        ['VORTEX_REMOVE_ENVIRONMENT_BRANCH' => 'feature/test', 'VORTEX_DEPLOY_SKIP' => '1'],
        'Skipped environment removal for branch feature/test.',
      ],
      'default skip branch' => [
        ['VORTEX_REMOVE_ENVIRONMENT_BRANCH' => 'develop'],
        'Found branch develop in skip list.',
      ],
      'custom skip branch' => [
        ['VORTEX_REMOVE_ENVIRONMENT_BRANCH' => 'release', 'VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES' => 'release, staging'],
        'Found branch release in skip list.',
      ],
      'deployment skip branch' => [
        ['VORTEX_REMOVE_ENVIRONMENT_BRANCH' => 'feature/skip', 'VORTEX_DEPLOY_SKIP_BRANCHES' => 'feature/other,feature/skip'],
        'Found branch feature/skip in skip list.',
      ],
    ];
  }

  #[DataProvider('dataProviderBranchRemoved')]
  public function testBranchRemoved(array $env_vars): void {
    $this->envSetMultiple(['VORTEX_PLATFORM' => 'lagoon'] + $env_vars);

    $this->mockPassthru(['cmd' => self::$srcDir . '/vortex-remove-environment-lagoon', 'result_code' => 0]);

    $output = $this->runScript('src/vortex-remove-environment');

    $this->assertStringNotContainsString('Skipped environment removal', $output);
    $this->mockPassthruAssertAllMocksConsumed();
  }

  public static function dataProviderBranchRemoved(): array {
    return [
      'feature branch' => [['VORTEX_REMOVE_ENVIRONMENT_BRANCH' => 'feature/test']],
      'branch name containing a skip branch' => [['VORTEX_REMOVE_ENVIRONMENT_BRANCH' => 'feature/develop']],
      'default branch removed with a custom skip list' => [['VORTEX_REMOVE_ENVIRONMENT_BRANCH' => 'develop', 'VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES' => 'main']],
      'deployment skip flag without a branch' => [['VORTEX_DEPLOY_SKIP' => '1']],
    ];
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
