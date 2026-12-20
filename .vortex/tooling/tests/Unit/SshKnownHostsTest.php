<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('utility')]
#[RunTestsInSeparateProcesses]
class SshKnownHostsTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->mockCommandExists();

    $this->envUnsetMultiple([
      'VORTEX_FETCH_DB_SOURCE',
      'VORTEX_FETCH_DB_LAGOON_SSH_HOST',
      'VORTEX_FETCH_DB_LAGOON_SSH_PORT',
      'VORTEX_FETCH_FILES_SOURCE',
      'VORTEX_FETCH_FILES_LAGOON_SSH_HOST',
      'VORTEX_FETCH_FILES_LAGOON_SSH_PORT',
      'VORTEX_DEPLOY_TYPES',
      'VORTEX_DEPLOY_LAGOON_INSTANCE_HOSTNAME',
      'VORTEX_DEPLOY_LAGOON_INSTANCE_PORT',
      'VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE',
    ]);

    $GLOBALS['argv'] = ['vortex-ssh-known-hosts'];
  }

  #[DataProvider('dataProviderHosts')]
  public function testHosts(array $env, array $args, array $expected_hosts): void {
    $this->envSetMultiple($env);
    $GLOBALS['argv'] = array_merge(['vortex-ssh-known-hosts'], $args);

    $responses = [];
    $known_hosts = [];
    foreach ($expected_hosts as [$host, $port]) {
      $line = sprintf('[%s]:%s ssh-ed25519 AAAA%s', $host, $port, md5($host . $port));
      $responses[] = ['value' => "# {$host}:{$port} SSH-2.0-OpenSSH_9.9\n" . $line . "\n"];
      $responses[] = ['value' => '256 SHA256:fp-' . $host . ' [' . $host . ']:' . $port . ' (ED25519)'];
      $known_hosts[] = $line;
    }
    $this->mockShellExecMultiple($responses);

    $output = $this->runScript('src/vortex-ssh-known-hosts');

    foreach ($expected_hosts as [$host, $port]) {
      $this->assertStringContainsString(sprintf('Scanned SSH host keys of %s on port %s.', $host, $port), $output);
      $this->assertStringContainsString('256 SHA256:fp-' . $host, $output);
    }
    $this->assertStringContainsString(implode('\n', $known_hosts) . PHP_EOL, $output);
    $this->assertStringContainsString('Finished SSH host key scan.', $output);
  }

  public static function dataProviderHosts(): array {
    return [
      'lagoon database' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon'],
        [],
        [['ssh.lagoon.amazeeio.cloud', '32222']],
      ],
      'lagoon database custom host' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_DB_LAGOON_SSH_HOST' => 'ssh.example.com', 'VORTEX_FETCH_DB_LAGOON_SSH_PORT' => '2222'],
        [],
        [['ssh.example.com', '2222']],
      ],
      'lagoon files' => [
        ['VORTEX_FETCH_FILES_SOURCE' => 'lagoon', 'VORTEX_FETCH_FILES_LAGOON_SSH_HOST' => 'ssh.files.example.com', 'VORTEX_FETCH_FILES_LAGOON_SSH_PORT' => '2223'],
        [],
        [['ssh.files.example.com', '2223']],
      ],
      'lagoon database and files deduplicated' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_FETCH_FILES_SOURCE' => 'lagoon'],
        [],
        [['ssh.lagoon.amazeeio.cloud', '32222']],
      ],
      'lagoon deployment and database deduplicated' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'lagoon', 'VORTEX_DEPLOY_TYPES' => 'artifact,lagoon'],
        [],
        [['ssh.lagoon.amazeeio.cloud', '32222']],
      ],
      'lagoon deployment' => [
        ['VORTEX_FETCH_DB_SOURCE' => 'url', 'VORTEX_DEPLOY_TYPES' => 'lagoon', 'VORTEX_DEPLOY_LAGOON_INSTANCE_HOSTNAME' => 'ssh.deploy.example.com', 'VORTEX_DEPLOY_LAGOON_INSTANCE_PORT' => '30831'],
        [],
        [['ssh.deploy.example.com', '30831']],
      ],
      'artifact scp-like remote' => [
        ['VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => 'git@github.com:org/repo.git'],
        [],
        [['github.com', '22']],
      ],
      'artifact ssh url remote with port' => [
        ['VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => 'ssh://git@git.example.com:2222/org/repo.git'],
        [],
        [['git.example.com', '2222']],
      ],
      'artifact https remote is skipped' => [
        ['VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => 'https://github.com/org/repo.git'],
        ['srv-1.prod.hosting.acquia.com'],
        [['srv-1.prod.hosting.acquia.com', '22']],
      ],
      'arguments' => [
        [],
        ['a.example.com', 'b.example.com:2022', 'a.example.com'],
        [['a.example.com', '22'], ['b.example.com', '2022']],
      ],
    ];
  }

  public function testNoHosts(): void {
    $this->runScriptError('src/vortex-ssh-known-hosts', 'No SSH hosts to scan. Pass them as arguments: vortex-ssh-known-hosts host[:port] ...');
  }

  public function testScanFailure(): void {
    $GLOBALS['argv'] = ['vortex-ssh-known-hosts', 'missing.example.com'];

    $this->mockShellExec('');

    $this->runScriptError('src/vortex-ssh-known-hosts', 'Unable to read SSH host keys of missing.example.com on port 22.');
  }

  public function testFingerprintFailure(): void {
    $GLOBALS['argv'] = ['vortex-ssh-known-hosts', 'example.com'];

    $this->mockShellExecMultiple([
      ['value' => "example.com ssh-ed25519 AAAAkey\n"],
      ['value' => ''],
    ]);

    $output = $this->runScript('src/vortex-ssh-known-hosts');

    $this->assertStringContainsString('Unable to read the fingerprint of: example.com ssh-ed25519 AAAAkey', $output);
    $this->assertStringContainsString('example.com ssh-ed25519 AAAAkey' . PHP_EOL, $output);
  }

  public function testMissingCommand(): void {
    $this->mockCommandMissing('ssh-keyscan');

    $this->runScriptError('src/vortex-ssh-known-hosts', "Command 'ssh-keyscan' is not available.");
  }

}
