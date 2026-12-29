<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Loads a copy into the migration database.
 */
#[AsCommand('import db2', 'Load a copy into the migration database')]
class ImportDb2Command extends ImportDbCommand {

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Db2;

}
