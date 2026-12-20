<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

use function DrevOps\VortexTooling\ssh_kex_post_quantum;
use function DrevOps\VortexTooling\ssh_key_file_default;
use function DrevOps\VortexTooling\ssh_key_info;

/**
 * Tests for SSH helper functions.
 */
#[RunTestsInSeparateProcesses]
#[CoversFunction('DrevOps\VortexTooling\ssh_key_file_default')]
#[CoversFunction('DrevOps\VortexTooling\ssh_kex_post_quantum')]
#[CoversFunction('DrevOps\VortexTooling\ssh_key_info')]
#[Group('helpers')]
class HelpersSshTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envSet('HOME', self::$tmp);

    require_once __DIR__ . '/../../src/helpers.php';
  }

  #[DataProvider('dataProviderSshKeyFileDefault')]
  public function testSshKeyFileDefault(array $files, string $expected): void {
    mkdir(self::$tmp . '/.ssh', 0700, TRUE);
    foreach ($files as $file) {
      file_put_contents(self::$tmp . '/.ssh/' . $file, 'key');
    }

    $this->assertSame(self::$tmp . '/.ssh/' . $expected, ssh_key_file_default());
  }

  public static function dataProviderSshKeyFileDefault(): array {
    return [
      'none' => [[], 'id_ed25519'],
      'rsa only' => [['id_rsa'], 'id_rsa'],
      'ecdsa and rsa' => [['id_rsa', 'id_ecdsa'], 'id_ecdsa'],
      'all' => [['id_rsa', 'id_ecdsa', 'id_ed25519'], 'id_ed25519'],
      'other keys are ignored' => [['id_dsa', 'id_rsa_TEST'], 'id_ed25519'],
    ];
  }

  #[DataProvider('dataProviderSshKexPostQuantum')]
  public function testSshKexPostQuantum(string|null $output, array $expected): void {
    $this->mockShellExec($output);

    $this->assertSame($expected, ssh_kex_post_quantum());
  }

  public static function dataProviderSshKexPostQuantum(): array {
    return [
      'no output' => [NULL, []],
      'classical only' => ["curve25519-sha256\ndiffie-hellman-group14-sha256\n", []],
      'all post-quantum in the order of preference' => ["sntrup761x25519-sha512@openssh.com\nsntrup761x25519-sha512\nmlkem768x25519-sha256\ncurve25519-sha256\n", ['mlkem768x25519-sha256', 'sntrup761x25519-sha512', 'sntrup761x25519-sha512@openssh.com']],
      'openssh 8.5' => ["curve25519-sha256\nsntrup761x25519-sha512@openssh.com\n", ['sntrup761x25519-sha512@openssh.com']],
    ];
  }

  #[DataProvider('dataProviderSshKeyInfo')]
  public function testSshKeyInfo(string|null $output, array $expected): void {
    $this->mockShellExec($output);

    $this->assertSame($expected, ssh_key_info('/path/to/key'));
  }

  public static function dataProviderSshKeyInfo(): array {
    return [
      'unreadable' => [NULL, ['type' => '', 'fingerprint' => '']],
      'ed25519' => ["256 SHA256:abc deploy@example.com (ED25519)\n", ['type' => 'ED25519', 'fingerprint' => 'SHA256:abc']],
      'rsa without comment' => ['3072 SHA256:def no comment (RSA)', ['type' => 'RSA', 'fingerprint' => 'SHA256:def']],
      'security key' => ['256 SHA256:ghi user (ED25519-SK)', ['type' => 'ED25519-SK', 'fingerprint' => 'SHA256:ghi']],
      'error message' => ['/path/to/key is not a key file.', ['type' => '', 'fingerprint' => '']],
    ];
  }

}
