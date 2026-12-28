<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Utils;

use DrevOps\VortexCustomizer\Downloader\Artifact;
use DrevOps\VortexCustomizer\Downloader\Downloader;
use DrevOps\VortexCustomizer\Downloader\RepositoryDownloader;
use DrevOps\VortexCustomizer\Runner\ProcessRunner;
use DrevOps\VortexCustomizer\Runner\RunnerInterface;
use Symfony\Component\Console\Output\NullOutput;

/**
 * File operations for the installation process.
 *
 * @package DrevOps\VortexCustomizer\Utils
 */
class FileManager {

  /**
   * Path of the template's own harness, which is never shipped.
   */
  const HARNESS_DIR = '.vortex';

  /**
   * Algorithm used to detect project edits to shipped files.
   */
  const HASH_ALGO = 'sha256';

  /**
   * Paths shipped by the downloaded template, relative to its root.
   *
   * @var array<string>
   */
  protected array $templatePaths = [];

  /**
   * Content hashes the version the project currently runs installed.
   *
   * @var array<string, string>
   */
  protected array $previousTemplateHashes = [];

  /**
   * Directory holding the rendered version the project currently runs.
   */
  protected ?string $previousDir = NULL;

  /**
   * Reference of the version the project currently runs.
   */
  protected ?string $previousRef = NULL;

  /**
   * Path of the registry of project changes this update replaced.
   */
  protected ?string $registryFile = NULL;

  /**
   * Report of what the copy did to each template file.
   */
  protected ?InstallReport $report = NULL;

  /**
   * Path of the written install report.
   */
  protected ?string $reportFile = NULL;

  public function __construct(
    protected Config $config,
  ) {}

  /**
   * Empty the staging directory the template is downloaded into.
   */
  public function resetStaging(): void {
    $dir = $this->config->get(Config::TMP);

    File::remove($dir);
    File::mkdir($dir);
  }

  /**
   * Record the paths of the freshly downloaded template.
   *
   * Taken before the handlers process the staged copy, so that whatever they
   * remove can later be identified as the paths the selection excludes.
   */
  public function snapshotTemplate(): void {
    $this->templatePaths = $this->relativePaths($this->config->get(Config::TMP));
  }

  /**
   * Record what the version the project currently runs installed.
   *
   * A path the template has stopped shipping altogether is absent from the
   * incoming download, so the selection diff alone cannot identify it.
   * Rendering the version the project runs restores such a path as a
   * candidate, so a file dropped between releases is removable rather than
   * permanent.
   *
   * The download is rendered before hashing: token replacements and directory
   * renames leave the raw template files matching nothing in the project. It
   * is rendered as the destination has it installed, not as this run would
   * install it, so a path this run drops stays recognisable as template-owned.
   *
   * Failure is not fatal: the recorded reference may no longer resolve, in
   * which case only the selection diff applies.
   *
   * @param \DrevOps\VortexCustomizer\Downloader\RepositoryDownloader $downloader
   *   The repository downloader.
   * @param \DrevOps\VortexCustomizer\Downloader\Artifact $artifact
   *   The artifact identifying the repository to read the reference from.
   * @param callable|null $render
   *   Callback turning the download into installable content, receiving the
   *   directory and the reference.
   */
  public function snapshotPreviousTemplate(RepositoryDownloader $downloader, Artifact $artifact, ?callable $render = NULL): void {
    if (!$this->config->isVortexProject()) {
      return;
    }

    $ref = Version::detectProjectRef((string) $this->config->getDst());

    if ($ref === NULL) {
      return;
    }

    $dir = $this->config->get(Config::TMP) . '-previous';

    try {
      // The extraction unpacks into an existing directory.
      File::remove($dir);
      File::mkdir($dir);
      // The previous template is only compared against, and the release it
      // came from may not be immutable, so it would fail verification.
      $downloader->download(Artifact::create($artifact->getRepo(), $ref), $dir, verify: FALSE);

      if ($render !== NULL) {
        $render($dir, $ref);
      }

      $this->previousTemplateHashes = $this->hashDirectory($dir);
      $this->previousDir = $dir;
      $this->previousRef = $ref;
    }
    catch (\Exception) {
      $this->previousTemplateHashes = [];
      $this->previousDir = NULL;
      File::remove($dir);
    }
  }

