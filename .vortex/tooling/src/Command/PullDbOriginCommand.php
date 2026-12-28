<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\SignalGuard;
use DrevOps\VortexTooling\TemporaryDirectory;

/**
 * Base class of the internal commands that pull a dump from an origin.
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
   */
  public function __construct(protected HttpClient $http) {
    parent::__construct();
  }

  /**
   * Finds out when the data in the origin was taken.
   *
   * @return \DateTimeImmutable|null
   *   The time, or NULL if the origin does not say.
   */
  abstract protected function findTime(): ?\DateTimeImmutable;

  /**
   * Downloads the real data as plain SQL.
   *
   * @param string $path
   *   Path of an empty file that only its owner can read.
   */
  abstract protected function downloadRaw(string $path): void;

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $has_docker = $this->container->hasDocker();

    // The decision refuses this, so the origin is not asked.
    if ($this->sanitize && !$has_docker) {
      return $this->createFacts(PlaceType::Origin, NULL, NULL);
    }

    $time = $this->findTime();
    // A copy with a time in the future would stay the newest one.
    $this->time = $time?->getTimestamp() > time() + self::CLOCK_TOLERANCE ? NULL : $time;
    $this->copy = new Copy($this->getDataset(), $this->place->name, $this->sanitize, $this->time ?? new \DateTimeImmutable(), 'sql');

    return $this->createFacts(PlaceType::Origin, $this->getMark(), $this->time, $has_docker);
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

  /**
   * {@inheritdoc}
   */
  protected function download(string $path): void {
    SignalGuard::run(function () use ($path): void {
      if (!$this->sanitize) {
        CopyWriter::createPrivateFile($path);
        $this->downloadRaw($path);
        $this->checkDump($path);

        return;
      }

      $directory = new TemporaryDirectory(dirname($path), '.origin');
      $raw = $directory->path . '/raw.sql';
      CopyWriter::createPrivateFile($raw);
      $this->downloadRaw($raw);
      $this->checkDump($raw);
      $this->sanitizeDump($raw, $path);
    });
  }

}
