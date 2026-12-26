<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Sanitizes the site's database in place.
 */
#[AsCommand('sanitize db', "Sanitize the site's database in place. Never on Production")]
class SanitizeDbCommand extends VortexCommand {

  use DatabaseSanitizerTrait;

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $location = Location::detect($this->variables->all());

    // Production is refused, so its database is not read.
    return new Facts(Operation::Sanitize, $location, hasData: $location !== Location::Production && $this->hasTables());
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->isUnsanitized = TRUE;
    $this->listSanitizeSteps();
  }

}
