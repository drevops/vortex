<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Saves the migration database as a copy.
 */
#[AsCommand('export db2', 'Save the migration database as a copy')]
class ExportDb2Command extends ExportDbCommand {

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Db2;

}
