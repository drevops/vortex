<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Runs a program that a person wrote, where the site's tools are.
 */
#[AsCommand('exec', 'Run a program where the site runs')]
class ExecCommand extends VortexCommand {

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('arguments', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'The program, its arguments and its options');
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
    $command_line = array_values(array_filter((array) $this->input->getArgument('arguments'), is_string(...)));

    $this->step('run-program', 'Run the program', function () use ($command_line): void {
      $process = $this->runSiteProcess($command_line);

      if (!$process->isSuccessful()) {
        // The arguments can hold secrets.
        throw new \RuntimeException(sprintf('The program "%s" failed with exit code %d.', $command_line[0] ?? '', $process->getExitCode()));
      }
    }, changes: 'whatever the program changes');
  }

}
