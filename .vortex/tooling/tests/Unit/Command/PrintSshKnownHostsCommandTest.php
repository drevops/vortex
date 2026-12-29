<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\PrintSshKnownHostsCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the 'print ssh-known-hosts' command.
 */
#[CoversClass(PrintSshKnownHostsCommand::class)]
#[Group('cli')]
class PrintSshKnownHostsCommandTest extends CommandTestCase {

  #[DataProvider('dataProviderHosts')]
  public function testHosts(array $env, array $hosts, array $expected_hosts): void {
    self::envSetMultiple($env);

    $responses = [];
    $calls = [];
    $known_hosts = [];

    foreach ($expected_hosts as [$host, $port]) {
      $line = sprintf('[%s]:%s ssh-ed25519 AAAA%s', $host, $port, md5($host . $port));
      $known_hosts[] = $line;
      $calls[] = sprintf('ssh-keyscan -p %s %s', $port, $host);
      $calls[] = "ssh-keygen -l -f - < $line\n";
      $responses[sprintf('ssh-keyscan -p %s %s', $port, $host)] = ["# $host:$port SSH-2.0-OpenSSH_9.9\n$line\n"];
      $responses["ssh-keygen -l -f - < $line\n"] = [sprintf("256 SHA256:fp-%s [%s]:%s (ED25519)\n", $host, $host, $port)];
    }

    $this->createPrograms(['ssh-keyscan', 'ssh-keygen'], $responses);

    $tester = $this->runCommand(['command' => 'print ssh-known-hosts', 'hosts' => $hosts]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($calls, $this->getCalls());

    foreach ($expected_hosts as [$host, $port]) {
      $this->assertStringContainsString(sprintf('Scanning SSH host keys of %s on port %s.', $host, $port), $tester->getDisplay());
      $this->assertStringContainsString('256 SHA256:fp-' . $host, $tester->getDisplay());
    }

    $this->assertStringContainsString("\n" . implode('\n', $known_hosts) . "\n", $tester->getDisplay());
  }

  public static function dataProviderHosts(): array {
    return [
      'lagoon hosting' => [
        ['VORTEX_HOSTING' => 'lagoon'],
        [],
        [['ssh.lagoon.amazeeio.cloud', '32222'], ['token.amazeeio.cloud', '22']],
      ],
      'lagoon hosting custom hosts' => [
        ['VORTEX_HOSTING' => 'lagoon', 'VORTEX_HOSTING_LAGOON_SSH_HOST' => 'ssh.example.com', 'VORTEX_HOSTING_LAGOON_SSH_PORT' => '2222', 'VORTEX_HOSTING_LAGOON_INSTANCE_HOSTNAME' => 'token.example.com', 'VORTEX_HOSTING_LAGOON_INSTANCE_PORT' => '2022'],
        [],
        [['ssh.example.com', '2222'], ['token.example.com', '2022']],
      ],
      'lagoon hosting with 1 host for logins and environments' => [
        ['VORTEX_HOSTING' => 'lagoon', 'VORTEX_HOSTING_LAGOON_SSH_HOST' => 'ssh.example.com', 'VORTEX_HOSTING_LAGOON_SSH_PORT' => '2222', 'VORTEX_HOSTING_LAGOON_INSTANCE_HOSTNAME' => 'ssh.example.com', 'VORTEX_HOSTING_LAGOON_INSTANCE_PORT' => '2222'],
        [],
        [['ssh.example.com', '2222']],
      ],
      'lagoon database origin' => [
        ['VORTEX_DB_ORIGIN' => 'lagoon', 'VORTEX_DB_ORIGIN_LAGOON_SSH_HOST' => 'ssh.db.example.com', 'VORTEX_DB_ORIGIN_LAGOON_SSH_PORT' => '2224'],
        [],
        [['ssh.db.example.com', '2224']],
      ],
      'lagoon files origin' => [
        ['VORTEX_FILES_ORIGIN' => 'lagoon', 'VORTEX_FILES_ORIGIN_LAGOON_SSH_HOST' => 'ssh.files.example.com', 'VORTEX_FILES_ORIGIN_LAGOON_SSH_PORT' => '2223'],
        [],
        [['ssh.files.example.com', '2223']],
      ],
      'lagoon migration database origin' => [
        ['VORTEX_DB2_ORIGIN' => 'lagoon', 'VORTEX_DB2_ORIGIN_LAGOON_SSH_HOST' => 'ssh.db2.example.com', 'VORTEX_DB2_ORIGIN_LAGOON_SSH_PORT' => '2225'],
        [],
        [['ssh.db2.example.com', '2225']],
      ],
      'lagoon migration files origin' => [
        ['VORTEX_FILES2_ORIGIN' => 'lagoon', 'VORTEX_FILES2_ORIGIN_LAGOON_SSH_HOST' => 'ssh.files2.example.com', 'VORTEX_FILES2_ORIGIN_LAGOON_SSH_PORT' => '2226'],
        [],
        [['ssh.files2.example.com', '2226']],
      ],
      'lagoon database and files deduplicated' => [
        ['VORTEX_DB_ORIGIN' => 'lagoon', 'VORTEX_FILES_ORIGIN' => 'lagoon'],
        [],
        [['ssh.lagoon.amazeeio.cloud', '32222']],
      ],
      'lagoon deployment and hosting deduplicated' => [
        ['VORTEX_HOSTING' => 'lagoon', 'VORTEX_DEPLOY_TYPES' => 'artifact,lagoon'],
        [],
        [['ssh.lagoon.amazeeio.cloud', '32222'], ['token.amazeeio.cloud', '22']],
      ],
      'lagoon deployment' => [
        ['VORTEX_DEPLOY_TYPES' => 'lagoon'],
        [],
        [['token.amazeeio.cloud', '22']],
      ],
      'lagoon deployment custom host' => [
        ['VORTEX_DB_ORIGIN' => 'url', 'VORTEX_DEPLOY_TYPES' => 'lagoon', 'VORTEX_DEPLOY_LAGOON_INSTANCE_HOSTNAME' => 'ssh.deploy.example.com', 'VORTEX_DEPLOY_LAGOON_INSTANCE_PORT' => '30831'],
        [],
        [['ssh.deploy.example.com', '30831']],
      ],
      'artifact scp-like remote' => [
        ['VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => 'git@github.com:org/repo.git'],
        [],
        [['github.com', '22']],
      ],
      'artifact scp-like remote without a user' => [
        ['VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => 'deploy.example.com:org/repo.git'],
        [],
        [['deploy.example.com', '22']],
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

  #[DataProvider('dataProviderFailure')]
  public function testFailure(array $programs, array $hosts, string $expected): void {
    $this->createPrograms(array_values($programs));

    $tester = $this->runCommand(['command' => 'print ssh-known-hosts', 'hosts' => $hosts]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
  }

  public static function dataProviderFailure(): array {
    return [
      'no hosts' => [
        ['ssh-keyscan', 'ssh-keygen'],
        [],
        'No SSH hosts to scan. Pass them as arguments: vortex print ssh-known-hosts host[:port] ...',
      ],
      'host without keys' => [
        ['ssh-keyscan', 'ssh-keygen'],
        ['missing.example.com'],
        'Unable to read SSH host keys of missing.example.com on port 22.',
      ],
      'missing program' => [
        ['ssh-keygen'],
        ['example.com'],
        "Command 'ssh-keyscan' is not available.",
      ],
    ];
  }

  public function testFingerprintFailure(): void {
    $this->createPrograms(['ssh-keyscan', 'ssh-keygen'], ['ssh-keyscan *' => ["example.com ssh-ed25519 AAAAkey\n"]]);

    $tester = $this->runCommand(['command' => 'print ssh-known-hosts', 'hosts' => ['example.com']]);

    $this->assertSame(0, $tester->getStatusCode());
    $this->assertStringContainsString('Unable to read the fingerprint of: example.com ssh-ed25519 AAAAkey', $tester->getDisplay());
    $this->assertStringContainsString("\nexample.com ssh-ed25519 AAAAkey\n", $tester->getDisplay());
  }

}
