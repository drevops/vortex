<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\DatabaseImage;
use DrevOps\VortexTooling\DockerLogin;

/**
 * Reads the settings of a place in a container registry.
 *
 * @phpstan-require-extends \DrevOps\VortexTooling\Command\PullDbConfiguredCommand
 */
trait RegistryImageTrait {

  use DatabaseImageTrait;

  /**
   * Finds the settings that stop the image from being read.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  protected function findRegistryProblems(): array {
    $problems = $this->place->findMissing();

    if (($this->place->find('USER')->value ?? '') === '' xor ($this->place->find('PASS')->value ?? '') === '') {
      $problems[] = sprintf('%s and %s have to be set together. Leave both out to use the login of "vortex login registry".', $this->place->settingVariable('USER'), $this->place->settingVariable('PASS'));
    }

    if ($problems !== []) {
      return $problems;
    }

    try {
      DatabaseImage::getDepotImage($this->place);
    }
    catch (\UnexpectedValueException $exception) {
      return [$exception->getMessage()];
    }

    return [];
  }

  /**
   * Creates the login of the place for 1 call, so it is not kept longer.
   *
   * @return \DrevOps\VortexTooling\DockerLogin|null
   *   The login, or NULL to use Docker's own.
   */
  protected function createLogin(): ?DockerLogin {
    return DockerLogin::create($this->place, $this->variables, self::LOGIN_DIR);
  }

  /**
   * Explains that the registry does not have the image.
   *
   * @return string
   *   The explanation.
   */
  protected function explainMissingImage(): string {
    return sprintf('There is no image %s in %s.', DatabaseImage::getDepotImage($this->place), $this->place->getLabel());
  }

}
