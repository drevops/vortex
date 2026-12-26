<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Prints a one-time login link of user 1.
 */
#[AsCommand('login', 'Unblock user 1 and print a one-time login link')]
class LoginCommand extends VortexCommand {

  use LoginTrait;

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    if ($this->unblockAdmin) {
      $this->step('unblock-admin', 'Unblock user 1', $this->unblockAdmin(...), changes: 'user 1');
    }

    $this->step('print-login-link', 'Print a login link', $this->printLoginLink(...));
  }

}
