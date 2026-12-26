<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Setting;

/**
 * Prints a one-time login link for a command.
 */
trait LoginTrait {

  use AdminUserTrait;

  #[Setting('VORTEX_LOGIN_UNBLOCK_ADMIN', 'Unblock user 1 before the login link is printed', fallbacks: ['VORTEX_UNBLOCK_ADMIN'])]
  protected bool $unblockAdmin = TRUE;

  /**
   * Unblocks user 1, so the login link works.
   *
   * A failure is not reported: the link can work without this.
   */
  protected function unblockAdmin(): void {
    if (str_contains($this->captureDrush('pm:list', '--status=enabled')->getOutput(), 'password_policy')) {
      $this->captureDrush('sql:query', 'UPDATE `user__field_password_expiration` SET `field_password_expiration_value` = 0 WHERE `bundle` = "user" AND `entity_id` = 1;');
    }

    $name = $this->findAdminName();

    if ($name !== '') {
      // The name can start with a hyphen.
      $this->captureDrush('--', 'user:unblock', $name);
    }
  }

  /**
   * Prints a one-time login link of user 1.
   */
  protected function printLoginLink(): void {
    $this->drush('user:login');
  }

}
