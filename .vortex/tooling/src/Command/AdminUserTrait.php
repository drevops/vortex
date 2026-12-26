<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

/**
 * Finds the site's user 1 for a command.
 */
trait AdminUserTrait {

  /**
   * Finds the name of user 1.
   *
   * @return string
   *   The name, or an empty string if it cannot be read.
   */
  protected function findAdminName(): string {
    $output = $this->captureDrush('sql:query', "SELECT name FROM `users_field_data` WHERE `uid` = '1';")->getOutput();

    return trim(explode("\n", trim($output))[0]);
  }

}