  /**
   * Prepare the destination directory.
   *
   * @return array<string>
   *   Array of status messages.
   */
  public function prepareDestination(): array {
    $messages = [];

    $dst = $this->config->getDst();
    if (!is_dir($dst)) {
      $dst = File::mkdir($dst);
      $messages[] = sprintf('Created directory "%s".', $dst);
    }

    if (!is_readable($dst . '/.git')) {
      $messages[] = sprintf('Initialising a new Git repository in directory "%s".', $dst);
      // 'git init' writes the initial branch advice to stderr when
      // 'init.defaultBranch' is unset, so the output is captured rather than
      // drawn inside the TUI.
      $runner = (new ProcessRunner())->disableLog();
      $args = [
        '-c',
        'advice.defaultBranchName=false',
        '--work-tree=' . $dst,
        '--git-dir=' . $dst . '/.git',
        'init',
      ];
      $runner->run('git', args: $args, output: new NullOutput());

      if ($runner->getExitCode() !== RunnerInterface::EXIT_SUCCESS) {
        throw new \RuntimeException(sprintf('Unable to initialise Git repository in directory "%s".', $dst));
      }
    }

    return $messages;
  }

  public function copyFiles(): void {
    $src = $this->config->get(Config::TMP);
    $dst = $this->config->getDst();
    $report = new InstallReport((string) $dst);
    $this->report = $report;

    // What the project should hold for a path this install no longer ships.
    $expected = $this->previousTemplateHashes;

    // Anything the version the project runs installed, or either version of
    // the template ships, but the staged copy no longer holds.
    $shipped = array_merge(array_keys($expected), $this->templatePaths);
    $excluded = array_diff($shipped, $this->relativePaths($src));

    // Due to the way symlinks can be ordered, we cannot copy files one-by-one
    // into destination directory. Instead, we are removing all ignored files
    // and empty directories, making the src directory "clean", and then
    // recursively copying the whole directory.
    $all = File::scandir($src, File::ignoredPaths(), TRUE);
    $files = File::scandir($src);
    $valid_files = File::scandir($src, File::ignoredPaths());
    $dirs = array_diff($all, $valid_files);
    $ignored_files = array_diff($files, $valid_files);

    foreach ($valid_files as $valid_file) {
      $relative_file = str_replace($src . DIRECTORY_SEPARATOR, '.' . DIRECTORY_SEPARATOR, (string) $valid_file);

      if (File::isInternal($relative_file)) {
        File::remove($valid_file);
      }
    }

    // Remove skipped files.
    foreach ($ignored_files as $ignored_file) {
      if (is_readable($ignored_file)) {
        File::remove($ignored_file);
      }
    }

    // Remove empty directories.
    foreach ($dirs as $dir) {
      File::rmdirIfEmpty($dir);
    }

    $this->recordChanges($src, $report);

    // Src directory is now "clean" - copy it to dst directory.
    if (is_dir($src) && !File::dirIsEmpty($src)) {
      // $src is removed after the install, and Windows reads symlink targets
      // as absolute paths into it, so the targets are kept relative.
      File::copy($src, $dst, symlink_mode: File::SYMLINK_MODE_RELATIVE);
      $this->recordFailedCopies($src, $report);
    }

    // Special case for .env.local as it may exist.
    if (!file_exists($dst . '/.env.local') && file_exists($dst . '/.env.local.example')) {
      $copied = File::copy($dst . '/.env.local.example', $dst . '/.env.local');
      $report->add('.env.local', $copied ? InstallReport::STATUS_ADDED : InstallReport::STATUS_FAILED);
    }

    $this->removeExcludedPaths($excluded, $expected);
    $this->removeObsoletePaths();
    $this->cleanupPreviousTemplate();

    $this->reportFile = $report->write($this->previousRef, (string) $this->config->get(Config::VERSION), time());
  }

  /**
   * Record what the copy is about to do to each staged path.
   *
   * The copy overlays the staged content without regard for what the project
   * put there, so a change the project made to a shipped file is lost. The
   * content of all three sides is only available before the overlay, so the
   * report and the registry are built first.
   *
   * @param string $src
   *   The staged template directory.
   * @param \DrevOps\VortexCustomizer\Utils\InstallReport $report
   *   The report to record each path's status in.
   */
  protected function recordChanges(string $src, InstallReport $report): void {
    $dst = (string) $this->config->getDst();
    $registry = new UpdateRegistry($dst);

    foreach ($this->relativePaths($src) as $path) {
      $project = $dst . '/' . $path;

      if (!file_exists($project)) {
        $report->add($path, InstallReport::STATUS_ADDED);
        continue;
      }

      $next = $src . '/' . $path;
      $project_hash = is_file($project) && is_readable($project) ? hash_file(self::HASH_ALGO, $project) : FALSE;

      if ($project_hash !== FALSE && $project_hash === hash_file(self::HASH_ALGO, $next)) {
        $report->add($path, InstallReport::STATUS_UNCHANGED);
        continue;
      }

      if ($project_hash !== FALSE && $project_hash === ($this->previousTemplateHashes[$path] ?? NULL)) {
        $report->add($path, InstallReport::STATUS_UPDATED);
        $report->addChange($path, File::read($project), File::read($next));
        continue;
      }

      // A copy that cannot be read cannot be shown to be unmodified.
      $report->add($path, InstallReport::STATUS_OVERWRITTEN);

      if ($project_hash === FALSE) {
        continue;
      }

      $project_content = File::read($project);
      $next_content = File::read($next);
      $report->addChange($path, $project_content, $next_content);

      if ($this->previousDir === NULL) {
        continue;
      }

      // A path the version the project runs never shipped has no content to
      // diff the project's copy against.
      $previous = $this->previousDir . '/' . $path;

      $registry->add($path, is_file($previous) ? File::read($previous) : NULL, $project_content, $next_content);
    }

    if ($this->previousDir !== NULL) {
      $this->registryFile = $registry->write((string) $this->previousRef, (string) $this->config->get(Config::VERSION), date('Y-m-d H:i:s'));
    }
  }

