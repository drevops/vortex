<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\Files\FileSource;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls the newest archive of files from a depot.
 */
#[AsCommand('pull files depot', 'Pull files from a depot')]
class PullFilesDepotCommand extends PullFilesPlaceCommand {

  /**
   * The archives in the depot.
   */
  protected Storage $storage;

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
   * Sets the depot to pull from.
   *
   * @param \DrevOps\VortexTooling\Place $place
   *   The depot.
   * @param bool $is_named
   *   Whether it was given on the command line.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  public function usePlace(Place $place, bool $is_named): array {
    $this->storage = Storage::create($place, $this->http) ?? throw new \LogicException(sprintf('%s does not hold files.', $place->getLabel()));
    $this->isPlaceNamed = $is_named;

    return [...$this->storage->findProblems(), ...$this->findAgeProblems()];
  }

  /**
   * {@inheritdoc}
   */
  protected function getLabel(): string {
    return $this->storage->place->getLabel();
  }

  /**
   * {@inheritdoc}
   */
  protected function getPlace(): Place {
    return $this->storage->place;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $names = $this->storage->listCopies();
    $this->copy = Copy::findNewest($names, $this->dataset, $this->sanitize);
    $found = $this->copy ?? Copy::findNewest($names, $this->dataset, !$this->sanitize);
    $mark = $found?->sanitized ? Mark::Sanitized : Mark::Raw;

    return $this->createPullFacts(PlaceType::DumpDepot, $found instanceof Copy ? $mark : NULL, $this->isTooOld($this->copy?->time));
  }

  /**
   * {@inheritdoc}
   */
  protected function checkConfiguration(Facts $facts): array {
    return (new ConfigurationCheck($this->variables))->findStaleCopy($this->storage->place, $this->copy);
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    $message = sprintf('There is no %s copy of the %s in %s', $this->getMark()->value, $this->dataset->describe(), $this->getLabel());

    return match ($decision->reason) {
      Reason::NoCopy => $message . '.',
      Reason::WrongMark => sprintf('%s, only %s ones.', $message, $this->sanitize ? 'raw' : 'sanitized'),
      default => parent::explain($decision),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function fetch(string $dir): FileSource {
    $path = $dir . '/archive';
    CopyWriter::createPrivateFile($path);
    $this->storage->download((string) $this->copy, $path);

    return $this->openArchive($path);
  }

}
