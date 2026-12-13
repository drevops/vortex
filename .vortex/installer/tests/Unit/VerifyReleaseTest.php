<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit;

use DrevOps\VortexInstaller\Utils\File;
use Laravel\SerializableClosure\SerializableClosure;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

use function DrevOps\VortexInstaller\VerifyRelease\is_signed_by;
use function DrevOps\VortexInstaller\VerifyRelease\main;
use function DrevOps\VortexInstaller\VerifyRelease\verify_checksums;
use function DrevOps\VortexInstaller\VerifyRelease\verify_release;

/**
 * Tests for '.vortex/installer/verify-release.php'.
 *
 * The fixtures hold 2 throwaway keys and a release directory signed by the
 * first. Each test runs gpg with its own empty home directory, so it never
 * reads or changes the home directory of the user.
 */
#[CoversFunction('DrevOps\VortexInstaller\VerifyRelease\main')]
#[CoversFunction('DrevOps\VortexInstaller\VerifyRelease\verify_release')]
#[CoversFunction('DrevOps\VortexInstaller\VerifyRelease\is_signed_by')]
#[CoversFunction('DrevOps\VortexInstaller\VerifyRelease\verify_checksums')]
#[CoversFunction('DrevOps\VortexInstaller\VerifyRelease\run')]
class VerifyReleaseTest extends UnitTestCase {

  protected const string TEST_FINGERPRINT = '894A58BE4C491032FC2467479D1ECF11741DC328';

  protected const string OTHER_FINGERPRINT = 'AB5F56126BB3BD0A882203B0D03CF9D3EBB68D5B';

  protected const string INSTALLER_SHA256 = '4fbdabc7f80f7ec655798b8b588b9e8fd120ec3a139ef82ee7f6cd384d11f296';

  protected string $release;

  protected function setUp(): void {
    parent::setUp();

    require_once __DIR__ . '/../../verify-release.php';

    File::mkdir(self::$tmp . '/gnupg', 0700);
    self::envSet('GNUPGHOME', self::$tmp . '/gnupg');

    $this->release = self::$tmp . '/release';
    File::copy(self::fixture('release'), $this->release);
  }

  public function testVerifyRelease(): void {
    $output = $this->capture(fn() => verify_release($this->release, self::fixture('test-key.asc'), self::TEST_FINGERPRINT));

    $this->assertSame(implode("\n", ['SHA256SUMS is signed by the Vortex signing key ' . self::TEST_FINGERPRINT . '.', 'installer.txt: OK', 'template.txt: OK']) . "\n", $output);
  }

  #[DataProvider('dataProviderVerifyReleaseFails')]
  public function testVerifyReleaseFails(SerializableClosure $prepare, string $key, string $expected): void {
    self::cu($prepare)($this->release);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(str_replace('{release}', $this->release, $expected));

    $this->capture(fn() => verify_release($this->release, self::fixture($key), self::TEST_FINGERPRINT));
  }

  public static function dataProviderVerifyReleaseFails(): \Iterator {
    $not_signed = '{release}/SHA256SUMS is not signed by the Vortex signing key ' . self::TEST_FINGERPRINT . '.';

    yield 'no SHA256SUMS' => [self::cw(fn(string $dir) => File::remove($dir . '/SHA256SUMS')), 'test-key.asc', '{release}/SHA256SUMS does not exist.'];
    yield 'no SHA256SUMS.asc' => [self::cw(fn(string $dir) => File::remove($dir . '/SHA256SUMS.asc')), 'test-key.asc', '{release}/SHA256SUMS.asc does not exist.'];
    yield 'a signature by a key in the keyring other than the pinned key' => [self::cw(fn(string $dir): bool => File::copy(self::fixture('other-key-signature.asc'), $dir . '/SHA256SUMS.asc')), 'other-key.asc', $not_signed];
    yield 'a signature by a key that is not in the keyring' => [self::cw(fn(string $dir): bool => File::copy(self::fixture('other-key-signature.asc'), $dir . '/SHA256SUMS.asc')), 'test-key.asc', $not_signed];
    yield 'SHA256SUMS changed after the signature' => [self::cw(fn(string $dir) => File::append($dir . '/SHA256SUMS', str_repeat('0', 64) . "  extra.txt\n")), 'test-key.asc', $not_signed];
    yield 'a signature that is not a signature' => [self::cw(fn(string $dir) => File::dump($dir . '/SHA256SUMS.asc', "Not a signature.\n")), 'test-key.asc', $not_signed];
    yield 'a changed file' => [self::cw(fn(string $dir) => File::append($dir . '/template.txt', "Changed.\n")), 'test-key.asc', '{release}/template.txt does not match its checksum in SHA256SUMS.'];
    yield 'a missing file' => [self::cw(fn(string $dir) => File::remove($dir . '/installer.txt')), 'test-key.asc', '{release}/installer.txt, listed in SHA256SUMS, does not exist.'];
  }

