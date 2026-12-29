<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Saves the migration files as a copy, which is a directory.
 */
#[AsCommand('export files2', 'Save the migration files as a copy')]
class ExportFiles2Command extends ExportFilesCommand {

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Files2;

}
