<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Downloader;

use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\Git;
use DrevOps\VortexInstaller\Utils\Version;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;

/**
 * Download files from a local or remote Git repository using archive.
 */
class RepositoryDownloader implements RepositoryDownloaderInterface {

  const REF_HEAD = 'HEAD';

  const REF_STABLE = 'stable';

  const DEFAULT_REPO = 'https://github.com/drevops/vortex.git';

  const ARCHIVE_URL_TEMPLATE = '%s/archive/%s.tar.gz';

  /**
   * The URL of the template archive attached to a release.
   */
  const RELEASE_ARCHIVE_URL_TEMPLATE = '%1$s/releases/download/%2$s/vortex-%2$s.tar.gz';

  /**
   * The SHA-256 checksum of the template archive of this installer's release.
   *
   * The release build replaces the placeholder through 'box.json'.
   */
  const TEMPLATE_SHA256 = '@vortex-installer-template-sha256@';

  /**
   * The checksum that a custom repository, reference or path is verified with.
   */
  const ENV_TEMPLATE_SHA256 = 'VORTEX_INSTALLER_TEMPLATE_SHA256';

  /**
   * A URL or path that replaces the download location of the release archive.
   *
   * The archive is still verified against TEMPLATE_SHA256, so the release
   * workflow can check a stamped installer before the release is published.
   */
  const ENV_TEMPLATE_ARCHIVE = 'VORTEX_INSTALLER_TEMPLATE_ARCHIVE';

  /**
   * The result of the last download that was verified.
   */
  protected ?TemplateVerification $verification = NULL;

  /**
   * Constructs a new RepositoryDownloader instance.
   *
   * @param \GuzzleHttp\ClientInterface|null $httpClient
   *   Optional HTTP client for API calls (e.g., discovering releases).
   *   If not provided, a default Guzzle client will be created.
   * @param \DrevOps\VortexInstaller\Downloader\ArchiverInterface|null $archiver
   *   Optional Archiver instance. If not provided, a default Archiver will be
   *   created.
   * @param \DrevOps\VortexInstaller\Utils\Git|null $git
   *   Optional Git instance. If not provided, will be created when needed for
   *   local repository operations.
   * @param \DrevOps\VortexInstaller\Downloader\Downloader|null $fileDownloader
   *   Optional Downloader instance for downloading archive files.
   *   If not provided, a default Downloader will be created.
   * @param string|null $releaseVersion
   *   The version of the installer release, or NULL for a development build.
   * @param string|null $releaseSha256
   *   The SHA-256 checksum of the template archive of that release. A value
   *   that isn't a checksum marks a development build.
   */
  public function __construct(
    protected ?ClientInterface $httpClient = new Client(Downloader::CLIENT_OPTIONS),
    protected ?ArchiverInterface $archiver = new Archiver(),
    protected ?Git $git = NULL,
    protected ?Downloader $fileDownloader = new Downloader(),
    protected ?string $releaseVersion = NULL,
    protected ?string $releaseSha256 = NULL,
  ) {
  }

  public function download(Artifact $artifact, ?string $destination = NULL, ?string $release_prefix = NULL, bool $verify = TRUE): string {
    if ($artifact->isRemote()) {
      $version = $this->downloadFromRemote($artifact, $destination, $release_prefix, $verify);
    }
    else {
      $version = $this->downloadFromLocal($artifact, $destination, $verify);
    }

    if (!File::isReadable($destination . '/composer.json')) {
      throw new \RuntimeException('The downloaded repository does not contain a composer.json file.');
    }

    return $version;
  }

  /**
   * Validate repository and reference exist.
   *
   * @param \DrevOps\VortexInstaller\Downloader\Artifact $artifact
   *   The artifact to validate.
   *
   * @throws \RuntimeException
   *   If validation fails.
   */
  public function validate(Artifact $artifact): void {
    if ($artifact->isRemote()) {
      $repo_url = $artifact->getRepoUrl();

      $this->validateRemoteRepositoryExists($repo_url);

      if ($artifact->getRef() !== self::REF_STABLE && $artifact->getRef() !== self::REF_HEAD) {
        $this->validateRemoteRefExists($repo_url, $artifact->getRef());
      }
    }
    else {
      $this->validateLocalRepositoryExists($artifact->getRepo());

      $actual_ref = $artifact->getRef() === self::REF_STABLE ? self::REF_HEAD : $artifact->getRef();
      if ($actual_ref !== self::REF_HEAD) {
        $this->validateLocalRefExists($artifact->getRepo(), $actual_ref);
      }
    }
  }

