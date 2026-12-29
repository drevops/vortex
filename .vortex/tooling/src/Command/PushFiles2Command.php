<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Sends the migration files to the depots.
 */
#[AsCommand('push files2', 'Send the migration files to the depots, sanitized while they are sent')]
class PushFiles2Command extends PushFilesCommand {

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Files2;

}
