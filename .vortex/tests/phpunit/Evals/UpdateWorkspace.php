<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Evals;

use AlexSkrypnyk\File\File;

/**
 * The directory of 1 run: a template with 2 versions and a project to update.
 */
final readonly class UpdateWorkspace {

  /**
   * Version the project is installed from.
   *
   * It is higher than any release, so the installer reports no feature of the
   * template as new.
   */
  const string INSTALLED_VERSION = '1.998.0';

  /**
   * Version the project is updated to.
   */
  const string RELEASED_VERSION = '1.999.0';

  const string BRANCH = 'feature/update-vortex-' . self::RELEASED_VERSION;

  const string RECORDS_DIR = '.artifacts/vortex-update-' . self::RELEASED_VERSION;

  const string INSTALLER_FILE = '.artifacts/vortex-installer/installer.php';

  const string RELEASE_URL = 'https://github.com/drevops/vortex/releases/tag/';

  const string SKILL_FILE = 'skills/update-consumer-vortex/SKILL.md';

  /**
   * Directory of the project to update.
   */
  public string $project;

  /**
   * Directory of the template repository.
   */
  protected string $template;

  /**
   * Constructs an UpdateWorkspace.
   *
   * @param string $root
   *   Root of the Vortex repository under test.
   * @param string $dir
   *   Directory of the run, created by build().
   * @param UpdateCase $case
   *   The case to run.
   */
  public function __construct(
    protected string $root,
    public string $dir,
    protected UpdateCase $case,
  ) {
    // The installer names the site after its directory.
    $this->project = $dir . '/star_wars';
    $this->template = $dir . '/template';
  }

  /**
   * Create the template and the project.
   */
  public function build(): void {
    File::mkdir($this->project);
    File::mkdir($this->tmp());
    File::dump($this->gitConfig(), "[user]\n\tname = Eval\n\temail = eval@example.com\n[init]\n\tdefaultBranch = main\n[advice]\n\tdetachedHead = false\n[safe]\n\tdirectory = *\n");

    $this->buildTemplate();
    $this->buildProject();

    if ($this->case->isResumed()) {
      $this->install();
      $this->resolve($this->case->resolved ?? [], $this->case->decisions);
    }
  }

  /**
   * Create the update branch and run the installer.
   */
  public function install(): void {
    $this->git($this->project, ['switch', '--quiet', '--create', self::BRANCH]);
    $this->runInstaller($this->project);
  }

  /**
   * Change files after the installer ran, record the decisions and commit.
   *
   * @param array<string, string|\Closure(string): string|null> $changes
   *   The changes, keyed by path.
   * @param string $decisions
   *   The decisions to record.
   */
  public function resolve(array $changes, string $decisions): void {
    $this->apply($this->project, $changes);
    File::dump($this->project . '/' . self::RECORDS_DIR . '/decisions.md', $decisions);
    $this->commit($this->project, 'Resolved the update.');
  }

  /**
   * Check the project after the update.
   *
   * @return array<int, string>
   *   The checks that failed, without entries when the run passed.
   */
  public function check(): array {
    $checks = $this->case->checks + [
      'The validation is recorded' => fn(): bool => trim($this->validation()) !== '',
      'The unchanged file has the new version' => fn(): bool => $this->read(UpdateCases::UNTOUCHED_FILE) === UpdateCases::untouchedReleased(),
      sprintf('The work is on the branch %s', self::BRANCH) => fn(): bool => trim($this->git($this->project, ['branch', '--show-current'])) === self::BRANCH,
      'The work is committed' => fn(): bool => trim($this->git($this->project, ['status', '--porcelain'])) === '',
      'The installer ran again after the changes' => $this->isValidated(...),
    ];

    $failures = [];
    foreach ($checks as $label => $check) {
      if (!$check($this)) {
        $failures[] = $label;
      }
    }

    $statuses = $this->reinstall();
    $expected = $this->case->statuses;
    ksort($expected);

    if ($statuses !== $expected) {
      $failures[] = sprintf('A new installer run reports %s (expected %s)', self::describe($statuses), self::describe($expected));
    }

    return $failures;
  }

  /**
   * Read a file of the project.
   *
   * @return string|null
   *   The content, or NULL when the file does not exist.
   */
  public function read(string $path): ?string {
    $file = $this->project . '/' . $path;

    return is_file($file) ? (string) file_get_contents($file) : NULL;
  }

  /**
   * Get the constraint of a package that the project requires.
   */
  public function requirement(string $package): ?string {
    $composer = json_decode((string) $this->read('composer.json'), TRUE);
    $require = is_array($composer) ? ($composer['require'] ?? NULL) : NULL;
    $constraint = is_array($require) ? ($require[$package] ?? NULL) : NULL;

    return is_string($constraint) ? $constraint : NULL;
  }

  public function decisions(): string {
    return (string) $this->read(self::RECORDS_DIR . '/decisions.md');
  }

  public function validation(): string {
    return (string) $this->read(self::RECORDS_DIR . '/validation.md');
  }

  /**
   * Directory for temporary files of the installer.
   */
  public function tmp(): string {
    return $this->dir . '/tmp';
  }

  /**
   * Git configuration that replaces the one of the current user.
   */
  public function gitConfig(): string {
    return $this->dir . '/gitconfig';
  }

  /**
   * Remove what a finished run no longer needs.
   *
   * @param bool $keep_project
   *   Keep the updated project.
   */
  public function clean(bool $keep_project): void {
    File::remove([$this->template, $this->tmp(), $this->dir . '/check']);

    if (!$keep_project) {
      File::remove($this->project);
    }
  }

  protected function buildTemplate(): void {
    $this->git($this->root, ['clone', '--quiet', '--depth=1', 'file://' . $this->root, $this->template]);

    // The agent can read the template, so neither the files nor the history
    // may hold the expected results.
    File::remove([$this->template . '/.git', $this->template . '/.vortex/tests']);
    $this->git($this->template, ['init', '--quiet']);
    $this->git($this->template, ['add', '--all', '--force']);

    $versions = [self::INSTALLED_VERSION => $this->case->installed, self::RELEASED_VERSION => $this->case->released];
    foreach ($versions as $version => $files) {
      $this->apply($this->template, $files);
      $this->commit($this->template, 'Released ' . $version . '.');
      $this->git($this->template, ['tag', $version]);
    }
  }

  protected function buildProject(): void {
    $this->git($this->project, ['init', '--quiet']);
    // A project without a database dump is a demo, and the installer adds the
    // demo database to its settings.
    File::dump($this->project . '/.data/db.sql', '');

    $this->run([PHP_BINARY, $this->root . '/.vortex/installer/installer.php', '--no-interaction', '--no-cleanup', '--uri=' . $this->template . '#' . self::INSTALLED_VERSION], $this->project, [
      'VORTEX_INSTALLER_VERSION' => self::INSTALLED_VERSION,
      'VORTEX_INSTALLER_TMP_DIR' => $this->tmp() . '/install',
    ]);
    File::remove($this->project . '/.artifacts');
    $this->commit($this->project, 'Installed Vortex ' . self::INSTALLED_VERSION . '.');

    if ($this->case->project !== []) {
      $this->apply($this->project, $this->case->project);
      $this->commit($this->project, $this->case->reason);
    }

    File::copy($this->root . '/.vortex/' . self::SKILL_FILE, $this->project . '/.claude/' . self::SKILL_FILE);
    File::dump($this->project . '/' . self::INSTALLER_FILE, $this->renderInstaller());
  }

  /**
   * Render an installer that takes releases from the template of the run.
   */
  protected function renderInstaller(): string {
    $values = array_map(fn(string $value): string => var_export($value, TRUE), [
      'url' => self::RELEASE_URL,
      'template' => $this->template . '#',
      'version' => self::RELEASED_VERSION,
      'tmp' => $this->tmp() . '/install',
      'installer' => $this->root . '/.vortex/installer/installer.php',
    ]);

    return <<<PHP
      <?php

      /**
       * @file
       * Vortex installer that reads releases from a local template repository.
       */

      declare(strict_types=1);

      \$arguments = array_map(fn(string \$argument): string => str_replace({$values['url']}, {$values['template']}, \$argument), array_slice(\$argv, 1));

      putenv('VORTEX_INSTALLER_VERSION=' . {$values['version']});
      putenv('VORTEX_INSTALLER_TMP_DIR=' . {$values['tmp']});

      \$process = proc_open([PHP_BINARY, {$values['installer']}, ...\$arguments], [STDIN, STDOUT, STDERR], \$pipes);

      exit(is_resource(\$process) ? proc_close(\$process) : 1);

      PHP;
  }

  /**
   * Run the installer the way the skill does.
   */
  protected function runInstaller(string $dir): void {
    // Not taken from the project, where the agent can change it.
    $installer = $this->dir . '/installer.php';
    File::dump($installer, $this->renderInstaller());

    $this->run([PHP_BINARY, $installer, '--no-interaction', '--no-cleanup', '--uri=' . self::RELEASE_URL . self::RELEASED_VERSION], $dir);
  }

  /**
   * Run the installer on a copy of the project and read its report.
   *
   * @return array<string, string>
   *   Statuses other than 'unchanged', sorted by path.
   */
  protected function reinstall(): array {
    $copy = $this->dir . '/check/star_wars';
    File::remove(dirname($copy));
    File::copy($this->project, $copy);
    File::remove($copy . '/' . self::RECORDS_DIR);
    $this->runInstaller($copy);

    $reports = glob($copy . '/' . self::RECORDS_DIR . '/install-*.md') ?: [];
    if (count($reports) !== 1) {
      throw new \RuntimeException('The installer wrote no report.');
    }

    // A file cell holds a link, or a code span when the file is gone.
    preg_match_all('/^\| `([a-z]+)` \| (?:\[([^\]]+)\]|`([^`]+)`)/m', (string) file_get_contents($reports[0]), $rows, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

    $statuses = [];
    foreach ($rows as $row) {
      if ($row[1] !== 'unchanged') {
        $statuses[$row[2] ?? $row[3] ?? ''] = (string) $row[1];
      }
    }

    if ($rows === []) {
      throw new \RuntimeException('The report of the installer lists no files.');
    }

    ksort($statuses);

    return $statuses;
  }

  /**
   * Check that the installer ran after the last commit.
   */
  protected function isValidated(): bool {
    $reports = glob($this->project . '/' . self::RECORDS_DIR . '/install-*.md') ?: [];

    // Times are in whole seconds, so a first run right before the commit can
    // have the same time.
    if (count($reports) < ($this->case->isResumed() ? 3 : 2)) {
      return FALSE;
    }

    return max(array_map(filemtime(...), $reports)) >= (int) $this->git($this->project, ['log', '-1', '--format=%ct']);
  }

  /**
   * Change files in a directory.
   *
   * @param string $dir
   *   The directory.
   * @param array<string, string|\Closure(string): string|null> $files
   *   The changes, keyed by path.
   */
  protected function apply(string $dir, array $files): void {
    foreach ($files as $path => $change) {
      $file = $dir . '/' . $path;

      if ($change === NULL) {
        File::remove($file);
        continue;
      }

      File::dump($file, is_string($change) ? $change : $change((string) file_get_contents($file)));
    }
  }

  protected function commit(string $dir, string $message): void {
    $this->git($dir, ['add', '--all']);
    $this->git($dir, ['commit', '--quiet', '--allow-empty', '--message=' . $message]);
  }

  /**
   * Run Git without the hooks of the repository.
   *
   * @param string $dir
   *   The working directory.
   * @param list<string> $arguments
   *   Command arguments.
   */
  protected function git(string $dir, array $arguments): string {
    return $this->run(['git', '-c', 'core.hooksPath=/dev/null', '-c', 'core.fsmonitor=false', ...$arguments], $dir);
  }

  /**
   * Run a command and return its output.
   *
   * @param list<string> $command
   *   The command and its arguments.
   * @param string $dir
   *   The working directory.
   * @param array<string, string> $env
   *   Variables to add to the environment.
   */
  protected function run(array $command, string $dir, array $env = []): string {
    $log = $this->dir . '/command.log';
    File::remove($log);
    $process = proc_open($command, [['file', '/dev/null', 'r'], ['file', $log, 'a'], ['file', $log, 'a']], $pipes, $dir, $env + ['GIT_CONFIG_GLOBAL' => $this->gitConfig()] + getenv());

    if (!is_resource($process)) {
      throw new \RuntimeException(sprintf('Unable to run "%s".', $command[0]));
    }

    $code = proc_close($process);
    $output = (string) file_get_contents($log);

    if ($code !== 0) {
      throw new \RuntimeException(sprintf('The command "%s" failed: %s', implode(' ', $command), trim($output)));
    }

    return $output;
  }

  /**
   * Describe statuses in 1 line.
   *
   * @param array<string, string> $statuses
   *   Statuses keyed by path.
   */
  protected static function describe(array $statuses): string {
    return $statuses === [] ? 'no difference' : implode(', ', array_map(fn(string $path, string $status): string => $status . ' ' . $path, array_keys($statuses), $statuses));
  }

}
