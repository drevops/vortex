<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\SignalGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/**
 * Tests that work cleans up when a signal stops it.
 */
#[CoversClass(SignalGuard::class)]
#[Group('cli')]
#[RequiresPhpExtension('pcntl')]
#[RequiresPhpExtension('posix')]
class SignalGuardTest extends UnitTestCase {

  #[DataProvider('dataProviderSignal')]
  public function testSignal(int $signal): void {
    $handler = pcntl_signal_get_handler($signal);
    $is_clean = FALSE;

    try {
      SignalGuard::run(static function () use ($signal, &$is_clean): void {
        try {
          posix_kill(posix_getpid(), $signal);
          usleep(1000);
        }
        finally {
          // A second signal does not stop the cleanup.
          posix_kill(posix_getpid(), $signal);
          usleep(1000);
          $is_clean = TRUE;
        }
      });
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertSame(sprintf('The command was stopped by signal %d.', $signal), $exception->getMessage());
    }

    $this->assertTrue($is_clean);
    $this->assertSame($handler, pcntl_signal_get_handler($signal));
  }

  public static function dataProviderSignal(): array {
    return [
      'interrupt' => [2],
      'terminate' => [15],
      'closed terminal' => [1],
    ];
  }

  public function testWork(): void {
    $is_done = FALSE;

    SignalGuard::run(static function () use (&$is_done): void {
      $is_done = TRUE;
    });

    $this->assertTrue($is_done);
  }

}
