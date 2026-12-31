<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Downloader;

use DrevOps\VortexInstaller\Utils\File;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Download the signed template package of a Vortex release and verify it.
 */
class TemplatePackage {

  /**
   * The repository whose releases the Vortex signing key signs.
   */
  const REPO_URL = 'https://github.com/drevops/vortex';

  /**
   * The name of the package.
   *
   * It holds the version, so the signed checksums of another release never
   * match it.
   */
  const FILE_TEMPLATE = 'vortex-template-%s.tar.gz';

  const URL_TEMPLATE = self::REPO_URL . '/releases/download/%s/%s';

  const KEY_FILE = 'signing-key.asc';

  /**
   * Constructs a new TemplatePackage instance.
   *
   * @param \DrevOps\VortexInstaller\Downloader\Downloader $fileDownloader
   *   The file downloader.
   * @param \DrevOps\VortexInstaller\Downloader\ReleaseVerifier $verifier
   *   The verifier of the checksums and their signature.
   * @param \Symfony\Component\Process\ExecutableFinder $executableFinder
   *   The finder of the GnuPG commands.
   */
  public function __construct(
    protected Downloader $fileDownloader = new Downloader(),
    protected ReleaseVerifier $verifier = new ReleaseVerifier(),
    protected ExecutableFinder $executableFinder = new ExecutableFinder(),
  ) {
  }

  /**
   * Check whether the releases of a repository carry a signed package.
   *
   * @param string $repo_url
   *   The repository URL (without .git extension).
   */
  public static function isPublishedBy(string $repo_url): bool {
    return rtrim(strtolower($repo_url), '/') === self::REPO_URL;
  }

  /**
   * Check whether the commands that check the signature are available.
   */
  public function hasGnuPg(): bool {
    return $this->executableFinder->find('gpg') !== NULL && $this->executableFinder->find('gpgv') !== NULL;
  }

  /**
   * Download the package of a release and verify it.
   *
   * Without GnuPG, the package is verified against its checksum only.
   *
   * @param string $version
   *   The release tag.
   *
   * @return string|null
   *   Path to the package inside a temporary directory of its own, or NULL
   *   when the release has no package.
   *
   * @throws \DrevOps\VortexInstaller\Downloader\TemplateVerificationException
   *   When the package fails a check, or a file it needs is missing.
   * @throws \RuntimeException
   *   When a file can't be downloaded.
   */
  public function fetch(string $version): ?string {
    $dir = File::tmpdir(prefix: 'vortex_package_');
    $package = NULL;

    try {
      $package = $this->fetchInto($dir, $version);
    }
    finally {
      if ($package === NULL) {
        File::remove($dir);
      }
    }

    return $package;
  }

  /**
   * Download the package of a release into a directory and verify it.
   */
  protected function fetchInto(string $dir, string $version): ?string {
    if (!$this->downloadAsset($dir, $version, ReleaseVerifier::CHECKSUMS_FILE)) {
      return NULL;
    }

    $file = sprintf(self::FILE_TEMPLATE, $version);
    $checksum = $this->check($version, fn(): ?string => $this->verifier->readChecksums($dir)[$file] ?? NULL);

    if ($checksum === NULL) {
      return NULL;
    }

    if ($this->hasGnuPg()) {
      $this->requireAsset($dir, $version, ReleaseVerifier::SIGNATURE_FILE);
      $this->fileDownloader->download($this->verifier->getKeyUrl(), $dir . '/' . self::KEY_FILE);
      $this->check($version, fn() => $this->verifier->verifySignature($dir, $dir . '/' . self::KEY_FILE));
    }

    $this->requireAsset($dir, $version, $file);
    $this->check($version, fn() => $this->verifier->verifyChecksum($dir, $file, $checksum));

    return $dir . '/' . $file;
  }

  /**
   * Download a file that a release with a package must have.
   *
   * @throws \DrevOps\VortexInstaller\Downloader\TemplateVerificationException
   *   When the release does not have the file.
   */
  protected function requireAsset(string $dir, string $version, string $file): void {
    if (!$this->downloadAsset($dir, $version, $file)) {
      throw new TemplateVerificationException(sprintf('Release "%s" lists a template package but has no "%s". Nothing was installed.', $version, $file));
    }
  }

  /**
   * Download a file of a release.
   *
   * @return bool
   *   TRUE when the file was downloaded, FALSE when the release does not have
   *   it.
   *
   * @throws \RuntimeException
   *   When the download fails for any other reason.
   */
  protected function downloadAsset(string $dir, string $version, string $file): bool {
    try {
      $this->fileDownloader->download(sprintf(self::URL_TEMPLATE, rawurlencode($version), rawurlencode($file)), $dir . '/' . $file);
    }
    catch (\RuntimeException $runtime_exception) {
      if ($runtime_exception->getCode() === 404) {
        return FALSE;
      }

      throw $runtime_exception;
    }

    return TRUE;
  }

  /**
   * Run a check and report its failure as a failed verification.
   *
   * @throws \DrevOps\VortexInstaller\Downloader\TemplateVerificationException
   *   When the check fails.
   */
  protected function check(string $version, \Closure $check): mixed {
    try {
      return $check();
    }
    catch (\RuntimeException $runtime_exception) {
      throw new TemplateVerificationException(sprintf('The template package of release "%s" failed verification: %s Nothing was installed.', $version, $runtime_exception->getMessage()), 0, $runtime_exception);
    }
  }

}
