<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class FetchFilesLagoonTest extends UnitTestCase {

  /**
   * Path to the src directory.
   */
  protected static string $srcDir;

  protected function setUp(): void {
    parent::setUp();

    self::$srcDir = (string) realpath(__DIR__ . '/../../src');

    $this->envSetMultiple([
      'VORTEX_FETCH_FILES_LAGOON_PROJECT' => 'myproject',
      'VORTEX_FETCH_FILES_ENVIRONMENT' => '',
      'VORTEX_FETCH_DB_ENVIRONMENT' => '',
      'VORTEX_FETCH_FILES_SSH_FILE' => '/home/user/.ssh/id_ed25519',
      'VORTEX_FETCH_FILES_DIR' => self::$tmp . '/files',
      'VORTEX_FETCH_FILES_EXCLUDE' => '',
      'VORTEX_SSH_KNOWN_HOSTS' => '',
      'VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '',
      'VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE' => '',
      'WEBROOT' => 'web',
    ]);
  }

  public function testMissingProject(): void {
    $this->envUnset('VORTEX_FETCH_FILES_LAGOON_PROJECT');

    $this->runScriptError('src/vortex-fetch-files-lagoon', 'Missing required value for VORTEX_FETCH_FILES_LAGOON_PROJECT, LAGOON_PROJECT');
  }

  public function testMissingRsync(): void {
    $this->mockCommandExists();
    $this->mockCommandMissing('rsync');

    $this->runScriptError('src/vortex-fetch-files-lagoon', "Command 'rsync' is not available.");
  }

  public function testSetupSshFails(): void {
    $this->mockCommandExists();

    $this->mockPassthru(['cmd' => self::$srcDir . '/vortex-setup-ssh', 'result_code' => 1]);

    $this->runScriptError('src/vortex-fetch-files-lagoon', 'Failed to setup SSH.');
  }

  #[DataProvider('dataProviderSuccess')]
  public function testSuccess(array $env, ?string $kex, string $remote, string $ssh_options, array $excludes): void {
    $this->mockCommandExists();
    $this->envSetMultiple($env);

    if ($kex !== NULL) {
      $this->mockShellExec($kex);
    }

    $this->mockPassthruMultiple([
      ['cmd' => self::$srcDir . '/vortex-setup-ssh', 'result_code' => 0],
      ['cmd' => $this->rsyncCmd($remote, $ssh_options, $excludes), 'result_code' => 0],
    ]);

    $output = $this->runScript('src/vortex-fetch-files-lagoon');

    $this->assertStringContainsString('Started files fetch from Lagoon.', $output);
    $this->assertStringContainsString('Fetched files from', $output);
    $this->assertStringContainsString('Finished files fetch from Lagoon.', $output);
    $this->assertDirectoryExists(self::$tmp . '/files');
  }

  public static function dataProviderSuccess(): array {
    $key = " -i '/home/user/.ssh/id_ed25519'";

    return [
      'defaults' => [
        [],
        "mlkem768x25519-sha256\ncurve25519-sha256\n",
        'myproject-main@ssh.lagoon.amazeeio.cloud:/app/web/sites/default/files',
        "-o KexAlgorithms=mlkem768x25519-sha256 -o LogLevel=error -o IdentitiesOnly=yes -p '32222'" . $key,
        ['css', 'js', 'php', 'styles'],
      ],
      'database environment fallback' => [
        ['VORTEX_FETCH_DB_ENVIRONMENT' => 'prod'],
        "mlkem768x25519-sha256\n",
        'myproject-prod@ssh.lagoon.amazeeio.cloud:/app/web/sites/default/files',
        "-o KexAlgorithms=mlkem768x25519-sha256 -o LogLevel=error -o IdentitiesOnly=yes -p '32222'" . $key,
        ['css', 'js', 'php', 'styles'],
      ],
      'custom remote and excludes' => [
        [
          'VORTEX_FETCH_FILES_ENVIRONMENT' => 'develop',
          'VORTEX_FETCH_FILES_LAGOON_SSH_HOST' => 'ssh.example.com',
          'VORTEX_FETCH_FILES_LAGOON_SSH_PORT' => '22',
          'VORTEX_FETCH_FILES_LAGOON_SSH_USER' => 'custom-user',
          'VORTEX_FETCH_FILES_LAGOON_REMOTE_DIR' => '/app/docroot/files',
          'VORTEX_FETCH_FILES_EXCLUDE' => 'styles, private',
          'VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE' => '1',
        ],
        NULL,
        'custom-user@ssh.example.com:/app/docroot/files',
        "-o LogLevel=error -o IdentitiesOnly=yes -p '22'" . $key,
        ['styles', 'private'],
      ],
      'strict host key checking disabled' => [
        ['VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1'],
        '',
        'myproject-main@ssh.lagoon.amazeeio.cloud:/app/web/sites/default/files',
        "-o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null -o LogLevel=error -o IdentitiesOnly=yes -p '32222'" . $key,
        ['css', 'js', 'php', 'styles'],
      ],
      'strict host key checking kept with pinned host keys' => [
        ['VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1', 'VORTEX_SSH_KNOWN_HOSTS' => 'host ssh-ed25519 AAAA'],
        '',
        'myproject-main@ssh.lagoon.amazeeio.cloud:/app/web/sites/default/files',
        "-o LogLevel=error -o IdentitiesOnly=yes -p '32222'" . $key,
        ['css', 'js', 'php', 'styles'],
      ],
    ];
  }

  public function testNoSshKey(): void {
    $this->mockCommandExists();
    $this->envSetMultiple([
      'VORTEX_FETCH_FILES_SSH_FILE' => 'false',
      'VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE' => '1',
    ]);

    // No SSH setup runs without a key.
    $this->mockPassthru([
      'cmd' => $this->rsyncCmd('myproject-main@ssh.lagoon.amazeeio.cloud:/app/web/sites/default/files', "-o LogLevel=error -o IdentitiesOnly=yes -p '32222'", ['css', 'js', 'php', 'styles']),
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-fetch-files-lagoon');

    $this->assertStringNotContainsString('Setting up SSH.', $output);
    $this->assertStringContainsString('Finished files fetch from Lagoon.', $output);
  }

  public function testRsyncFails(): void {
    $this->mockCommandExists();
    $this->mockShellExec("mlkem768x25519-sha256\n");

    $this->mockPassthruMultiple([
      ['cmd' => self::$srcDir . '/vortex-setup-ssh', 'result_code' => 0],
      [
        'cmd' => $this->rsyncCmd('myproject-main@ssh.lagoon.amazeeio.cloud:/app/web/sites/default/files', "-o KexAlgorithms=mlkem768x25519-sha256 -o LogLevel=error -o IdentitiesOnly=yes -p '32222' -i '/home/user/.ssh/id_ed25519'", ['css', 'js', 'php', 'styles']),
        'result_code' => 255,
      ],
    ]);

    $this->runScriptError('src/vortex-fetch-files-lagoon', "A 'no matching key exchange method found' error means that ssh.lagoon.amazeeio.cloud does not offer a post-quantum key exchange.");
  }

  public function testRsyncFailsClassicalHandshake(): void {
    $this->mockCommandExists();
    $this->envSet('VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE', '1');

    $this->mockPassthruMultiple([
      ['cmd' => self::$srcDir . '/vortex-setup-ssh', 'result_code' => 0],
      [
        'cmd' => $this->rsyncCmd('myproject-main@ssh.lagoon.amazeeio.cloud:/app/web/sites/default/files', "-o LogLevel=error -o IdentitiesOnly=yes -p '32222' -i '/home/user/.ssh/id_ed25519'", ['css', 'js', 'php', 'styles']),
        'result_code' => 23,
      ],
    ]);

    try {
      $this->runScriptError('src/vortex-fetch-files-lagoon', 'Unable to fetch files from main environment.');
    }
    catch (\Throwable $e) {
      $this->assertStringNotContainsString('post-quantum', $e->getMessage() . (method_exists($e, 'getOutput') ? $e->getOutput() : ''));
      throw $e;
    }
  }

  protected function rsyncCmd(string $remote, string $ssh_options, array $excludes): string {
    $exclude_options = implode('', array_map(static fn(string $exclude): string => ' --exclude ' . escapeshellarg('/' . $exclude), $excludes));

    return sprintf('rsync -rltz%s -e %s %s %s', $exclude_options, escapeshellarg('ssh ' . $ssh_options), escapeshellarg($remote . '/'), escapeshellarg(self::$tmp . '/files/'));
  }

}
