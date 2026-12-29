<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\HttpClient;

/**
 * Base class of the internal commands that make a dump from an origin.
 *
 * An origin has real data. A sanitized copy is made on this machine, in a
 * spare database.
 */
abstract class PullDbOriginCommand extends PullDbConfiguredCommand {

  use DownloadCopyTrait;
  use SpareDatabaseTrait;

  /**
   * Seconds that the clock of a server can be ahead.
   */
  const CLOCK_TOLERANCE = 300;

  /**
   * When the data was taken. NULL if that is not known before the download.
   */
  protected ?\DateTimeImmutable $time = NULL;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   * @param \DrevOps\VortexTooling\Dataset|null $dataset
   *   The dataset to pull, or NULL for the one without a number.
   */
  public function __construct(protected HttpClient $http, ?Dataset $dataset = NULL) {
    parent::__construct($dataset);
  }

  /**
   * Finds out when the data in the origin was taken.
   *
   * @return \DateTimeImmutable|null
   *   The time, or NULL if the origin does not say.
   */
  abstract protected function findTime(): ?\DateTimeImmutable;

  /**
   * Gets what the origin holds.
   *
   * @return \DrevOps\VortexTooling\Decision\PlaceType
   *   The type of the place.
   */
  protected function getPlaceType(): PlaceType {
    return PlaceType::Origin;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $has_docker = $this->container->hasDocker();

    // The decision refuses this, so the origin is not asked.
    if ($this->sanitize && !$has_docker) {
      return $this->createFacts($this->getPlaceType(), NULL, NULL);
    }

    $time = $this->findTime();
    // A copy with a time in the future would stay the newest one.
    $this->time = $time?->getTimestamp() > time() + self::CLOCK_TOLERANCE ? NULL : $time;
    $this->copy = new Copy($this->dataset, $this->place->name, $this->sanitize, $this->time ?? new \DateTimeImmutable(), 'sql');

    return $this->createFacts($this->getPlaceType(), $this->getMark(), $this->time, $has_docker);
  }

  /**
   * {@inheritdoc}
   */
  public function describePlace(): array {
    $details = parent::describePlace();

    if (!$this->time instanceof \DateTimeImmutable) {
      $details['Copy'] .= ', with the time of the download';
    }

    return $details;
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    // The name has the time of the download in it.
    return $this->time instanceof \DateTimeImmutable ? parent::getCopy() : sprintf('a new %s copy from %s', $this->getMark()->value, $this->getLabel());
  }

  /**
   * {@inheritdoc}
   */
  protected function describeDownload(): string {
    return sprintf('Download %s from %s', $this->copy, $this->getLabel()) . ($this->sanitize ? ', and sanitize it in a spare database' : '');
  }

}
