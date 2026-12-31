<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Downloader;

use DrevOps\VortexInstaller\Downloader\Downloader;
use DrevOps\VortexInstaller\Downloader\ReleaseVerifier;
use DrevOps\VortexInstaller\Downloader\TemplatePackage;
use DrevOps\VortexInstaller\Downloader\TemplateVerificationException;
use DrevOps\VortexInstaller\Tests\Unit\UnitTestCase;
use DrevOps\VortexInstaller\Utils\File;
use Laravel\SerializableClosure\SerializableClosure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Tests for the signed template package.
 *
 * The fixtures hold a release directory signed by a throwaway key.
 */
#[CoversClass(TemplatePackage::class)]
#[CoversClass(ReleaseVerifier::class)]
class TemplatePackageTest extends UnitTestCase {

  protected const string TEST_FINGERPRINT = 'BDB7A2FBB5478B63875A3144F7045992903D33E1';

  protected const string VERSION = '1.43.0';

  protected const string PACKAGE = 'vortex-template-1.43.0.tar.gz';

  protected string $release;

  /**
   * URLs requested from the stubbed downloader.
   *
   * @var array<int, string>
   */
  protected array $requested = [];

  /**
   * Directories the stubbed downloader wrote to.
   *
   * @var array<int, string>
   */
  protected array $dirs = [];

  protected function setUp(): void {
    parent::setUp();

    File::mkdir(self::$tmp . '/gnupg', 0700);
    self::envSet('GNUPGHOME', self::$tmp . '/gnupg');

    $this->release = self::$tmp . '/release';
    File::copy(self::fixture('release'), $this->release);
  }

  #[DataProvider('dataProviderFetch')]
  public function testFetch(bool $has_gnupg, array $expected_files): void {
    $package = $this->package($has_gnupg);
    $path = $package->fetch(self::VERSION);

    $this->assertIsString($path);
    $this->assertSame(self::PACKAGE, basename($path));
    $this->assertFileEquals($this->release . '/' . self::PACKAGE, $path);
    $this->assertSame($has_gnupg, $package->hasGnuPg());
    $this->assertSame($expected_files, $this->requested);

    File::remove(dirname($path));
  }

  public static function dataProviderFetch(): \Iterator {
    $base = 'https://github.com/drevops/vortex/releases/download/1.43.0/';
    $key = 'https://keys.openpgp.org/vks/v1/by-fingerprint/' . self::TEST_FINGERPRINT;

    yield 'with GnuPG' => [TRUE, [$base . 'SHA256SUMS', $base . 'SHA256SUMS.asc', $key, $base . self::PACKAGE]];
    yield 'without GnuPG' => [FALSE, [$base . 'SHA256SUMS', $base . self::PACKAGE]];
  }

  #[DataProvider('dataProviderHasGnuPg')]
  public function testHasGnuPg(array $available, bool $expected): void {
    $finder = $this->createStub(ExecutableFinder::class);
    $finder->method('find')->willReturnCallback(fn(string $name): ?string => in_array($name, $available, TRUE) ? '/usr/bin/' . $name : NULL);

    $this->assertSame($expected, (new TemplatePackage($this->createStub(Downloader::class), new ReleaseVerifier(), $finder))->hasGnuPg());
  }

  public static function dataProviderHasGnuPg(): \Iterator {
    yield 'both commands' => [['gpg', 'gpgv'], TRUE];
    yield 'gpg only' => [['gpg'], FALSE];
    yield 'gpgv only' => [['gpgv'], FALSE];
    yield 'neither command' => [[], FALSE];
  }

  #[DataProvider('dataProviderFetchWithoutPackage')]
  public function testFetchWithoutPackage(SerializableClosure $prepare): void {
    self::cu($prepare)($this->release);

    $this->assertNull($this->package(TRUE)->fetch(self::VERSION));
    $this->assertDownloadsRemoved();
  }

  public static function dataProviderFetchWithoutPackage(): \Iterator {
    yield 'no SHA256SUMS' => [self::cw(fn(string $dir) => File::remove($dir . '/SHA256SUMS'))];
    yield 'SHA256SUMS lists the installer only' => [self::cw(fn(string $dir) => File::dump($dir . '/SHA256SUMS', str_repeat('a', 64) . "  installer.php\n"))];
    yield 'SHA256SUMS lists the package of another release' => [self::cw(fn(string $dir) => File::dump($dir . '/SHA256SUMS', str_repeat('a', 64) . "  vortex-template-1.42.0.tar.gz\n"))];
  }

  #[DataProvider('dataProviderFetchFails')]
  public function testFetchFails(bool $has_gnupg, SerializableClosure $prepare, string $expected): void {
    self::cu($prepare)($this->release);

    try {
      $this->package($has_gnupg)->fetch(self::VERSION);
      $this->fail('The verification did not fail.');
    }
    catch (TemplateVerificationException $verification_exception) {
      $this->assertStringContainsString($expected, $verification_exception->getMessage());
    }

    $this->assertDownloadsRemoved();
  }

