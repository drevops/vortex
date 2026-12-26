<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Hosting;
use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\Setting;

/**
 * Tells a command which hosting the project uses.
 */
trait HostingTrait {

  #[Setting('VORTEX_HOSTING', "The project's hosting: lagoon or acquia. Empty for none")]
  protected string $hosting = '';

  /**
   * Gets the project's hosting.
   *
   * @return \DrevOps\VortexTooling\Decision\Hosting
   *   The hosting.
   */
  protected function getHosting(): Hosting {
    return match ($this->hosting) {
      '' => Hosting::None,
      'lagoon' => Hosting::Lagoon,
      'acquia' => Hosting::Acquia,
      default => throw new \RuntimeException(sprintf('VORTEX_HOSTING must be lagoon or acquia, but it is "%s".', Redactor::redactUrls($this->hosting))),
    };
  }

}