  /**
   * Get the result of the last download that was verified.
   *
   * @return \DrevOps\VortexInstaller\Downloader\TemplateVerification|null
   *   The result, or NULL when no download was verified.
   */
  public function getVerification(): ?TemplateVerification {
    return $this->verification;
  }

  protected function downloadFromRemote(Artifact $artifact, ?string $destination, ?string $release_prefix = NULL, bool $verify = TRUE): string {
    if ($destination === NULL) {
      throw new \InvalidArgumentException('Destination cannot be null for remote downloads.');
    }

    if ($verify && $this->isOwnRelease($artifact)) {
      $version = (string) $this->releaseVersion;
      $archive_path = $this->downloadReleaseArchive($artifact->getRepoUrl(), $version);
      $this->verifyArchive($archive_path, (string) $this->releaseSha256, sprintf('installer release %s', $version));
      $this->extractArchive($archive_path, $destination, TRUE);

      return $version;
    }

    $repo_url = $artifact->getRepoUrl();

    $this->validateRemoteRepositoryExists($repo_url);

    $version = $artifact->getRef();
    if ($artifact->getRef() === self::REF_STABLE) {
      $ref = $this->discoverLatestReleaseRemote($repo_url, $release_prefix);

      if ($ref === NULL && $release_prefix !== NULL) {
        // No tagged release exists yet for this major (for example, an
        // unreleased newer major). Fall back to the major development branch
        // (for example "2.x") so the line is still installable.
        $ref = rtrim($release_prefix, '.') . '.x';
        $this->validateRemoteRefExists($repo_url, $ref);
      }

      if ($ref === NULL) {
        throw new \RuntimeException(sprintf('Unable to discover the latest release for "%s".', $repo_url));
      }

      $version = $ref;
    }
    elseif ($artifact->getRef() === self::REF_HEAD) {
      $ref = $artifact->getRef();
      $version = 'develop';
    }
    else {
      $ref = $artifact->getRef();
      $this->validateRemoteRefExists($repo_url, $ref);
    }

    $expected_sha256 = $verify ? self::envSha256() : NULL;
    $archive_path = NULL;

    // GitHub generates the archive of a reference on request and has changed
    // its compression before, so only a release asset has fixed bytes.
    if ($expected_sha256 !== NULL && $ref !== self::REF_HEAD && $this->releaseArchiveExists($repo_url, $ref)) {
      $archive_path = $this->downloadArchive(sprintf(self::RELEASE_ARCHIVE_URL_TEMPLATE, $repo_url, $ref));
    }

    $archive_path ??= $this->downloadArchive(sprintf(self::ARCHIVE_URL_TEMPLATE, $repo_url, $ref));

    if ($verify) {
      $this->verifyArchive($archive_path, $expected_sha256, self::ENV_TEMPLATE_SHA256, $this->unverifiedReason($artifact));
    }

    $this->extractArchive($archive_path, $destination, TRUE);

    return $version;
  }

  protected function downloadFromLocal(Artifact $artifact, ?string $destination, bool $verify = TRUE): string {
    if ($destination === NULL) {
      throw new \InvalidArgumentException('Destination cannot be null for local downloads.');
    }

    $this->validateLocalRepositoryExists($artifact->getRepo());

    $ref = $artifact->getRef() === self::REF_STABLE ? self::REF_HEAD : $artifact->getRef();
    $version = $ref;

    if ($ref === self::REF_HEAD) {
      if (!$this->git instanceof Git) {
        $this->git = new Git($artifact->getRepo());
      }
      $ref = $this->git->getLastShortCommitId();
      $version = 'develop';
    }
    else {
      $this->validateLocalRefExists($artifact->getRepo(), $ref);
    }

    $expected_sha256 = $verify ? self::envSha256() : NULL;
    $archive_path = $this->archiveFromLocal($artifact->getRepo(), $ref);

    if ($verify) {
      $this->verifyArchive($archive_path, $expected_sha256, self::ENV_TEMPLATE_SHA256, $this->unverifiedReason($artifact));
    }

    $this->extractArchive($archive_path, $destination, FALSE);

    return $version;
  }

  /**
   * Check whether the artifact is the template of this installer's release.
   *
   * @param \DrevOps\VortexInstaller\Downloader\Artifact $artifact
   *   The artifact to check.
   *
   * @return bool
   *   TRUE for the default repository at "stable" or at the release version,
   *   when this installer is a release build.
   */
  protected function isOwnRelease(Artifact $artifact): bool {
    if (!self::isSha256($this->releaseSha256) || Version::major($this->releaseVersion) === NULL) {
      return FALSE;
    }

    if (!$artifact->isDefaultRepo()) {
      return FALSE;
    }

    return $artifact->isStable() || $artifact->getRef() === $this->releaseVersion;
  }

