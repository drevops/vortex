<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * A variable's value and the place it came from.
 */
class Variable {

  /**
   * Constructs a variable.
   *
   * @param string $value
   *   The value. An empty string is a value.
   * @param string $source
   *   The place the value came from, such as '.env'.
   */
  public function __construct(
    public readonly string $value,
    public readonly string $source,
  ) {}

}
