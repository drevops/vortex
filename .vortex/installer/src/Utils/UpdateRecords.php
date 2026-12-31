<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Utils;

/**
 * Location of the records an installation writes into the project.
 */
class UpdateRecords {

  /**
   * Prefix of the records directory, followed by the installed version.
   */
  const DIR_PREFIX = '.artifacts/vortex-update-';

  /**
   * Get the records directory of a version.
   *
   * @param string $version
   *   Version the installation installs, which can be a branch name.
   *
   * @return string
   *   Directory relative to the project root.
   */
  public static function dir(string $version): string {
    return self::DIR_PREFIX . str_replace('/', '-', $version);
  }

}
