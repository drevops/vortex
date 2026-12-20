<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use AlexSkrypnyk\File\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('deploy')]
#[RunTestsInSeparateProcesses]
class SetupSshTest extends UnitTestCase {

  protected const KEX_PQ = "curve25519-sha256\nsntrup761x25519-sha512@openssh.com\nmlkem768x25519-sha256";

  protected function setUp(): void {
    parent::setUp();

    // Unset all potential environment variables that could leak from other
    // tests.
    $this->envUnsetMultiple([
      'VORTEX_DEPLOY_SSH_FINGERPRINT',
      'VORTEX_DEPLOY_SSH_FILE',
      'VORTEX_SSH_REMOVE_ALL_KEYS',
      'VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING',
      'VORTEX_SSH_KNOWN_HOSTS',
      'VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE',
      'VORTEX_SSH_ALLOW_LEGACY_KEY',
      'SSH_AUTH_SOCK',
      'SSH_AGENT_PID',
      // The SSH setup requires pinned host keys when CI is 'true'. Tests that
      // cover that path set it themselves.
      'CI',
    ]);

    $this->envSetMultiple([
      'VORTEX_SSH_PREFIX' => 'DEPLOY',
      'HOME' => self::$tmp,
    ]);
  }

  public function testMissingPrefix(): void {
    $this->envUnset('VORTEX_SSH_PREFIX');

    $this->runScriptError('src/vortex-setup-ssh', 'Missing required value for VORTEX_SSH_PREFIX');
  }

  public function testSshKeyDisabled(): void {
    $this->envSet('VORTEX_DEPLOY_SSH_FILE', 'false');

    $this->mockSshClient();

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('Local SSH client supports a post-quantum key exchange: mlkem768x25519-sha256,sntrup761x25519-sha512@openssh.com.', $output);
    $this->assertStringContainsString('SSH key is set to false meaning that it is not required. Skipped loading the SSH key.', $output);
    $this->assertStringContainsString('Using host keys from known_hosts.', $output);
    $this->assertStringContainsString('Finished SSH setup.', $output);
  }

  public function testClassicalHandshakeFails(): void {
    $this->envSet('VORTEX_DEPLOY_SSH_FILE', 'false');

    $this->mockSshClient("curve25519-sha256\ndiffie-hellman-group14-sha256");

    $this->runScriptError('src/vortex-setup-ssh', 'The local SSH client does not support a post-quantum key exchange. Upgrade OpenSSH to 8.5 or later, or set VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE=1 to allow a classical handshake.');
  }

  public function testClassicalHandshakeAllowed(): void {
    $this->envSet('VORTEX_DEPLOY_SSH_FILE', 'false');
    $this->envSet('VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE', '1');

    $this->mockSshClient("curve25519-sha256\ndiffie-hellman-group14-sha256");

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('[WARN] Allowing a classical SSH handshake because VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE is set.', $output);
    $this->assertStringContainsString('Finished SSH setup.', $output);
  }

  #[DataProvider('dataProviderDefaultFile')]
  public function testDefaultFile(array $files, string $expected): void {
    $ssh_dir = self::$tmp . '/.ssh';
    File::mkdir($ssh_dir, 0700);
    foreach ($files as $file) {
      File::dump($ssh_dir . '/' . $file, "fake ssh key\n");
    }

    $this->mockSshClient();

    if (in_array($expected, $files, TRUE)) {
      $this->mockKeyLoaded('ED25519', $expected);

      $output = $this->runScript('src/vortex-setup-ssh');

      $this->assertStringContainsString('Using SSH key file ' . $ssh_dir . '/' . $expected . '.', $output);
      $this->assertStringContainsString('SSH key SHA256:abc123 is a ED25519 key.', $output);

      return;
    }

    $this->runScriptError('src/vortex-setup-ssh', 'SSH key file ' . $ssh_dir . '/' . $expected . ' does not exist.');
  }

  public static function dataProviderDefaultFile(): array {
    return [
      'no keys' => [[], 'id_ed25519'],
      'only rsa' => [['id_rsa'], 'id_rsa'],
      'ecdsa and rsa' => [['id_ecdsa', 'id_rsa'], 'id_ecdsa'],
      'all keys' => [['id_rsa', 'id_ecdsa', 'id_ed25519'], 'id_ed25519'],
    ];
  }

  public function testCustomFilePath(): void {
    $custom_file = self::$tmp . '/.ssh/custom_key';
    $this->envSet('VORTEX_DEPLOY_SSH_FILE', $custom_file);

    File::mkdir(dirname($custom_file), 0700);
    File::dump($custom_file, "fake ssh key\n");
    chmod($custom_file, 0600);

    $this->mockSshClient();
    $this->mockKeyLoaded('ED25519', 'custom_key');

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('Using SSH key file ' . $custom_file . '.', $output);
  }

