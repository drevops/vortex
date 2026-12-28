<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\PlaceKind;

/**
 * Base class of the internal commands that pull from a depot or an origin.
 *
 * Each of these places has its own settings, which name its provider.
 */
abstract class PullDbConfiguredCommand extends PullDbPlaceCommand {

  /**
   * The depot or the origin to pull from.
   */
  protected Place $place;

  /**
   * Finds the settings that stop the place from being used.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  abstract protected function findPlaceProblems(): array;

  /**
   * Sets the place to pull from.
   *
   * @param \DrevOps\VortexTooling\Place $place
   *   The depot or the origin.
   * @param bool $is_named
   *   Whether it was given on the command line.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  public function usePlace(Place $place, bool $is_named): array {
    $this->place = $place;
    $this->isPlaceNamed = $is_named;

    return [...$this->findPlaceProblems(), ...$this->findAgeProblems()];
  }

  /**
   * {@inheritdoc}
   */
  protected function getLabel(): string {
    return $this->place->getLabel();
  }

  /**
   * {@inheritdoc}
   */
  protected function getPlace(): Place {
    return $this->place;
  }

  /**
   * {@inheritdoc}
   */
  protected function getDataset(): Dataset {
    return $this->place->dataset;
  }

  /**
   * Creates the facts about a pull from the place.
   *
   * @param \DrevOps\VortexTooling\Decision\PlaceType $type
   *   What the place is, and what it holds.
   * @param \DrevOps\VortexTooling\Decision\Mark|null $copy
   *   The mark of the copy in the place, or NULL if there is none.
   * @param \DateTimeInterface|null $time
   *   When the copy was taken, or NULL if that is not known.
   * @param bool $has_docker
   *   Whether Docker can be used here.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected function createFacts(PlaceType $type, ?Mark $copy, ?\DateTimeInterface $time, bool $has_docker = FALSE): Facts {
    return new Facts(
      Operation::Pull,
      Location::detect($this->variables->all()),
      dataset: $this->getDataset(),
      place: $type,
      isPlaceNamed: $this->isPlaceNamed,
      mark: $this->getMark(),
      isMarkNamed: $this->isMarkNamed(),
      copy: $copy,
      isCopyTooOld: $this->isTooOld($time),
      hasDocker: $has_docker,
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkConfiguration(Facts $facts): array {
    // Only a depot is filled by a nightly job.
    return $this->place->kind === PlaceKind::Depot ? (new ConfigurationCheck($this->variables))->findStaleCopy($this->place, $this->copy) : [];
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    $mark = $this->getMark()->value;

    return match ($decision->reason) {
      Reason::NoCopy => sprintf('There is no %s copy of the database in %s.', $mark, $this->getLabel()),
      Reason::WrongMark => sprintf('There is no %s copy of the database in %s, only %s ones.', $mark, $this->getLabel(), $this->sanitize ? 'raw' : 'sanitized'),
      default => parent::explain($decision),
    };
  }

}
