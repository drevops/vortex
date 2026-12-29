<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Brings the files that a migration reads to their directory.
 */
#[AsCommand('pull files2', 'Bring the migration files to their directory')]
class PullFiles2Command extends PullFilesCommand {

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Files2;

}
