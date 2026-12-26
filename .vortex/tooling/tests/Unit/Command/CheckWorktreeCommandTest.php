<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\CheckWorktreeCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Tests for the 'check worktree' command.
 *
 * It runs in a real Git repository, so Git itself reports the changes.
 */
#[CoversClass(CheckWorktreeCommand::class)]
#[Group('cli')]
class CheckWorktreeCommandTest extends CommandTestCase {

  /**
   * Path of the Git of this machine.
   */
  protected string $git;

  protected function setUp(): void {
    // The parent hides the programs of this machine.
    $this->git = (string) (new ExecutableFinder())->find('git');

    parent::setUp();

    // Git must not find a repository above the directory of the test.
    self::envSet('GIT_CEILING_DIRECTORIES', self::$tmp . PATH_SEPARATOR . realpath(self::$tmp));
    self::envSet('COLUMNS', '1000');
    mkdir('project');
    chdir('project');
  }

  #[DataProvider('dataProviderCheck')]
  public function testCheck(array $env, array $files, array $expected, bool $fails = FALSE, bool $is_repository = TRUE): void {
    self::envSetMultiple($env);
    symlink($this->git, self::$tmp . '/bin/git');

    if ($is_repository) {
      $this->createRepository();
    }

    foreach ($files as $path => $content) {
      $this->append($path, $content);
    }

    $tester = $this->runCommand(['command' => 'check worktree']);

    $output = $tester->getDisplay() . $tester->getErrorOutput();
    $this->assertSame($fails ? 1 : 0, $tester->getStatusCode(), $output);
    $this->assertStringContainsOrNot($output, [...$expected, $fails ? '! [ OK ]' : '* [ OK ] check-worktree']);
  }

  public static function dataProviderCheck(): array {
    $failure = '* The build left changes in the working tree.';

    return [
      'clean working tree' => [[], [], ['! The build left changes in the working tree.']],
      'modified tracked file' => [
        [],
        ['composer.json' => "Modified by the build.\n"],
        [
          '* The build modified or created these files:',
          '*  M composer.json',
          '* Run "ahoy build" locally and commit the resulting changes.',
          '* Add paths that are generated during the build and are not committed to VORTEX_CHECK_WORKTREE_CHANGES_IGNORE.',
          $failure,
        ],
        TRUE,
      ],
      'untracked file' => [[], ['build-manifest.json' => '{}'], ['* ?? build-manifest.json', $failure], TRUE],
      'untracked file that the Git configuration hides' => [
        ['GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'status.showUntrackedFiles', 'GIT_CONFIG_VALUE_0' => 'no'],
        ['build-manifest.json' => '{}'],
        ['* ?? build-manifest.json', $failure],
        TRUE,
      ],
      'file ignored by Git' => [[], ['.logs/build.log' => 'log'], ['! .logs']],
      'files written by the pipeline' => [
        [],
        [
          'docker-compose.yml' => "# Processed to run in CI.\n",
          'web/sites/default/docker-compose.yml' => 'services: {}',
          'db_cache_branch' => 'develop',
          'db_cache_fallback_yes' => 'yes',
          'db_cache_timestamp' => '20260101',
          'codecov' => 'binary',
          'codecov.SHA256SUM' => 'sum',
          'codecov.SHA256SUM.sig' => 'sig',
        ],
        [
          '* Ignoring "docker-compose.yml".',
          '* Ignoring "*/docker-compose.yml".',
          '* Ignoring "db_cache_*".',
          '* Ignoring "codecov".',
          '* Ignoring "codecov.SHA256SUM".',
          '* Ignoring "codecov.SHA256SUM.sig".',
        ],
      ],
      'Codecov configuration is not left out' => [[], ['codecov.yml' => 'coverage: {}'], ['* ?? codecov.yml', $failure], TRUE],
      'custom list' => [
        ['VORTEX_CHECK_WORKTREE_CHANGES_IGNORE' => 'build-manifest.json'],
        ['build-manifest.json' => '{}'],
        ['* Ignoring "build-manifest.json".'],
      ],
      'custom list replaces the shipped one' => [
        ['VORTEX_CHECK_WORKTREE_CHANGES_IGNORE' => 'build-manifest.json'],
        ['docker-compose.yml' => "# Processed to run in CI.\n"],
        ['*  M docker-compose.yml', '! Ignoring "docker-compose.yml".', $failure],
        TRUE,
      ],
      'blank entries are skipped' => [
        ['VORTEX_CHECK_WORKTREE_CHANGES_IGNORE' => ' , build-manifest.json , '],
        ['build-manifest.json' => '{}'],
        ['* Ignoring "build-manifest.json".', '! Ignoring "".'],
      ],
      'list of separators checks every path' => [
        ['VORTEX_CHECK_WORKTREE_CHANGES_IGNORE' => ','],
        ['docker-compose.yml' => "# Processed to run in CI.\n"],
        ['! Ignoring ', '*  M docker-compose.yml', $failure],
        TRUE,
      ],
      'outside a repository' => [[], [], ['* The current directory is not a Git repository.'], TRUE, FALSE],
    ];
  }

  public function testMissingGit(): void {
    $tester = $this->runCommand(['command' => 'check worktree']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString("Command 'git' is not available.", $tester->getErrorOutput());
  }

  public function testStatusFailure(): void {
    $this->createPrograms(['git'], ['git status *' => ['', 128]]);

    $tester = $this->runCommand(['command' => 'check worktree']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Unable to read the working tree status.', $tester->getErrorOutput());
  }

  /**
   * Creates a Git repository with committed files in the current directory.
   */
  protected function createRepository(): void {
    $this->append('.gitignore', ".logs\n");
    $this->append('composer.json', "{}\n");
    $this->append('docker-compose.yml', "services: {}\n");

    foreach ([['init', '--quiet'], ['add', '--all'], ['-c', 'user.name=Test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false', 'commit', '--quiet', '--message=Initial']] as $arguments) {
      (new Process([$this->git, ...$arguments]))->mustRun();
    }
  }

  /**
   * Appends to a file, and creates it if it does not exist.
   *
   * @param string $path
   *   The path.
   * @param string $content
   *   The content.
   */
  protected function append(string $path, string $content): void {
    if (!is_dir(dirname($path))) {
      mkdir(dirname($path), 0755, TRUE);
    }

    file_put_contents($path, $content, FILE_APPEND);
  }

}
