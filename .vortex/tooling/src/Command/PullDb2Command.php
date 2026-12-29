<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Brings a copy of the migration database to where the command runs.
 */
#[AsCommand('pull db2', 'Bring a copy of the migration database here, without loading it')]
class PullDb2Command extends PullDbCommand {

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Db2;

}
