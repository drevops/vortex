<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Named part of a command.
 */
class Step {

  /**
   * Constructs a step.
   *
   * @param string $name
   *   The name, unique in its command.
   * @param string $description
   *   What the step does.
   * @param \Closure $run
   *   The work. It throws an exception to fail the step.
   * @param string $changes
   *   What the step changes, such as 'the database'. Empty if nothing.
   */
  public function __construct(
    public readonly string $name,
    public readonly string $description,
    public readonly \Closure $run,
    public readonly string $changes = '',
  ) {}

}
