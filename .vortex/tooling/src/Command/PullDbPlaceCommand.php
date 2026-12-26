<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\DataFlow;
use DrevOps\VortexTooling\DataFlowType;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentKind;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Setting;

/**
 * Base class of the internal commands that pull a database from a depot.
 *
 * The application does not register them, so nobody can type one. Each command
 * finds the newest copy in a depot of its provider and brings it here.
 */
abstract class PullDbPlaceCommand extends VortexCommand {

  #[Setting('VORTEX_DB_PULL_SANITIZE', 'Pull a sanitized copy, not real data', flags: ['sanitized' => '1', 'raw' => '0'])]
  protected bool $sanitize = TRUE;

  #[Setting('VORTEX_DB_PULL_MAX_AGE_HOURS', 'Stop when the name of the copy says that it is older than this. Empty for no check', option: 'max-age-hours')]
  protected ?int $maxAgeHours = NULL;

  /**
   * The depot to pull from.
   */
  protected Place $place;

  /**
   * Whether the depot was given on the command line.
   */
  protected bool $isPlaceNamed = FALSE;

  /**
   * The newest copy with the right mark, or NULL if there is none.
   */
  protected ?Copy $copy = NULL;

  /**
   * Finds the settings that stop the depot from being used.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  abstract protected function findPlaceProblems(): array;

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
    $this->place = $place;
    $this->isPlaceNamed = $is_named;

    $problems = $this->findPlaceProblems();

    if ($this->maxAgeHours !== NULL && $this->maxAgeHours < 0) {
      $problems[] = sprintf('VORTEX_DB_PULL_MAX_AGE_HOURS must be 0 or more, but it is "%d".', $this->maxAgeHours);
    }

    return $problems;
  }

  /**
   * Describes the depot and the copy for the approval details.
   *
   * @return array<string, string>
   *   The details, keyed by label.
   */
  public function describePlace(): array {
    $details = ['From' => $this->place->getLabel(), 'Copy' => (string) $this->copy];

    $flow = new DataFlow($this->variables);
    $type = $flow->getType($this->place->dataset);
    $kind = EnvironmentKind::detect($this->variables->all());

    if ($type instanceof DataFlowType && !$flow->includesPull($kind, $this->place->dataset, $this->place, $this->sanitize ? Mark::Sanitized : Mark::Raw)) {
      $details['Break glass'] = sprintf('yes, this pull is not part of the data flow (%s)', $type->value);
    }

    return $details;
  }

  /**
   * Gets the path that the copy has on this machine after the pull.
   *
   * @return string
   *   The path, which is known after collectFacts(). An empty string for a
   *   copy that is not a file.
   */
  public function getPath(): string {
    return '';
  }

  /**
   * Creates the facts about a pull from the depot.
   *
   * @param \DrevOps\VortexTooling\Decision\PlaceType $type
   *   What the depot holds.
   * @param \DrevOps\VortexTooling\Decision\Mark|null $copy
   *   The mark of the copy in the depot, or NULL if there is none.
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
      dataset: $this->place->dataset,
      place: $type,
      isPlaceNamed: $this->isPlaceNamed,
      mark: $this->sanitize ? Mark::Sanitized : Mark::Raw,
      isMarkNamed: isset($this->settings->findGiven($this->input)['VORTEX_DB_PULL_SANITIZE']),
      copy: $copy,
      isCopyTooOld: $time instanceof \DateTimeInterface && $this->maxAgeHours !== NULL && time() - $time->getTimestamp() > $this->maxAgeHours * 3600,
      hasDocker: $has_docker,
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    return (string) $this->copy;
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    $mark = $this->sanitize ? 'sanitized' : 'raw';

    return match ($decision->reason) {
      Reason::NoCopy => sprintf('There is no %s copy of the database in %s.', $mark, $this->place->getLabel()),
      Reason::WrongMark => sprintf('There is no %s copy of the database in %s, only %s ones.', $mark, $this->place->getLabel(), $this->sanitize ? 'raw' : 'sanitized'),
      Reason::CopyTooOld => sprintf('The newest %s copy in %s is older than %d hours: %s.', $mark, $this->place->getLabel(), $this->maxAgeHours, $this->copy),
      default => parent::explain($decision),
    };
  }

}
