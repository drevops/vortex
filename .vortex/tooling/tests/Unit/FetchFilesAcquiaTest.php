<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class FetchFilesAcquiaTest extends UnitTestCase {

  /**
   * Path to the src directory.
   */
  protected static string $srcDir;

  protected function setUp(): void {
    parent::setUp();

    self::$srcDir = (string) realpath(__DIR__ . '/../../src');

    $this->envSetMultiple([
      'VORTEX_FETCH_FILES_ACQUIA_KEY' => 'test-key',
      'VORTEX_FETCH_FILES_ACQUIA_SECRET' => 'test-secret',
      'VORTEX_FETCH_FILES_ACQUIA_APP_NAME' => 'myapp',
      'VORTEX_FETCH_FILES_ENVIRONMENT' => 'prod',
      'VORTEX_FETCH_FILES_ACQUIA_REMOTE_DIR' => '',
      'VORTEX_FETCH_FILES_SSH_FILE' => '/home/user/.ssh/id_rsa',
      'VORTEX_FETCH_FILES_DIR' => self::$tmp . '/files',
      'VORTEX_FETCH_FILES_EXCLUDE' => '',
      'VORTEX_SSH_KNOWN_HOSTS' => '',
      'VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '',
      'VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE' => '1',
    ]);
  }

  #[DataProvider('dataProviderMissingVariable')]
  public function testMissingVariable(string $name, array $fallbacks, string $expected): void {
    $this->envUnset($name);
    foreach ($fallbacks as $fallback) {
      $this->envUnset($fallback);
    }

    $this->runScriptError('src/vortex-fetch-files-acquia', $expected);
  }

  public static function dataProviderMissingVariable(): array {
    return [
      'key' => ['VORTEX_FETCH_FILES_ACQUIA_KEY', ['VORTEX_ACQUIA_KEY'], 'Missing required value for VORTEX_FETCH_FILES_ACQUIA_KEY, VORTEX_ACQUIA_KEY'],
      'secret' => ['VORTEX_FETCH_FILES_ACQUIA_SECRET', ['VORTEX_ACQUIA_SECRET'], 'Missing required value for VORTEX_FETCH_FILES_ACQUIA_SECRET, VORTEX_ACQUIA_SECRET'],
      'app name' => ['VORTEX_FETCH_FILES_ACQUIA_APP_NAME', ['VORTEX_ACQUIA_APP_NAME'], 'Missing required value for VORTEX_FETCH_FILES_ACQUIA_APP_NAME, VORTEX_ACQUIA_APP_NAME'],
      'environment' => ['VORTEX_FETCH_FILES_ENVIRONMENT', ['VORTEX_FETCH_DB_ENVIRONMENT'], 'Missing required value for VORTEX_FETCH_FILES_ENVIRONMENT, VORTEX_FETCH_DB_ENVIRONMENT'],
    ];
  }

  #[DataProvider('dataProviderSuccess')]
  public function testSuccess(array $env, string $remote_dir, array $excludes): void {
    $this->mockCommandExists();
    $this->envSetMultiple($env);

    $this->mockRequestMultiple($this->mockApiRequests('myapp.prod@myapp.ssh.prod.acquia-sites.com'));

    $this->mockPassthruMultiple([
      ['cmd' => self::$srcDir . '/vortex-setup-ssh', 'result_code' => 0],
      ['cmd' => $this->rsyncCmd('myapp.prod@myapp.ssh.prod.acquia-sites.com:' . $remote_dir, $excludes), 'result_code' => 0],
    ]);

    $output = $this->runScript('src/vortex-fetch-files-acquia');

    $this->assertStringContainsString('Started files fetch from Acquia.', $output);
    $this->assertStringContainsString('Retrieved prod environment SSH address.', $output);
    $this->assertStringContainsString('Fetched files from prod environment.', $output);
    $this->assertStringContainsString('Finished files fetch from Acquia.', $output);
    $this->assertDirectoryExists(self::$tmp . '/files');
  }

  public static function dataProviderSuccess(): array {
    return [
      'defaults' => [
        [],
        '/mnt/files/myapp.prod/sites/default/files',
        ['css', 'js', 'php', 'styles'],
      ],
      'custom remote dir and excludes' => [
        ['VORTEX_FETCH_FILES_ACQUIA_REMOTE_DIR' => '/mnt/gfs/myapp.prod/files', 'VORTEX_FETCH_FILES_EXCLUDE' => 'styles'],
        '/mnt/gfs/myapp.prod/files',
        ['styles'],
      ],
    ];
  }

  public function testEnvironmentFallback(): void {
    $this->mockCommandExists();
    $this->envSetMultiple([
      'VORTEX_FETCH_FILES_ENVIRONMENT' => '',
      'VORTEX_FETCH_DB_ENVIRONMENT' => 'prod',
      'VORTEX_FETCH_FILES_SSH_FILE' => 'false',
    ]);

    $this->mockRequestMultiple($this->mockApiRequests('myapp.prod@myapp.ssh.prod.acquia-sites.com'));

    // No SSH setup runs without a key.
    $this->mockPassthru([
      'cmd' => $this->rsyncCmd('myapp.prod@myapp.ssh.prod.acquia-sites.com:/mnt/files/myapp.prod/sites/default/files', ['css', 'js', 'php', 'styles'], ''),
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-fetch-files-acquia');

    $this->assertStringNotContainsString('Setting up SSH.', $output);
    $this->assertStringContainsString('Finished files fetch from Acquia.', $output);
  }

  #[DataProvider('dataProviderSshAddressMissing')]
  public function testSshAddressMissing(array $response): void {
    $this->mockCommandExists();

    $requests = $this->mockApiRequests('');
    $requests[2]['response'] = $response;
    $this->mockRequestMultiple($requests);

    $this->runScriptError('src/vortex-fetch-files-acquia', 'Unable to retrieve SSH address for "prod" environment.');
  }

  public static function dataProviderSshAddressMissing(): array {
    return [
      'no ssh url' => [['body' => (string) json_encode(['_embedded' => ['items' => [['id' => 'env-id']]]])]],
      'no environment' => [['body' => (string) json_encode(['_embedded' => ['items' => []]])]],
      'request failed' => [['ok' => FALSE, 'status' => 500, 'body' => '']],
      'invalid json' => [['body' => 'not json']],
    ];
  }

  public function testSshAddressApiError(): void {
    $this->mockCommandExists();

    $requests = $this->mockApiRequests('');
    $requests[2]['response'] = ['ok' => FALSE, 'status' => 403, 'body' => (string) json_encode(['error' => 'forbidden', 'message' => 'Access denied.'])];
    $this->mockRequestMultiple($requests);

    $this->runScriptError('src/vortex-fetch-files-acquia', 'Unable to retrieve SSH address for "prod" environment. Acquia API error: Access denied.');
  }

  public function testRsyncFails(): void {
    $this->mockCommandExists();

    $this->mockRequestMultiple($this->mockApiRequests('myapp.prod@myapp.ssh.prod.acquia-sites.com'));

    $this->mockPassthruMultiple([
      ['cmd' => self::$srcDir . '/vortex-setup-ssh', 'result_code' => 0],
      ['cmd' => $this->rsyncCmd('myapp.prod@myapp.ssh.prod.acquia-sites.com:/mnt/files/myapp.prod/sites/default/files', ['css', 'js', 'php', 'styles']), 'result_code' => 12],
    ]);

    $this->runScriptError('src/vortex-fetch-files-acquia', 'Unable to fetch files from prod environment.');
  }

  public function testTokenError(): void {
    $this->mockCommandExists();

    $this->mockRequestMultiple([
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['ok' => FALSE, 'status' => 401, 'body' => ''],
      ],
    ]);

    $this->runScriptError('src/vortex-fetch-files-acquia', 'Unable to retrieve a token.');
  }

  protected function mockApiRequests(string $ssh_url): array {
    return [
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['body' => (string) json_encode(['access_token' => 'test-token'])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/applications?filter=name%3Dmyapp',
        'response' => ['body' => (string) json_encode(['_embedded' => ['items' => [['uuid' => 'app-uuid-123']]]])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/applications/app-uuid-123/environments?filter=name%3Dprod',
        'response' => ['body' => (string) json_encode(['_embedded' => ['items' => [['id' => 'env-id', 'ssh_url' => $ssh_url]]]])],
      ],
    ];
  }

  protected function rsyncCmd(string $remote, array $excludes, string $key = " -i '/home/user/.ssh/id_rsa'"): string {
    $exclude_options = implode('', array_map(static fn(string $exclude): string => ' --exclude ' . escapeshellarg('/' . $exclude), $excludes));

    return sprintf('rsync -rltz%s -e %s %s %s', $exclude_options, escapeshellarg('ssh -o LogLevel=error -o IdentitiesOnly=yes' . $key), escapeshellarg($remote . '/'), escapeshellarg(self::$tmp . '/files/'));
  }

}
