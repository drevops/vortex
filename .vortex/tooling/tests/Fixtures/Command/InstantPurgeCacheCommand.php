<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\PurgeCacheCommand;
use DrevOps\VortexTooling\HostingCli\AcquiaCli;
use DrevOps\VortexTooling\Tests\Fixtures\HostingCli\InstantAcquiaCli;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * The command with a clock that does not wait.
 */
#[AsCommand('purge cache', 'Clear the caches of an Acquia environment')]
class InstantPurgeCacheCommand extends PurgeCacheCommand {

  /**
   * Constructs the command.
   *
   * @param bool $hasTerminal
   *   Whether a person can answer.
   */
  public function __construct(protected bool $hasTerminal = FALSE) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function hasTerminal(): bool {
    return $this->hasTerminal;
  }

  /**
   * {@inheritdoc}
   */
  protected function createAcquiaCli(): AcquiaCli {
    return new InstantAcquiaCli($this->output, $this->createToolDownloader(), AcquiaCli::createTool($this->acquiaCliVersion, $this->acquiaCliPath), $this->acquiaKey, $this->acquiaSecret);
  }

}
