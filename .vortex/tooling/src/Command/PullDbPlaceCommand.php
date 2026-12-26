<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Base class of the internal commands that pull a database from a depot.
 *
 * The application does not register them, so nobody can type one. Each command
 * lists the names in a depot of its provider and downloads 1 of them.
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
   * Lists the names in the depot.
   *
   * @return list<string>
   *   The names, without a path. Names that are not of copies can be included.
   */
  abstract protected function listNames(): array;

  /**
   * Downloads a file from the depot.
   *
   * @param string $name
   *   The name, as listNames() returned it.
   * @param string $path
   *   Path to save it to.
   */
  abstract protected function download(string $name, string $path): void;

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

    $problems = $place->findMissing(TRUE);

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
    return ['From' => $this->getPlaceLabel(), 'Copy' => (string) $this->copy];
  }

  /**
   * Gets the path that the copy has on this machine after the pull.
   *
   * @return string
   *   The path. It is known after collectFacts().
   */
  public function getPath(): string {
    return Copy::getDir($this->variables, $this->place->dataset) . '/' . $this->copy;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $names = array_filter($this->listNames(), static fn(string $name): bool => Copy::parse($name)?->extension === 'sql');
    $this->copy = Copy::findNewest($names, $this->place->dataset, $this->sanitize);

    $mark = $this->sanitize ? Mark::Sanitized : Mark::Raw;
    $other_mark = $this->sanitize ? Mark::Raw : Mark::Sanitized;
    $has_other = Copy::findNewest($names, $this->place->dataset, !$this->sanitize) instanceof Copy;

    return new Facts(
      Operation::Pull,
      Location::detect($this->variables->all()),
      dataset: $this->place->dataset,
      place: PlaceType::DumpDepot,
      isPlaceNamed: $this->isPlaceNamed,
      mark: $mark,
      isMarkNamed: isset($this->settings->findGiven($this->input)['VORTEX_DB_PULL_SANITIZE']),
      copy: $this->copy instanceof Copy ? $mark : ($has_other ? $other_mark : NULL),
      isCopyTooOld: $this->copy instanceof Copy && $this->maxAgeHours !== NULL && time() - $this->copy->time->getTimestamp() > $this->maxAgeHours * 3600,
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    $mark = $this->sanitize ? 'sanitized' : 'raw';

    return match ($decision->reason) {
      Reason::NoCopy => sprintf('There is no %s copy of the database in %s.', $mark, $this->getPlaceLabel()),
      Reason::WrongMark => sprintf('There is no %s copy of the database in %s, only %s ones.', $mark, $this->getPlaceLabel(), $this->sanitize ? 'raw' : 'sanitized'),
      Reason::CopyTooOld => sprintf('The newest %s copy in %s is older than %d hours: %s.', $mark, $this->getPlaceLabel(), $this->maxAgeHours, $this->copy),
      default => parent::explain($decision),
    };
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

    $this->step('download-copy', sprintf('Download %s from %s', $name, $this->getPlaceLabel()), function () use ($name, $path): void {
      CopyWriter::savePulled($path, fn(string $temporary) => $this->download($name, $temporary));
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

  /**
   * Gets the name of the depot for people.
   *
   * @return string
   *   The name and the provider, such as 'depot2 (s3)'.
   */
  protected function getPlaceLabel(): string {
    return sprintf('%s (%s)', $this->place->name, $this->place->provider->value);
  }

}