  #[DataProvider('dataProviderKeyType')]
  public function testKeyType(string $type, bool $allow_legacy, ?string $expected_error, array $expected_output): void {
    $this->createKeyFile('id_ed25519');

    if ($allow_legacy) {
      $this->envSet('VORTEX_SSH_ALLOW_LEGACY_KEY', '1');
    }

    $this->mockSshClient();

    if ($expected_error !== NULL) {
      $this->mockShellExec($type === '' ? '' : '256 SHA256:abc123 deploy@example.com (' . $type . ')');
      $this->runScriptError('src/vortex-setup-ssh', $expected_error);

      return;
    }

    $this->mockKeyLoaded($type, 'id_ed25519');

    $output = $this->runScript('src/vortex-setup-ssh');

    foreach ($expected_output as $expected) {
      $this->assertStringContainsString($expected, $output);
    }
    $this->assertStringContainsString('Finished SSH setup.', $output);
  }

  public static function dataProviderKeyType(): array {
    $key_file = '/.ssh/id_ed25519';

    return [
      'ed25519' => ['ED25519', FALSE, NULL, ['[ OK ] SSH key SHA256:abc123 is a ED25519 key.']],
      'ed25519-sk' => ['ED25519-SK', FALSE, NULL, ['[ OK ] SSH key SHA256:abc123 is a ED25519-SK key.']],
      'ecdsa' => ['ECDSA', FALSE, NULL, ["[WARN] SSH key SHA256:abc123 is a ECDSA key. Rotate it to an Ed25519 key with: ssh-keygen -t ed25519 -N '' -C 'deploy@example.com' -f ~/.ssh/id_ed25519"]],
      'rsa' => ['RSA', FALSE, 'SSH key SHA256:abc123 is a RSA key. Rotate it, or set VORTEX_SSH_ALLOW_LEGACY_KEY=1 to continue with this key until it is rotated.', []],
      'dsa' => ['DSA', FALSE, 'SSH key SHA256:abc123 is a DSA key. Rotate it, or set VORTEX_SSH_ALLOW_LEGACY_KEY=1', []],
      'rsa allowed' => ['RSA', TRUE, NULL, ['RSA and DSA SSH keys are not accepted.', '@see https://www.vortextemplate.com/docs/deployment#rotate-ssh-keys', '[WARN] SSH key SHA256:abc123 is a RSA key. Continuing because VORTEX_SSH_ALLOW_LEGACY_KEY is set.']],
      'unknown' => ['', FALSE, 'Unable to determine the type of SSH key', []],
      'unknown allowed' => ['', TRUE, NULL, ['Add the public key file', $key_file . '.pub next to the key so its type can be checked.', '[WARN] Unable to determine the type of SSH key', 'Continuing because VORTEX_SSH_ALLOW_LEGACY_KEY is set.']],
    ];
  }

