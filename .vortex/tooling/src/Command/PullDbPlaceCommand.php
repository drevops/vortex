<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\DataFlow;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentKind;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Setting;

/**
 * Base class of the internal commands that pull data from a place.
 *
 * The application does not register them, so nobody can type one. Each command
 * finds 1 copy in its place and brings it here.
 */
abstract class PullDbPlaceCommand extends VortexCommand {

  #[Setting('VORTEX_DB_PULL_SANITIZE', 'Pull a sanitized copy, not real data', flags: ['sanitized' => '1', 'raw' => '0'])]
  protected bool $sanitize = TRUE;

  #[Setting('VORTEX_DB_PULL_MAX_AGE_HOURS', 'Stop when the name of the copy says that it is older than this. Empty for no check', option: 'max-age-hours')]
  protected ?int $maxAgeHours = NULL;

  /**
   * Whether the place was given on the command line.
   */
  protected bool $isPlaceNamed = FALSE;

  /**
   * The copy to pull, or NULL if there is none.
   */
  protected ?Copy $copy = NULL;

  /**
   * The data flow of the project.
   */
  protected DataFlow $flow;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\Dataset|null $dataset
   *   The dataset to pull, or NULL for the one without a number.
   */
  public function __construct(?Dataset $dataset = NULL) {
    $this->dataset = $dataset ?? $this->dataset;

    parent::__construct();
  }

  /**
   * Gets the name of the place for a person.
   *
   * @return string
   *   The name, such as 'depot (s3)'.
   */
  abstract protected function getLabel(): string;

  /**
   * Gets the place to look for in the data flow.
   *
   * @return \DrevOps\VortexTooling\Place|\DrevOps\VortexTooling\EnvironmentName
   *   The place.
   */
  abstract protected function getPlace(): Place|EnvironmentName;

  /**
   * Sets the data flow to compare the pull with.
   *
   * @param \DrevOps\VortexTooling\DataFlow $flow
   *   The data flow of the project.
   */
  public function useDataFlow(DataFlow $flow): void {
    $this->flow = $flow;
  }

  /**
   * Checks whether the pull is part of the data flow.
   *
   * @return bool
   *   TRUE if it is.
   */
  protected function isInDataFlow(): bool {
    return $this->flow->includesPull(EnvironmentKind::detect($this->variables->all()), $this->dataset, $this->getPlace(), $this->getMark());
  }

  /**
   * Describes the place and the copy for the approval details.
   *
   * @return array<string, string>
   *   The details, keyed by label.
   */
  public function describePlace(): array {
    $details = ['From' => $this->getLabel(), 'Copy' => (string) $this->copy];

    if (!$this->isInDataFlow()) {
      $details['Break glass'] = sprintf('yes, this pull is not part of the data flow (%s)', $this->flow->getType($this->dataset)?->value);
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
   * {@inheritdoc}
   */
  protected function checkConfiguration(Facts $facts): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    return (string) $this->copy;
  }

  /**
   * Gets the mark that the copy has to have.
   *
   * @return \DrevOps\VortexTooling\Decision\Mark
   *   The mark.
   */
  public function getMark(): Mark {
    return $this->sanitize ? Mark::Sanitized : Mark::Raw;
  }

  /**
   * Checks whether the mark was given on the command line.
   *
   * @return bool
   *   TRUE if it was.
   */
  protected function isMarkNamed(): bool {
    return isset($this->settings->findGiven($this->input)[$this->dataset->variable('PULL_SANITIZE')]);
  }

  /**
   * Checks whether a copy is older than the pull accepts.
   *
   * @param \DateTimeInterface|null $time
   *   When the copy was taken, or NULL if that is not known.
   *
   * @return bool
   *   TRUE if it is.
   */
  protected function isTooOld(?\DateTimeInterface $time): bool {
    return $time instanceof \DateTimeInterface && $this->maxAgeHours !== NULL && time() - $time->getTimestamp() > $this->maxAgeHours * 3600;
  }

  /**
   * Finds the problems of the setting with the age.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  protected function findAgeProblems(): array {
    return $this->maxAgeHours !== NULL && $this->maxAgeHours < 0 ? [sprintf('%s must be 0 or more, but it is "%d".', $this->dataset->variable('PULL_MAX_AGE_HOURS'), $this->maxAgeHours)] : [];
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return match ($decision->reason) {
      Reason::CopyTooOld => sprintf('The newest %s copy in %s is older than %d hours: %s.', $this->getMark()->value, $this->getLabel(), $this->maxAgeHours, $this->copy),
      default => parent::explain($decision),
    };
  }

}