  /**
   * Download the template archive of a release.
   *
   * @param string $repo_url
   *   The repository URL (without .git extension).
   * @param string $version
   *   The release version.
   *
   * @return string
   *   Path to the archive inside a temporary directory of its own.
   */
  protected function downloadReleaseArchive(string $repo_url, string $version): string {
    $override = Env::get(self::ENV_TEMPLATE_ARCHIVE);

    if (!is_string($override) || $override === '') {
      return $this->downloadArchive(sprintf(self::RELEASE_ARCHIVE_URL_TEMPLATE, $repo_url, $version));
    }

    if (preg_match('~^https?://~i', $override)) {
      return $this->downloadArchive($override);
    }

    if (!File::isReadable($override)) {
      throw new \RuntimeException(sprintf('The template archive set in %s does not exist: "%s".', self::ENV_TEMPLATE_ARCHIVE, $override));
    }

    $temp_dir = File::tmpdir(prefix: 'vortex_archive_');
    $temp_file = $temp_dir . DIRECTORY_SEPARATOR . 'archive.tar.gz';
    File::copy($override, $temp_file);

    return $temp_file;
  }

  /**
   * Check whether a release of a GitHub repository has a template archive.
   *
   * @param string $repo_url
   *   The repository URL (without .git extension).
   * @param string $ref
   *   The git reference, which is a release only when it is a tag.
   *
   * @return bool
   *   TRUE when the release archive responds without an error.
   */
  protected function releaseArchiveExists(string $repo_url, string $ref): bool {
    if (!str_starts_with(strtolower($repo_url), 'https://github.com/')) {
      return FALSE;
    }

    $url = sprintf(self::RELEASE_ARCHIVE_URL_TEMPLATE, $repo_url, $ref);
    $options = ['headers' => self::requestHeaders($url), 'http_errors' => FALSE];

    try {
      $response = $this->httpClient->request('HEAD', $url, $options);
    }
    catch (RequestException) {
      return FALSE;
    }

    return $response->getStatusCode() < 400;
  }

  /**
   * Check a downloaded archive against its expected checksum.
   *
   * Runs before anything is extracted, so a mismatch leaves every directory
   * as it was.
   *
   * @param string $archive_path
   *   Path to the archive inside a temporary directory of its own.
   * @param string|null $expected_sha256
   *   The expected checksum, or NULL when none is known.
   * @param string $source
   *   What the expected checksum came from.
   * @param string $unverified_reason
   *   Why no checksum is known, reported when $expected_sha256 is NULL.
   *
   * @throws \RuntimeException
   *   When the archive does not match the checksum.
   */
  protected function verifyArchive(string $archive_path, ?string $expected_sha256, string $source, string $unverified_reason = ''): void {
    if ($expected_sha256 === NULL) {
      $this->verification = TemplateVerification::unverified($unverified_reason);

      return;
    }

    $actual_sha256 = (string) hash_file('sha256', $archive_path);

    if ($actual_sha256 !== $expected_sha256) {
      File::remove(dirname($archive_path));
      throw new \RuntimeException(sprintf('The template archive does not match the checksum of %s: expected %s, got %s. Nothing was installed.', $source, $expected_sha256, $actual_sha256));
    }

    $this->verification = TemplateVerification::verified($source);
  }

  /**
   * Validate and extract an archive, then remove its temporary directory.
   *
   * @param string $archive_path
   *   Path to the archive inside a temporary directory of its own.
   * @param string $destination
   *   The destination directory.
   * @param bool $strip_first_level
   *   Whether to strip the top-level directory of the archive.
   */
  protected function extractArchive(string $archive_path, string $destination, bool $strip_first_level): void {
    try {
      $this->archiver->validate($archive_path);
      $this->archiver->extract($archive_path, $destination, $strip_first_level);
    }
    finally {
      File::remove(dirname($archive_path));
    }
  }

  /**
   * Explain why a download has no checksum to be verified with.
   *
   * @param \DrevOps\VortexInstaller\Downloader\Artifact $artifact
   *   The downloaded artifact.
   *
   * @return string
   *   The reason, as a sentence fragment.
   */
  protected function unverifiedReason(Artifact $artifact): string {
    if ($artifact->isDefaultRepo() && $artifact->isStable()) {
      return 'this installer is a development build, so it has no checksum of a release';
    }

    return sprintf('no checksum is known for "%s" at "%s"', $artifact->getRepo(), $artifact->getRef());
  }

