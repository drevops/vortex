<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * The ways that data leaves Production.
 */
enum DataFlowType: string {

  case RawPull = 'raw pull';
  case SanitizedPull = 'sanitized pull';
  case SanitizedPush = 'sanitized push';
  case SanitizedPushWithImage = 'sanitized push with an image';

  /**
   * Checks whether data is pulled from where it is made.
   *
   * @return bool
   *   TRUE for a pull, FALSE when Production pushes to a depot.
   */
  public function isPull(): bool {
    return $this === self::RawPull || $this === self::SanitizedPull;
  }

}