  public function testStartSshAgent(): void {
    $key_file = $this->createKeyFile('id_ed25519');

    $this->mockSshClient();
    $this->mockShellExecMultiple([
      // ssh-keygen -l.
      ['value' => '256 SHA256:abc123 deploy@example.com (ED25519)'],
      // ssh-agent output.
      ['value' => "SSH_AUTH_SOCK=/tmp/ssh-abc123/agent.123; export SSH_AUTH_SOCK;\nSSH_AGENT_PID=456; export SSH_AGENT_PID;\n"],
      // ssh-add -l (no keys loaded).
      ['value' => ''],
    ]);

    $this->mockPassthru([
      'cmd' => 'ssh-add ' . escapeshellarg($key_file),
      'output' => 'Identity added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => 'ssh-add -l',
      'output' => '256 SHA256:abc123 ' . $key_file . ' (ED25519)',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('Starting SSH agent.', $output);
    $this->assertStringContainsString('SSH agent does not have a required key loaded.', $output);
  }

  public function testRemoveAllKeys(): void {
    $this->envSet('VORTEX_SSH_REMOVE_ALL_KEYS', '1');

    $key_file = $this->createKeyFile('id_ed25519');

    $this->mockSshClient();
    $this->mockKeyLoaded('ED25519', '');

    $this->mockPassthru([
      'cmd' => 'ssh-add -D',
      'output' => 'All identities removed.',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => 'ssh-add ' . escapeshellarg($key_file),
      'output' => 'Identity added',
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => 'ssh-add -l',
      'output' => '256 SHA256:abc123 ' . $key_file . ' (ED25519)',
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('Removing all keys from the SSH agent.', $output);
  }

  public function testSshAddFailure(): void {
    $key_file = $this->createKeyFile('id_ed25519');

    $this->mockSshClient();
    $this->mockKeyLoaded('ED25519', '');

    $this->mockPassthru([
      'cmd' => 'ssh-add ' . escapeshellarg($key_file),
      'output' => 'Could not add identity: key invalid format',
      'result_code' => 1,
    ]);

    $this->runScriptError('src/vortex-setup-ssh', 'Failed to add SSH key to agent.');
  }

  public function testDisableStrictHostKeyChecking(): void {
    $this->envSet('VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING', '1');
    // An explicit opt-out is honored in CI.
    $this->envSet('CI', 'true');

    $this->createKeyFile('id_ed25519');

    // Insecure directives from an earlier run are removed, and none are added,
    // so the opt-out never applies to the user's other SSH connections.
    $config_file = self::$tmp . '/.ssh/config';
    File::dump($config_file, "Host *\n\tStrictHostKeyChecking no\n\tUserKnownHostsFile /dev/null\n");

    $this->mockSshClient();
    $this->mockKeyLoaded('ED25519', 'id_ed25519');

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('Disabling strict host key checking.', $output);
    $this->assertStringContainsString('Disabled strict host key checking.', $output);
    $this->assertSame("Host *\n", File::read($config_file));
  }

  public function testPinKnownHosts(): void {
    $this->envSet('VORTEX_SSH_KNOWN_HOSTS', 'example.com ssh-ed25519 AAAAfakekey\nexample.org ssh-ed25519 AAAAotherkey');
    // Pinning takes precedence even when disabling strict checking is also set.
    $this->envSet('VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING', '1');
    $this->envSet('CI', 'true');

    $this->createKeyFile('id_ed25519');

    $this->mockSshClient();
    $this->mockKeyLoaded('ED25519', 'id_ed25519');

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('pinning takes precedence', $output);
    $this->assertStringContainsString('Pinning SSH host keys to known_hosts.', $output);

    $known_hosts_content = File::read(self::$tmp . '/.ssh/known_hosts');
    $this->assertStringContainsString('example.com ssh-ed25519 AAAAfakekey', $known_hosts_content);
    $this->assertStringContainsString('example.org ssh-ed25519 AAAAotherkey', $known_hosts_content);
  }

  public function testPinKnownHostsStripsInsecureConfig(): void {
    $this->envSet('VORTEX_SSH_KNOWN_HOSTS', 'example.com ssh-ed25519 AAAAfakekey');

    $this->createKeyFile('id_ed25519');

    // Pre-existing insecure config left by an earlier disable-strict run.
    $config_file = self::$tmp . '/.ssh/config';
    File::dump($config_file, "Host *\n\tStrictHostKeyChecking no\n\tUserKnownHostsFile /dev/null\n");

    $this->mockSshClient();
    $this->mockKeyLoaded('ED25519', 'id_ed25519');

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('Pinning SSH host keys to known_hosts.', $output);

    $config_content = File::read($config_file);
    $this->assertStringContainsString('Host *', $config_content);
    $this->assertStringNotContainsString('StrictHostKeyChecking no', $config_content);
    $this->assertStringNotContainsString('UserKnownHostsFile /dev/null', $config_content);
  }

  public function testHostKeysNotPinnedInCi(): void {
    $this->envSet('CI', 'true');

    $this->createKeyFile('id_ed25519');

    $this->mockSshClient();
    $this->mockKeyLoaded('ED25519', 'id_ed25519');

    $this->runScriptError('src/vortex-setup-ssh', 'SSH host keys are not pinned. Set VORTEX_SSH_KNOWN_HOSTS to the known_hosts entries of the SSH hosts, or set VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1 to connect without host key verification.');
  }

  public function testKnownHostsOutsideCi(): void {
    $this->createKeyFile('id_ed25519');

    $config_file = self::$tmp . '/.ssh/config';
    File::dump($config_file, "Host example.com\n\tStrictHostKeyChecking no\n\tUser deploy\n");

    $this->mockSshClient();
    $this->mockKeyLoaded('ED25519', 'id_ed25519');

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('Using host keys from known_hosts. Changed host keys are rejected.', $output);
    $this->assertSame("Host example.com\n\tUser deploy\n", File::read($config_file));
  }

  public function testKnownHostsOutsideCiKeepsSecureConfig(): void {
    $this->createKeyFile('id_ed25519');

    $config_file = self::$tmp . '/.ssh/config';
    File::dump($config_file, "Host example.com\n\tUser deploy\n");
    chmod($config_file, 0644);

    $this->mockSshClient();
    $this->mockKeyLoaded('ED25519', 'id_ed25519');

    $this->runScript('src/vortex-setup-ssh');

    $this->assertSame("Host example.com\n\tUser deploy\n", File::read($config_file));
    $this->assertSame(0644, fileperms($config_file) & 0777);
  }

  public function testFingerprintBasedKeyMd5(): void {
    $fingerprint = '11:22:33:44:55:66:77:88:99:aa:bb:cc:dd:ee:ff:00';
    $this->envSet('VORTEX_DEPLOY_SSH_FINGERPRINT', $fingerprint);

    $expected_file = $this->createKeyFile('id_rsa_112233445566778899aabbccddeeff00');

    $this->mockSshClient();
    $this->mockKeyLoaded('ED25519', 'id_rsa_112233445566778899aabbccddeeff00');

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('Using fingerprint-based deploy key', $output);
    $this->assertStringContainsString('Using SSH key file ' . $expected_file . '.', $output);
  }

  public function testFingerprintBasedKeySha256(): void {
    $fingerprint_sha256 = 'SHA256:abcdefghijklmnopqrstuvwxyz123456789';
    $this->envSet('VORTEX_DEPLOY_SSH_FINGERPRINT', $fingerprint_sha256);

    // Public key files and other files are skipped by the search.
    $this->createKeyFile('id_ed25519.pub');
    File::mkdir(self::$tmp . '/.ssh/id_dir');
    $other_file = $this->createKeyFile('id_ed25519');
    $expected_file = $this->createKeyFile('id_ed25519_deploy');

    $this->mockSshClient();
    $this->mockShellExecMultiple([
      // ssh-keygen -l -E sha256 for 'id_ed25519' (no match).
      ['value' => '256 SHA256:other ' . $other_file . ' (ED25519)'],
      // ssh-keygen -l -E sha256 for 'id_ed25519_deploy' (match).
      ['value' => '256 ' . $fingerprint_sha256 . ' ' . $expected_file . ' (ED25519)'],
    ]);
    $this->mockKeyLoaded('ED25519', 'id_ed25519_deploy');

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('Searching for MD5 hash as fingerprint starts with SHA256.', $output);
    $this->assertStringContainsString('Found matching existing key file ' . $expected_file . '.', $output);
    $this->assertStringContainsString('Using SSH key file ' . $expected_file . '.', $output);
  }

  public function testFingerprintBasedKeySha256NotFound(): void {
    $fingerprint_sha256 = 'SHA256:abc';
    $this->envSet('VORTEX_DEPLOY_SSH_FINGERPRINT', $fingerprint_sha256);

    $expected_file = $this->createKeyFile('id_rsa_SHA256abc');

    $this->mockSshClient();
    $this->mockShellExecMultiple([
      // ssh-keygen -l -E sha256 for 'id_rsa_SHA256abc' (no match).
      ['value' => ''],
    ]);
    $this->mockKeyLoaded('ED25519', 'id_rsa_SHA256abc');

    $output = $this->runScript('src/vortex-setup-ssh');

    $this->assertStringContainsString('No matching existing key file found.', $output);
    $this->assertStringContainsString('Using SSH key file ' . $expected_file . '.', $output);
  }

  /**
   * Mock the 'ssh -V' and 'ssh -Q kex' calls.
   */
  protected function mockSshClient(string $kex = self::KEX_PQ): void {
    $this->mockShellExecMultiple([
      ['value' => 'OpenSSH_9.9p1, LibreSSL 3.3.6'],
      ['value' => $kex],
    ]);
  }

  /**
   * Mock the key type check and the 'ssh-add -l' calls.
   */
  protected function mockKeyLoaded(string $type, string $loaded): void {
    $this->mockShellExecMultiple([
      ['value' => '256 SHA256:abc123 deploy@example.com (' . $type . ')'],
      ['value' => $loaded],
    ]);

    // Simulate a running agent by pointing SSH_AUTH_SOCK to an existing file.
    $socket_file = self::$tmp . '/agent.sock';
    File::dump($socket_file);
    $this->envSet('SSH_AUTH_SOCK', $socket_file);
  }

  /**
   * Create an SSH key file in the SSH directory.
   */
  protected function createKeyFile(string $name): string {
    $ssh_dir = self::$tmp . '/.ssh';
    File::mkdir($ssh_dir, 0700);

    $file = $ssh_dir . '/' . $name;
    File::dump($file, "fake ssh key\n");
    chmod($file, 0600);

    return $file;
  }

}
