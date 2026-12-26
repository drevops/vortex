<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Runs a Drush command that a person wrote.
 */
#[AsCommand('drush', 'Run Drush')]
class DrushCommand extends VortexCommand {

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('arguments', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'The Drush command, its arguments and its options');
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    return new Facts(Operation::Execute, Location::detect($this->variables->all()));
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $arguments = array_values(array_filter((array) $this->input->getArgument('arguments'), is_string(...)));

    $this->step('run-drush', 'Run Drush', fn(): string => $this->drush(...$arguments), changes: 'whatever the command changes');
  }

}
