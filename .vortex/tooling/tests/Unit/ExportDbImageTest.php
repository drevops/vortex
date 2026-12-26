<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('scripts')]
class ExportDbImageTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envSet('VORTEX_EXPORT_DB_IMAGE', 'myorg/mydb');
    $this->envSet('VORTEX_EXPORT_DB_CONTAINER_REGISTRY', 'docker.io');
    $this->envSet('VORTEX_EXPORT_DB_SERVICE_NAME', 'database');
    $this->envSet('VORTEX_EXPORT_DB_IMAGE_DIR', self::$tmp . '/data');
    $this->envUnsetMultiple(['VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED', 'VORTEX_PROVISION_SANITIZE_DB_SKIP']);

    // Reset argv.
    $GLOBALS['argv'] = ['export-db-image'];
  }

  public function testMissingImage(): void {
    $this->envSet('VORTEX_EXPORT_DB_IMAGE', '');

    $this->runScriptError('src/vortex-export-db-image', 'Missing required value for VORTEX_EXPORT_DB_IMAGE');
  }

  public function testSuccessWithCustomFilename(): void {
    $image_dir = self::$tmp . '/data';
    mkdir($image_dir, 0755, TRUE);

    $GLOBALS['argv'] = ['export-db-image', 'myarchive.sql'];

    $this->mockSleep();

    // Docker compose ps -q.
    $this->mockShellExecMultiple([
      ['value' => 'abc123'],
      // Docker commit.
      [
        'cmd' => sprintf('docker commit --change %s %s %s', escapeshellarg('LABEL vortex.copy=""'), escapeshellarg('abc123'), escapeshellarg('docker.io/myorg/mydb')),
        'value' => 'sha256:def456',
      ],
    ]);

    $archive_file = $image_dir . '/myarchive.tar';

    $this->mockPassthruMultiple([
      // Lock tables.
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
        'result_code' => 0,
      ],
      // Unlock tables.
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('UNLOCK TABLES;')),
        'result_code' => 0,
      ],
      // Upgrade.
      [
        'cmd' => sprintf('docker compose exec -T %s sh -c %s', escapeshellarg('database'), escapeshellarg('if command -v mariadb-upgrade >/dev/null 2>&1; then mariadb-upgrade --force || mariadb-upgrade --force; fi')),
        'result_code' => 0,
      ],
      // Lock tables after upgrade.
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
        'result_code' => 0,
      ],
      // Docker save.
      [
        'cmd' => sprintf('docker save -o %s %s', escapeshellarg($archive_file), escapeshellarg('docker.io/myorg/mydb')),
        'result_code' => 0,
      ],
    ]);

    // Simulate docker save creating the file.
    file_put_contents($archive_file, 'tar-content');

    $output = $this->runScript('src/vortex-export-db-image');

    $this->assertStringContainsString('Started database data container image export.', $output);
    $this->assertStringContainsString('Committing exported container image with name docker.io/myorg/mydb.', $output);
    $this->assertStringContainsString('Exporting database image archive to file', $output);
    $this->assertStringContainsString('myarchive.tar', $output);
    $this->assertStringContainsString('Finished database data container image export.', $output);
  }

  public function testSuccessWithDefaultTimestamp(): void {
    $image_dir = self::$tmp . '/data';
    mkdir($image_dir, 0755, TRUE);

    $date_mock = $this->getFunctionMock('DrevOps\\VortexTooling', 'date');
    $date_mock->expects($this->any())->willReturn('20240101_120000');

    $this->mockSleep();

    $this->mockShellExecMultiple([
      ['value' => 'abc123'],
      ['value' => 'sha256:def456'],
    ]);

    $archive_file = $image_dir . '/export_db_20240101_120000.tar';

    $this->mockPassthruMultiple([
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('UNLOCK TABLES;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s sh -c %s', escapeshellarg('database'), escapeshellarg('if command -v mariadb-upgrade >/dev/null 2>&1; then mariadb-upgrade --force || mariadb-upgrade --force; fi')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker save -o %s %s', escapeshellarg($archive_file), escapeshellarg('docker.io/myorg/mydb')),
        'result_code' => 0,
      ],
    ]);

    file_put_contents($archive_file, 'tar-content');

    $output = $this->runScript('src/vortex-export-db-image');

    $this->assertStringContainsString('export_db_20240101_120000.tar', $output);
    $this->assertStringContainsString('Finished database data container image export.', $output);
  }

  #[DataProvider('dataProviderSanitizeBeforePush')]
  public function testSanitizeBeforePush(array $env, bool $expect_sanitize): void {
    $this->envSetMultiple($env);
    $image_dir = self::$tmp . '/data';
    mkdir($image_dir, 0755, TRUE);

    $GLOBALS['argv'] = ['export-db-image', 'db.sql'];

    $this->mockSleep();

    $this->mockShellExecMultiple([
      ['value' => 'abc123'],
      ['value' => 'sha256:def456'],
    ]);

    $archive_file = $image_dir . '/db.tar';

    $commands = [
      sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
      sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('UNLOCK TABLES;')),
      sprintf('docker compose exec -T %s sh -c %s', escapeshellarg('database'), escapeshellarg('if command -v mariadb-upgrade >/dev/null 2>&1; then mariadb-upgrade --force || mariadb-upgrade --force; fi')),
      sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
      sprintf('docker save -o %s %s', escapeshellarg($archive_file), escapeshellarg('docker.io/myorg/mydb')),
    ];

    // The sanitization runs before the container is committed.
    if ($expect_sanitize) {
      array_unshift($commands, 'docker compose exec -T cli php /vortex-provision-sanitize-db');
    }

    $this->mockPassthruMultiple(array_map(static fn(string $cmd): array => ['cmd' => $cmd, 'result_code' => 0], $commands));

    file_put_contents($archive_file, 'tar-content');

    $output = $this->runScript('src/vortex-export-db-image');

    $this->assertSame($expect_sanitize, str_contains($output, 'Sanitized the database before the image export.'));
    $this->assertStringContainsString('Finished database data container image export.', $output);
  }

  public static function dataProviderSanitizeBeforePush(): array {
    return [
      'not pushed' => [[], FALSE],
      'pushed' => [['VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED' => '1'], TRUE],
      'pushed with sanitization skipped' => [['VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED' => '1', 'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '1'], FALSE],
      'push disabled' => [['VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED' => '0'], FALSE],
    ];
  }

  public function testSanitizeBeforePushFails(): void {
    $this->envSet('VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED', '1');

    $this->mockPassthru([
      'cmd' => 'docker compose exec -T cli php /vortex-provision-sanitize-db',
      'result_code' => 1,
    ]);

    $this->runScriptError('src/vortex-export-db-image', 'Failed to sanitize the database before the image export.');
  }

  public function testIndexedServiceExport(): void {
    $this->envSet('VORTEX_EXPORT_DB_SERVICE_NAME', 'database2');
    $this->envSet('VORTEX_EXPORT_DB_CONTAINER_REGISTRY', 'registry.example.com');
    $image_dir = self::$tmp . '/data';
    mkdir($image_dir, 0755, TRUE);

    $GLOBALS['argv'] = ['export-db-image', 'db2.sql'];

    $this->mockSleep();

    $this->mockShellExecMultiple([
      ['value' => 'abc123'],
      ['value' => 'sha256:def456'],
    ]);

    $archive_file = $image_dir . '/db2.tar';

    // MySQL images have no 'mariadb-upgrade', so the command is checked for
    // first.
    $this->mockPassthruMultiple(array_map(static fn(string $cmd): array => ['cmd' => $cmd, 'result_code' => 0], [
      sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database2'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
      sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database2'), escapeshellarg('UNLOCK TABLES;')),
      sprintf('docker compose exec -T %s sh -c %s', escapeshellarg('database2'), escapeshellarg('if command -v mariadb-upgrade >/dev/null 2>&1; then mariadb-upgrade --force || mariadb-upgrade --force; fi')),
      sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database2'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
      sprintf('docker save -o %s %s', escapeshellarg($archive_file), escapeshellarg('registry.example.com/myorg/mydb')),
    ]));

    file_put_contents($archive_file, 'tar-content');

    $output = $this->runScript('src/vortex-export-db-image');

    $this->assertStringContainsString('Found database2 service container with id abc123.', $output);
    $this->assertStringContainsString('Ran the forced service upgrade.', $output);
    $this->assertStringContainsString('Committed exported container image with id def456.', $output);
    $this->assertStringContainsString('Finished database data container image export.', $output);
  }

  public function testDockerSaveFails(): void {
    $image_dir = self::$tmp . '/data';
    mkdir($image_dir, 0755, TRUE);

    $GLOBALS['argv'] = ['export-db-image', 'test.sql'];

    $this->mockSleep();

    $this->mockShellExecMultiple([
      ['value' => 'abc123'],
      ['value' => 'sha256:def456'],
    ]);

    $archive_file = $image_dir . '/test.tar';

    $this->mockPassthruMultiple([
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('UNLOCK TABLES;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s sh -c %s', escapeshellarg('database'), escapeshellarg('if command -v mariadb-upgrade >/dev/null 2>&1; then mariadb-upgrade --force || mariadb-upgrade --force; fi')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker save -o %s %s', escapeshellarg($archive_file), escapeshellarg('docker.io/myorg/mydb')),
        'result_code' => 1,
      ],
    ]);

    $this->runScriptError('src/vortex-export-db-image', 'Unable to save database image archive file');
  }

  public function testArchiveEmptyAfterSave(): void {
    $image_dir = self::$tmp . '/data';
    mkdir($image_dir, 0755, TRUE);

    $GLOBALS['argv'] = ['export-db-image', 'test.sql'];

    $this->mockSleep();

    $this->mockShellExecMultiple([
      ['value' => 'abc123'],
      ['value' => 'sha256:def456'],
    ]);

    $archive_file = $image_dir . '/test.tar';

    $this->mockPassthruMultiple([
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('UNLOCK TABLES;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s sh -c %s', escapeshellarg('database'), escapeshellarg('if command -v mariadb-upgrade >/dev/null 2>&1; then mariadb-upgrade --force || mariadb-upgrade --force; fi')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker save -o %s %s', escapeshellarg($archive_file), escapeshellarg('docker.io/myorg/mydb')),
        'result_code' => 0,
      ],
    ]);

    // Create empty file to simulate failed save.
    file_put_contents($archive_file, '');

    $this->runScriptError('src/vortex-export-db-image', 'Unable to save database image archive file');
  }

  public function testExistingArchiveRemoved(): void {
    $image_dir = self::$tmp . '/data';
    mkdir($image_dir, 0755, TRUE);

    $GLOBALS['argv'] = ['export-db-image', 'existing.sql'];

    $this->mockSleep();

    $this->mockShellExecMultiple([
      ['value' => 'abc123'],
      ['value' => 'sha256:def456'],
    ]);

    $archive_file = $image_dir . '/existing.tar';
    // Pre-create the file that should be removed.
    file_put_contents($archive_file, 'old-content');

    $this->mockPassthruMultiple([
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('UNLOCK TABLES;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s sh -c %s', escapeshellarg('database'), escapeshellarg('if command -v mariadb-upgrade >/dev/null 2>&1; then mariadb-upgrade --force || mariadb-upgrade --force; fi')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker compose exec -T %s mysql -e %s', escapeshellarg('database'), escapeshellarg('FLUSH TABLES WITH READ LOCK;')),
        'result_code' => 0,
      ],
      [
        'cmd' => sprintf('docker save -o %s %s', escapeshellarg($archive_file), escapeshellarg('docker.io/myorg/mydb')),
        'result_code' => 0,
      ],
    ]);

    // Simulate new content being written by docker save.
    file_put_contents($archive_file, 'new-tar-content');

    $output = $this->runScript('src/vortex-export-db-image');

    $this->assertStringContainsString('Finished database data container image export.', $output);
  }

}
