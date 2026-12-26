<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Storage\FtpStorage;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls a database from a depot on an FTP server.
 */
#[AsCommand('pull db ftp', 'Pull a database from a depot on an FTP server')]
class PullDbFtpCommand extends PullDbPlaceCommand {

  /**
   * {@inheritdoc}
   */
  protected function createStorage(Place $place): Storage {
    return new FtpStorage($place);
  }

}
