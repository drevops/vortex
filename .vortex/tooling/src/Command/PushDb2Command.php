<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Sends a copy of the migration database to the depots.
 */
#[AsCommand('push db2', 'Send a copy of the migration database that is already here to the depots')]
class PushDb2Command extends PushDbCommand {

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Db2;

}
