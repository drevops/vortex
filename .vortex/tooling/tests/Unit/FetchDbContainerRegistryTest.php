<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitSuccessException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class FetchDbContainerRegistryTest extends UnitTestCase {

  /**
   * Path to the src directory.
   */
  protected static string $srcDir;

  protected function setUp(): void {
    parent::setUp();

    self::$srcDir = (string) realpath(__DIR__ . '/../../src');

    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY', 'docker.io');
    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY_USER', 'testuser');
    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY_PASS', 'testpass');
    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE', 'myorg/mydb');
    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY_DB_DIR', self::$tmp . '/data');
  }

  public function testMissingUser(): void {
    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY_USER', '');
    $this->envUnset('VORTEX_CONTAINER_REGISTRY_USER');

    $this->runScriptError('src/vortex-fetch-db-container-registry', 'Missing required value for VORTEX_FETCH_DB_CONTAINER_REGISTRY_USER');
  }

  public function testMissingPass(): void {
    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY_PASS', '');
    $this->envUnset('VORTEX_CONTAINER_REGISTRY_PASS');

    $this->runScriptError('src/vortex-fetch-db-container-registry', 'Missing required value for VORTEX_FETCH_DB_CONTAINER_REGISTRY_PASS');
  }

  public function testMissingImage(): void {
    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE', '');
    $this->envUnset('VORTEX_DB_IMAGE');

    $this->runScriptError('src/vortex-fetch-db-container-registry', 'Missing required value for VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE');
  }

  public function testArchiveExistsAndExpands(): void {
    $db_dir = self::$tmp . '/data';
    mkdir($db_dir, 0755, TRUE);
    file_put_contents($db_dir . '/db.tar', 'fake-tar-data');

    // Initial inspect: not found. After docker load: found.
    $this->mockPassthruMultiple([
      ['cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1', 'result_code' => 1],
      ['cmd' => sprintf('docker load -q --input %s', escapeshellarg($db_dir . '/db.tar')), 'result_code' => 0],
      ['cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1', 'result_code' => 0],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-container-registry');

    $this->assertStringContainsString('Found archived database container image file', $output);
    $this->assertStringContainsString('Found expanded myorg/mydb image on host.', $output);
    $this->assertStringContainsString('Finished database data container image download.', $output);
  }

  public function testArchiveExistsButNotExpanded(): void {
    $db_dir = self::$tmp . '/data';
    mkdir($db_dir, 0755, TRUE);
    file_put_contents($db_dir . '/db.tar', 'fake-tar-data');

    // Initial inspect: not found. After docker load: still not found.
    $this->mockPassthruMultiple([
      [
        'cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1',
        'result_code' => 1,
      ],
      [
        'cmd' => sprintf('docker load -q --input %s', escapeshellarg($db_dir . '/db.tar')),
        'result_code' => 0,
      ],
      [
        'cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1',
        'result_code' => 1,
      ],
      [
        'cmd' => self::$srcDir . '/vortex-login-container-registry',
        'result_code' => 0,
      ],
      [
        'cmd' => 'docker pull ' . escapeshellarg('docker.io/myorg/mydb'),
        'result_code' => 0,
      ],
      [
        'cmd' => 'docker tag ' . escapeshellarg('docker.io/myorg/mydb') . ' ' . escapeshellarg('myorg/mydb'),
        'result_code' => 0,
      ],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-container-registry');

    $this->assertStringContainsString('Not found expanded myorg/mydb image on host.', $output);
    $this->assertStringContainsString('Downloading myorg/mydb image from the registry.', $output);
    $this->assertStringContainsString('Finished database data container image download.', $output);
  }

  public function testNoArchivePullFromRegistry(): void {
    mkdir(self::$tmp . '/data', 0755, TRUE);

    $this->mockPassthruMultiple([
      [
        'cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1',
        'result_code' => 1,
      ],
      [
        'cmd' => self::$srcDir . '/vortex-login-container-registry',
        'result_code' => 0,
      ],
      [
        'cmd' => 'docker pull ' . escapeshellarg('docker.io/myorg/mydb'),
        'result_code' => 0,
      ],
      [
        'cmd' => 'docker tag ' . escapeshellarg('docker.io/myorg/mydb') . ' ' . escapeshellarg('myorg/mydb'),
        'result_code' => 0,
      ],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-container-registry');

    $this->assertStringContainsString('Downloading myorg/mydb image from the registry.', $output);
    $this->assertStringContainsString('Finished database data container image download.', $output);
  }

  #[DataProvider('dataProviderBaseImage')]
  public function testBaseImage(array $env, string $image_base, string $image): void {
    $this->envSetMultiple($env);

    // The base image is tagged without inspecting the host or reading an
    // archive, even when one exists.
    $db_dir = self::$tmp . '/data';
    mkdir($db_dir, 0755, TRUE);
    file_put_contents($db_dir . '/db.tar', 'fake-tar-data');

    $this->mockPassthruMultiple([
      ['cmd' => self::$srcDir . '/vortex-login-container-registry', 'result_code' => 0],
      ['cmd' => 'docker pull ' . escapeshellarg($image_base), 'result_code' => 0],
      ['cmd' => 'docker tag ' . escapeshellarg($image_base) . ' ' . escapeshellarg($image), 'result_code' => 0],
    ]);

    try {
      $this->runScript('src/vortex-fetch-db-container-registry', 0);
    }
    catch (QuitSuccessException $e) {
      $this->assertStringContainsString(sprintf('Tagged base image %s as database container image %s.', $image_base, $image), $e->getOutput());
      $this->assertStringContainsString('Finished database data container image download.', $e->getOutput());
      $this->assertStringNotContainsString('Downloading', $e->getOutput());

      throw $e;
    }
  }

  public static function dataProviderBaseImage(): array {
    return [
      'base image' => [['VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0'], 'drevops/db-data-mysql-8.4:26.11.0', 'myorg/mydb'],
      'base image with a registry host' => [['VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE_BASE' => 'ghcr.io/drevops/db-data-mysql-8.4:26.11.0'], 'ghcr.io/drevops/db-data-mysql-8.4:26.11.0', 'myorg/mydb'],
      'indexed base image' => [['VORTEX_DB_INDEX' => '2', 'VORTEX_DB2_IMAGE' => 'myorg/migration-db', 'VORTEX_FETCH_DB2_CONTAINER_REGISTRY_IMAGE' => 'myorg/migration-db', 'VORTEX_FETCH_DB2_CONTAINER_REGISTRY_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0'], 'drevops/db-data-mysql-8.4:26.11.0', 'myorg/migration-db'],
    ];
  }

  #[DataProvider('dataProviderBaseImageFails')]
  public function testBaseImageFails(int $failing_call, string $expected): void {
    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE_BASE', 'drevops/db-data-mysql-8.4:26.11.0');

    $commands = [
      self::$srcDir . '/vortex-login-container-registry',
      'docker pull ' . escapeshellarg('drevops/db-data-mysql-8.4:26.11.0'),
      'docker tag ' . escapeshellarg('drevops/db-data-mysql-8.4:26.11.0') . ' ' . escapeshellarg('myorg/mydb'),
    ];

    $responses = [];
    foreach (array_slice($commands, 0, $failing_call + 1) as $index => $command) {
      $responses[] = ['cmd' => $command, 'result_code' => $index === $failing_call ? 1 : 0];
    }

    $this->mockPassthruMultiple($responses);

    $this->runScriptError('src/vortex-fetch-db-container-registry', $expected);
  }

  public static function dataProviderBaseImageFails(): array {
    return [
      'login fails' => [0, 'Failed to login to the container registry.'],
      'pull fails' => [1, 'Unable to pull base image drevops/db-data-mysql-8.4:26.11.0.'],
      'tag fails' => [2, 'Unable to tag base image drevops/db-data-mysql-8.4:26.11.0 as database container image myorg/mydb.'],
    ];
  }

  #[DataProvider('dataProviderSharedBaseImageIgnored')]
  public function testSharedBaseImageIgnored(array $env): void {
    mkdir(self::$tmp . '/data', 0755, TRUE);
    $this->envSetMultiple($env);

    $this->mockPassthruMultiple([
      ['cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1', 'result_code' => 1],
      ['cmd' => self::$srcDir . '/vortex-login-container-registry', 'result_code' => 0],
      ['cmd' => 'docker pull ' . escapeshellarg('docker.io/myorg/mydb'), 'result_code' => 0],
      ['cmd' => 'docker tag ' . escapeshellarg('docker.io/myorg/mydb') . ' ' . escapeshellarg('myorg/mydb'), 'result_code' => 0],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-container-registry');

    $this->assertStringNotContainsString('Tagging base image', $output);
    $this->assertStringContainsString('Downloaded myorg/mydb image from the registry.', $output);
  }

  public static function dataProviderSharedBaseImageIgnored(): array {
    return [
      'shared base image' => [['VORTEX_DB_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0']],
      'primary base image for an indexed database' => [['VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_CONTAINER_REGISTRY_IMAGE' => 'myorg/mydb', 'VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0']],
    ];
  }

  public function testImageFoundOnHost(): void {
    mkdir(self::$tmp . '/data', 0755, TRUE);

    // Found on host and no archive to expand, so the image is reused as-is and
    // no registry commands run.
    $this->mockPassthruMultiple([
      [
        'cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1',
        'result_code' => 0,
      ],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-container-registry');

    $this->assertStringContainsString('Found myorg/mydb image on host.', $output);
    $this->assertStringContainsString('Using existing myorg/mydb image on host.', $output);
    $this->assertStringContainsString('Fetch will not proceed.', $output);
    $this->assertStringContainsString('set VORTEX_FETCH_DB_FORCE value to 1 to force fetch.', $output);
    $this->assertStringNotContainsString('Downloading myorg/mydb image from the registry.', $output);
    $this->assertStringContainsString('Finished database data container image download.', $output);
  }

  public function testImageFoundOnHostForced(): void {
    mkdir(self::$tmp . '/data', 0755, TRUE);
    $this->envSet('VORTEX_FETCH_DB_FORCE', '1');

    $this->mockPassthruMultiple([
      [
        'cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1',
        'result_code' => 0,
      ],
      [
        'cmd' => self::$srcDir . '/vortex-login-container-registry',
        'result_code' => 0,
      ],
      [
        'cmd' => 'docker pull ' . escapeshellarg('docker.io/myorg/mydb'),
        'result_code' => 0,
      ],
      [
        'cmd' => 'docker tag ' . escapeshellarg('docker.io/myorg/mydb') . ' ' . escapeshellarg('myorg/mydb'),
        'result_code' => 0,
      ],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-container-registry');

    $this->assertStringContainsString('Found myorg/mydb image on host.', $output);
    $this->assertStringContainsString('Downloading myorg/mydb image from the registry.', $output);
    $this->assertStringContainsString('Finished database data container image download.', $output);
  }

  public function testImageFoundOnHostWithArchiveStillExpands(): void {
    $db_dir = self::$tmp . '/data';
    mkdir($db_dir, 0755, TRUE);
    file_put_contents($db_dir . '/db.tar', 'fake-tar-data');

    // An archive always wins over the image already on the host.
    $this->mockPassthruMultiple([
      ['cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1', 'result_code' => 0],
      ['cmd' => sprintf('docker load -q --input %s', escapeshellarg($db_dir . '/db.tar')), 'result_code' => 0],
      ['cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1', 'result_code' => 0],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-container-registry');

    $this->assertStringContainsString('Found myorg/mydb image on host.', $output);
    $this->assertStringContainsString('Found expanded myorg/mydb image on host.', $output);
    $this->assertStringNotContainsString('Using existing myorg/mydb image on host.', $output);
    $this->assertStringContainsString('Finished database data container image download.', $output);
  }

  public function testPullFails(): void {
    mkdir(self::$tmp . '/data', 0755, TRUE);

    $this->mockPassthruMultiple([
      [
        'cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1',
        'result_code' => 1,
      ],
      [
        'cmd' => self::$srcDir . '/vortex-login-container-registry',
        'result_code' => 0,
      ],
      [
        'cmd' => 'docker pull ' . escapeshellarg('docker.io/myorg/mydb'),
        'result_code' => 1,
      ],
    ]);

    $this->runScriptError('src/vortex-fetch-db-container-registry', 'Failed to pull image');
  }

  public function testCustomRegistryTagsBareName(): void {
    mkdir(self::$tmp . '/data', 0755, TRUE);
    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY', 'ghcr.io');

    $this->mockPassthruMultiple([
      ['cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1', 'result_code' => 1],
      ['cmd' => self::$srcDir . '/vortex-login-container-registry', 'result_code' => 0],
      ['cmd' => 'docker pull ' . escapeshellarg('ghcr.io/myorg/mydb'), 'result_code' => 0],
      ['cmd' => 'docker tag ' . escapeshellarg('ghcr.io/myorg/mydb') . ' ' . escapeshellarg('myorg/mydb'), 'result_code' => 0],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-container-registry');

    $this->assertStringContainsString('Downloaded myorg/mydb image from the registry.', $output);
  }

  public function testDigestReferenceNotTagged(): void {
    mkdir(self::$tmp . '/data', 0755, TRUE);
    $image = 'myorg/mydb@sha256:' . str_repeat('a', 64);
    $this->envSet('VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE', $image);

    $this->mockPassthruMultiple([
      ['cmd' => 'docker image inspect ' . escapeshellarg($image) . ' >/dev/null 2>&1', 'result_code' => 1],
      ['cmd' => self::$srcDir . '/vortex-login-container-registry', 'result_code' => 0],
      ['cmd' => 'docker pull ' . escapeshellarg('docker.io/' . $image), 'result_code' => 0],
    ]);

    $output = $this->runScript('src/vortex-fetch-db-container-registry');

    $this->assertStringContainsString('Finished database data container image download.', $output);
  }

  public function testTagFails(): void {
    mkdir(self::$tmp . '/data', 0755, TRUE);

    $this->mockPassthruMultiple([
      ['cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1', 'result_code' => 1],
      ['cmd' => self::$srcDir . '/vortex-login-container-registry', 'result_code' => 0],
      ['cmd' => 'docker pull ' . escapeshellarg('docker.io/myorg/mydb'), 'result_code' => 0],
      ['cmd' => 'docker tag ' . escapeshellarg('docker.io/myorg/mydb') . ' ' . escapeshellarg('myorg/mydb'), 'result_code' => 1],
    ]);

    $this->runScriptError('src/vortex-fetch-db-container-registry', 'Failed to tag image docker.io/myorg/mydb as myorg/mydb.');
  }

  public function testLoginFails(): void {
    mkdir(self::$tmp . '/data', 0755, TRUE);

    $this->mockPassthruMultiple([
      [
        'cmd' => 'docker image inspect ' . escapeshellarg('myorg/mydb') . ' >/dev/null 2>&1',
        'result_code' => 1,
      ],
      [
        'cmd' => self::$srcDir . '/vortex-login-container-registry',
        'result_code' => 1,
      ],
    ]);

    $this->runScriptError('src/vortex-fetch-db-container-registry', 'Failed to login to the container registry');
  }

}
