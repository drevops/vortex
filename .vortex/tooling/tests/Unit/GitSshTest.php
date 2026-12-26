<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\GitSsh;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the SSH connection of a Git command.
 */
#[CoversClass(GitSsh::class)]
#[Group('cli')]
class GitSshTest extends UnitTestCase {

  #[DataProvider('dataProviderIsSshRemote')]
  public function testIsSshRemote(string $remote, bool $expected): void {
    $this->assertSame($expected, GitSsh::isSshRemote($remote));
  }

  public static function dataProviderIsSshRemote(): array {
    return [
      'short form' => ['git@github.com:org/repo.git', TRUE],
      'short form without a user' => ['github.com:org/repo.git', TRUE],
      'URL' => ['ssh://git@example.com:22/repo.git', TRUE],
      'URL of Git over SSH' => ['git+ssh://git@example.com/repo.git', TRUE],
      'HTTPS' => ['https://user:pass@example.com/repo.git', FALSE],
      'file URL' => ['file:///srv/repo.git', FALSE],
      'path' => ['/srv/repo:1.git', FALSE],
      'relative path' => ['../repo.git', FALSE],
    ];
  }

  #[DataProvider('dataProviderKey')]
  public function testKey(string $type, bool $is_allowed, string $expected_problem, string $expected_warning): void {
    file_put_contents(self::$tmp . '/key', '');
    mkdir(self::$tmp . '/bin');
    file_put_contents(self::$tmp . '/bin/ssh-keygen', sprintf("#!/bin/sh\necho '%s'\n", $type));
    chmod(self::$tmp . '/bin/ssh-keygen', 0755);
    self::envSet('PATH', self::$tmp . '/bin');

    $ssh = new GitSsh('ssh', self::$tmp . '/key', TRUE, '', FALSE, $is_allowed);

    $this->assertSame($expected_problem, str_replace(self::$tmp, '', implode('', $ssh->findProblems(FALSE))));
    $this->assertSame($expected_warning, str_replace(self::$tmp, '', implode('', $ssh->findWarnings())));
  }

  public static function dataProviderKey(): array {
    $rsa = '3072 SHA256:abc a@example.com (RSA)';
    $rsa_warning = 'The SSH key "/key" is a RSA key. Replace it with an Ed25519 key.';
    $unknown_warning = 'The SSH key "/key" is of an unknown type. Replace it with an Ed25519 key.';

    return [
      'Ed25519' => ['256 SHA256:abc a (b) (ED25519)', FALSE, '', ''],
      'ECDSA' => ['256 SHA256:abc a (ECDSA)', FALSE, '', 'The SSH key "/key" is a ECDSA key. Replace it with an Ed25519 key.'],
      'RSA' => [$rsa, FALSE, 'The SSH key "/key" is a RSA key. Replace it with an Ed25519 key, or set VORTEX_SSH_ALLOW_LEGACY_KEY=1 until then.', $rsa_warning],
      'accepted RSA' => [$rsa, TRUE, '', $rsa_warning],
      'unknown' => ['', FALSE, 'The type of the SSH key "/key" cannot be read. Add its public key file, or set VORTEX_SSH_ALLOW_LEGACY_KEY=1.', $unknown_warning],
      'accepted unknown' => ['', TRUE, '', $unknown_warning],
    ];
  }

}
