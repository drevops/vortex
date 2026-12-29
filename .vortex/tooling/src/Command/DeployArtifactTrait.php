<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\GitSsh;
use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\SshKey;
use DrevOps\VortexTooling\TemporaryDirectory;
use DrevOps\VortexTooling\Tool;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/**
 * Pushes the built code to the hosting's Git repository with Git Artifact.
 *
 * @see https://github.com/drevops/git-artifact
 */
trait DeployArtifactTrait {

  use ToolDownloaderTrait;

  #[Setting('VORTEX_DEPLOY_ARTIFACT_SRC', 'Directory with the built code. Git Artifact deletes files in it. Needed only for the artifact type')]
  protected string $artifactSource = '';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_ROOT', "Directory of the project's Git repository. Empty for the current directory")]
  protected string $artifactRoot = '';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_DST_BRANCH', 'Branch to push to. It can have the tokens of Git Artifact')]
  protected string $artifactBranch = '[branch]';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_LOG', "Log file of Git Artifact. Empty for 'deployment_log.txt' in the root")]
  protected string $artifactLog = '';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE', 'Git repository to push to. Needed only for the artifact type')]
  protected string $artifactRemote = '';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_GIT_USER_NAME', 'Name of the committer, when Git has none')]
  protected string $artifactUserName = 'Deployment Robot';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL', 'Email address of the committer, when Git has none. Needed only for the artifact type')]
  protected string $artifactUserEmail = '';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_SSH_FINGERPRINT', 'Fingerprint of an SSH key that the CI provider installed', fallbacks: [
    'VORTEX_DEPLOY_SSH_FINGERPRINT',
    'VORTEX_SSH_FINGERPRINT',
  ])]
  protected string $artifactSshFingerprint = '';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_SSH_FILE', "SSH key file. Unset, the first of ~/.ssh/id_ed25519, id_ecdsa and id_rsa that exists. 'false', the keys in the SSH agent", fallbacks: [
    'VORTEX_DEPLOY_SSH_FILE',
    'VORTEX_SSH_FILE',
  ])]
  protected ?string $artifactSshFile = NULL;

  #[Setting('VORTEX_DEPLOY_ARTIFACT_CLEANUP_PATTERN', 'Remote branches to delete when they are old, such as "feature/*,bugfix/*". Empty for none')]
  protected string $artifactCleanupPattern = '';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_CLEANUP_AGE', 'Days after which such a branch is old')]
  protected int $artifactCleanupAge = 7;

  #[Setting('VORTEX_DEPLOY_ARTIFACT_GIT_ARTIFACT_VERSION', 'Version of Git Artifact to download when it is not installed')]
  protected string $gitArtifactVersion = '1.11.1';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_GIT_ARTIFACT_SHA256', 'SHA-256 checksum of the download. Empty for the known or the published one')]
  protected string $gitArtifactChecksum = '';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_GIT_ARTIFACT_PATH', 'Writable directory to download Git Artifact to, and for the pinned host keys')]
  protected string $gitArtifactPath = '.artifacts/tmp';

  #[Setting('VORTEX_SSH_KNOWN_HOSTS', "Pinned SSH host keys, as lines of known_hosts with '\\n' between them")]
  protected string $sshKnownHosts = '';

  #[Setting('VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING', 'Connect without verifying the SSH host, when no host keys are pinned', secret: FALSE)]
  protected bool $isHostCheckOff = FALSE;

  #[Setting('VORTEX_SSH_ALLOW_LEGACY_KEY', 'Accept RSA and DSA SSH keys, and keys of an unknown type', secret: FALSE)]
  protected bool $isLegacyKeyAllowed = FALSE;

  #[Setting('VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE', 'Accept an SSH host without a post-quantum key exchange')]
  protected bool $isClassicalHandshakeAllowed = FALSE;

  /**
   * The SSH connection of the push, or NULL if the remote does not use SSH.
   */
  protected ?GitSsh $gitSsh = NULL;

  /**
   * Checks the settings and prepares the connection.
   *
   * @return list<string>
   *   Every problem, each naming its variable.
   */
  protected function checkArtifact(): array {
    $required = [
      'VORTEX_DEPLOY_ARTIFACT_SRC' => $this->artifactSource,
      'VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => $this->artifactRemote,
      'VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL' => $this->artifactUserEmail,
    ];
    $problems = array_map(static fn(string $variable): string => sprintf('%s is required to deploy an artifact, but it has no value.', $variable), array_keys($required, '', TRUE));

    if ($this->artifactCleanupPattern !== '' && $this->artifactCleanupAge < 1) {
      $problems[] = sprintf('VORTEX_DEPLOY_ARTIFACT_CLEANUP_AGE must be 1 or more, but it is "%d".', $this->artifactCleanupAge);
    }

    $source = $this->artifactSource === '' ? '' : $this->resolveDirectory($this->artifactSource);
    $root = $this->resolveDirectory($this->artifactRoot);

    if ($root === '') {
      $problems[] = sprintf('VORTEX_DEPLOY_ARTIFACT_ROOT is not a directory: "%s".', $this->artifactRoot);
    }
    elseif ($source === '' && $this->artifactSource !== '') {
      $problems[] = sprintf('VORTEX_DEPLOY_ARTIFACT_SRC is not a directory: "%s".', $this->artifactSource);
    }
    elseif ($source !== '' && (str_starts_with($root . '/', $source . '/') || str_starts_with($source . '/', $root . '/'))) {
      $problems[] = 'VORTEX_DEPLOY_ARTIFACT_SRC must be a copy of the code outside the project, because Git Artifact deletes files in it.';
    }

    if ($problems !== [] || !GitSsh::isSshRemote($this->artifactRemote)) {
      return $problems;
    }

    $file = $this->artifactSshFile === 'false' ? '' : $this->artifactSshFile;

    try {
      $key = SshKey::find($file, $this->artifactSshFingerprint, (string) getenv('HOME'));
    }
    catch (\RuntimeException $exception) {
      return [$exception->getMessage()];
    }

    $this->gitSsh = new GitSsh($this->findSshCommand(), $key, $file !== NULL || $this->artifactSshFingerprint !== '', $this->sshKnownHosts, $this->isHostCheckOff, $this->isLegacyKeyAllowed);

    return $this->gitSsh->findProblems(($this->variables->get('CI')->value ?? '') === 'true');
  }

  /**
   * Adds the steps.
   *
   * @param string $branch
   *   The branch to push to. It can have tokens.
   * @param bool $is_required
   *   Whether to fail when Git Artifact cannot tell which branch the code is
   *   from. It succeeds without a push otherwise.
   */
  protected function addArtifactSteps(string $branch, bool $is_required): void {
    $this->step('prepare-artifact', 'Add the Git repository to the built code', $this->prepareArtifact(...), 'the directory with the built code');
    $this->step('push-artifact', 'Push the built code', fn() => $this->pushArtifact($branch, $is_required), "the hosting's Git repository");
  }

  /**
   * Copies what Git Artifact needs to the built code.
   */
  protected function prepareArtifact(): void {
    $root = $this->resolveDirectory($this->artifactRoot);
    $source = $this->resolveDirectory($this->artifactSource);

    if (is_dir($root . '/.git')) {
      // A failed push leaves a branch that Git Artifact cannot create again.
      foreach ($this->findFiles($source . '/.git/refs') as $path) {
        unlink($path);
      }

      foreach ($this->findFiles($root . '/.git') as $path) {
        $this->copyFile($path, $source . substr($path, strlen($root)));
      }

      // Git does not recognize a repository without these directories, and
      // they can be empty.
      foreach (['objects', 'refs'] as $name) {
        if (!is_dir($source . '/.git/' . $name)) {
          mkdir($source . '/.git/' . $name, 0755, TRUE);
        }
      }
    }

    if (is_file($root . '/.gitignore.artifact')) {
      $this->copyFile($root . '/.gitignore.artifact', $source . '/.gitignore.artifact');
    }
  }

  /**
   * Runs Git Artifact.
   *
   * @param string $branch
   *   The branch to push to.
   * @param bool $is_required
   *   Whether a push has to happen.
   */
  protected function pushArtifact(string $branch, bool $is_required): void {
    $root = $this->resolveDirectory($this->artifactRoot);
    $source = $this->resolveDirectory($this->artifactSource);
    $command = [
      $this->createToolDownloader()->find($this->createGitArtifactTool()),
      $this->artifactRemote,
      '--root=' . $root,
      '--source=' . $source,
      '--branch=' . $branch,
      '--gitignore=' . $source . '/.gitignore.artifact',
      '--log=' . ($this->artifactLog === '' ? $root . '/deployment_log.txt' : $this->artifactLog),
    ];

    if ($is_required) {
      $command[] = '--fail-on-missing-branch';
    }

    if ($this->isClassicalHandshakeAllowed) {
      $command[] = '--allow-classical-kex';
    }

    if ($this->artifactCleanupPattern !== '') {
      array_push($command, '--cleanup-stale', '--cleanup-pattern=' . $this->artifactCleanupPattern, '--cleanup-age=' . $this->artifactCleanupAge);
    }

    $env = $this->getCommitter();
    $directory = new TemporaryDirectory($this->gitArtifactPath, 'git-artifact-ssh');

    if ($this->gitSsh instanceof GitSsh) {
      foreach ($this->gitSsh->findWarnings() as $warning) {
        $this->output->writeln(sprintf('<comment>%s</comment>', OutputFormatter::escape($warning)));
      }

      $env['GIT_SSH_COMMAND'] = $this->gitSsh->createCommand($directory->path);
    }

    $process = new Process([...$command, '-vvv'], env: $env, timeout: NULL);
    $lines = '';
    $process->run(function (string $type, string $data) use (&$lines): void {
      // A URL can arrive in 2 parts, so only complete lines are printed.
      $text = $lines . $data;
      $length = (int) strrpos("\n" . $text, "\n");
      $lines = substr($text, $length);
      $this->output->write(Redactor::redactUrls(substr($text, 0, $length)), FALSE, OutputInterface::OUTPUT_RAW);
    });
    $this->output->write(Redactor::redactUrls($lines), FALSE, OutputInterface::OUTPUT_RAW);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('Git Artifact failed with exit code %d.', $process->getExitCode()));
    }
  }

  /**
   * Describes Git Artifact.
   *
   * @return \DrevOps\VortexTooling\Tool
   *   The tool.
   */
  protected function createGitArtifactTool(): Tool {
    $known = ['1.11.1' => 'e6ad2dc44f90653aa609b95ca6b58cf28abacf3af9282f55368a96f48030cb03'];
    $checksum = $this->gitArtifactChecksum === '' ? $known[$this->gitArtifactVersion] ?? NULL : strtolower($this->gitArtifactChecksum);

    return new Tool(
      'git-artifact',
      $this->gitArtifactVersion,
      sprintf('https://github.com/drevops/git-artifact/releases/download/%s/git-artifact', $this->gitArtifactVersion),
      'https://api.github.com/repos/drevops/git-artifact/releases/tags/' . $this->gitArtifactVersion,
      $this->gitArtifactPath,
      'VORTEX_DEPLOY_ARTIFACT_GIT_ARTIFACT_PATH',
      $checksum,
    );
  }

  /**
   * Gets the committer that Git does not have yet.
   *
   * @return array<string, string>
   *   Values keyed by the name of Git's variable.
   */
  protected function getCommitter(): array {
    $env = [];

    foreach (['NAME' => $this->artifactUserName, 'EMAIL' => $this->artifactUserEmail] as $name => $value) {
      if ($this->runGit('config', '--get', 'user.' . strtolower($name)) === '') {
        $env['GIT_AUTHOR_' . $name] = $value;
        $env['GIT_COMMITTER_' . $name] = $value;
      }
    }

    return $env;
  }

  /**
   * Finds the SSH command that Git uses.
   *
   * GIT_SSH_COMMAND replaces the other 2 settings of Git, so their value has
   * to be a part of it.
   *
   * @return string
   *   The command line, for a shell.
   */
  protected function findSshCommand(): string {
    $command = trim((string) getenv('GIT_SSH_COMMAND')) ?: $this->runGit('config', '--get', 'core.sshCommand');

    if ($command !== '') {
      return $command;
    }

    $program = (string) getenv('GIT_SSH');

    return $program === '' ? 'ssh' : escapeshellarg($program);
  }

  /**
   * Runs Git in the project's repository.
   *
   * @param string ...$arguments
   *   The command and its arguments.
   *
   * @return string
   *   The output, or an empty string if the command failed.
   */
  protected function runGit(string ...$arguments): string {
    $directory = $this->resolveDirectory($this->artifactRoot);

    if ($directory === '') {
      return '';
    }

    $process = new Process(['git', ...array_values($arguments)], $directory);
    $process->run();

    return $process->isSuccessful() ? trim($process->getOutput()) : '';
  }

  /**
   * Resolves a directory.
   *
   * @param string $directory
   *   The directory, which can begin with '~'. Empty for the current one.
   *
   * @return string
   *   The absolute path, or an empty string if there is no such directory.
   */
  protected function resolveDirectory(string $directory): string {
    // A value that a CI configuration quotes is not expanded by the shell.
    $path = (string) realpath($directory === '' ? '.' : (string) preg_replace('/^~(?=\/|$)/', (string) getenv('HOME'), $directory));

    return is_dir($path) ? $path : '';
  }

  /**
   * Finds the files in a directory and in its subdirectories.
   *
   * @param string $directory
   *   The directory.
   *
   * @return list<string>
   *   The paths. Empty if there is no such directory.
   */
  protected function findFiles(string $directory): array {
    if (!is_dir($directory)) {
      return [];
    }

    $paths = [];

    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
      if ($file instanceof \SplFileInfo) {
        $paths[] = $file->getPathname();
      }
    }

    return $paths;
  }

  /**
   * Copies a file, and creates its directory.
   *
   * @param string $from
   *   Path of the file.
   * @param string $to
   *   Path of the copy.
   */
  protected function copyFile(string $from, string $to): void {
    // Git makes its objects read-only, and an earlier run leaves them there.
    if (is_file($to)) {
      @chmod($to, (int) fileperms($to) & 0777 | 0200);
    }

    if ((!is_dir(dirname($to)) && !@mkdir(dirname($to), 0755, TRUE)) || !@copy($from, $to)) {
      throw new \RuntimeException(sprintf('Cannot copy "%s" to "%s".', $from, $to));
    }
  }

}
