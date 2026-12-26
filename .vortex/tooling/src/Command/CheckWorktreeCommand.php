<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Checks that a build left no uncommitted or untracked files.
 */
#[AsCommand('check worktree', 'Fail when the build changed files in the working tree')]
class CheckWorktreeCommand extends VortexCommand {

  /**
   * Git pathspec patterns of the files to leave out.
   *
   * The defaults are the files that the CI pipeline itself writes. They exist
   * only during a CI run, so '.gitignore' does not list them.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_CHECK_WORKTREE_CHANGES_IGNORE', 'Paths to leave out, as Git pathspec patterns', option: 'ignore')]
  protected array $ignore = [
    'docker-compose.yml',
    '*/docker-compose.yml',
    'db_cache_*',
    'codecov',
    'codecov.SHA256SUM',
    'codecov.SHA256SUM.sig',
  ];

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('check-worktree', 'Check the working tree', $this->checkWorktree(...));
  }

  /**
   * Fails when Git reports changes.
   */
  protected function checkWorktree(): void {
    $this->requireProgram('git');

    if (!$this->capture(['git', 'rev-parse', '--is-inside-work-tree'])->isSuccessful()) {
      throw new \RuntimeException('The current directory is not a Git repository.');
    }

    foreach ($this->ignore as $pattern) {
      $this->printNote(sprintf('Ignoring "%s".', $pattern));
    }

    $excluded = array_map(static fn(string $pattern): string => ':(exclude)' . $pattern, $this->ignore);
    $status = $this->capture(['git', 'status', '--porcelain', '--untracked-files=normal', '--', '.', ...$excluded]);

    if (!$status->isSuccessful()) {
      throw new \RuntimeException('Unable to read the working tree status.');
    }

    if ($status->getOutput() === '') {
      return;
    }

    $this->printNote('The build modified or created these files:');
    $this->output->write($status->getOutput(), FALSE, OutputInterface::OUTPUT_RAW);
    $this->printNote('Run "ahoy build" locally and commit the resulting changes.');
    $this->printNote('Add paths that are generated during the build and are not committed to VORTEX_CHECK_WORKTREE_CHANGES_IGNORE.');

    throw new \RuntimeException('The build left changes in the working tree.');
  }

}