  #[DataProvider('dataProviderVerifyReleaseFailsToFetchKey')]
  public function testVerifyReleaseFailsToFetchKey(bool $empty_file): void {
    if ($empty_file) {
      File::dump(self::$tmp . '/key.asc', '');
    }

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Could not fetch the Vortex signing key ' . self::TEST_FINGERPRINT . ' from ' . self::$tmp . '/key.asc.');

    verify_release($this->release, self::$tmp . '/key.asc', self::TEST_FINGERPRINT);
  }

  public static function dataProviderVerifyReleaseFailsToFetchKey(): \Iterator {
    yield 'a missing key' => [FALSE];
    yield 'an empty key' => [TRUE];
  }

  public function testVerifyReleaseFailsOnInvalidKey(): void {
    File::dump(self::$tmp . '/invalid.asc', "Not a key.\n");

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('gpg could not read the public key from ' . self::$tmp . '/invalid.asc');

    try {
      verify_release($this->release, self::$tmp . '/invalid.asc', self::TEST_FINGERPRINT);
    }
    finally {
      $this->assertSame([], glob($this->release . '/.verify-release-*') ?: [], 'The fetched key and the keyring are removed.');
    }
  }

  #[DataProvider('dataProviderVerifyReleaseFailsWithoutDirectory')]
  public function testVerifyReleaseFailsWithoutDirectory(string $dir): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Pass the directory that holds SHA256SUMS and SHA256SUMS.asc.');

