<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\SshClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests the options of SSH connections.
 */
#[CoversClass(SshClient::class)]
#[Group('cli')]
class SshClientTest extends UnitTestCase {

  const ADDRESS = 'mysite-main@ssh.example.com';

  protected function setUp(): void {
    parent::setUp();

    mkdir(self::$tmp . '/bin');
    self::envSet('PATH', self::$tmp . '/bin');
    $this->setClient([]);

    $this->createProgram('ssh', 'echo str_replace(" ", "\n", file_get_contents(__DIR__ . "/kex.txt")) . "\n";');
    $this->createProgram('ssh-keygen', 'if ($argv[1] === "-F") { $file = __DIR__ . "/known.txt"; echo file_exists($file) && in_array(implode(" ", array_slice($argv, 2)), file($file, FILE_IGNORE_NEW_LINES)) ? "found\n" : ""; exit(0); } $type = file_get_contents(__DIR__ . "/type.txt"); if ($type === "") { exit(1); } echo "256 SHA256:abc me@example.com $type\n";');
    $this->createProgram('ssh-add', 'file_put_contents(__DIR__ . "/calls.log", implode(" ", array_slice($argv, 1)));');
  }

  #[DataProvider('dataProviderOptions')]
  public function testOptions(array $arguments, array $client, array $expected, array $not_expected, string $expected_output): void {
    $this->setClient($client);
    $output = new BufferedOutput();

    $command_line = $this->createClient($output, $arguments)->getCommandLine(self::ADDRESS, 'echo 1', '32222');

    $this->assertSame('ssh', $command_line[0]);
    $this->assertSame(['-p', '32222', self::ADDRESS, 'echo 1'], array_slice($command_line, -4));

    foreach ($expected as $option) {
      $this->assertContains($option, $command_line);
    }

    foreach ($not_expected as $option) {
      $this->assertStringNotContainsString($option, implode(' ', $command_line));
    }

    $expected_output === '' ? $this->assertSame('', $output->fetch()) : $this->assertStringContainsString($expected_output, $output->fetch());
  }

  public static function dataProviderOptions(): array {
    $kex = 'KexAlgorithms=mlkem768x25519-sha256,sntrup761x25519-sha512@openssh.com';

    return [
      'agent keys, without a terminal' => [[], [], [$kex, 'ControlPath=none', 'BatchMode=yes', 'StrictHostKeyChecking=yes', 'ForwardAgent=no'], ['-i ', 'IdentitiesOnly'], ''],
      'with a terminal' => [['canAsk' => TRUE], [], ['BatchMode=no', 'StrictHostKeyChecking=ask'], [], ''],
      'key file' => [['keyFile' => '/keys/id'], [], ['IdentitiesOnly=yes', '-i', '/keys/id'], [], ''],
      'ECDSA key' => [['keyFile' => '/keys/id'], ['type' => '(ECDSA)'], ['/keys/id'], [], 'The SSH key /keys/id is an ECDSA key.'],
      'accepted RSA key' => [['keyFile' => '/keys/id', 'allowsLegacyKey' => TRUE], ['type' => '(RSA)'], ['/keys/id'], [], 'It is used because VORTEX_SSH_ALLOW_LEGACY_KEY is set.'],
      'accepted classical handshake' => [['allowsClassicalHandshake' => TRUE], ['kex' => ''], [], ['KexAlgorithms'], 'A classical SSH handshake is accepted'],
      'accepted host keys in CI' => [['isCi' => TRUE, 'skipsHostKeyCheck' => TRUE], [], ['StrictHostKeyChecking=no', 'UserKnownHostsFile=/dev/null'], [], 'Every SSH host key is accepted'],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $arguments, array $client, string $address, string $expected): void {
    $this->setClient($client);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected);

    $this->createClient(new BufferedOutput(), $arguments)->getCommandLine($address, 'echo 1');
  }

  public static function dataProviderRefused(): array {
    $key = ['keyFile' => '/keys/id'];

    return [
      'client without a post-quantum key exchange' => [[], ['kex' => 'curve25519-sha256'], self::ADDRESS, 'The local SSH client does not support a post-quantum key exchange.'],
      'RSA key' => [$key, ['type' => '(RSA)'], self::ADDRESS, 'The SSH key /keys/id is a RSA key.'],
      'key of an unknown type' => [$key, ['type' => ''], self::ADDRESS, 'The type of the SSH key /keys/id cannot be read.'],
      'CI without pinned host keys' => [['isCi' => TRUE], [], self::ADDRESS, 'SSH host keys are not pinned.'],
      'no address' => [[], [], '', '"" is not an SSH address.'],
      'option as an address' => [[], [], '-oProxyCommand=x@host', 'is not an SSH address.'],
      'shell code in an address' => [[], [], 'a;b@host', 'is not an SSH address.'],
    ];
  }

