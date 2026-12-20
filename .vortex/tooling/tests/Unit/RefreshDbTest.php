<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use DrevOps\VortexTooling\Tests\Exceptions\QuitSuccessException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests for the 'vortex-refresh-db' script.
 *
 * The expected passthru() calls are described by a type and its parameters,
 * so the data sets stay serializable for the separate test processes:
 * - 'login', 'up', 'mkdir', 'copy_in', 'copy_out', 'sanitize', 'up_database2'
 *   and 'import_database2' for the fixed commands.
 * - ['provision', 'image' => '...'] for the provisioning in the 'cli'
 *   container.
 * - ['script', 'name' => '...', 'arg' => '...'] for a sibling script.
 * Every call accepts 'result_code', 'env' to compare with getenv() while the
 * command runs, and 'files' to create when it runs.
 */
#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class RefreshDbTest extends UnitTestCase {

  /**
   * Path to the src directory.
   */
  protected static string $srcDir;

  /**
   * Commands passed to passthru(), in call order.
   *
   * @var array<int, string>
   */
  protected array $commands = [];

  protected function setUp(): void {
    parent::setUp();

    self::$srcDir = (string) realpath(__DIR__ . '/../../src');

    $this->envUnsetPrefix('VORTEX_DB');
    $this->envUnsetPrefix('VORTEX_FETCH_DB');
    $this->envUnsetPrefix('VORTEX_PUSH_DB');
    $this->envUnsetPrefix('VORTEX_REFRESH_DB');
    $this->envUnsetPrefix('VORTEX_EXPORT_DB');
    $this->envUnsetMultiple(['VORTEX_PROVISION_SANITIZE_DB_SKIP', 'CIRCLE_BRANCH', 'LOCALDEV_URL']);

    $this->mockCommandExists();
    $this->mockSleep();
  }

  #[DataProvider('dataProviderRefresh')]
  public function testRefresh(array $env, array $files, array $calls, array $expected, array $not_expected = [], array $after = []): void {
    $this->envSetMultiple($env);
    $this->createFiles($files);
    $this->mockPassthruCalls($calls);

    $output = $this->runScript('src/vortex-refresh-db', NULL, self::$tmp);

    $this->assertOutput($output, $expected, $not_expected);

    foreach ($after['files_exist'] ?? [] as $file) {
      $this->assertFileExists(self::$tmp . '/' . $file);
    }

    foreach ($after['files_missing'] ?? [] as $file) {
      $this->assertFileDoesNotExist(self::$tmp . '/' . $file);
    }

    foreach ($after['env'] ?? [] as $name => $value) {
      $this->assertSame($value, getenv($name));
    }
  }

  public static function dataProviderRefresh(): array {
    return [
      'dump file' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'url'],
        ['.data/db.sql'],
        ['login', 'up', 'mkdir', 'copy_in', ['provision', 'image' => ''], ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql'], 'copy_out'],
        ['[INFO] Started database refresh.', '[ OK ] Copied database dump file ./.data/db.sql into the cli container.', '[ OK ] Copied database dump file ./.data/db.sql from the cli container.', '[ OK ] Finished database refresh.'],
        ['[WARN]', 'Sanitizing the database.'],
        ['files_exist' => ['.data/db.sql']],
      ],
      'fetched image without a base image' => [
        ['VORTEX_DB_IMAGE' => 'myorg/db', 'VORTEX_FETCH_DB_SOURCE' => 'container_registry'],
        [],
        ['login', 'up', ['provision', 'image' => 'myorg/db'], ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql']],
        ['[ OK ] Finished database refresh.'],
        ['Copying database dump file'],
      ],
      'fetched image with an image push' => [
        ['VORTEX_DB_IMAGE' => 'myorg/db', 'VORTEX_FETCH_DB_SOURCE' => 'container_registry', 'VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED' => '1'],
        [],
        // The image export sanitizes the pushed image itself.
        ['login', 'up', ['provision', 'image' => 'myorg/db'], ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql', 'env' => ['VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED' => '1']]],
        ['[ OK ] Finished database refresh.'],
        ['[WARN]', 'Sanitizing the database.'],
      ],
      'fetched image with an image push and the sanitization skipped' => [
        ['VORTEX_DB_IMAGE' => 'myorg/db', 'VORTEX_FETCH_DB_SOURCE' => 'container_registry', 'VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED' => '1', 'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '1'],
        [],
        ['login', 'up', ['provision', 'image' => 'myorg/db'], ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql']],
        ['[WARN] The pushed database will not be sanitized as VORTEX_PROVISION_SANITIZE_DB_SKIP is set to 1.', '[ OK ] Finished database refresh.'],
        ['Sanitizing the database.'],
      ],
      'dump file imported into the base image' => [
        ['VORTEX_DB_IMAGE' => 'myorg/db', 'VORTEX_DB_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0', 'VORTEX_FETCH_DB_SOURCE' => 'url', 'VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED' => '1'],
        ['.data/db.sql'],
        [
          'login',
          ['script', 'name' => 'vortex-fetch-db-container-registry', 'env' => ['VORTEX_DB_INDEX' => '', 'VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0']],
          'up',
          'mkdir',
          'copy_in',
          ['provision', 'image' => ''],
          ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql'],
        ],
        ['[ OK ] Copied database dump file ./.data/db.sql into the cli container.', '[ OK ] Finished database refresh.'],
        ['Sanitizing the database.'],
        // Database-in-image storage exports the image archive instead.
        ['files_missing' => ['.data/db.sql'], 'env' => ['VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE_BASE' => FALSE]],
      ],
      'dump file from the refresh source for a container registry source' => [
        ['VORTEX_DB_IMAGE' => 'myorg/db', 'VORTEX_DB_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0', 'VORTEX_FETCH_DB_SOURCE' => 'container_registry', 'VORTEX_REFRESH_DB_SOURCE' => 'url'],
        [],
        [
          'login',
          ['script', 'name' => 'vortex-fetch-db', 'env' => ['VORTEX_FETCH_DB_SOURCE' => 'url', 'VORTEX_FETCH_DB_FORCE' => '1'], 'files' => ['.data/db.sql']],
          ['script', 'name' => 'vortex-fetch-db-container-registry', 'env' => ['VORTEX_FETCH_DB_CONTAINER_REGISTRY_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0']],
          'up',
          'mkdir',
          'copy_in',
          ['provision', 'image' => ''],
          ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql', 'env' => ['VORTEX_FETCH_DB_SOURCE' => 'container_registry']],
        ],
        ['[ OK ] Copied database dump file ./.data/db.sql into the cli container.', '[ OK ] Finished database refresh.'],
        [],
        ['files_missing' => ['.data/db.sql'], 'env' => ['VORTEX_FETCH_DB_SOURCE' => 'container_registry', 'VORTEX_FETCH_DB_FORCE' => FALSE]],
      ],
      'store with a push' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 'ftp', 'VORTEX_PUSH_DB_PROCEED' => '1'],
        ['.data/db.sql'],
        ['login', 'up', 'mkdir', 'copy_in', ['provision', 'image' => ''], 'sanitize', ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql'], 'copy_out'],
        ['[ OK ] Sanitized the database.', '[ OK ] Finished database refresh.'],
      ],
      'store without a push' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 'ftp'],
        ['.data/db.sql'],
        ['login', 'up', 'mkdir', 'copy_in', ['provision', 'image' => ''], ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql'], 'copy_out'],
        ['[ OK ] Finished database refresh.'],
        ['Sanitizing the database.'],
      ],
      'push destinations' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_PUSH_DB_PROCEED' => '1', 'VORTEX_PUSH_DB_DESTINATIONS' => 'ftp,s3'],
        ['.data/db.sql'],
        ['login', 'up', 'mkdir', 'copy_in', ['provision', 'image' => ''], 'sanitize', ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql'], 'copy_out'],
        ['[ OK ] Sanitized the database.'],
      ],
      'push without a store or destinations' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'ftp', 'VORTEX_PUSH_DB_PROCEED' => '1'],
        ['.data/db.sql'],
        ['login', 'up', 'mkdir', 'copy_in', ['provision', 'image' => ''], ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql'], 'copy_out'],
        ['[ OK ] Finished database refresh.'],
        ['Sanitizing the database.'],
      ],
      'store with a push and the sanitization skipped' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 'ftp', 'VORTEX_PUSH_DB_PROCEED' => '1', 'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '1'],
        ['.data/db.sql'],
        ['login', 'up', 'mkdir', 'copy_in', ['provision', 'image' => ''], ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql'], 'copy_out'],
        ['[WARN] The pushed database will not be sanitized as VORTEX_PROVISION_SANITIZE_DB_SKIP is set to 1.', '[ OK ] Finished database refresh.'],
        ['Sanitizing the database.'],
      ],
      'migration database' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_DB2_IMAGE' => 'myorg/migration-db', 'VORTEX_DB2_FILE' => 'db2.sql', 'VORTEX_REFRESH_DB2_PROCEED' => '1', 'VORTEX_DB_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0', 'VORTEX_FETCH_DB2_SOURCE' => 'url', 'VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED' => '1'],
        ['.data/db2.sql'],
        [
          'login',
          ['script', 'name' => 'vortex-fetch-db-container-registry', 'env' => ['VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_CONTAINER_REGISTRY_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0']],
          'up_database2',
          'import_database2',
          // The indexed database is exported as imported.
          ['script', 'name' => 'vortex-export-db-image', 'arg' => 'db2.sql', 'env' => ['VORTEX_EXPORT_DB_SERVICE_NAME' => 'database2', 'VORTEX_EXPORT_DB_IMAGE' => 'myorg/migration-db', 'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '1']],
          ['script', 'name' => 'vortex-push-db-image', 'env' => ['VORTEX_DB_INDEX' => '2', 'VORTEX_EXPORT_DB_SERVICE_NAME' => FALSE, 'VORTEX_PROVISION_SANITIZE_DB_SKIP' => FALSE]],
        ],
        ['[INFO] Started database 2 refresh.', '[ OK ] Imported database dump file ./.data/db2.sql into the database2 service on the drevops/db-data-mysql-8.4:26.11.0 base image.', '[ OK ] Finished database 2 refresh.'],
        ['[WARN]'],
      ],
      'migration database from the refresh source for a container registry source' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_DB2_IMAGE' => 'myorg/migration-db', 'VORTEX_DB2_FILE' => 'db2.sql', 'VORTEX_REFRESH_DB2_PROCEED' => '1', 'VORTEX_DB2_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0', 'VORTEX_FETCH_DB2_SOURCE' => 'container_registry', 'VORTEX_REFRESH_DB2_SOURCE' => 'url'],
        [],
        [
          'login',
          ['script', 'name' => 'vortex-fetch-db', 'env' => ['VORTEX_DB_INDEX' => '2', 'VORTEX_FETCH_DB2_SOURCE' => 'url', 'VORTEX_FETCH_DB2_FORCE' => '1'], 'files' => ['.data/db2.sql']],
          ['script', 'name' => 'vortex-fetch-db-container-registry', 'env' => ['VORTEX_FETCH_DB2_CONTAINER_REGISTRY_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0']],
          'up_database2',
          'import_database2',
          ['script', 'name' => 'vortex-export-db-image', 'arg' => 'db2.sql'],
          ['script', 'name' => 'vortex-push-db-image', 'env' => ['VORTEX_FETCH_DB2_SOURCE' => 'container_registry']],
        ],
        ['[ OK ] Finished database 2 refresh.'],
      ],
    ];
  }

  public function testProvisioningEnvironment(): void {
    $this->envSetMultiple(['VORTEX_FETCH_DB_SOURCE' => 'url', 'DRUPAL_MIGRATION_SKIP' => '1', 'CIRCLE_BRANCH' => 'develop', 'LOCALDEV_URL' => 'http://example.com', 'VORTEX_DB_IMAGE' => '']);
    $this->mockPassthruCalls(['login', 'up', ['provision', 'image' => ''], ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql'], 'copy_out']);

    $this->runScript('src/vortex-refresh-db', NULL, self::$tmp);

    // Only the project variables reach the 'cli' container, so the host
    // variables keep the values of the container.
    $provision = $this->commands[2];
    foreach (['VORTEX_FETCH_DB_SOURCE', 'DRUPAL_MIGRATION_SKIP', 'LOCALDEV_URL'] as $name) {
      $this->assertStringContainsString(sprintf('-e %s ', escapeshellarg($name)), $provision);
    }

    foreach (['VORTEX_DB_IMAGE', 'CIRCLE_BRANCH', 'HOME', 'PATH'] as $name) {
      $this->assertStringNotContainsString(sprintf('-e %s ', escapeshellarg($name)), $provision);
    }
  }

  #[DataProvider('dataProviderSkip')]
  public function testSkip(array $env, string $expected): void {
    $this->envSetMultiple($env);
    $this->mockPassthruCalls([]);

    try {
      $this->runScript('src/vortex-refresh-db', 0, self::$tmp);
    }
    catch (QuitSuccessException $e) {
      $this->assertOutput($e->getOutput(), ['[INFO] Started database 2 refresh.', $expected], ['Finished database']);

      throw $e;
    }
  }

  public static function dataProviderSkip(): array {
    return [
      'refresh not enabled' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_DB2_IMAGE' => 'myorg/migration-db', 'VORTEX_DB_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0'],
        '[ OK ] Skipped database 2 refresh as VORTEX_REFRESH_DB2_PROCEED is not set to 1.',
      ],
      'no base image' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_DB2_IMAGE' => 'myorg/migration-db', 'VORTEX_REFRESH_DB2_PROCEED' => '1'],
        '[ OK ] Skipped database 2 refresh as no base image is set in VORTEX_DB2_IMAGE_BASE or VORTEX_DB_IMAGE_BASE.',
      ],
    ];
  }

  #[DataProvider('dataProviderError')]
  public function testError(array $env, array $files, array $calls, string $expected, array $not_expected = []): void {
    $this->envSetMultiple($env);
    $this->createFiles($files);
    $this->mockPassthruCalls($calls);

    try {
      $this->runScript('src/vortex-refresh-db', 1, self::$tmp);
    }
    catch (QuitErrorException $e) {
      $this->assertOutput($e->getOutput(), [$expected], array_merge($not_expected, ['Finished database']));

      throw $e;
    }
  }

  public static function dataProviderError(): array {
    $refresh_source_message = 'The myorg/db image is built from a database dump file, but VORTEX_REFRESH_DB_SOURCE is "%s". Set it to the source of the dump file: url, ftp, acquia, lagoon or s3.';
    $registry_env = ['VORTEX_DB_IMAGE' => 'myorg/db', 'VORTEX_DB_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0', 'VORTEX_FETCH_DB_SOURCE' => 'container_registry'];
    $migration_env = ['VORTEX_DB_INDEX' => '2', 'VORTEX_DB2_IMAGE' => 'myorg/migration-db', 'VORTEX_DB2_FILE' => 'db2.sql', 'VORTEX_REFRESH_DB2_PROCEED' => '1', 'VORTEX_DB_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0', 'VORTEX_FETCH_DB2_SOURCE' => 'url'];

    return [
      'docker is missing' => [['VORTEX_TEST_COMMAND_MISSING' => 'docker'], [], [], "Command 'docker' is not available.", ['Started database refresh.']],
      'refresh source is not set' => [$registry_env, [], [], sprintf($refresh_source_message, '')],
      'refresh source is the container registry' => [$registry_env + ['VORTEX_REFRESH_DB_SOURCE' => 'container_registry'], [], [], sprintf($refresh_source_message, 'container_registry')],
      'refresh source is none' => [$registry_env + ['VORTEX_REFRESH_DB_SOURCE' => 'none'], [], [], sprintf($refresh_source_message, 'none')],
      'login fails' => [['VORTEX_FETCH_DB_SOURCE' => 'url'], [], [['login', 'result_code' => 1]], 'Failed to login to the container registry.'],
      'refresh source fetches the dump file to another path' => [
        $registry_env + ['VORTEX_REFRESH_DB_SOURCE' => 'url'],
        [],
        ['login', ['script', 'name' => 'vortex-fetch-db']],
        'The database dump file was not fetched to ./.data/db.sql. Remove the output directory and file name overrides of the database fetch source.',
      ],
      'refresh source fetch fails' => [
        $registry_env + ['VORTEX_REFRESH_DB_SOURCE' => 'url'],
        [],
        ['login', ['script', 'name' => 'vortex-fetch-db', 'result_code' => 1]],
        'Failed to run vortex-fetch-db.',
      ],
      'stack does not start' => [['VORTEX_FETCH_DB_SOURCE' => 'url'], [], ['login', ['up', 'result_code' => 1]], 'Unable to start the stack.'],
      'dump file cannot be copied into the cli container' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'url'],
        ['.data/db.sql'],
        ['login', 'up', 'mkdir', ['copy_in', 'result_code' => 1]],
        'Unable to copy database dump file ./.data/db.sql into the cli container.',
      ],
      'provisioning fails' => [
        ['VORTEX_DB_IMAGE' => 'myorg/db', 'VORTEX_FETCH_DB_SOURCE' => 'container_registry'],
        [],
        ['login', 'up', ['provision', 'image' => 'myorg/db', 'result_code' => 1]],
        'Unable to provision the site.',
      ],
      'sanitization fails' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_STORE' => 's3', 'VORTEX_PUSH_DB_PROCEED' => '1'],
        ['.data/db.sql'],
        ['login', 'up', 'mkdir', 'copy_in', ['provision', 'image' => ''], ['sanitize', 'result_code' => 1]],
        'Unable to sanitize the database.',
      ],
      'export fails' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'url'],
        [],
        ['login', 'up', ['provision', 'image' => ''], ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql', 'result_code' => 1]],
        'Failed to run vortex-export-db.',
      ],
      'dump file cannot be copied from the cli container' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'url'],
        [],
        ['login', 'up', ['provision', 'image' => ''], ['script', 'name' => 'vortex-export-db', 'arg' => 'db.sql'], ['copy_out', 'result_code' => 1]],
        'Unable to copy database dump file ./.data/db.sql from the cli container.',
      ],
      'migration database without an image' => [
        ['VORTEX_DB_INDEX' => '2', 'VORTEX_REFRESH_DB2_PROCEED' => '1', 'VORTEX_DB_IMAGE_BASE' => 'drevops/db-data-mysql-8.4:26.11.0'],
        [],
        [],
        'The database 2 image is not set. Set VORTEX_DB2_IMAGE to the image to refresh.',
      ],
      'migration service does not start' => [
        $migration_env,
        ['.data/db2.sql'],
        ['login', ['script', 'name' => 'vortex-fetch-db-container-registry'], ['up_database2', 'result_code' => 1]],
        'Unable to import database dump file ./.data/db2.sql into the database2 service.',
      ],
      'migration dump file cannot be imported' => [
        $migration_env,
        ['.data/db2.sql'],
        ['login', ['script', 'name' => 'vortex-fetch-db-container-registry'], 'up_database2', ['import_database2', 'result_code' => 1]],
        'Unable to import database dump file ./.data/db2.sql into the database2 service.',
      ],
    ];
  }

  /**
   * Mock passthru() with expected commands and the environment they run in.
   *
   * @param array<int, string|array<int|string, mixed>> $calls
   *   Expected calls in the format described in the class docblock.
   */
  protected function mockPassthruCalls(array $calls): void {
    $this->addMockResponses('passthru', array_map($this->resolveCall(...), $calls));

    $this->registerMock('passthru', 'DrevOps\\VortexTooling', function (string $command, mixed &...$args): null {
      $this->commands[] = $command;

      /** @var array{cmd?: string, ends?: string, result_code: int, env: array<string, string|false>, files: array<int, string>} $call */
      $call = $this->getNextMockResponse('passthru');

      $matches = isset($call['ends']) ? str_starts_with($command, 'docker compose exec ') && str_ends_with($command, $call['ends']) : $command === ($call['cmd'] ?? '');
      if (!$matches) {
        throw new \RuntimeException(sprintf('passthru() called with unexpected command. Expected "%s", got "%s".', $call['cmd'] ?? '... ' . ($call['ends'] ?? ''), $command));
      }

      foreach ($call['env'] as $name => $value) {
        if (getenv($name) !== $value) {
          throw new \RuntimeException(sprintf('passthru() called with unexpected %s for "%s": %s.', $name, $command, var_export(getenv($name), TRUE)));
        }
      }

      $this->createFiles($call['files']);

      if (count($args) > 0) {
        $args[0] = $call['result_code'];
      }

      return NULL;
    });
  }

  /**
   * Resolve a call description into the command it expects.
   *
   * @param string|array<int|string, mixed> $spec
   *   The call description.
   *
   * @return array<string, mixed>
   *   The expected call with 'cmd' or 'ends', 'result_code', 'env' and
   *   'files'.
   */
  protected function resolveCall(string|array $spec): array {
    $spec = is_string($spec) ? [$spec] : $spec;
    $type = isset($spec[0]) && is_string($spec[0]) ? $spec[0] : '';
    $image = isset($spec['image']) && is_string($spec['image']) ? $spec['image'] : '';
    $name = isset($spec['name']) && is_string($spec['name']) ? $spec['name'] : '';
    $arg = isset($spec['arg']) && is_string($spec['arg']) ? ' ' . escapeshellarg($spec['arg']) : '';

    $call = match ($type) {
      'login' => ['cmd' => self::$srcDir . '/vortex-login-container-registry'],
      'up' => ['cmd' => 'docker compose up --detach'],
      'mkdir' => ['cmd' => 'docker compose exec -T cli mkdir -p ' . escapeshellarg('/app/.data')],
      'copy_in' => ['cmd' => 'docker compose --progress quiet cp -L ' . escapeshellarg('./.data/db.sql') . ' ' . escapeshellarg('cli:/app/.data/db.sql')],
      'copy_out' => ['cmd' => 'docker compose --progress quiet cp -L ' . escapeshellarg('cli:/app/.data/db.sql') . ' ' . escapeshellarg('./.data/db.sql')],
      'sanitize' => ['ends' => sprintf('-T cli php %s/vortex-provision-sanitize-db', ltrim(self::$srcDir, '/'))],
      'up_database2' => ['cmd' => 'docker compose up --detach --force-recreate ' . escapeshellarg('database2')],
      'import_database2' => ['cmd' => sprintf('docker compose exec -T %s sh -c %s < %s', escapeshellarg('database2'), escapeshellarg('mysql -u"${MYSQL_USER}" -p"${MYSQL_PASSWORD}" "${MYSQL_DATABASE}"'), escapeshellarg('./.data/db2.sql'))],
      'provision' => ['ends' => sprintf('-e %s -e VORTEX_PROVISION_POST_OPERATIONS_SKIP=1 -T cli ./vendor/bin/vortex-provision', escapeshellarg('VORTEX_DB_IMAGE=' . $image))],
      'script' => ['cmd' => self::$srcDir . '/' . $name . $arg],
      default => throw new \InvalidArgumentException(sprintf('Unknown call type "%s".', $type)),
    };

    return $call + ['result_code' => $spec['result_code'] ?? 0, 'env' => $spec['env'] ?? [], 'files' => $spec['files'] ?? []];
  }

  /**
   * Create empty files under the temporary directory.
   *
   * @param array<int, string> $files
   *   File paths relative to the temporary directory.
   */
  protected function createFiles(array $files): void {
    foreach ($files as $file) {
      $path = self::$tmp . '/' . $file;

      if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0755, TRUE);
      }

      touch($path);
    }
  }

  /**
   * Assert the output contains and lacks the given strings.
   */
  protected function assertOutput(string $output, array $expected, array $not_expected): void {
    foreach ($expected as $str) {
      $this->assertStringContainsString($str, $output);
    }

    foreach ($not_expected as $str) {
      $this->assertStringNotContainsString($str, $output);
    }
  }

}
