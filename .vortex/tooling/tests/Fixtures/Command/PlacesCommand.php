<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Places;
use DrevOps\VortexTooling\Setting;

/**
 * A command that chooses its places with '--from' and '--to'.
 *
 * Prints the names of the places that it found.
 */
class PlacesCommand extends VortexCommand {

  #[Setting('VORTEX_DB_PULL_FROM', 'The place to pull from', option: 'from')]
  protected string $from;

  #[Setting('VORTEX_DB_PUSH_TO', 'The depots to push to', option: 'to')]
  protected ?array $to = NULL;

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    return array_merge(parent::startup(), (new Places($this->variables, Dataset::Db))->findProblems());
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $places = new Places($this->variables, Dataset::Db);
    $from = $places->find($this->from);
    $to = $this->to === NULL ? $places->getDepots() : $places->findDepots(array_values(array_filter($this->to, is_string(...))));

    $this->step('print-places', 'Print the places', function () use ($from, $to): void {
      $this->output->writeln(sprintf('from: %s %s', $from instanceof Place ? 'place' : 'environment', $from->name));
      $this->output->writeln('to: ' . implode(' ', array_keys($to)));
    });
  }

}
