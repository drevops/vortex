<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Setting;

/**
 * Blocks the site's user 1 for a command.
 */
trait LogoutTrait {

  use AdminUserTrait;

  #[Setting('VORTEX_LOGOUT_BLOCK_ADMIN', 'Block user 1', fallbacks: ['VORTEX_UNBLOCK_ADMIN'])]
  protected bool $blockAdmin = TRUE;

  /**
   * Blocks user 1, unless the setting turns it off.
   */
  protected function logOut(): void {
    $name = $this->blockAdmin ? $this->findAdminName() : '';

    if ($name === '') {
      return;
    }

    // The name can start with a hyphen.
    $process = $this->captureDrush('--', 'user:block', $name);
    $this->output->write($process->getOutput() . $process->getErrorOutput());

    if (!$process->isSuccessful()) {
      throw new \RuntimeException('Failed to block admin user.');
    }
  }

}
