<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Storage\Storage;

/**
 * Base class of the internal commands that pull a dump from a depot.
 *
 * Each command lists the names in a depot of its provider and downloads 1 of
 * them.
 */
abstract class PullDbDumpCommand extends PullDbConfiguredCommand {

  use DownloadCopyTrait;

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
  protected function collectFacts(): Facts {
    $names = $this->storage->listCopies();
    $this->copy = Copy::findNewest($names, $this->place->dataset, $this->sanitize);
    $found = $this->copy ?? Copy::findNewest($names, $this->place->dataset, !$this->sanitize);

    return $this->createFacts(PlaceType::DumpDepot, $found instanceof Copy ? ($found->sanitized ? Mark::Sanitized : Mark::Raw) : NULL, $this->copy?->time);
  }

  /**
   * {@inheritdoc}
   */
  protected function download(string $path): void {
    $this->storage->download((string) $this->copy, $path);
  }

}