  public static function dataProviderFetchFails(): \Iterator {
    $change_package = self::cw(fn(string $dir) => File::append($dir . '/' . self::PACKAGE, 'changed'));
    $change_both = self::cw(function (string $dir): void {
      File::append($dir . '/' . self::PACKAGE, 'changed');
      File::dump($dir . '/SHA256SUMS', hash_file('sha256', $dir . '/' . self::PACKAGE) . '  ' . self::PACKAGE . "\n");
    });

    yield 'a changed package' => [TRUE, $change_package, self::PACKAGE . ' does not match its checksum in SHA256SUMS. Nothing was installed.'];
    yield 'a changed package, without GnuPG' => [FALSE, $change_package, self::PACKAGE . ' does not match its checksum in SHA256SUMS. Nothing was installed.'];
    yield 'a changed package and checksum' => [TRUE, $change_both, 'SHA256SUMS is not signed by the Vortex signing key ' . self::TEST_FINGERPRINT];
    yield 'a signature by another key' => [TRUE, self::cw(fn(string $dir): bool => File::copy(__DIR__ . '/../Fixtures/verify-release/other-key-signature.asc', $dir . '/SHA256SUMS.asc')), 'is not signed by the Vortex signing key'];
    yield 'a missing signature' => [TRUE, self::cw(fn(string $dir) => File::remove($dir . '/SHA256SUMS.asc')), 'Release "1.43.0" lists a template package but has no "SHA256SUMS.asc".'];
    yield 'a missing package' => [TRUE, self::cw(fn(string $dir) => File::remove($dir . '/' . self::PACKAGE)), 'Release "1.43.0" lists a template package but has no "' . self::PACKAGE . '".'];
    yield 'a malformed SHA256SUMS' => [TRUE, self::cw(fn(string $dir) => File::dump($dir . '/SHA256SUMS', "<html>\n")), 'SHA256SUMS holds a line that is not a checksum'];
  }

  #[DataProvider('dataProviderFetchDownloadError')]
  public function testFetchDownloadError(string $failing_url): void {
    try {
      $this->package(TRUE, $failing_url)->fetch(self::VERSION);
      $this->fail('The download did not fail.');
    }
    catch (\RuntimeException $runtime_exception) {
      $this->assertNotInstanceOf(TemplateVerificationException::class, $runtime_exception);
      $this->assertSame('Network error.', $runtime_exception->getMessage());
    }

    $this->assertDownloadsRemoved();
  }

  public static function dataProviderFetchDownloadError(): \Iterator {
    yield 'checksums' => ['/SHA256SUMS'];
    yield 'signing key' => ['/by-fingerprint/' . self::TEST_FINGERPRINT];
    yield 'package' => ['/' . self::PACKAGE];
  }

  #[DataProvider('dataProviderIsPublishedBy')]
  public function testIsPublishedBy(string $repo_url, bool $expected): void {
    $this->assertSame($expected, TemplatePackage::isPublishedBy($repo_url));
  }

  public static function dataProviderIsPublishedBy(): \Iterator {
    yield 'the Vortex repository' => ['https://github.com/drevops/vortex', TRUE];
    yield 'another case' => ['https://github.com/DrevOps/Vortex', TRUE];
    yield 'a trailing slash' => ['https://github.com/drevops/vortex/', TRUE];
    yield 'a fork' => ['https://github.com/acme/vortex', FALSE];
    yield 'a longer name' => ['https://github.com/drevops/vortex-tooling', FALSE];
    yield 'another host' => ['https://gitlab.example.com/drevops/vortex', FALSE];
  }

  protected function package(bool $has_gnupg, ?string $failing_url = NULL): TemplatePackage {
    $downloader = $this->createStub(Downloader::class);
    $downloader->method('download')->willReturnCallback(function (string $url, string $destination) use ($failing_url): void {
      $this->requested[] = $url;
      $this->dirs[] = dirname($destination);

      if ($failing_url !== NULL && str_ends_with($url, $failing_url)) {
        throw new \RuntimeException('Network error.');
      }

      $source = str_starts_with($url, 'https://keys.openpgp.org/') ? self::fixture('test-key.asc') : $this->release . '/' . basename($url);

      if (!File::exists($source)) {
        throw new \RuntimeException('Not found.', 404);
      }

      File::copy($source, $destination);
    });

    $finder = $this->createStub(ExecutableFinder::class);
    $finder->method('find')->willReturnCallback(fn(string $name): ?string => $has_gnupg ? '/usr/bin/' . $name : NULL);

    return new TemplatePackage($downloader, new ReleaseVerifier(self::TEST_FINGERPRINT), $finder);
  }

  protected function assertDownloadsRemoved(): void {
    $this->assertNotEmpty($this->dirs);

    foreach ($this->dirs as $dir) {
      $this->assertDirectoryDoesNotExist($dir);
    }
  }

  protected static function fixture(string $name): string {
    return __DIR__ . '/../Fixtures/template-package/' . $name;
  }

}
