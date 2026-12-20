<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('deploy')]
#[RunTestsInSeparateProcesses]
class DeployArtifactTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envSetMultiple([
      'VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => 'git@github.com:org/repo.git',
      'VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME' => 'Deploy Bot',
      'VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL' => 'deploy@example.com',
      'VORTEX_DEPLOY_ARTIFACT_SRC' => self::$tmp . '/src',
      'VORTEX_DEPLOY_ARTIFACT_ROOT' => self::$tmp . '/root',
      'HOME' => self::$tmp,
      'TMPDIR' => self::$tmp,
    ]);

    // Create required directories.
    mkdir(self::$tmp . '/src', 0755, TRUE);
    mkdir(self::$tmp . '/root', 0755, TRUE);
    mkdir(self::$tmp . '/root/.git', 0755, TRUE);
    file_put_contents(self::$tmp . '/root/.gitignore.artifact', "vendor/\n");

    // Pre-create the dummy git-artifact binary so hash_file() works when the
    // request() mock returns without actually writing the file.
    $this->createDummyGitArtifactBinary();
  }

  public function testMissingGitRemote(): void {
    $this->envUnset('VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE');

    $this->runScriptError('src/vortex-deploy-artifact', 'Missing required value for VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE');
  }

  public function testMissingGitUserEmail(): void {
    $this->envUnset('VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL');

    $this->runScriptError('src/vortex-deploy-artifact', 'Missing required value for VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL');
  }

  public function testMissingSrc(): void {
    $this->envUnset('VORTEX_DEPLOY_ARTIFACT_SRC');

    $this->runScriptError('src/vortex-deploy-artifact', 'Missing required value for VORTEX_DEPLOY_ARTIFACT_SRC');
  }

  public function testDefaultValues(): void {
    // Mock shell_exec for git config checks.
    $this->mockShellExecMultiple([
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ]);

    // Mock setup-ssh.
    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    // Mock git-artifact download.
    $this->mockGitArtifactDownload();

    // Mock git-artifact command.
    $git_artifact_cmd = sprintf(
      '%s %s --root=%s --source=%s --branch=%s --gitignore=%s --log=%s -vvv',
      escapeshellarg($this->getGitArtifactBinPath()),
      escapeshellarg('git@github.com:org/repo.git'),
      escapeshellarg(self::$tmp . '/root'),
      escapeshellarg(self::$tmp . '/src'),
      escapeshellarg('[branch]'),
      escapeshellarg(self::$tmp . '/src/.gitignore.artifact'),
      escapeshellarg(self::$tmp . '/root/deployment_log.txt')
    );

    $this->mockPassthru([
      'cmd' => $git_artifact_cmd,
      'output' => 'Artifact deployed',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-artifact');

    $this->assertStringContainsString('Started artifact deployment.', $output);
    $this->assertStringContainsString('Installing artifact builder.', $output);
    $this->assertStringContainsString('Copying git repo files meta file to the deploy code repo.', $output);
    $this->assertStringContainsString('Running artifact builder.', $output);
    $this->assertStringContainsString('Finished artifact deployment.', $output);
  }

  public function testConfigureGitUser(): void {
    // Mock shell_exec for git config checks (empty values).
    $this->mockShellExecMultiple([
      ['value' => ''],
      ['value' => ''],
    ]);

    // Mock git config commands.
    $this->mockPassthru([
      'cmd' => 'git config --global user.name ' . escapeshellarg('Deploy Bot'),
      'output' => '',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => 'git config --global user.email ' . escapeshellarg('deploy@example.com'),
      'output' => '',
      'result_code' => 0,
    ]);

    // Mock setup-ssh.
    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    // Mock git-artifact download.
    $this->mockGitArtifactDownload();

    // Mock git-artifact command.
    $git_artifact_cmd = sprintf(
      '%s %s --root=%s --source=%s --branch=%s --gitignore=%s --log=%s -vvv',
      escapeshellarg($this->getGitArtifactBinPath()),
      escapeshellarg('git@github.com:org/repo.git'),
      escapeshellarg(self::$tmp . '/root'),
      escapeshellarg(self::$tmp . '/src'),
      escapeshellarg('[branch]'),
      escapeshellarg(self::$tmp . '/src/.gitignore.artifact'),
      escapeshellarg(self::$tmp . '/root/deployment_log.txt')
    );

    $this->mockPassthru([
      'cmd' => $git_artifact_cmd,
      'output' => 'Artifact deployed',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-artifact');

    $this->assertStringContainsString('Configuring global git user name.', $output);
    $this->assertStringContainsString('Configuring global git user email.', $output);
  }

  public function testGitConfigUserNameFailure(): void {
    // Mock shell_exec for git config check (empty value -
    // only one check before failure).
    $this->mockShellExec('');

    // Mock git config user.name command failure.
    $this->mockPassthru([
      'cmd' => 'git config --global user.name ' . escapeshellarg('Deploy Bot'),
      'output' => 'git config failed',
      'result_code' => 1,
    ]);

    $this->mockQuit(1);

    $this->expectException(QuitErrorException::class);
    $this->expectExceptionCode(1);

    $this->runScript('src/vortex-deploy-artifact');
  }

  public function testGitConfigUserEmailFailure(): void {
    // Mock shell_exec for git config checks (empty values).
    $this->mockShellExecMultiple([
      ['value' => ''],
      ['value' => ''],
    ]);

    // Mock git config user.name command success.
    $this->mockPassthru([
      'cmd' => 'git config --global user.name ' . escapeshellarg('Deploy Bot'),
      'output' => '',
      'result_code' => 0,
    ]);

    // Mock git config user.email command failure.
    $this->mockPassthru([
      'cmd' => 'git config --global user.email ' . escapeshellarg('deploy@example.com'),
      'output' => 'git config failed',
      'result_code' => 1,
    ]);

    $this->mockQuit(1);

    $this->expectException(QuitErrorException::class);
    $this->expectExceptionCode(1);

    $this->runScript('src/vortex-deploy-artifact');
  }

  public function testSshSetupFailure(): void {
    // Mock shell_exec for git config checks.
    $this->mockShellExecMultiple([
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ]);

    // Mock setup-ssh failure.
    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup failed',
      'result_code' => 1,
    ]);

    $this->mockQuit(1);

    $this->expectException(QuitErrorException::class);
    $this->expectExceptionCode(1);

    $this->runScript('src/vortex-deploy-artifact');
  }

  public function testGitArtifactDownloadFailure(): void {
    // Mock shell_exec for git config checks.
    $this->mockShellExecMultiple([
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ]);

    // Mock setup-ssh.
    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    // Mock git-artifact download failure.
    $this->mockRequest(
      'https://github.com/drevops/git-artifact/releases/download/1.11.1/git-artifact',
      ['method' => 'GET'],
      ['ok' => FALSE, 'status' => 404, 'body' => 'Not Found'],
    );

    $this->runScriptError('src/vortex-deploy-artifact', 'Failed to download git-artifact binary.');
  }

  public function testGitArtifactSha256Failure(): void {
    // Override with a wrong SHA to trigger verification failure.
    $this->envSet('VORTEX_DEPLOY_ARTIFACT_GIT_ARTIFACT_SHA256', 'wrong-sha256-value');

    // Mock shell_exec for git config checks.
    $this->mockShellExecMultiple([
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ]);

    // Mock setup-ssh.
    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockGitArtifactDownload();

    $this->runScriptError('src/vortex-deploy-artifact', 'SHA256 checksum verification failed for git-artifact binary.');
  }

  public function testGitArtifactFailure(): void {
    // Mock shell_exec for git config checks.
    $this->mockShellExecMultiple([
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ]);

    // Mock setup-ssh.
    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    // Mock git-artifact download.
    $this->mockGitArtifactDownload();

    // Mock git-artifact command failure.
    $git_artifact_cmd = sprintf(
      '%s %s --root=%s --source=%s --branch=%s --gitignore=%s --log=%s -vvv',
      escapeshellarg($this->getGitArtifactBinPath()),
      escapeshellarg('git@github.com:org/repo.git'),
      escapeshellarg(self::$tmp . '/root'),
      escapeshellarg(self::$tmp . '/src'),
      escapeshellarg('[branch]'),
      escapeshellarg(self::$tmp . '/src/.gitignore.artifact'),
      escapeshellarg(self::$tmp . '/root/deployment_log.txt')
    );

    $this->mockPassthru([
      'cmd' => $git_artifact_cmd,
      'output' => 'Artifact deployment failed',
      'result_code' => 1,
    ]);

    $this->mockQuit(1);

    $this->expectException(QuitErrorException::class);
    $this->expectExceptionCode(1);

    $this->runScript('src/vortex-deploy-artifact');
  }

  public function testRealpathFailure(): void {
    // Set non-existent paths to trigger realpath failure.
    $this->envSet('VORTEX_DEPLOY_ARTIFACT_SRC', self::$tmp . '/nonexistent-src');
    $this->envSet('VORTEX_DEPLOY_ARTIFACT_ROOT', self::$tmp . '/nonexistent-root');

    // Mock shell_exec for git config checks.
    $this->mockShellExecMultiple([
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ]);

    // Mock setup-ssh.
    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    // Mock git-artifact download.
    $this->mockGitArtifactDownload();

    $this->runScriptError('src/vortex-deploy-artifact', 'Failed to resolve real path for deployment directories.');
  }

  public function testCustomBranch(): void {
    $this->envSet('VORTEX_DEPLOY_ARTIFACT_DST_BRANCH', 'production');

    // Mock shell_exec for git config checks.
    $this->mockShellExecMultiple([
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ]);

    // Mock setup-ssh.
    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    // Mock git-artifact download.
    $this->mockGitArtifactDownload();

    // Mock git-artifact command with custom branch.
    $git_artifact_cmd = sprintf(
      '%s %s --root=%s --source=%s --branch=%s --gitignore=%s --log=%s -vvv',
      escapeshellarg($this->getGitArtifactBinPath()),
      escapeshellarg('git@github.com:org/repo.git'),
      escapeshellarg(self::$tmp . '/root'),
      escapeshellarg(self::$tmp . '/src'),
      escapeshellarg('production'),
      escapeshellarg(self::$tmp . '/src/.gitignore.artifact'),
      escapeshellarg(self::$tmp . '/root/deployment_log.txt')
    );

    $this->mockPassthru([
      'cmd' => $git_artifact_cmd,
      'output' => 'Artifact deployed',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-artifact');

    $this->assertStringContainsString('Finished artifact deployment.', $output);
  }

  public function testCleanupPatternEnablesCleanup(): void {
    $this->envSet('VORTEX_DEPLOY_ARTIFACT_CLEANUP_PATTERN', 'feature/*,bugfix/*');

    // Mock shell_exec for git config checks.
    $this->mockShellExecMultiple([
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ]);

    // Mock setup-ssh.
    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    // Mock git-artifact download.
    $this->mockGitArtifactDownload();

    // Mock git-artifact command with the cleanup flags and the default age.
    $git_artifact_cmd = sprintf(
      '%s %s --root=%s --source=%s --branch=%s --gitignore=%s --log=%s --cleanup-stale --cleanup-pattern=%s --cleanup-age=%s -vvv',
      escapeshellarg($this->getGitArtifactBinPath()),
      escapeshellarg('git@github.com:org/repo.git'),
      escapeshellarg(self::$tmp . '/root'),
      escapeshellarg(self::$tmp . '/src'),
      escapeshellarg('[branch]'),
      escapeshellarg(self::$tmp . '/src/.gitignore.artifact'),
      escapeshellarg(self::$tmp . '/root/deployment_log.txt'),
      escapeshellarg('feature/*,bugfix/*'),
      escapeshellarg('7')
    );

    $this->mockPassthru([
      'cmd' => $git_artifact_cmd,
      'output' => 'Artifact deployed',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-artifact');

    $this->assertStringContainsString('Finished artifact deployment.', $output);
  }

  public function testCleanupAgeOverride(): void {
    $this->envSetMultiple([
      'VORTEX_DEPLOY_ARTIFACT_CLEANUP_PATTERN' => '/^feature\/.+$/',
      'VORTEX_DEPLOY_ARTIFACT_CLEANUP_AGE' => '30',
    ]);

    // Mock shell_exec for git config checks.
    $this->mockShellExecMultiple([
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ]);

    // Mock setup-ssh.
    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    // Mock git-artifact download.
    $this->mockGitArtifactDownload();

    // Mock git-artifact command with the overridden age.
    $git_artifact_cmd = sprintf(
      '%s %s --root=%s --source=%s --branch=%s --gitignore=%s --log=%s --cleanup-stale --cleanup-pattern=%s --cleanup-age=%s -vvv',
      escapeshellarg($this->getGitArtifactBinPath()),
      escapeshellarg('git@github.com:org/repo.git'),
      escapeshellarg(self::$tmp . '/root'),
      escapeshellarg(self::$tmp . '/src'),
      escapeshellarg('[branch]'),
      escapeshellarg(self::$tmp . '/src/.gitignore.artifact'),
      escapeshellarg(self::$tmp . '/root/deployment_log.txt'),
      escapeshellarg('/^feature\/.+$/'),
      escapeshellarg('30')
    );

    $this->mockPassthru([
      'cmd' => $git_artifact_cmd,
      'output' => 'Artifact deployed',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-artifact');

    $this->assertStringContainsString('Finished artifact deployment.', $output);
  }

  public function testAllowClassicalHandshake(): void {
    $this->envSet('VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE', '1');

    $this->mockShellExecMultiple([
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ]);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockGitArtifactDownload();

    $git_artifact_cmd = sprintf(
      '%s %s --root=%s --source=%s --branch=%s --gitignore=%s --log=%s --allow-classical-kex -vvv',
      escapeshellarg($this->getGitArtifactBinPath()),
      escapeshellarg('git@github.com:org/repo.git'),
      escapeshellarg(self::$tmp . '/root'),
      escapeshellarg(self::$tmp . '/src'),
      escapeshellarg('[branch]'),
      escapeshellarg(self::$tmp . '/src/.gitignore.artifact'),
      escapeshellarg(self::$tmp . '/root/deployment_log.txt')
    );

    $this->mockPassthru([
      'cmd' => $git_artifact_cmd,
      'output' => 'Artifact deployed',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-artifact');

    $this->assertStringContainsString('Finished artifact deployment.', $output);
  }

  #[DataProvider('dataProviderGitSshCommand')]
  public function testGitSshCommand(array $env, ?string $core_ssh_command, string|false $expected): void {
    $this->envUnsetMultiple(['VORTEX_SSH_KNOWN_HOSTS', 'VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING', 'GIT_SSH_COMMAND', 'GIT_SSH']);
    $this->envSetMultiple($env);

    $responses = [
      ['value' => 'Existing User'],
      ['value' => 'existing@example.com'],
    ];
    if ($core_ssh_command !== NULL) {
      $responses[] = ['value' => $core_ssh_command];
    }
    $this->mockShellExecMultiple($responses);

    $this->mockPassthru([
      'cmd' => $this->getSetupSshPath(),
      'output' => 'SSH setup complete',
      'result_code' => 0,
    ]);

    $this->mockGitArtifactDownload();

    $this->mockPassthru([
      'cmd' => sprintf(
        '%s %s --root=%s --source=%s --branch=%s --gitignore=%s --log=%s -vvv',
        escapeshellarg($this->getGitArtifactBinPath()),
        escapeshellarg('git@github.com:org/repo.git'),
        escapeshellarg(self::$tmp . '/root'),
        escapeshellarg(self::$tmp . '/src'),
        escapeshellarg('[branch]'),
        escapeshellarg(self::$tmp . '/src/.gitignore.artifact'),
        escapeshellarg(self::$tmp . '/root/deployment_log.txt')
      ),
      'output' => 'Artifact deployed',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-deploy-artifact');

    $this->assertStringContainsString('Finished artifact deployment.', $output);
    $this->assertSame($expected, getenv('GIT_SSH_COMMAND'));
  }

  public static function dataProviderGitSshCommand(): array {
    $insecure = ' -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null';

    return [
      'host keys verified' => [[], NULL, FALSE],
      'pinned host keys take precedence' => [['VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1', 'VORTEX_SSH_KNOWN_HOSTS' => 'example.com ssh-ed25519 AAAA'], NULL, FALSE],
      'opt-out with default transport' => [['VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1'], '', 'ssh' . $insecure],
      'opt-out with core.sshCommand' => [['VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1'], 'ssh -i /keys/deploy', 'ssh -i /keys/deploy' . $insecure],
      'opt-out with GIT_SSH' => [['VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1', 'GIT_SSH' => '/usr/bin/my ssh'], '', "'/usr/bin/my ssh'" . $insecure],
      'opt-out with GIT_SSH_COMMAND' => [['VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1', 'GIT_SSH_COMMAND' => 'ssh -v'], NULL, 'ssh -v' . $insecure],
    ];
  }

  protected function getSetupSshPath(): string {
    return dirname(__DIR__, 2) . '/src/vortex-setup-ssh';
  }

  protected function getGitArtifactBinPath(): string {
    return self::$tmp . '/git-artifact';
  }

  /**
   * Create a dummy git-artifact binary and set the matching SHA256.
   *
   * The mock request() with save_to will truncate the file to empty via
   * fopen('w'), so we set the SHA to match an empty file.
   */
  protected function createDummyGitArtifactBinary(): void {
    $bin_path = $this->getGitArtifactBinPath();
    file_put_contents($bin_path, '');
    $this->envSet('VORTEX_DEPLOY_ARTIFACT_GIT_ARTIFACT_SHA256', 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855');
  }

  /**
   * Mock the git-artifact download request.
   */
  protected function mockGitArtifactDownload(): void {
    $this->mockRequest(
      'https://github.com/drevops/git-artifact/releases/download/1.11.1/git-artifact',
      ['method' => 'GET'],
      ['ok' => TRUE, 'status' => 200, 'body' => ''],
    );
  }

}
