<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Turns the signals that stop a program into an exception.
 *
 * PHP does not run 'finally' blocks and destructors when a signal stops it.
 */
class SignalGuard {

  /**
   * Runs work that has to clean up after itself.
   *
   * @param \Closure $work
   *   The work. Without the 'pcntl' extension, a signal stops it at once.
   */
  public static function run(\Closure $work): void {
    // @codeCoverageIgnoreStart
    if (!function_exists('pcntl_signal') || !function_exists('pcntl_async_signals')) {
      $work();

      return;
    }
    // @codeCoverageIgnoreEnd

    $signals = [SIGINT, SIGTERM, SIGHUP];
    $handlers = array_map(pcntl_signal_get_handler(...), $signals);
    $is_async = pcntl_async_signals(TRUE);

    $stop = static function (int $signal) use ($signals): never {
      // Another signal must not stop the cleanup, or the programs that it runs.
      array_map(static fn(int $signal): bool => pcntl_signal($signal, SIG_IGN), $signals);

      throw new \RuntimeException(sprintf('The command was stopped by signal %d.', $signal));
    };

    try {
      array_map(static fn(int $signal): bool => pcntl_signal($signal, $stop), $signals);
      $work();
    }
    finally {
      array_map(pcntl_signal(...), $signals, $handlers);
      pcntl_async_signals($is_async);
    }
  }

}