  public function testPinnedHostKeys(): void {
    $client = $this->createClient(new BufferedOutput(), ['knownHosts' => 'a ssh-ed25519 AAA\nb ssh-ed25519 BBB', 'isCi' => TRUE, 'skipsHostKeyCheck' => TRUE]);
    $command_line = $client->getCommandLine(self::ADDRESS, 'echo 1');

    $this->assertContains('StrictHostKeyChecking=yes', $command_line);
    $this->assertContains('GlobalKnownHostsFile=/dev/null', $command_line);
    $this->assertContains('VerifyHostKeyDNS=no', $command_line);
    $this->assertContains('NoHostAuthenticationForLocalhost=no', $command_line);
    $this->assertContains('KnownHostsCommand=none', $command_line);

    preg_match('/UserKnownHostsFile="([^"]+)"/', implode(' ', $command_line), $matches);
    $this->assertSame("a ssh-ed25519 AAA\nb ssh-ed25519 BBB\n", file_get_contents($matches[1] ?? ''));
    $this->assertSame($command_line, $client->getCommandLine(self::ADDRESS, 'echo 1'), 'Every connection has the same options.');
  }

  public function testPinnedHostKeysWithOldClient(): void {
    $this->setClient(['kex' => 'curve25519-sha256']);
    $client = $this->createClient(new BufferedOutput(), ['knownHosts' => 'a ssh-ed25519 AAA', 'allowsClassicalHandshake' => TRUE]);

    $this->assertStringNotContainsString('KnownHostsCommand', implode(' ', $client->getCommandLine(self::ADDRESS, 'echo 1')));
  }

  #[DataProvider('dataProviderKnownHost')]
  public function testKnownHost(array $arguments, string $port, string $known, ?string $expected): void {
    file_put_contents(self::$tmp . '/bin/known.txt', $known);

    if ($expected === NULL) {
      $this->expectNotToPerformAssertions();
    }
    else {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessage($expected);
    }

    $this->createClient(new BufferedOutput(), $arguments)->checkHostIsKnown('ssh.example.com', $port);
  }

  public static function dataProviderKnownHost(): array {
    return [
      'known' => [[], '32222', '[ssh.example.com]:32222', NULL],
      'known at the usual port' => [[], '22', 'ssh.example.com', NULL],
      'known to the machine' => [[], '32222', '[ssh.example.com]:32222 -f /etc/ssh/ssh_known_hosts', NULL],
      'known at another port' => [[], '32222', 'ssh.example.com', 'The SSH host key of [ssh.example.com]:32222 is not known.'],
      'unknown, with a terminal' => [['canAsk' => TRUE], '22', '', 'The SSH host key of ssh.example.com is not known.'],
      'pinned' => [['knownHosts' => 'a ssh-ed25519 AAA'], '32222', '', NULL],
      'accepted' => [['skipsHostKeyCheck' => TRUE], '32222', '', NULL],
      'CI, where the connection stops' => [['isCi' => TRUE], '32222', '', NULL],
    ];
  }

  public function testRemovesAgentKeys(): void {
    $this->createClient(new BufferedOutput(), ['keyFile' => '/keys/id', 'removesAgentKeys' => TRUE])->getCommandLine(self::ADDRESS, 'echo 1');

    $this->assertStringEqualsFile(self::$tmp . '/bin/calls.log', '-D');
  }

  /**
   * Sets what the programs of the SSH client print.
   *
   * @param array<string, string> $client
   *   The type of the key as 'type', and the key exchange algorithms as 'kex'.
   */
  protected function setClient(array $client): void {
    file_put_contents(self::$tmp . '/bin/type.txt', $client['type'] ?? '(ED25519)');
    file_put_contents(self::$tmp . '/bin/kex.txt', $client['kex'] ?? 'curve25519-sha256 sntrup761x25519-sha512@openssh.com mlkem768x25519-sha256');
  }

  /**
   * Creates the client.
   *
   * @param \Symfony\Component\Console\Output\BufferedOutput $output
   *   The output.
   * @param array<string, mixed> $arguments
   *   Constructor arguments, keyed by name.
   */
  protected function createClient(BufferedOutput $output, array $arguments): SshClient {
    // @phpstan-ignore argument.type
    return new SshClient(...$arguments + ['output' => $output, 'keyFile' => '', 'knownHosts' => '', 'temporaryPath' => self::$tmp]);
  }

  /**
   * Creates a PHP program on the path.
   */
  protected function createProgram(string $name, string $code): void {
    file_put_contents(self::$tmp . '/bin/' . $name, sprintf("#!%s\n<?php\n%s\n", PHP_BINARY, $code));
    chmod(self::$tmp . '/bin/' . $name, 0755);
  }

}