  /**
   * Record the staged paths that the copy did not write.
   *
   * The recursive copy skips a file it cannot write, such as a read-only one,
   * without failing, so each written path is compared with its staged source.
   *
   * @param string $src
   *   The staged template directory.
   * @param \DrevOps\VortexCustomizer\Utils\InstallReport $report
   *   The report holding each staged path's status.
   */
  protected function recordFailedCopies(string $src, InstallReport $report): void {
    $dst = (string) $this->config->getDst();
    $written = [InstallReport::STATUS_ADDED, InstallReport::STATUS_UPDATED, InstallReport::STATUS_OVERWRITTEN];

    foreach ($report->getEntries() as $path => $status) {
      if (!in_array($status, $written, TRUE)) {
        continue;
      }

      $target = $dst . '/' . $path;

      if (!file_exists($target)) {
        $report->add($path, InstallReport::STATUS_FAILED);
        continue;
      }

      // A side that cannot be read cannot be compared, so its status stands.
      // On Windows, hash_file() fails on a staged path behind a directory
      // symlink that is_readable() accepts, so its warning is suppressed.
      $staged_hash = is_file($target) && is_readable($target) ? @hash_file(self::HASH_ALGO, $src . '/' . $path) : FALSE;

      if ($staged_hash === FALSE) {
        continue;
      }

      if (hash_file(self::HASH_ALGO, $target) !== $staged_hash) {
        $report->add($path, InstallReport::STATUS_FAILED);
      }
    }
  }

  /**
   * Remove the rendered copy of the version the project currently runs.
   */
  protected function cleanupPreviousTemplate(): void {
    if ($this->previousDir !== NULL) {
      File::remove($this->previousDir);
      $this->previousDir = NULL;
    }
  }

  /**
   * Get the registry of project changes this update replaced.
   *
   * @return string|null
   *   Path of the registry, or NULL when no project change was replaced.
   */
  public function getRegistryFile(): ?string {
    return $this->registryFile;
  }

  /**
   * Get the report of what the copy did to each template file.
   *
   * @return string|null
   *   Path of the report, or NULL when the copy recorded nothing.
   */
  public function getReportFile(): ?string {
    return $this->reportFile;
  }

  /**
   * Count the template files the copy recorded per status.
   *
   * @return array<string, int>
   *   Counts keyed by status, without zero counts.
   */
  public function getReportSummary(): array {
    return $this->report?->summary() ?? [];
  }

  /**
   * Remove paths the install no longer ships from the destination.
   *
   * The staged copy is overlaid onto the destination without a delete pass, so
   * a path this install drops would otherwise survive and keep being detected
   * as an active feature. A path is only removed when the project's copy still
   * matches what the template put there: a project that edited the file owns
   * it, and an edit that cannot be ruled out is treated as one. Only projects
   * already running Vortex are pruned.
   *
   * @param array<string> $paths
   *   Template-relative paths absent from the staged copy.
   * @param array<string, string> $expected
   *   Content hashes the template last installed, keyed by path.
   */
  protected function removeExcludedPaths(array $paths, array $expected): void {
    if (!$this->config->isVortexProject()) {
      return;
    }

    $dst = $this->config->getDst();
    $dirs = [];

    foreach ($paths as $path) {
      // The harness never ships, so a matching path in the destination is the
      // project's own.
      if ($path === self::HARNESS_DIR || str_starts_with($path, self::HARNESS_DIR . '/')) {
        continue;
      }

      $target = $dst . '/' . $path;

      if (!is_file($target)) {
        continue;
      }

      // Without a recorded hash there is nothing to compare the project's copy
      // against, so ownership cannot be established.
      if (!isset($expected[$path]) || hash_file(self::HASH_ALGO, $target) !== $expected[$path]) {
        $this->report?->add($path, InstallReport::STATUS_KEPT);
        continue;
      }

      $content = File::read($target);
      File::remove($target);
      $this->report?->add($path, InstallReport::STATUS_REMOVED);
      $this->report?->addChange($path, $content, NULL);

      // A rooted path never reaches '.', and on Windows dirname('/') is '\'.
      for ($dir = dirname($path); $dir !== '.' && $dir !== dirname($dir); $dir = dirname($dir)) {
        $dirs[$dir] = substr_count($dir, '/');
      }
    }

    // Deepest first, so a parent is only tested once its children are gone.
    arsort($dirs);

    foreach (array_keys($dirs) as $dir) {
      File::rmdirIfEmpty($dst . '/' . $dir);
    }
  }

