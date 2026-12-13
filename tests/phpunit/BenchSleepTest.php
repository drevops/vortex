<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Benchmark spike: stands in for a long unit test suite.
 *
 * Sleeps for BENCH_PHPUNIT_SECONDS from .bench.env.
 */
#[Group('bench')]
class BenchSleepTest extends TestCase {

  /**
   * Sleeps for the configured time.
   */
  public function testSleep(): void {
    $file = dirname(__DIR__, 2) . '/.bench.env';

    if (!file_exists($file)) {
      $this->markTestSkipped('No .bench.env file.');
    }

    $config = parse_ini_file($file) ?: [];
    $seconds = (int) ($config['BENCH_PHPUNIT_SECONDS'] ?? 0);

    sleep($seconds);

    $this->addToAssertionCount(1);
  }

}
