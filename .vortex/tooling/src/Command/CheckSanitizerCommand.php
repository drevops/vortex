<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Checks that the project's sanitizer rules fit the site's database.
 */
#[AsCommand('check sanitizer', "Check that the rules in 'sanitizer.yml' fit the site's database")]
class CheckSanitizerCommand extends VortexCommand {

  use SanitizerTrait;

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('check-rules', 'Check the sanitizer rules', $this->checkRules(...));
  }

  /**
   * Fails when a rule is wrong or names a column that the database lacks.
   */
  protected function checkRules(): void {
    $command = $this->container->wrap([$this->installSanitizer(), 'check', 'db', '--profile=site']);
    $process = $this->runProcess($command, $this->variables->all());

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('The check of the rules in sanitizer.yml failed with exit code %d.', $process->getExitCode()));
    }
  }

}