  /**
   * Read the checksum set in VORTEX_INSTALLER_TEMPLATE_SHA256.
   *
   * @return string|null
   *   The lowercase checksum, or NULL when the variable is empty.
   *
   * @throws \RuntimeException
   *   When the variable holds a value that isn't a SHA-256 checksum.
   */
  protected static function envSha256(): ?string {
    $value = Env::get(self::ENV_TEMPLATE_SHA256);

    if (!is_scalar($value) || trim((string) $value) === '') {
      return NULL;
    }

    $value = strtolower(trim((string) $value));

    if (!self::isSha256($value)) {
      throw new \RuntimeException(sprintf('%s must be a SHA-256 checksum of 64 hexadecimal characters.', self::ENV_TEMPLATE_SHA256));
    }

    return $value;
  }

  /**
   * Check whether a value is a lowercase SHA-256 checksum.
   */
  protected static function isSha256(?string $value): bool {
    return $value !== NULL && preg_match('/^[0-9a-f]{64}$/', $value) === 1;
  }

  protected function discoverLatestReleaseRemote(string $repo_url, ?string $release_prefix = NULL): ?string {
    $path = parse_url($repo_url, PHP_URL_PATH);
    if ($path === FALSE) {
      throw new \RuntimeException(sprintf('Invalid repository URL: "%s".', $repo_url));
    }

    $path = ltrim((string) $path, '/');

    $release_url = sprintf('https://api.github.com/repos/%s/releases', $path);

    $headers = self::requestHeaders($release_url, ['Accept' => 'application/vnd.github.v3+json']);

    try {
      $response = $this->httpClient->request('GET', $release_url, ['headers' => $headers]);
      $release_contents = $response->getBody()->getContents();
    }
    catch (RequestException $e) {
      throw new \RuntimeException(sprintf('Unable to download release information from "%s": %s.', $release_url, $e->getMessage()), $e->getCode(), $e);
    }

    if ($release_contents === '' || $release_contents === '0') {
      $message = sprintf('Unable to download release information from "%s"%s.', $release_url, isset($headers['Authorization']) ? ' (GitHub token was used)' : '');
      throw new \RuntimeException($message);
    }

    $records = json_decode($release_contents, TRUE);

    foreach ($records as $record) {
      $tag_name = is_scalar($record['tag_name']) ? (string) $record['tag_name'] : '';
      $is_draft = $record['draft'] ?? FALSE;

      if (!$is_draft && (!$release_prefix || str_starts_with($tag_name, $release_prefix))) {
        return $tag_name;
      }
    }

    return NULL;
  }

  /**
   * Download archive from URL to a temporary file.
   *
   * @param string $url
   *   The URL to download from.
   *
   * @return string
   *   Path to the downloaded temporary file.
   *
   * @throws \RuntimeException
   *   If download fails.
   */
  protected function downloadArchive(string $url): string {
    $temp_dir = File::tmpdir(prefix: 'vortex_archive_');
    $temp_file = $temp_dir . DIRECTORY_SEPARATOR . 'archive.tar.gz';

    try {
      $this->fileDownloader->download($url, $temp_file, self::requestHeaders($url));
    }
    catch (\RuntimeException $e) {
      File::remove($temp_dir);
      throw new \RuntimeException(sprintf('Unable to download archive from "%s": %s.', $url, $e->getMessage()), $e->getCode(), $e);
    }

    return $temp_file;
  }

  /**
   * Create archive from local Git repository.
   *
   * @param string $repo
   *   Path to the local repository.
   * @param string $ref
   *   Git reference to archive.
   *
   * @return string
   *   Path to the created temporary archive file.
   *
   * @throws \RuntimeException
   *   If archive creation fails.
   */
  protected function archiveFromLocal(string $repo, string $ref): string {
    if (!$this->git instanceof Git) {
      $this->git = new Git($repo);
    }

    $temp_dir = File::tmpdir(prefix: 'vortex_local_archive_');
    $temp_file = $temp_dir . DIRECTORY_SEPARATOR . 'archive.tar';

    try {
      $this->git->run('archive', '--format=tar', $ref, '-o', $temp_file);

      if (!File::exists($temp_file) || File::size($temp_file) === 0) {
        throw new \RuntimeException('Archive creation produced empty file.');
      }
    }
    catch (\Exception $e) {
      File::remove($temp_dir);
      throw new \RuntimeException(sprintf('Unable to create archive from local repository "%s": %s.', $repo, $e->getMessage()), $e->getCode(), $e);
    }

    return $temp_file;
  }

