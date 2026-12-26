<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Downloader;

use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\Git;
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

  /**
   * Hosts that receive the GITHUB_TOKEN as a bearer token.
   */
  const GITHUB_TOKEN_HOSTS = ['github.com', 'api.github.com', 'codeload.github.com'];

  /**
   * The command line option that allows an unverified template.
   */
  const BYPASS_OPTION = 'allow-unverified-template';

  /**
   * The environment variable that allows an unverified template.
   */
  const BYPASS_ENV = 'VORTEX_CUSTOMIZER_ALLOW_UNVERIFIED_TEMPLATE';

  /**
   * The result of the last download that was verified.
   */
  protected ?TemplateVerification $verification = NULL;

  /**
   * The option or variable that allows an unverified template, if any.
   */
  protected ?string $bypass = NULL;

  /**
   * Constructs a new RepositoryDownloader instance.
   *
   * @param \GuzzleHttp\ClientInterface|null $httpClient
   *   Optional HTTP client for API calls (e.g., discovering releases).
   *   If not provided, a default Guzzle client will be created.
   * @param \DrevOps\VortexCustomizer\Downloader\ArchiverInterface|null $archiver
   *   Optional Archiver instance for testing. If not provided, a default
   *   Archiver will be created.
   * @param \DrevOps\VortexCustomizer\Utils\Git|null $git
   *   Optional Git instance for testing. If not provided, will be created
   *   when needed for local repository operations.
   * @param \DrevOps\VortexCustomizer\Downloader\Downloader|null $fileDownloader
   *   Optional Downloader instance for downloading archive files.
   *   If not provided, a default Downloader will be created.
   * @param \DrevOps\VortexCustomizer\Downloader\CommitFetcher|null $commitFetcher
   *   Optional CommitFetcher instance for fetching pinned commits.
   *   If not provided, a default CommitFetcher will be created.
   */
  public function __construct(
    protected ?ClientInterface $httpClient = new Client(['timeout' => 30, 'connect_timeout' => 10]),
    protected ?ArchiverInterface $archiver = new Archiver(),
    protected ?Git $git = NULL,
    protected ?Downloader $fileDownloader = new Downloader(),
    protected ?CommitFetcher $commitFetcher = new CommitFetcher(),
  ) {
  }

  /**
   * Allow a template that can't be verified.
   *
   * @param string|null $bypass
   *   The option or variable that allows it, reported to the user, or NULL to
   *   require verification.
   */
  public function allowUnverified(?string $bypass): static {
    $this->bypass = $bypass;

    return $this;
  }

  /**
   * Get the result of the last download that was verified.
   *
   * @return \DrevOps\VortexCustomizer\Downloader\TemplateVerification|null
   *   The result, or NULL when no download was verified.
   */
  public function getVerification(): ?TemplateVerification {
    return $this->verification;
  }

  public function download(Artifact $artifact, ?string $dst = NULL, ?string $release_prefix = NULL, bool $verify = TRUE): string {
    if ($artifact->isRemote()) {
      $version = $this->downloadFromRemote($artifact, $dst, $release_prefix, $verify);
    }
    else {
      $version = $this->downloadFromLocal($artifact, $dst, $verify);
    }

    if (!is_readable($dst . DIRECTORY_SEPARATOR . 'composer.json')) {
      throw new \RuntimeException('The downloaded repository does not contain a composer.json file.');
    }

    return $version;
  }

  /**
   * Validate repository and reference exist.
   *
   * @param \DrevOps\VortexCustomizer\Downloader\Artifact $artifact
   *   The artifact to validate.
   *
   * @throws \RuntimeException
   *   If validation fails.
   */
  public function validate(Artifact $artifact): void {
    // Determine if this is a remote or local repository.
    if ($artifact->isRemote()) {
      // Remote repository.
      $repo_url = $artifact->getRepoUrl();

      // Validate repository exists.
      $this->validateRemoteRepositoryExists($repo_url);

      // Validate ref exists (skip for special refs). The git fetch checks a
      // full commit ID, and hosts other than GitHub serve no archive at the
      // URL the reference check requests.
      if ($artifact->getRef() !== self::REF_STABLE && $artifact->getRef() !== self::REF_HEAD && !self::isCommitId($artifact->getRef())) {
        $this->validateRemoteRefExists($repo_url, $artifact->getRef());
      }
    }
    else {
      // Local repository.
      // Validate repository exists.
      $this->validateLocalRepositoryExists($artifact->getRepo());

      // Validate ref exists (skip for HEAD).
      $actual_ref = $artifact->getRef() === self::REF_STABLE ? self::REF_HEAD : $artifact->getRef();
      if ($actual_ref !== self::REF_HEAD) {
        $this->validateLocalRefExists($artifact->getRepo(), $actual_ref);
      }
    }
  }

  protected function downloadFromRemote(Artifact $artifact, ?string $destination, ?string $release_prefix = NULL, bool $verify = TRUE): string {
    if ($destination === NULL) {
      throw new \InvalidArgumentException('Destination cannot be null for remote downloads.');
    }
    $repo_url = $artifact->getRepoUrl();

    // Validate repository exists before proceeding.
    $this->validateRemoteRepositoryExists($repo_url);

    [$ref, $version, $release, $unpinned_reason] = $this->resolveRemoteRef($artifact, $release_prefix, $verify);

    if ($verify) {
      $commit = NULL;
      $anchor = NULL;

      if ($unpinned_reason === NULL) {
        [$commit, $anchor, $unpinned_reason] = $this->resolvePin($artifact, $ref, $release);
      }

      if ($commit !== NULL) {
        $archive_path = $this->commitFetcher->fetch($artifact->getRepo(), $commit);
        $this->verification = TemplateVerification::verified($commit, (string) $anchor);
        $this->extractArchive($archive_path, $destination, FALSE);

        return $version;
      }

      $this->allowUnpinned((string) $unpinned_reason);
    }

    $this->extractArchive($this->downloadArchive(sprintf('%s/archive/%s.tar.gz', $repo_url, $ref)), $destination, TRUE);

    return $version;
  }

  /**
   * Stop early on a remote template that nothing pins.
   *
   * Runs the checks of a verified download without fetching anything, so a
   * template that would stop the download stops the run before it asks any
   * question. A template that a bypass allows, or a local one, passes.
   *
   * @param \DrevOps\VortexCustomizer\Downloader\Artifact $artifact
   *   The artifact to check.
   * @param string|null $release_prefix
   *   When the reference is "stable", restrict release discovery to tags
   *   starting with this prefix.
   *
   * @throws \RuntimeException
   *   When nothing pins the template and no bypass allows it.
   */
  public function assertVerifiable(Artifact $artifact, ?string $release_prefix = NULL): void {
    if ($this->bypass !== NULL || !$artifact->isRemote()) {
      return;
    }

    $this->validateRemoteRepositoryExists($artifact->getRepoUrl());

    [$ref, , $release, $unpinned_reason] = $this->resolveRemoteRef($artifact, $release_prefix, TRUE);
    $unpinned_reason ??= $this->unpinnedReason($artifact, $ref, $release);

    if ($unpinned_reason !== NULL) {
      $this->allowUnpinned($unpinned_reason);
    }
  }

  /**
   * Resolve the git reference of a remote artifact.
   *
   * @param \DrevOps\VortexCustomizer\Downloader\Artifact $artifact
   *   The artifact being downloaded.
   * @param string|null $release_prefix
   *   When the reference is "stable", restrict release discovery to tags
   *   starting with this prefix.
   * @param bool $verify
   *   Whether the download is verified.
   *
   * @return array{0: string, 1: string, 2: array<string, mixed>|null, 3: string|null}
   *   The git reference, the version to report, the release record when
   *   release discovery found it, and the reason nothing pins the reference
   *   when that is known without the GitHub API.
   */
  protected function resolveRemoteRef(Artifact $artifact, ?string $release_prefix, bool $verify): array {
    $repo_url = $artifact->getRepoUrl();
    $version = $artifact->getRef();
    $release = NULL;
    $unpinned_reason = NULL;

    if ($artifact->getRef() === RepositoryDownloader::REF_STABLE) {
      $release = $this->discoverLatestReleaseRemote($repo_url, $release_prefix);
      $ref = isset($release['tag_name']) && is_string($release['tag_name']) ? $release['tag_name'] : NULL;

      if ($ref === NULL && $release_prefix !== NULL) {
        // No tagged release exists yet for this major (for example, an
        // unreleased newer major). Fall back to the major development branch
        // (for example "2.x") so the line is still installable.
        $ref = rtrim($release_prefix, '.') . '.x';
        $this->validateRemoteRefExists($repo_url, $ref);
        $unpinned_reason = sprintf('the %s line has no release yet, so the "%s" branch is installed and nothing pins its content', $ref, $ref);
      }

      if ($ref === NULL) {
        throw new \RuntimeException(sprintf('Unable to discover the latest release for "%s".', $repo_url));
      }

      $version = $ref;
    }
    elseif ($artifact->getRef() === RepositoryDownloader::REF_HEAD) {
      $ref = $artifact->getRef();
      $version = 'develop';
      $unpinned_reason = '"HEAD" is the tip of a branch, so nothing pins its content';
    }
    else {
      $ref = $artifact->getRef();

      // The git fetch checks a full commit ID, and hosts other than GitHub
      // serve no archive at the URL the reference check requests.
      if (!$verify || !self::isCommitId($ref)) {
        $this->validateRemoteRefExists($repo_url, $ref);
      }
    }

    return [$ref, $version, $release, $unpinned_reason];
  }

  protected function downloadFromLocal(Artifact $artifact, ?string $destination, bool $verify = TRUE): string {
    if ($destination === NULL) {
      throw new \InvalidArgumentException('Destination cannot be null for local downloads.');
    }

    // Validate local repository exists.
    $this->validateLocalRepositoryExists($artifact->getRepo());

    $ref = $artifact->getRef() === RepositoryDownloader::REF_STABLE ? RepositoryDownloader::REF_HEAD : $artifact->getRef();
    $version = $ref;

    if ($ref === RepositoryDownloader::REF_HEAD) {
      if (!$this->git instanceof Git) {
        $this->git = new Git($artifact->getRepo());
      }
      $ref = $this->git->getLastShortCommitId();
      $version = 'develop';
    }
    else {
      // Validate ref exists for non-HEAD refs.
      $this->validateLocalRefExists($artifact->getRepo(), $ref);
    }

    $this->extractArchive($this->archiveFromLocal($artifact->getRepo(), $ref), $destination, FALSE);

    if ($verify) {
      $this->verification = TemplateVerification::local($artifact->getRepo());
    }

    return $version;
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
   * Find the commit that pins the content of a remote reference.
   *
   * A full commit ID pins its own content. A tag pins its content only when
   * it belongs to an immutable GitHub release, because GitHub then locks the
   * tag to its commit.
   *
   * @param \DrevOps\VortexCustomizer\Downloader\Artifact $artifact
   *   The artifact being downloaded.
   * @param string $ref
   *   The resolved git reference.
   * @param array<string, mixed>|null $release
   *   The release record of the reference, when release discovery found it.
   *
   * @return array{0: string|null, 1: string|null, 2: string|null}
   *   The commit ID and what pinned it, or NULL for both and the reason
   *   nothing pins the reference.
   */
  protected function resolvePin(Artifact $artifact, string $ref, ?array $release): array {
    if (self::isCommitId($ref)) {
      return [strtolower($ref), 'the full commit ID in the URI', NULL];
    }

    $reason = $this->unpinnedReason($artifact, $ref, $release);

    if ($reason !== NULL) {
      return [NULL, NULL, $reason];
    }

    $commit = $this->commitFetcher->resolveTag($artifact->getRepo(), $ref);

    if ($commit === NULL) {
      throw new \RuntimeException(sprintf('The immutable release "%s" has no tag in "%s".', $ref, $artifact->getRepo()));
    }

    return [$commit, sprintf('the immutable release %s', $ref), NULL];
  }

  /**
   * Find why nothing pins the content of a remote reference.
   *
   * @param \DrevOps\VortexCustomizer\Downloader\Artifact $artifact
   *   The artifact being downloaded.
   * @param string $ref
   *   The resolved git reference.
   * @param array<string, mixed>|null $release
   *   The release record of the reference, when release discovery found it.
   *
   * @return string|null
   *   The reason, or NULL when a commit ID or an immutable release pins the
   *   reference.
   */
  protected function unpinnedReason(Artifact $artifact, string $ref, ?array $release): ?string {
    if (self::isCommitId($ref)) {
      return NULL;
    }

    $repo_url = $artifact->getRepoUrl();

    if (!str_starts_with(strtolower($repo_url), 'https://github.com/')) {
      return sprintf('"%s" is not a GitHub repository, so only a full 40-character commit ID can pin its content', $artifact->getRepo());
    }

    $release ??= $this->fetchRelease($repo_url, $ref);

    if ($release === NULL || !empty($release['draft'])) {
      return sprintf('"%s" is not a published release, so nothing pins its content', $ref);
    }

    if (empty($release['immutable'])) {
      return sprintf('release "%s" is not immutable, so its tag could have been moved after it was published', $ref);
    }

    return NULL;
  }

  /**
   * Check whether a reference is a full 40-character commit ID.
   */
  protected static function isCommitId(string $ref): bool {
    return preg_match('/^[0-9a-f]{40}$/i', $ref) === 1;
  }

  /**
   * Stop on a template that can't be verified, unless a bypass allows it.
   *
   * @param string $reason
   *   Why the template can't be verified.
   *
   * @throws \RuntimeException
   *   When no bypass allows an unverified template.
   */
  protected function allowUnpinned(string $reason): void {
    if ($this->bypass === NULL) {
      throw new \RuntimeException(sprintf('Unable to verify the template: %s. Pin a full 40-character commit ID in the URI, or pass --%s or set %s=1 to install it unverified.', $reason, self::BYPASS_OPTION, self::BYPASS_ENV));
    }

    $this->verification = TemplateVerification::bypassed($reason, $this->bypass);
  }

  /**
   * Fetch the release record of a tag from the GitHub API.
   *
   * @param string $repo_url
   *   The repository URL (without .git extension).
   * @param string $tag
   *   The tag name.
   *
   * @return array<string, mixed>|null
   *   The release record, or NULL when the tag has no release.
   *
   * @throws \RuntimeException
   *   When the API can't be read.
   */
  protected function fetchRelease(string $repo_url, string $tag): ?array {
    $path = ltrim((string) parse_url($repo_url, PHP_URL_PATH), '/');
    $url = sprintf('https://api.github.com/repos/%s/releases/tags/%s', $path, rawurlencode($tag));
    $headers = ['User-Agent' => 'Vortex-Customizer', 'Accept' => 'application/vnd.github+json'];

    $github_token = Env::get('GITHUB_TOKEN');
    if ($github_token && static::isGithubTokenUrl($url)) {
      $headers['Authorization'] = sprintf('Bearer %s', $github_token);
    }

    try {
      $response = $this->httpClient->request('GET', $url, ['headers' => $headers, 'http_errors' => FALSE]);
    }
    catch (RequestException $e) {
      throw new \RuntimeException(sprintf('Unable to read the release "%s" from "%s": %s.', $tag, $url, $e->getMessage()), $e->getCode(), $e);
    }

    if ($response->getStatusCode() === 404) {
      return NULL;
    }

    if ($response->getStatusCode() >= 400) {
      throw new \RuntimeException(sprintf('Unable to read the release "%s" from "%s" (HTTP %d).', $tag, $url, $response->getStatusCode()));
    }

    $record = json_decode($response->getBody()->getContents(), TRUE);

    return is_array($record) ? $record : NULL;
  }

  /**
   * Find the newest published release, optionally of 1 major.
   *
   * @param string $repo_url
   *   The repository URL (without .git extension).
   * @param string|null $release_prefix
   *   Restrict the search to tags starting with this prefix.
   *
   * @return array<string, mixed>|null
   *   The release record, or NULL when no release matches.
   */
  protected function discoverLatestReleaseRemote(string $repo_url, ?string $release_prefix = NULL): ?array {
    $path = parse_url($repo_url, PHP_URL_PATH);
    if ($path === FALSE) {
      throw new \RuntimeException(sprintf('Invalid repository URL: "%s".', $repo_url));
    }

    $path = ltrim((string) $path, '/');

    $release_url = sprintf('https://api.github.com/repos/%s/releases', $path);

    $headers = ['User-Agent' => 'Vortex-Customizer', 'Accept' => 'application/vnd.github.v3+json'];

    $github_token = Env::get('GITHUB_TOKEN');
    if ($github_token && static::isGithubTokenUrl($release_url)) {
      $headers['Authorization'] = sprintf('Bearer %s', $github_token);
    }

    try {
      $response = $this->httpClient->request('GET', $release_url, ['headers' => $headers]);
      $release_contents = $response->getBody()->getContents();
    }
    catch (RequestException $e) {
      throw new \RuntimeException(sprintf('Unable to download release information from "%s": %s', $release_url, $e->getMessage()), $e->getCode(), $e);
    }

    if ($release_contents === '' || $release_contents === '0') {
      $message = sprintf('Unable to download release information from "%s"%s.', $release_url, $github_token ? ' (GitHub token was used)' : '');
      throw new \RuntimeException($message);
    }

    $records = json_decode($release_contents, TRUE);

    foreach ($records as $record) {
      $tag_name = is_scalar($record['tag_name']) ? strval($record['tag_name']) : '';
      $is_draft = $record['draft'] ?? FALSE;

      if (!$is_draft && (!$release_prefix || str_starts_with($tag_name, $release_prefix))) {
        return ['tag_name' => $tag_name] + $record;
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
    // tempnam() keeps only 3 characters of a prefix on Windows, so the archive
    // gets a directory of its own instead.
    $temp_dir = File::tmpdir(prefix: 'vortex_archive_');
    $temp_file = $temp_dir . DIRECTORY_SEPARATOR . 'archive.tar.gz';

    $headers = ['User-Agent' => 'Vortex-Customizer'];

    $github_token = Env::get('GITHUB_TOKEN');
    if ($github_token && static::isGithubTokenUrl($url)) {
      $headers['Authorization'] = sprintf('Bearer %s', $github_token);
    }

    try {
      $this->fileDownloader->download($url, $temp_file, $headers);
    }
    catch (\RuntimeException $e) {
      File::remove($temp_dir);
      throw new \RuntimeException(sprintf('Failed to download archive from: %s - %s', $url, $e->getMessage()), $e->getCode(), $e);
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

    // The archive gets a directory of its own, which the extraction removes.
    $temp_dir = File::tmpdir(prefix: 'vortex_local_archive_');
    $temp_file = $temp_dir . DIRECTORY_SEPARATOR . 'archive.tar';

    try {
      $this->git->run('archive', '--format=tar', $ref, '-o', $temp_file);

      if (!file_exists($temp_file) || filesize($temp_file) === 0) {
        throw new \RuntimeException('Archive creation produced empty file.');
      }
    }
    catch (\Exception $e) {
      File::remove($temp_dir);
      throw new \RuntimeException(sprintf('Failed to create archive from local repository: %s - %s', $repo, $e->getMessage()), $e->getCode(), $e);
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
    $headers = ['User-Agent' => 'Vortex-Customizer'];

    $github_token = Env::get('GITHUB_TOKEN');
    if ($github_token && static::isGithubTokenUrl($repo_url)) {
      $headers['Authorization'] = sprintf('Bearer %s', $github_token);
    }

    try {
      // Try to access the repository root to verify it exists.
      $response = $this->httpClient->request('HEAD', $repo_url, ['headers' => $headers, 'http_errors' => FALSE]);
      $status_code = $response->getStatusCode();

      if ($status_code >= 400) {
        throw new \RuntimeException(sprintf('Repository not found or not accessible: "%s" (HTTP %d)', $repo_url, $status_code));
      }
    }
    catch (RequestException $e) {
      throw new \RuntimeException(sprintf('Unable to access repository: "%s" - %s', $repo_url, $e->getMessage()), $e->getCode(), $e);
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
    $archive_url = sprintf('%s/archive/%s.tar.gz', $repo_url, $ref);
    $headers = ['User-Agent' => 'Vortex-Customizer'];

    $github_token = Env::get('GITHUB_TOKEN');
    if ($github_token && static::isGithubTokenUrl($archive_url)) {
      $headers['Authorization'] = sprintf('Bearer %s', $github_token);
    }

    try {
      // Use HEAD request to check if the archive URL exists without
      // downloading.
      $response = $this->httpClient->request('HEAD', $archive_url, ['headers' => $headers, 'http_errors' => FALSE]);
      $status_code = $response->getStatusCode();
      if ($status_code === 404) {
        throw new \RuntimeException(sprintf('Reference "%s" not found in repository "%s"', $ref, $repo_url));
      }

      if ($status_code >= 400) {
        throw new \RuntimeException(sprintf('Unable to verify reference "%s" in repository "%s" (HTTP %d)', $ref, $repo_url, $status_code));
      }
    }
    catch (RequestException $e) {
      throw new \RuntimeException(sprintf('Unable to verify reference "%s" in repository "%s" - %s', $ref, $repo_url, $e->getMessage()), $e->getCode(), $e);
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
    if (!is_dir($repo)) {
      throw new \RuntimeException(sprintf('Local repository path does not exist: "%s"', $repo));
    }

    if (!is_dir($repo . '/.git')) {
      throw new \RuntimeException(sprintf('Path is not a git repository: "%s"', $repo));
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
    $repo_path = (string) realpath($repo);

    // Reinitialize Git instance if it doesn't exist or references a different
    // repository.
    if (!$this->git instanceof Git || $this->git->getRepositoryPath() !== $repo_path) {
      $this->git = new Git($repo);
    }

    try {
      // Use git rev-parse to check if the ref exists.
      $this->git->run('rev-parse', '--verify', $ref);
    }
    catch (\Exception $e) {
      throw new \RuntimeException(sprintf('Reference "%s" not found in local repository "%s"', $ref, $repo), $e->getCode(), $e);
    }
  }

  /**
   * Check that a URL may receive the GITHUB_TOKEN.
   *
   * The repository URL is supplied by the caller, so the token is sent only to
   * GitHub over HTTPS and never to another host or in the clear.
   *
   * @param string $url
   *   The request URL.
   *
   * @return bool
   *   TRUE when the URL is an HTTPS URL on a GitHub host.
   */
  protected static function isGithubTokenUrl(string $url): bool {
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));

    return $scheme === 'https' && in_array($host, self::GITHUB_TOKEN_HOSTS, TRUE);
  }

}
