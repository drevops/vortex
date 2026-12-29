<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Traits;

use DrevOps\VortexTooling\Copy;

/**
 * Moves the shared storage of Acquia into the directory of a test.
 */
trait AcquiaStorageTrait {

  /**
   * Sets the directory that has the storage of every environment.
   *
   * @param string $dir
   *   The directory.
   */
  protected static function setAcquiaStorage(string $dir = '/mnt/gfs'): void {
    (new \ReflectionProperty(Copy::class, 'acquiaStorage'))->setValue(NULL, $dir);
  }

}
