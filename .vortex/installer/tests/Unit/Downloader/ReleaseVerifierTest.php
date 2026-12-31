<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Downloader;

use DrevOps\VortexInstaller\Downloader\ReleaseVerifier;
use DrevOps\VortexInstaller\Tests\Unit\UnitTestCase;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the parts of the verifier that need no GnuPG.
 *
 * 'VerifyReleaseTest' and 'TemplatePackageTest' check real signatures.
 */
#[CoversClass(ReleaseVerifier::class)]
class ReleaseVerifierTest extends UnitTestCase {

  protected const string TEST_FINGERPRINT = '894A58BE4C491032FC2467479D1ECF11741DC328';

  protected const string OTHER_FINGERPRINT = 'AB5F56126BB3BD0A882203B0D03CF9D3EBB68D5B';

  protected const string INSTALLER_SHA256 = '4fbdabc7f80f7ec655798b8b588b9e8fd120ec3a139ef82ee7f6cd384d11f296';

  #[DataProvider('dataProviderIsSigned')]
  public function testIsSigned(string $status, bool $expected): void {
    $this->assertSame($expected, (new ReleaseVerifier(self::TEST_FINGERPRINT))->isSigned($status));
  }

  public static function dataProviderIsSigned(): \Iterator {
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

  #[DataProvider('dataProviderReadChecksumsFails')]
  public function testReadChecksumsFails(string $sums, string $expected): void {
    File::dump(self::$tmp . '/SHA256SUMS', $sums);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected);

    (new ReleaseVerifier())->readChecksums(self::$tmp);
  }

  public static function dataProviderReadChecksumsFails(): \Iterator {
    $sha256 = str_repeat('a', 64);

    yield 'a file listed twice' => [$sha256 . "  installer.txt\n" . self::INSTALLER_SHA256 . " *installer.txt\n", 'SHA256SUMS lists installer.txt more than once.'];
    yield 'no lines' => ['', 'SHA256SUMS holds a line that is not a checksum of a file in the directory: "".'];
    yield 'a blank line between lines' => [self::INSTALLER_SHA256 . "  installer.txt\n\n" . $sha256 . "  template.txt\n", 'SHA256SUMS holds a line that is not a checksum of a file in the directory: "".'];
    yield 'an uppercase checksum' => [strtoupper($sha256) . "  installer.txt\n", 'not a checksum of a file in the directory: "' . strtoupper($sha256) . '  installer.txt".'];
    yield 'a short checksum' => ["abc  installer.txt\n", 'not a checksum of a file in the directory: "abc  installer.txt".'];
    yield 'a path in a subdirectory' => [$sha256 . "  sub/installer.txt\n", 'not a checksum of a file in the directory: "' . $sha256 . '  sub/installer.txt".'];
    yield 'a path outside the directory' => [$sha256 . "  ../installer.txt\n", 'not a checksum of a file in the directory: "' . $sha256 . '  ../installer.txt".'];
    yield 'the parent directory' => [$sha256 . "  ..\n", 'not a checksum of a file in the directory: "' . $sha256 . '  ..".'];
    yield 'no separator' => [$sha256 . "installer.txt\n", 'not a checksum of a file in the directory: "' . $sha256 . 'installer.txt".'];
  }

  public function testReadChecksumsBinaryMode(): void {
    File::dump(self::$tmp . '/SHA256SUMS', self::INSTALLER_SHA256 . " *installer.txt\n");

    $this->assertSame(['installer.txt' => self::INSTALLER_SHA256], (new ReleaseVerifier())->readChecksums(self::$tmp));
  }

  public function testKeyUrlNamesPinnedFingerprint(): void {
    $verifier = new ReleaseVerifier();

    $this->assertSame(ReleaseVerifier::SIGNING_KEY_FINGERPRINT, $verifier->getFingerprint());
    $this->assertSame('https://keys.openpgp.org/vks/v1/by-fingerprint/' . ReleaseVerifier::SIGNING_KEY_FINGERPRINT, $verifier->getKeyUrl());
  }

}
