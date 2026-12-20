<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class SeedDbImageTest extends UnitTestCase {

  /**
   * Path to the vendored seed scripts.
   */
  protected static string $vendoredDir;

  protected function setUp(): void {
    parent::setUp();

    self::$vendoredDir = realpath(__DIR__ . '/../../src') . '/../vendored/database-data-images';

    $this->envUnsetPrefix('VORTEX_SEED_DB_IMAGE_');
    $this->envUnsetMultiple(['LOG_DIR', 'TMP_STRUCTURE_DIR', 'TMP_SANITIZED_DB_FILE']);

    $this->createDirectoryStructure(self::$tmp, [
      '.docker' => [
        'database.dockerfile' => "# Database container.\nARG IMAGE=uselagoon/mysql-8.4:26.12.2\nFROM \${IMAGE}\nARG IMAGE=uselagoon/mariadb-10.11:26.12.1\n",
      ],
      'scripts' => [],
    ]);

    $GLOBALS['argv'] = ['vortex-seed-db-image', '.data/db.sql', 'myorg/db:latest'];
  }

  #[DataProvider('dataProviderSeed')]
  public function testSeed(array $env, ?string $dockerfile, ?string $project_script, string $script, string $expected, array $expected_env): void {
    $this->envSetMultiple($env);
    $script = str_replace('{vendored}', self::$vendoredDir, $script);

    if ($dockerfile !== NULL) {
      file_put_contents(self::$tmp . '/.docker/database.dockerfile', $dockerfile);
    }

    if ($project_script !== NULL) {
      file_put_contents(self::$tmp . '/' . $project_script, '#!/usr/bin/env bash');
    }

    // The seed script leaves the raw database files in the structure
    // directory.
    $structure_dir = self::$tmp . '/' . $expected_env['TMP_STRUCTURE_DIR'];
    mkdir($structure_dir, 0755, TRUE);
    touch($structure_dir . '/ibdata1');

    $this->mockPassthru([
      'cmd' => 'bash ' . escapeshellarg($script) . ' ' . escapeshellarg('.data/db.sql') . ' ' . escapeshellarg('myorg/db:latest'),
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-seed-db-image', NULL, self::$tmp);

    $this->assertStringContainsString('[INFO] Started database image seeding.', $output);
    $this->assertStringContainsString($expected, $output);
    $this->assertStringContainsString('[ OK ] Finished database image seeding.', $output);

    foreach ($expected_env as $name => $value) {
      $this->assertSame($value, getenv($name));
    }

    $this->assertDirectoryDoesNotExist($structure_dir);
    $this->assertDirectoryExists(self::$tmp . '/' . ($env['VORTEX_SEED_DB_IMAGE_DIR'] ?? './.artifacts/seed-db-image'));
  }

  public static function dataProviderSeed(): array {
    $default_env = ['LOG_DIR' => './.artifacts/seed-db-image/logs', 'TMP_STRUCTURE_DIR' => './.artifacts/seed-db-image/structure', 'TMP_SANITIZED_DB_FILE' => './.artifacts/seed-db-image/sanitized.sql'];

    return [
      'mysql image in the dockerfile' => [
        [],
        NULL,
        NULL,
        '{vendored}/seed.mysql.sh',
        'Using the vendored seed script seed.mysql.sh for the database image uselagoon/mysql-8.4:26.12.2.',
        $default_env,
      ],
      'mariadb image in the dockerfile' => [
        [],
        "ARG IMAGE=uselagoon/mariadb-10.11:26.12.1\nFROM \${IMAGE}\n",
        NULL,
        '{vendored}/seed.mariadb.sh',
        'Using the vendored seed script seed.mariadb.sh for the database image uselagoon/mariadb-10.11:26.12.1.',
        $default_env,
      ],
      'image in the variable' => [
        ['VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE' => 'registry.example.com/myorg/mariadb-11.4:1.0.0'],
        NULL,
        NULL,
        '{vendored}/seed.mariadb.sh',
        'Using the vendored seed script seed.mariadb.sh for the database image registry.example.com/myorg/mariadb-11.4:1.0.0.',
        $default_env,
      ],
      'image without a namespace' => [
        ['VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE' => 'mysql:8.4'],
        NULL,
        NULL,
        '{vendored}/seed.mysql.sh',
        'Using the vendored seed script seed.mysql.sh for the database image mysql:8.4.',
        $default_env,
      ],
      'working directory and seed script variables' => [
        ['VORTEX_SEED_DB_IMAGE_DIR' => './.data/seed', 'LOG_DIR' => './.logs/seed'],
        NULL,
        NULL,
        '{vendored}/seed.mysql.sh',
        'Using the vendored seed script seed.mysql.sh',
        ['LOG_DIR' => './.logs/seed', 'TMP_STRUCTURE_DIR' => './.data/seed/structure', 'TMP_SANITIZED_DB_FILE' => './.data/seed/sanitized.sql'],
      ],
      'structure directory variable' => [
        ['TMP_STRUCTURE_DIR' => './.data/structure', 'TMP_SANITIZED_DB_FILE' => './.data/sanitized.sql'],
        NULL,
        NULL,
        '{vendored}/seed.mysql.sh',
        'Using the vendored seed script seed.mysql.sh',
        ['LOG_DIR' => './.artifacts/seed-db-image/logs', 'TMP_STRUCTURE_DIR' => './.data/structure', 'TMP_SANITIZED_DB_FILE' => './.data/sanitized.sql'],
      ],
      'project seed script' => [
        ['VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE' => 'postgres:16'],
        NULL,
        'scripts/seed-db-image.sh',
        './scripts/seed-db-image.sh',
        'Using the project seed script ./scripts/seed-db-image.sh.',
        $default_env,
      ],
      'project seed script from the variable' => [
        ['VORTEX_SEED_DB_IMAGE_SCRIPT' => './scripts/custom-seed.sh'],
        NULL,
        'scripts/custom-seed.sh',
        './scripts/custom-seed.sh',
        'Using the project seed script ./scripts/custom-seed.sh.',
        $default_env,
      ],
    ];
  }

  #[DataProvider('dataProviderError')]
  public function testError(array $env, bool $dockerfile, string $expected): void {
    $this->envSetMultiple($env);

    if (!$dockerfile) {
      unlink(self::$tmp . '/.docker/database.dockerfile');
    }

    $output = '';
    try {
      $this->runScript('src/vortex-seed-db-image', 1, self::$tmp);
    }
    catch (QuitErrorException $e) {
      $output = $e->getOutput();
      throw $e;
    }
    finally {
      $this->assertStringContainsString($expected, $output);
    }
  }

  public static function dataProviderError(): array {
    return [
      'no database image' => [
        [],
        FALSE,
        '[FAIL] Unable to find the database image. Set VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE to the image of the database service.',
      ],
      'unsupported database image' => [
        ['VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE' => 'postgres:16'],
        TRUE,
        "[FAIL] Unable to choose a seed script for the database image postgres:16. Use a 'mysql' or 'mariadb' image, or add ./scripts/seed-db-image.sh.",
      ],
      'registry host is not matched' => [
        ['VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE' => 'mysql.example.com/myorg/postgres:16'],
        TRUE,
        '[FAIL] Unable to choose a seed script for the database image mysql.example.com/myorg/postgres:16.',
      ],
    ];
  }

  public function testVendoredScriptMissing(): void {
    $this->envSet('VORTEX_SEED_DB_IMAGE_DATABASE_IMAGE', 'mysql:8.4');

    $is_file = $this->getFunctionMock('DrevOps\\VortexTooling', 'is_file');
    $is_file->expects($this->any())->willReturnCallback(static fn(string $path): bool => !str_contains($path, '/vendored/') && \is_file($path));

    $this->runScriptError('src/vortex-seed-db-image', sprintf('[FAIL] The vendored seed script %s/seed.mysql.sh does not exist.', self::$vendoredDir));
  }

  public function testSeedScriptFails(): void {
    $structure_dir = self::$tmp . '/.artifacts/seed-db-image/structure';
    mkdir($structure_dir, 0755, TRUE);
    touch($structure_dir . '/ibdata1');

    $this->mockPassthru([
      'cmd' => 'bash ' . escapeshellarg(self::$vendoredDir . '/seed.mysql.sh') . ' ' . escapeshellarg('.data/db.sql') . ' ' . escapeshellarg('myorg/db:latest'),
      'result_code' => 3,
    ]);

    $output = '';
    try {
      $this->runScript('src/vortex-seed-db-image', 3, self::$tmp);
    }
    catch (QuitErrorException $e) {
      $output = $e->getOutput();
      $this->assertSame(3, $e->getCode());
      throw $e;
    }
    finally {
      $this->assertStringContainsString(sprintf('[FAIL] The seed script %s/seed.mysql.sh failed.', self::$vendoredDir), $output);
      $this->assertStringNotContainsString('Finished database image seeding.', $output);
      $this->assertDirectoryDoesNotExist($structure_dir);
    }
  }

}
