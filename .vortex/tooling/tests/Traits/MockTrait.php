<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Traits;

use phpmock\phpunit\PHPMock;

/**
 * Replaces PHP functions in a namespace.
 */
trait MockTrait {

  use PHPMock;

  /**
   * Replaces a function for the rest of the test.
   *
   * @param string $function_name
   *   The function, such as 'php_uname'.
   * @param string $namespace
   *   The namespace that calls the function.
   * @param callable $callback
   *   The replacement.
   */
  protected function registerMock(string $function_name, string $namespace, callable $callback): void {
    $this->getFunctionMock($namespace, $function_name)->expects($this->any())->willReturnCallback($callback);
  }

  /**
   * Makes sleep() return at once.
   */
  protected function mockSleep(): void {
    $this->registerMock('sleep', 'DrevOps\VortexTooling', static fn(int $seconds): int => 0);
  }

}
