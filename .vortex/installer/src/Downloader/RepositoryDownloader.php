<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Downloader;

use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\Git;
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
   * Hosts that receive VORTEX_INSTALLER_GITHUB_TOKEN as a bearer token.
   */
  const GITHUB_TOKEN_HOSTS = ['github.com', 'api.github.com', 'codeload.github.com'];

  /**
   * The command line option that allows an unverified template.
   */
  const BYPASS_OPTION = 'allow-unverified-template';

  /**
   * The environment variable that allows an unverified template.
   */
  const BYPASS_ENV = 'VORTEX_INSTALLER_ALLOW_UNVERIFIED_TEMPLATE';

  /**
   * The result of the last download that was verified.
   */
  protected ?TemplateVerification $verification = NULL;

  /**
   * The option or variable that allows an unverified template, if any.
   */
  protected ?string $bypass = NULL;

  /**
   * Checks that were skipped or incomplete, as sentences for the user.
   *
   * @var array<int, string>
   */
  protected array $warnings = [];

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
   * @param \DrevOps\VortexInstaller\Downloader\CommitFetcher|null $commitFetcher
   *   Optional CommitFetcher instance for fetching pinned commits.
   *   If not provided, a default CommitFetcher will be created.
   * @param \DrevOps\VortexInstaller\Downloader\TemplatePackage|null $templatePackage
   *   Optional TemplatePackage instance for fetching signed packages.
   *   If not provided, a default TemplatePackage will be created.
   */
  public function __construct(
    protected ?ClientInterface $httpClient = new Client(Downloader::CLIENT_OPTIONS),
    protected ?ArchiverInterface $archiver = new Archiver(),
    protected ?Git $git = NULL,
    protected ?Downloader $fileDownloader = new Downloader(),
    protected ?CommitFetcher $commitFetcher = new CommitFetcher(),
    protected ?TemplatePackage $templatePackage = new TemplatePackage(),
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

      if ($artifact->getRef() !== self::REF_STABLE && $artifact->getRef() !== self::REF_HEAD && $this->resolveCommitId($repo_url, $artifact->getRef()) === NULL) {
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

  /**
   * Get the checks that were skipped or incomplete.
   *
   * @return array<int, string>
   *   Sentences for the user, without duplicates.
   */
  public function getWarnings(): array {
    return array_values(array_unique($this->warnings));
  }

  protected function downloadFromRemote(Artifact $artifact, ?string $destination, ?string $release_prefix = NULL, bool $verify = TRUE): string {
    if ($destination === NULL) {
      throw new \InvalidArgumentException('Destination cannot be null for remote downloads.');
    }

    $repo_url = $artifact->getRepoUrl();

    $this->validateRemoteRepositoryExists($repo_url);

    $version = $artifact->getRef();
    $release = NULL;
    $commit = NULL;
    $unpinned_reason = NULL;

    if ($artifact->getRef() === self::REF_STABLE) {
      $release = $this->discoverLatestReleaseRemote($repo_url, $release_prefix);
      $ref = $release['tag_name'] ?? NULL;

      if ($ref === NULL && $release_prefix !== NULL) {
        // No tagged release exists yet for this major (for example, an
        // unreleased newer major). Fall back to the major development branch
        // (for example "2.x") so the line is still installable.
        $ref = rtrim($release_prefix, '.') . '.x';
        $this->validateRemoteRefExists($repo_url, $ref);
        $unpinned_reason = sprintf('the %s line has no release yet, so the "%s" branch is installed and nothing pins its content', rtrim($release_prefix, '.') . '.x', $ref);
      }

      if ($ref === NULL) {
        throw new \RuntimeException(sprintf('Unable to discover the latest release for "%s".', $repo_url));
      }

      $version = $ref;
    }
    elseif ($artifact->getRef() === self::REF_HEAD) {
      $ref = $artifact->getRef();
      $version = 'develop';
      $unpinned_reason = '"HEAD" is the tip of a branch, so nothing pins its content';
    }
    else {
      $ref = $artifact->getRef();

      $commit = $verify ? $this->resolveCommitId($repo_url, $ref) : NULL;

      // The git fetch checks a commit ID, and hosts other than GitHub serve no
      // archive at the URL the reference check requests.
      if ($commit === NULL) {
        $this->validateRemoteRefExists($repo_url, $ref);
      }
    }

    if (!$verify) {
      $this->downloadForComparison($repo_url, $ref, $destination);

      return $version;
    }

    if ($commit === NULL) {
      $unpinned_reason ??= $this->findUnpinnedReason($artifact, $ref, $release);
    }

    if ($commit === NULL && TemplatePackage::isPublishedBy($repo_url)) {
      if ($unpinned_reason !== NULL) {
        $this->allowUnpinned($unpinned_reason);
      }

      // The bypass allows a missing package, but not one that fails its check.
      if ($this->extractPackage($ref, $destination)) {
        if ($unpinned_reason === NULL) {
          $this->verification = TemplateVerification::package($ref, $this->templatePackage->hasGnuPg());
        }

        return $version;
      }

      $unpinned_reason ??= sprintf('release "%s" has no signed template package', $ref);
    }

    if ($unpinned_reason === NULL) {
      $anchor = NULL;

      if ($commit === NULL) {
        [$commit, $anchor] = $this->resolvePin($artifact, $ref);
      }

      $archive_path = $this->commitFetcher->fetch($artifact->getRepo(), $commit);
      $this->verification = $anchor === NULL ? TemplateVerification::unsigned($commit) : TemplateVerification::verified($commit, $anchor);
      $this->extractArchive($archive_path, $destination, FALSE);

      return $version;
    }

    $this->allowUnpinned($unpinned_reason);
    $this->extractArchive($this->downloadArchive(sprintf(self::ARCHIVE_URL_TEMPLATE, $repo_url, $ref)), $destination, TRUE);

    return $version;
  }

  /**
   * Download a reference that is only compared with the files of a project.
   *
   * A release with a signed package is verified. Any other reference is
   * downloaded without a check and adds a warning.
   *
   * @param string $repo_url
   *   The repository URL (without .git extension).
   * @param string $ref
   *   The resolved git reference.
   * @param string $destination
   *   The destination directory.
   *
   * @throws \DrevOps\VortexInstaller\Downloader\TemplateVerificationException
   *   When the signed package fails its check.
   * @throws \RuntimeException
   *   When the download fails.
   */
  protected function downloadForComparison(string $repo_url, string $ref, string $destination): void {
    $is_commit = self::isCommitId($ref);

    if (!$is_commit && TemplatePackage::isPublishedBy($repo_url)) {
      try {
        if ($this->extractPackage($ref, $destination)) {
          return;
        }
      }
      catch (TemplateVerificationException $verification_exception) {
        throw $verification_exception;
      }
      catch (\RuntimeException $runtime_exception) {
        $this->warnings[] = sprintf('The template package of the previous version "%s" could not be checked, so your files were not compared with that version: %s', $ref, $runtime_exception->getMessage());

        throw $runtime_exception;
      }
    }

    $this->extractArchive($this->downloadArchive(sprintf(self::ARCHIVE_URL_TEMPLATE, $repo_url, $ref)), $destination, TRUE);

    $reason = $is_commit ? 'is a commit, which has no signed template package' : 'has no signed template package';
    $this->warnings[] = sprintf('The previous version "%s" %s, so it was not verified. It is only compared with your files.', $ref, $reason);
  }

  /**
   * Extract the verified template package of a Vortex release.
   *
   * @param string $version
   *   The release tag.
   * @param string $destination
   *   The destination directory.
   *
   * @return bool
   *   TRUE when the package was extracted, FALSE when the release has none.
   */
  protected function extractPackage(string $version, string $destination): bool {
    $archive_path = $this->templatePackage->fetch($version);

    if ($archive_path === NULL) {
      return FALSE;
    }

    $this->extractArchive($archive_path, $destination, FALSE);

    if (!$this->templatePackage->hasGnuPg()) {
      $this->warnings[] = 'The gpg or gpgv command is not available, so the signature of the template package was not checked with GnuPG. The package was verified with its checksum only. Install GnuPG to verify the signature.';
    }

    return TRUE;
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
   * Find out why nothing pins the content of a tag or branch.
   *
   * A tag pins its content only when it belongs to an immutable GitHub
   * release, because GitHub then locks the tag to its commit.
   *
   * @param \DrevOps\VortexInstaller\Downloader\Artifact $artifact
   *   The artifact being downloaded.
   * @param string $ref
   *   The resolved git reference.
   * @param array<string, mixed>|null $release
   *   The release record of the reference, when release discovery found it.
   *
   * @return string|null
   *   The reason, or NULL when an immutable release pins the tag.
   */
  protected function findUnpinnedReason(Artifact $artifact, string $ref, ?array $release): ?string {
    $repo_url = $artifact->getRepoUrl();

    if (!self::isGithubUrl($repo_url)) {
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
   * Find the commit of an immutable release.
   *
   * @param \DrevOps\VortexInstaller\Downloader\Artifact $artifact
   *   The artifact being downloaded.
   * @param string $ref
   *   The resolved git reference.
   *
   * @return array{0: string, 1: string}
   *   The commit ID and what pinned it.
   *
   * @throws \RuntimeException
   *   When the repository has no tag for the release.
   */
  protected function resolvePin(Artifact $artifact, string $ref): array {
    $commit = $this->commitFetcher->resolveTag($artifact->getRepo(), $ref);

    if ($commit === NULL) {
      throw new \RuntimeException(sprintf('The immutable release "%s" has no tag in "%s".', $ref, $artifact->getRepo()));
    }

    return [$commit, sprintf('the immutable release %s', $ref)];
  }

  /**
   * Check whether a reference is a full 40-character commit ID.
   */
  protected static function isCommitId(string $ref): bool {
    return preg_match('/^[0-9a-f]{40}$/i', $ref) === 1;
  }

  /**
   * Check whether a repository URL is on GitHub.
   */
  protected static function isGithubUrl(string $repo_url): bool {
    return str_starts_with(strtolower($repo_url), 'https://github.com/');
  }

  /**
   * Find the full commit ID when a reference is a commit ID.
   *
   * The GitHub API expands a short commit ID. No other host can expand one.
   *
   * @param string $repo_url
   *   The repository URL (without .git extension).
   * @param string $ref
   *   The git reference.
   *
   * @return string|null
   *   The full commit ID, or NULL when the reference is not a known commit ID.
   *
   * @throws \RuntimeException
   *   When the API can't be read.
   */
  protected function resolveCommitId(string $repo_url, string $ref): ?string {
    if (self::isCommitId($ref)) {
      return strtolower($ref);
    }

    if (!self::isGithubUrl($repo_url) || preg_match('/^[0-9a-f]{7,39}$/i', $ref) !== 1) {
      return NULL;
    }

    $record = $this->fetchGithubRecord($repo_url, sprintf('commits/%s?per_page=1', $ref), sprintf('commit "%s"', $ref));
    $commit = $record['sha'] ?? NULL;

    // The API also resolves branch and tag names, which can be hexadecimal.
    if (!is_string($commit) || !self::isCommitId($commit) || !str_starts_with($commit, strtolower($ref))) {
      return NULL;
    }

    return $commit;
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
    return $this->fetchGithubRecord($repo_url, 'releases/tags/' . rawurlencode($tag), sprintf('release "%s"', $tag));
  }

  /**
   * Fetch a record of a repository from the GitHub API.
   *
   * @param string $repo_url
   *   The repository URL (without .git extension).
   * @param string $endpoint
   *   The endpoint below the repository, with its query.
   * @param string $subject
   *   What the record describes, reported when the API can't be read.
   *
   * @return array<string, mixed>|null
   *   The decoded record, or NULL when it does not exist.
   *
   * @throws \RuntimeException
   *   When the API can't be read.
   */
  protected function fetchGithubRecord(string $repo_url, string $endpoint, string $subject): ?array {
    $path = ltrim((string) parse_url($repo_url, PHP_URL_PATH), '/');
    $url = sprintf('https://api.github.com/repos/%s/%s', $path, $endpoint);
    $headers = self::requestHeaders($url, ['Accept' => 'application/vnd.github+json']);
    $options = ['headers' => $headers, 'http_errors' => FALSE];

    try {
      $response = $this->httpClient->request('GET', $url, $options);
    }
    catch (RequestException $e) {
      throw new \RuntimeException(sprintf('Unable to read the %s from "%s": %s.', $subject, $url, $e->getMessage()), $e->getCode(), $e);
    }

    // The API answers 422 for a commit ID that matches no commit.
    if (in_array($response->getStatusCode(), [404, 422], TRUE)) {
      return NULL;
    }

    if ($response->getStatusCode() >= 400) {
      throw new \RuntimeException(sprintf('Unable to read the %s from "%s" (HTTP %d).', $subject, $url, $response->getStatusCode()));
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
    $headers = self::requestHeaders($repo_url);
    $options = ['headers' => $headers, 'http_errors' => FALSE];

    // GitHub answers 404 for the page of a private repository even with a valid
    // token, so an authorized check reads the API instead.
    $path = ltrim((string) parse_url($repo_url, PHP_URL_PATH), '/');
    $url = isset($headers['Authorization']) ? sprintf('https://api.github.com/repos/%s', $path) : $repo_url;

    try {
      $response = $this->httpClient->request('HEAD', $url, $options);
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
   *   The headers, authorized when a token is available and the destination
   *   is a GitHub host over HTTPS.
   */
  protected static function requestHeaders(string $url, array $headers = []): array {
    $headers['User-Agent'] = 'Vortex-Installer';

    // The repository URL is supplied by the caller, so the token is sent only
    // to GitHub over HTTPS and never to another host or in the clear.
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if ($scheme !== 'https' || !in_array($host, self::GITHUB_TOKEN_HOSTS, TRUE)) {
      return $headers;
    }

    $github_token = Env::get('VORTEX_INSTALLER_GITHUB_TOKEN');
    if ($github_token) {
      $headers['Authorization'] = sprintf('Bearer %s', $github_token);
    }

    return $headers;
  }

}
