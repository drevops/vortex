<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit;

use DrevOps\VortexInstaller\Downloader\ReleaseVerifier;
use DrevOps\VortexInstaller\Utils\File;
use Laravel\SerializableClosure\SerializableClosure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

use function DrevOps\VortexInstaller\VerifyRelease\main;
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
#[CoversClass(ReleaseVerifier::class)]
class VerifyReleaseTest extends UnitTestCase {

  protected const string TEST_FINGERPRINT = '894A58BE4C491032FC2467479D1ECF11741DC328';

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
    $output = $this->capture(fn() => verify_release($this->release, new ReleaseVerifier(self::TEST_FINGERPRINT), self::fixture('test-key.asc')));

    $this->assertSame(implode("\n", ['SHA256SUMS is signed by the Vortex signing key ' . self::TEST_FINGERPRINT . '.', 'installer.txt: OK', 'template.txt: OK']) . "\n", $output);
  }

  #[DataProvider('dataProviderVerifyReleaseFails')]
  public function testVerifyReleaseFails(SerializableClosure $prepare, string $key, string $expected): void {
    self::cu($prepare)($this->release);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(str_replace('{release}', $this->release, $expected));

    $this->capture(fn() => verify_release($this->release, new ReleaseVerifier(self::TEST_FINGERPRINT), self::fixture($key)));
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

    verify_release($this->release, new ReleaseVerifier(self::TEST_FINGERPRINT), self::$tmp . '/key.asc');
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
      verify_release($this->release, new ReleaseVerifier(self::TEST_FINGERPRINT), self::$tmp . '/invalid.asc');
    }
    finally {
      $this->assertSame([], glob($this->release . '/.verify-release-*') ?: [], 'The fetched key and the keyring are removed.');
    }
  }

  #[DataProvider('dataProviderVerifyReleaseFailsWithoutDirectory')]
  public function testVerifyReleaseFailsWithoutDirectory(string $dir): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Pass the directory that holds SHA256SUMS and SHA256SUMS.asc.');

    verify_release(str_replace('{tmp}', self::$tmp, $dir), new ReleaseVerifier(self::TEST_FINGERPRINT), self::fixture('test-key.asc'));
  }

  public static function dataProviderVerifyReleaseFailsWithoutDirectory(): \Iterator {
    yield 'no directory' => [''];
    yield 'a missing directory' => ['{tmp}/missing'];
  }

  public function testMain(): void {
    $output = $this->capture(fn() => $this->assertSame(0, main(['verify-release.php', $this->release], new ReleaseVerifier(self::TEST_FINGERPRINT), self::fixture('test-key.asc'))));

    $this->assertStringContainsString('template.txt: OK', $output);
  }

  public function testMainFails(): void {
    $output = $this->capture(fn() => $this->assertSame(1, main(['verify-release.php'])));

    $this->assertSame('Error: Pass the directory that holds SHA256SUMS and SHA256SUMS.asc.' . "\n", $output);
  }

  #[DataProvider('dataProviderDocumentationShowsPinnedFingerprint')]
  public function testDocumentationShowsPinnedFingerprint(string $file): void {
    // The pages show the fingerprint either compact, as the key commands take
    // it, or in 4-character groups, as 'gpg --fingerprint' prints it.
    $groups = str_split(ReleaseVerifier::SIGNING_KEY_FINGERPRINT, 4);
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

}
