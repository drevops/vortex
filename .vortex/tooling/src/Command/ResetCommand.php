<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Directory;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Brings the project back to the state of a fresh clone.
 */
#[AsCommand('reset', 'Remove dependencies and built files')]
class ResetCommand extends VortexCommand {

  #[Setting('VORTEX_RESET_HARD', 'Also go back to the last commit, and remove every file that is not in it', flags: ['hard' => '1'])]
  protected bool $isHard = FALSE;

  #[Setting('WEBROOT', 'Name of the web root directory')]
  protected string $webroot = 'web';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('ignored', InputArgument::IS_ARRAY, 'Has no effect, so the word "hard" without the dashes removes no work');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    // Without a name, the patterns match the project's own directories.
    if (trim($this->webroot, './') === '') {
      $problems[] = 'WEBROOT must be the name of a directory, but it is empty.';
    }

    if ($this->isHard && (new ExecutableFinder())->find('git') === NULL) {
      $problems[] = "Command 'git' is not available.";
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    return new Facts(Operation::Write, Location::detect($this->variables->all()));
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('remove-dependencies', 'Remove dependencies and built assets', $this->removeDependencies(...), changes: 'the web root');
    $this->step('remove-node-modules', 'Remove every node_modules directory', $this->removeNodeModules(...), changes: 'npm packages');

    if ($this->isHard) {
      $this->step('remove-ignored-files', 'Remove the files that Git ignores', $this->removeIgnoredFiles(...), changes: 'ignored files');
      $this->step('reset-files', 'Reset the files to the last commit', fn() => $this->runGit('Failed to reset repository files.', 'reset', '--hard'), changes: 'committed files');
      $this->step('remove-untracked-files', 'Remove the untracked files', fn() => $this->runGit('Failed to remove untracked files.', 'clean', '-f', '-d', '--exclude=/vendor'), changes: 'untracked files');
      $this->step('remove-empty-directories', 'Remove the empty directories', $this->removeEmptyDirectories(...), changes: 'empty directories');
    }

    // The application runs from this directory, so nothing can follow it.
    $this->step('remove-vendor', 'Remove the vendor directory', $this->removeVendor(...), changes: 'Composer packages');
  }

  /**
   * Removes what Composer and the theme build put in the web root.
   */
  protected function removeDependencies(): void {
    foreach (['core', 'profiles/contrib', 'modules/contrib', 'themes/contrib', 'themes/custom/*/build'] as $pattern) {
      foreach (glob(sprintf('./%s/%s', $this->webroot, $pattern)) ?: [] as $path) {
        Directory::remove($path);
      }
    }
  }

  /**
   * Removes the 'node_modules' directories at any depth.
   */
  protected function removeNodeModules(): void {
    Directory::walk('.', static function (\SplFileInfo $item): bool {
      if ($item->getPathname() === './vendor') {
        return FALSE;
      }

      if ($item->isLink() || !$item->isDir() || $item->getFilename() !== 'node_modules') {
        return TRUE;
      }

      Directory::remove($item->getPathname());

      return FALSE;
    });
  }

  /**
   * Removes the files that '.gitignore' lists.
   */
  protected function removeIgnoredFiles(): void {
    $paths = ['.', ':(exclude)vendor'];
    $output = $this->capture(['git', 'ls-files', '--others', '-i', '--exclude-from=.gitignore', '-z', '--', ...$paths])->getOutput();

    foreach (array_filter(explode("\0", $output), static fn(string $file): bool => $file !== '') as $file) {
      Directory::remove(rtrim($file, '/'));
    }
  }

  /**
   * Runs Git.
   *
   * @param string $failure
   *   The error message when Git fails.
   * @param string ...$arguments
   *   The Git command and its arguments.
   */
  protected function runGit(string $failure, string ...$arguments): void {
    if (!$this->runProcess(['git', ...array_values($arguments)], $this->variables->all())->isSuccessful()) {
      throw new \RuntimeException($failure);
    }
  }

  /**
   * Removes the directories that are empty or hold only empty directories.
   */
  protected function removeEmptyDirectories(): void {
    $dirs = [];

    Directory::walk('.', static function (\SplFileInfo $item) use (&$dirs): bool {
      if ($item->isLink() || !$item->isDir() || in_array($item->getPathname(), ['./.git', './vendor'], TRUE)) {
        return FALSE;
      }

      $dirs[] = $item->getPathname();

      return TRUE;
    });

    // Children come before their parents, which can become empty.
    foreach (array_reverse($dirs) as $dir) {
      if (scandir($dir) === ['.', '..']) {
        @rmdir($dir);
      }
    }
  }

  /**
   * Removes the 'vendor' directory.
   */
  protected function removeVendor(): void {
    // Running a program loads the classes that a project's 'after' script
    // needs, before their files are gone.
    if (!$this->runProcess(['rm', '-rf', './vendor'], $this->variables->all())->isSuccessful()) {
      throw new \RuntimeException('Failed to remove the vendor directory.');
    }
  }

}
