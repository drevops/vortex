<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * What an environment does with 1 place, or that it deploys.
 */
class AccessNeed {

  /**
   * Constructs a need.
   *
   * @param \DrevOps\VortexTooling\Place|\DrevOps\VortexTooling\EnvironmentName|null $target
   *   The place, or NULL for a deployment.
   * @param bool $isRequired
   *   Whether the environment cannot do its part without it. Otherwise the
   *   access is allowed, and a missing one is not a problem.
   * @param bool $isRead
   *   Whether the environment reads the place.
   * @param bool $isWrite
   *   Whether the environment has to be able to change the place.
   * @param bool $canWrite
   *   Whether a key that can change the place is allowed.
   */
  public function __construct(
    public readonly Place|EnvironmentName|null $target,
    public readonly bool $isRequired,
    public readonly bool $isRead,
    public readonly bool $isWrite,
    public readonly bool $canWrite,
  ) {}

  /**
   * Gets the name that 2 needs of the same target share.
   *
   * @param \DrevOps\VortexTooling\Place|\DrevOps\VortexTooling\EnvironmentName|null $target
   *   The place, or NULL for a deployment.
   *
   * @return string
   *   The variable of a place, the name of an environment, or 'deploy'.
   */
  public static function getKey(Place|EnvironmentName|null $target): string {
    return match (TRUE) {
      $target instanceof Place => $target->variable,
      $target instanceof EnvironmentName => 'environment ' . $target->name,
      default => 'deploy',
    };
  }

  /**
   * Combines this need with another one of the same target.
   *
   * @param self $other
   *   The other need.
   *
   * @return self
   *   A need that covers both.
   */
  public function merge(self $other): self {
    return new self(
      $this->target,
      $this->isRequired || $other->isRequired,
      $this->isRead || $other->isRead,
      $this->isWrite || $other->isWrite,
      $this->canWrite || $other->canWrite,
    );
  }

}