    verify_release(str_replace('{tmp}', self::$tmp, $dir), self::fixture('test-key.asc'), self::TEST_FINGERPRINT);
  }

  public static function dataProviderVerifyReleaseFailsWithoutDirectory(): \Iterator {
    yield 'no directory' => [''];
    yield 'a missing directory' => ['{tmp}/missing'];
  }

  #[DataProvider('dataProviderIsSignedBy')]
  public function testIsSignedBy(string $status, bool $expected): void {
    $this->assertSame($expected, is_signed_by($status, self::TEST_FINGERPRINT));
  }

  public static function dataProviderIsSignedBy(): \Iterator {
    $valid = static fn(string $signer, string $primary): string => sprintf('[GNUPG:] VALIDSIG %s 2026-12-10 1796860800 0 4 0 22 10 00 %s', $signer, $primary);

    yield 'a signature by the primary key' => [$valid(self::TEST_FINGERPRINT, self::TEST_FINGERPRINT), TRUE];
    yield 'a signature by a subkey of the primary key' => [$valid(self::OTHER_FINGERPRINT, self::TEST_FINGERPRINT), TRUE];
    yield 'a signature by another key' => [$valid(self::OTHER_FINGERPRINT, self::OTHER_FINGERPRINT), FALSE];
    yield 'the status lines of a valid signature' => [implode("\n", ['[GNUPG:] NEWSIG', '[GNUPG:] GOODSIG 9D1ECF11741DC328 Vortex Test Signing', $valid(self::TEST_FINGERPRINT, self::TEST_FINGERPRINT), '[GNUPG:] TRUST_UNDEFINED 0 pgp']), TRUE];
    yield 'a bad signature' => ['[GNUPG:] BADSIG 9D1ECF11741DC328 Vortex Test Signing', FALSE];
    yield 'the fingerprint in a line other than VALIDSIG' => ['[GNUPG:] GOODSIG ' . self::TEST_FINGERPRINT . ' ' . self::TEST_FINGERPRINT, FALSE];
    yield 'the fingerprint in text that is not a status line' => ['gpg: VALIDSIG ' . self::TEST_FINGERPRINT . ' ' . self::TEST_FINGERPRINT, FALSE];
    yield 'a truncated VALIDSIG line' => ['[GNUPG:] VALIDSIG', FALSE];
    yield 'no output' => ['', FALSE];
    yield 'a signature by a revoked key' => [implode("\n", ['[GNUPG:] NEWSIG', '[GNUPG:] REVKEYSIG 9D1ECF11741DC328 Vortex Test Signing', $valid(self::TEST_FINGERPRINT, self::TEST_FINGERPRINT)]), FALSE];
    yield 'a revoked key after the valid signature' => [implode("\n", [$valid(self::TEST_FINGERPRINT, self::TEST_FINGERPRINT), '[GNUPG:] REVKEYSIG 9D1ECF11741DC328 Vortex Test Signing']), FALSE];
    yield 'a signature by an expired key' => [implode("\n", ['[GNUPG:] NEWSIG', '[GNUPG:] EXPKEYSIG 9D1ECF11741DC328 Vortex Test Signing', $valid(self::TEST_FINGERPRINT, self::TEST_FINGERPRINT)]), TRUE];
    yield 'a signed message with its own data instead of a detached signature' => [implode("\n", ['[GNUPG:] NEWSIG', '[GNUPG:] PLAINTEXT 62 1765584000 SHA256SUMS', '[GNUPG:] PLAINTEXT_LENGTH 166', '[GNUPG:] GOODSIG 9D1ECF11741DC328 Vortex Test Signing', $valid(self::TEST_FINGERPRINT, self::TEST_FINGERPRINT)]), FALSE];
    yield 'signed data after the valid signature' => [implode("\n", [$valid(self::TEST_FINGERPRINT, self::TEST_FINGERPRINT), '[GNUPG:] PLAINTEXT 62 1765584000 SHA256SUMS']), FALSE];
  }

  #[DataProvider('dataProviderVerifyChecksumsFails')]
  public function testVerifyChecksumsFails(string $sums, string $expected): void {
    File::dump($this->release . '/SHA256SUMS', $sums);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected);

    verify_checksums($this->release);
  }

  public static function dataProviderVerifyChecksumsFails(): \Iterator {
    $sha256 = str_repeat('a', 64);

    yield 'no lines' => ['', 'SHA256SUMS holds a line that is not a checksum of a file in the directory: "".'];
    yield 'a blank line between lines' => [self::INSTALLER_SHA256 . "  installer.txt\n\n" . $sha256 . "  template.txt\n", 'SHA256SUMS holds a line that is not a checksum of a file in the directory: "".'];
    yield 'an uppercase checksum' => [strtoupper($sha256) . "  installer.txt\n", 'not a checksum of a file in the directory: "' . strtoupper($sha256) . '  installer.txt".'];
    yield 'a short checksum' => ["abc  installer.txt\n", 'not a checksum of a file in the directory: "abc  installer.txt".'];
    yield 'a path in a subdirectory' => [$sha256 . "  sub/installer.txt\n", 'not a checksum of a file in the directory: "' . $sha256 . '  sub/installer.txt".'];
    yield 'a path outside the directory' => [$sha256 . "  ../installer.txt\n", 'not a checksum of a file in the directory: "' . $sha256 . '  ../installer.txt".'];
    yield 'the parent directory' => [$sha256 . "  ..\n", 'not a checksum of a file in the directory: "' . $sha256 . '  ..".'];
    yield 'no separator' => [$sha256 . "installer.txt\n", 'not a checksum of a file in the directory: "' . $sha256 . 'installer.txt".'];
  }

  public function testVerifyChecksumsBinaryMode(): void {
    File::dump($this->release . '/SHA256SUMS', hash_file('sha256', $this->release . '/installer.txt') . " *installer.txt\n");

    $this->assertSame(['installer.txt'], verify_checksums($this->release));
  }

  public function testMain(): void {
    $output = $this->capture(fn() => $this->assertSame(0, main(['verify-release.php', $this->release], self::fixture('test-key.asc'), self::TEST_FINGERPRINT)));

    $this->assertStringContainsString('template.txt: OK', $output);
  }

  public function testMainFails(): void {
    $output = $this->capture(fn() => $this->assertSame(1, main(['verify-release.php'])));

    $this->assertSame('Error: Pass the directory that holds SHA256SUMS and SHA256SUMS.asc.' . "\n", $output);
  }

  public function testSigningKeyUrlNamesPinnedFingerprint(): void {
    $this->assertSame('https://keys.openpgp.org/vks/v1/by-fingerprint/' . self::installerConstant('SIGNING_KEY_FINGERPRINT'), self::installerConstant('SIGNING_KEY_URL'));
  }

  #[DataProvider('dataProviderDocumentationShowsPinnedFingerprint')]
  public function testDocumentationShowsPinnedFingerprint(string $file): void {
    // The pages show the fingerprint either compact, as the key commands take
    // it, or in 4-character groups, as 'gpg --fingerprint' prints it.
    $groups = str_split(self::installerConstant('SIGNING_KEY_FINGERPRINT'), 4);
    $pattern = '/' . implode(' {0,2}', $groups) . '/';

    $this->assertMatchesRegularExpression($pattern, File::read(self::$root . '/' . $file), sprintf('%s shows the fingerprint of the signing key.', $file));
  }

  public static function dataProviderDocumentationShowsPinnedFingerprint(): \Iterator {
    yield 'README' => ['README.md'];
    yield 'installation page' => ['.vortex/docs/content/installation.mdx'];
    yield 'release maintenance page' => ['.vortex/docs/content/contributing/maintenance/release.mdx'];
  }

  protected function capture(\Closure $callback): string {
    ob_start();

    try {
      $callback();
    }
    finally {
      $output = (string) ob_get_clean();
    }

    return $output;
  }

  protected static function fixture(string $name): string {
    return __DIR__ . '/Fixtures/verify-release/' . $name;
  }

  /**
   * Read a constant of the verifier.
   *
   * The coding standard removes a 'use const' line that Rector adds, so the
   * constants are read by name.
   */
  protected static function installerConstant(string $name): string {
    $value = constant('DrevOps\\VortexInstaller\\VerifyRelease\\' . $name);
    self::assertIsString($value);

    return $value;
  }

}
