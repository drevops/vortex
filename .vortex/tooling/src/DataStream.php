<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Reads data from code that writes it, without keeping all of it.
 */
class DataStream {

  /**
   * Runs a writer, and pauses it each time it has written a part.
   *
   * @param \Closure $produce
   *   Receives a closure to call with each part.
   *
   * @return \Generator<int, string>
   *   The parts. An exception of the writer is thrown here.
   */
  public static function read(\Closure $produce): \Generator {
    $fiber = new \Fiber(static function () use ($produce): void {
      $produce(static function (string $data): void {
        \Fiber::suspend($data);
      });
    });

    $data = $fiber->start();

    while (!$fiber->isTerminated()) {
      yield is_string($data) ? $data : '';

      $data = $fiber->resume();
    }
  }

}