  /**
   * Validate that a remote repository exists and is accessible.
   *
   * @param string $repo_url
   *   The repository URL (without .git extension).
   *
   * @throws \RuntimeException
   *   If the repository is not accessible.
   */
  protected function validateRemoteRepositoryExists(string $repo_url): void {
    $options = ['headers' => self::requestHeaders($repo_url), 'http_errors' => FALSE];

    try {
      $response = $this->httpClient->request('HEAD', $repo_url, $options);
      $status_code = $response->getStatusCode();

      if ($status_code >= 400) {
        throw new \RuntimeException(sprintf('Repository not found or not accessible: "%s" (HTTP %d).', $repo_url, $status_code));
      }
    }
    catch (RequestException $e) {
      throw new \RuntimeException(sprintf('Unable to access repository "%s": %s.', $repo_url, $e->getMessage()), $e->getCode(), $e);
    }
  }

  /**
   * Validate that a reference exists in a remote repository.
   *
   * @param string $repo_url
   *   The repository URL (without .git extension).
   * @param string $ref
   *   The git reference to validate.
   *
   * @throws \RuntimeException
   *   If the reference does not exist.
   */
  protected function validateRemoteRefExists(string $repo_url, string $ref): void {
    $archive_url = sprintf(self::ARCHIVE_URL_TEMPLATE, $repo_url, $ref);
    $options = ['headers' => self::requestHeaders($archive_url), 'http_errors' => FALSE];

    try {
      $response = $this->httpClient->request('HEAD', $archive_url, $options);
      $status_code = $response->getStatusCode();

      if ($status_code === 404) {
        throw new \RuntimeException(sprintf('Reference "%s" not found in repository "%s".', $ref, $repo_url));
      }

      if ($status_code >= 400) {
        throw new \RuntimeException(sprintf('Unable to verify reference "%s" in repository "%s" (HTTP %d).', $ref, $repo_url, $status_code));
      }
    }
    catch (RequestException $e) {
      throw new \RuntimeException(sprintf('Unable to verify reference "%s" in repository "%s": %s.', $ref, $repo_url, $e->getMessage()), $e->getCode(), $e);
    }
  }

  /**
   * Validate that a local repository exists and is a valid git repository.
   *
   * @param string $repo
   *   The local repository path.
   *
   * @throws \RuntimeException
   *   If the repository does not exist or is not a valid git repository.
   */
  protected function validateLocalRepositoryExists(string $repo): void {
    if (!File::isDir($repo)) {
      throw new \RuntimeException(sprintf('Local repository path does not exist: "%s".', $repo));
    }

    if (!File::isDir($repo . '/.git')) {
      throw new \RuntimeException(sprintf('Path is not a git repository: "%s".', $repo));
    }
  }

  /**
   * Validate that a reference exists in a local repository.
   *
   * @param string $repo
   *   The local repository path.
   * @param string $ref
   *   The git reference to validate.
   *
   * @throws \RuntimeException
   *   If the reference does not exist.
   */
  protected function validateLocalRefExists(string $repo, string $ref): void {
    $repo_path = File::realpath($repo);

    if (!$this->git instanceof Git || $this->git->getRepositoryPath() !== $repo_path) {
      $this->git = new Git($repo);
    }

    try {
      $this->git->run('rev-parse', '--verify', $ref);
    }
    catch (\Exception $e) {
      throw new \RuntimeException(sprintf('Reference "%s" not found in local repository "%s".', $ref, $repo), $e->getCode(), $e);
    }
  }

  /**
   * Build the headers sent with a request to the repository host.
   *
   * @param string $url
   *   The destination the request is sent to.
   * @param array<string, string> $headers
   *   Additional headers to include.
   *
   * @return array<string, string>
   *   The headers, authorized when a token is available.
   */
  protected static function requestHeaders(string $url, array $headers = []): array {
    $headers['User-Agent'] = 'Vortex-Installer';

    // The repository URL is supplied by the caller and may be plain HTTP, so
    // the token is withheld rather than sent in the clear.
    if (!str_starts_with(strtolower($url), 'https://')) {
      return $headers;
    }

    $github_token = Env::get('GITHUB_TOKEN');
    if ($github_token) {
      $headers['Authorization'] = sprintf('Bearer %s', $github_token);
    }

    return $headers;
  }

}
