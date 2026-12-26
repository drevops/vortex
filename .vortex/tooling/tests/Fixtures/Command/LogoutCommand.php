<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\LogoutTrait;
use DrevOps\VortexTooling\Command\VortexCommand;

/**
 * A command that blocks user 1.
 */
class LogoutCommand extends VortexCommand {

  use LogoutTrait;

  /**
   * Constructs the command.
   */
  public function __construct() {
    parent::__construct('logout');
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('block-admin', 'Block user 1', $this->logOut(...));
  }

}
