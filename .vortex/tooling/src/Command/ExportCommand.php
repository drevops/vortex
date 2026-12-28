<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Directory;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Base class of the commands that save the site's data as a copy.
 *
 * Each command declares the settings of '$sanitize' and '$keepDays'.
 */
abstract class ExportCommand extends VortexCommand {

  /**
   * Whether the exported data is sanitized.
   */
  protected bool $sanitize = TRUE;

  /**
   * Days to keep sanitized exports, or NULL to keep them all.
   */
  protected ?int $keepDays = NULL;

  /**
   * The name or the path of the copy, or NULL for a new name.
   */
  protected ?string $target = NULL;

  /**
   * The directory that keeps the copies.
   */
  protected string $dir;

  /**
   * The path of the copy to write.
   */
  protected string $path;

  /**
   * The path that the scripts of the export get.
   */
  protected string $scriptPath;

  /**
   * Gets the dataset to export.
   *
   * @return \DrevOps\VortexTooling\Dataset
   *   The dataset.
   */
  abstract protected function getDataset(): Dataset;

  /**
   * Reads the arguments from the command line.
   *
   * @throws \UnexpectedValueException
   *   If the copy cannot be what was asked for.
   */
  abstract protected function readArguments(): void;

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    if ($this->keepDays !== NULL && $this->keepDays < 0) {
      $problems[] = sprintf('%s must be 0 or more, but it is "%d".', $this->getDataset()->variable('EXPORT_KEEP_DAYS'), $this->keepDays);
    }

    try {
      $this->dir = Copy::getDir($this->variables, $this->getDataset());
      $this->readArguments();
    }
    catch (\UnexpectedValueException $exception) {
      $problems[] = $exception->getMessage();
    }

    return $problems;
  }

  /**
   * Gets the path of a name or a path.
   *
   * @param string $target
   *   A name in the directory with the copies, or a path with a slash.
   *
   * @return string
   *   The path.
   */
  protected function resolve(string $target): string {
    return str_contains($target, '/') ? $target : rtrim($this->dir, '/') . '/' . $target;
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    // A new name has the time in it.
    return $this->target !== NULL ? $this->path : sprintf('a new %s copy in %s', $this->sanitize ? 'sanitized' : 'raw', $this->dir);
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    return parent::describe($decision, $facts) + ['Copy' => $this->describeCopy()];
  }

  /**
   * Describes the copy to write for the approval details.
   *
   * @return string
   *   The path.
   */
  protected function describeCopy(): string {
    return $this->path;
  }

  /**
   * Runs the script that replaces the export with a temporary path to write to.
   *
   * @param \Closure $run
   *   Runs the script.
   * @param string $path
   *   The temporary path.
   */
  protected function runForPath(\Closure $run, string $path): void {
    $this->scriptPath = $path;

    try {
      $run();
    }
    finally {
      $this->scriptPath = $this->path;
    }
  }

  /**
   * Checks whether the date of the copy says that it was exported here.
   *
   * @return bool
   *   TRUE if it does, or if the copy has another name.
   */
  protected function hasExportDate(): bool {
    clearstatcache();
    $name = basename($this->path);

    return !Copy::parse($name) instanceof Copy || Copy::isExport($name, (int) filemtime($this->path));
  }

  /**
   * Adds the step that removes the old exports, if they are not all kept.
   */
  protected function addCleanupStep(): void {
    $days = $this->keepDays;

    if ($days !== NULL) {
      $this->step('remove-old-copies', sprintf('Remove sanitized exports older than %d days, but not the newest one', $days), fn() => $this->removeOldCopies($days), changes: 'the copies on this machine');
    }
  }

  /**
   * Removes the sanitized exports that are too old.
   *
   * @param int $days
   *   The age to keep, in days.
   */
  protected function removeOldCopies(int $days): void {
    foreach (Copy::findOldExports($this->dir, $this->getDataset(), new \DateTimeImmutable('@' . (time() - $days * 86400))) as $copy) {
      $path = $this->resolve((string) $copy);
      Directory::remove($path);
      clearstatcache();

      if (file_exists($path)) {
        throw new \RuntimeException(sprintf('Unable to remove %s.', $path));
      }

      $this->output->writeln('       ' . OutputFormatter::escape('Removed ' . $path));
    }
  }

}
