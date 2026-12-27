<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * What an environment can be allowed to do in the data flow.
 */
enum Access {

  // Read the place that 'VORTEX_<dataset>_PULL_FROM' names.
  case ReadSource;

  case ReadOrigin;

  // A dump depot is on ftp or s3.
  case ReadDumpDepot;

  case WriteDumpDepot;

  // An image depot is a registry.
  case ReadImageDepot;

  case WriteImageDepot;

  case Deploy;

  /**
   * Checks whether the access changes a depot.
   *
   * @return bool
   *   TRUE if it does.
   */
  public function isWrite(): bool {
    return $this === self::WriteDumpDepot || $this === self::WriteImageDepot;
  }

}
