<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Downloader;

use DrevOps\VortexInstaller\Runner\ProcessRunner;
use DrevOps\VortexInstaller\Runner\RunnerInterface;
use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use Symfony\Component\Console\Output\NullOutput;

/**
 * Fetch an exact commit of a repository with git and archive its tree.
 *
 * Git computes the ID of every object it receives from the object's content,
 * so a fetched commit with the requested ID holds the content committed
 * under that ID.
 */
class CommitFetcher {

  /**
   * Resolve a tag of a remote repository to the commit it points to.
   *
   * @param string $repo
   *   The repository URL.
   * @param string $tag
   *   The tag name.
   *
   * @return string|null
   *   The full commit ID, or NULL when the repository has no such tag.
   *
   * @throws \RuntimeException
   *   When the repository can't be read.
   */
  public function resolveTag(string $repo, string $tag): ?string {
    $output = $this->git(['ls-remote', '--tags', $repo, 'refs/tags/' . $tag, 'refs/tags/' . $tag . '^{}'], $repo);

    $commit = NULL;

    foreach (explode("\n", trim($output)) as $line) {
      if (!preg_match('/^([0-9a-f]{40})\s+refs\/tags\/(.+)$/', trim($line), $matches)) {
        continue;
      }

      // An annotated tag lists the tag object first and the commit it points
      // to under the peeled '^{}' name.
      if ($matches[2] === $tag . '^{}' || ($matches[2] === $tag && $commit === NULL)) {
        $commit = $matches[1];
      }
    }

    return $commit;
  }

  /**
   * Fetch a commit and archive its tree.
   *
   * @param string $repo
   *   The repository URL.
   * @param string $commit
   *   The full 40-character commit ID.
   *
   * @return string
   *   Path to a tar archive of the commit inside a temporary directory of its
   *   own.
   *
   * @throws \RuntimeException
   *   When the commit can't be fetched or the fetched commit has another ID.
   */
  public function fetch(string $repo, string $commit): string {
    $temp_dir = File::tmpdir(prefix: 'vortex_commit_');
    $work_dir = $temp_dir . DIRECTORY_SEPARATOR . 'repo';
    $archive = $temp_dir . DIRECTORY_SEPARATOR . 'archive.tar';

    try {
      File::mkdir($work_dir);
      $this->git(['init', '--quiet', $work_dir], $repo);
      $this->git(['-C', $work_dir, 'fetch', '--quiet', '--depth', '1', '--no-tags', $repo, $commit], $repo);

      $fetched = preg_match('/^[0-9a-f]{40}$/m', $this->git(['-C', $work_dir, 'rev-parse', 'FETCH_HEAD'], $repo), $matches) ? $matches[0] : '';
      if ($fetched !== $commit) {
        throw new \RuntimeException(sprintf('The fetched commit %s does not match the expected commit %s. Nothing was installed.', $fetched, $commit));
      }

      $this->git(['-C', $work_dir, 'archive', '--format=tar', '-o', $archive, $commit], $repo);
    }
    catch (\RuntimeException $runtime_exception) {
      self::removeDirectory($temp_dir);
      throw $runtime_exception;
    }

    self::removeDirectory($work_dir);

    return $archive;
  }

  /**
   * Remove a directory that holds a git repository.
   *
   * Git writes its objects read-only, and Windows refuses to delete a
   * read-only file, so the tree is made writable first.
   *
   * @param string $dir
   *   The directory to remove.
   */
  protected static function removeDirectory(string $dir): void {
    if (!File::exists($dir)) {
      return;
    }

    File::chmod($dir, 0777, TRUE);
    File::remove($dir);
  }

  /**
   * Run a git command.
   *
   * @param array<int, string> $args
   *   The git arguments.
   * @param string $repo
   *   The repository the command reaches, which decides the credentials.
   *
   * @return string
   *   The standard output.
   *
   * @throws \RuntimeException
   *   When the command fails.
   */
  protected function git(array $args, string $repo): string {
    $runner = new ProcessRunner();
    $runner->getLogger()->disable();
    $runner->run('git', args: $args, env: self::environment($repo), output: new NullOutput());

    $output = $runner->getOutput();
    $output = is_array($output) ? implode(PHP_EOL, $output) : $output;

    if ($runner->getExitCode() !== RunnerInterface::EXIT_SUCCESS) {
      throw new \RuntimeException(sprintf('git %s failed: %s', $args[0] === '-C' ? $args[2] : $args[0], trim($output)));
    }

    return $output;
  }

  /**
   * Build the environment of a git command.
   *
   * The token goes through the environment, so it never appears in the
   * process list.
   *
   * @param string $repo
   *   The repository the command reaches.
   *
   * @return array<string, string>
   *   The environment variables.
   */
  protected static function environment(string $repo): array {
    // Git aborts a transfer that stays below 1 KB/s for 30 seconds, so a
    // stalled server fails the install instead of hanging it.
    $env = ['GIT_TERMINAL_PROMPT' => '0', 'GIT_HTTP_LOW_SPEED_LIMIT' => '1000', 'GIT_HTTP_LOW_SPEED_TIME' => '30'];

    $token = Env::get('VORTEX_INSTALLER_GITHUB_TOKEN');

    if (is_string($token) && $token !== '' && str_starts_with(strtolower($repo), 'https://github.com/')) {
      $env['GIT_CONFIG_COUNT'] = '1';
      $env['GIT_CONFIG_KEY_0'] = 'http.https://github.com/.extraheader';
      $env['GIT_CONFIG_VALUE_0'] = 'AUTHORIZATION: basic ' . base64_encode('x-access-token:' . $token);
    }

    return $env;
  }

}