  /**
   * Hash every file within a directory, keyed by its relative path.
   *
   * @param string $directory
   *   Directory to scan.
   *
   * @return array<string, string>
   *   Content hashes keyed by relative path.
   */
  protected function hashDirectory(string $directory): array {
    $hashes = [];

    foreach ($this->relativePaths($directory) as $path) {
      $file = $directory . '/' . $path;

      if (is_file($file)) {
        $hashes[$path] = (string) hash_file(self::HASH_ALGO, $file);
      }
    }

    return $hashes;
  }

  /**
   * List the files within a directory, relative to it.
   *
   * @param string $directory
   *   Directory to scan.
   *
   * @return array<string>
   *   Relative file paths.
   */
  protected function relativePaths(string $directory): array {
    if (!is_dir($directory)) {
      return [];
    }

    $root = File::dir($directory);
    $files = File::scandir($root, File::ignoredPaths());

    // Windows returns mixed separators, and every path key uses '/'.
    $root = File::toForwardSlashes($root);

    return array_map(fn(string $file): string => ltrim(str_replace($root, '', File::toForwardSlashes($file)), '/'), $files);
  }

  /**
   * Remove obsolete paths from previous Vortex versions.
   *
   * Removes paths that previous Vortex versions placed in the destination but
   * the current version no longer ships.
   */
  public function removeObsoletePaths(): void {
    $dst = $this->config->getDst();

    // Vortex 1.x shipped its scripts directly in 'scripts/vortex'. The
    // directories in it hold the project's own scripts for the steps of the
    // 'vortex' commands.
    $dir = 'scripts/vortex';
    $scripts = glob($dst . '/' . $dir . '/*.sh') ?: [];

    foreach ($scripts as $script) {
      File::remove($script);
      $this->report?->add($dir . '/' . basename($script), InstallReport::STATUS_REMOVED);
    }

    if ($scripts !== []) {
      File::rmdirIfEmpty($dst . '/' . $dir);
    }
  }

  /**
   * Prepare demo content if in demo mode.
   *
   * @param \DrevOps\VortexCustomizer\Downloader\Downloader $downloader
   *   The file downloader.
   *
   * @return array|string
   *   Array of messages or a single message.
   */
  public function prepareDemo(Downloader $downloader): array|string {
    if (empty($this->config->get(Config::IS_DEMO))) {
      return 'Not a demo mode.';
    }

    if (!empty($this->config->get(Config::IS_DEMO_DB_FETCH_SKIP))) {
      return sprintf('%s is set. Skipping demo database fetch.', Config::IS_DEMO_DB_FETCH_SKIP);
    }

    // Reload variables from destination's .env.
    Env::putFromDotenv($this->config->getDst() . '/.env');

    $url = Env::get('VORTEX_DB_ORIGIN_URL_ADDRESS');
    if (empty($url)) {
      return 'No database fetch URL provided. Skipping demo database fetch.';
    }

    $data_dir = $this->config->getDst() . DIRECTORY_SEPARATOR . Env::get('VORTEX_DB_DIR', './.data');

    if (static::hasDatabaseCopy($data_dir)) {
      return 'Database dump file already exists. Skipping demo database fetch.';
    }

    $messages = [];
    if (!file_exists($data_dir)) {
      $data_dir = File::mkdir($data_dir);
      $messages[] = sprintf('Created data directory "%s".', $data_dir);
    }

    // The name has the time of the download, and the file is older by 1 second.
    // `vortex provision` takes a file as old as its name for a local export.
    $time = time();
    $destination = $data_dir . DIRECTORY_SEPARATOR . 'db.origin.raw.' . gmdate('Ymd-His', $time) . '.sql';
    $downloader->download($url, $destination);
    touch($destination, $time - 1);

    $messages[] = sprintf('No database dump file was found in "%s" directory.', $data_dir);
    $messages[] = sprintf('Fetched demo database from %s.', $url);

    return $messages;
  }

  /**
   * Check if a directory has a copy of the database.
   *
   * @param string $dir
   *   The directory with the copies.
   *
   * @return bool
   *   TRUE if there is a copy.
   */
  public static function hasDatabaseCopy(string $dir): bool {
    return !empty(glob($dir . DIRECTORY_SEPARATOR . 'db.*.*.*.sql'));
  }

}
