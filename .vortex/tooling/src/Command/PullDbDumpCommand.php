<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Base class of the internal commands that pull a dump from a depot.
 *
 * Each command lists the names in a depot of its provider and downloads 1 of
 * them.
 */
abstract class PullDbDumpCommand extends PullDbPlaceCommand {

  /**
   * The files in the depot.
   */
  protected Storage $storage;

  /**
   * Creates the object that reads the depot.
   *
   * @param \DrevOps\VortexTooling\Place $place
   *   The depot.
   *
   * @return \DrevOps\VortexTooling\Storage\Storage
   *   The files in the depot.
   */
  abstract protected function createStorage(Place $place): Storage;

  /**
   * {@inheritdoc}
   */
  protected function findPlaceProblems(): array {
    $this->storage = $this->createStorage($this->place);

    return $this->storage->findProblems();
  }

  /**
   * {@inheritdoc}
   */
  public function getPath(): string {
    return Copy::getDir($this->variables, $this->place->dataset) . '/' . $this->copy;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $names = $this->storage->listCopies();
    $this->copy = Copy::findNewest($names, $this->place->dataset, $this->sanitize);
    $found = $this->copy ?? Copy::findNewest($names, $this->place->dataset, !$this->sanitize);

    return $this->createFacts(PlaceType::DumpDepot, $found instanceof Copy ? ($found->sanitized ? Mark::Sanitized : Mark::Raw) : NULL, $this->copy?->time);
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $name = (string) $this->copy;
    $path = $this->getPath();
    $contract = new Contract($path . ' is complete and is the copy pulled last', fn(): bool => $this->isPulledLast($path), ['VORTEX_STEP_FILE' => $path]);

    if ($this->isHere($path)) {
      $this->step('use-copy', sprintf('Use %s, which is already here', $name), function () use ($path): void {
        CopyWriter::markPulled($path);
        $this->printPath($path);
      }, changes: 'the date of the copy', contract: $contract);

      return;
    }

    $this->step('download-copy', sprintf('Download %s from %s', $name, $this->place->getLabel()), function () use ($name, $path): void {
      CopyWriter::savePulled($path, fn(string $temporary) => $this->storage->download($name, $temporary));
      $this->printPath($path);
    }, changes: 'the copies on this machine', contract: $contract);
  }

  /**
   * Checks that a copy is complete and is the one that was pulled last.
   *
   * @param string $path
   *   Path of the copy.
   *
   * @return bool
   *   TRUE if it was pulled last. A copy that is not complete throws.
   */
  protected function isPulledLast(string $path): bool {
    CopyWriter::check($path);

    return (string) Copy::findPulledLast(dirname($path), $this->place->dataset) === basename($path);
  }

  /**
   * Checks whether a complete copy is already on this machine.
   *
   * @param string $path
   *   Path of the copy.
   *
   * @return bool
   *   TRUE if it is.
   */
  protected function isHere(string $path): bool {
    try {
      CopyWriter::check($path);
    }
    catch (\RuntimeException) {
      return FALSE;
    }

    return TRUE;
  }

  /**
   * Prints where the copy is.
   *
   * @param string $path
   *   Path of the copy.
   */
  protected function printPath(string $path): void {
    $this->output->writeln('       ' . OutputFormatter::escape('Copy: ' . $path));
  }

}
