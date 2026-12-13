<?php

/**
 * @file
 * Drupal context for Behat testing.
 */

declare(strict_types=1);

use Behat\Step\Given;
use DrevOps\BehatSteps\DrupalContext;

/**
 * Defines application features from the specific context.
 */
class FeatureContext extends DrupalContext {

  /**
   * Benchmark spike: sleeps for a time read from .bench.env.
   */
  #[Given('the benchmark delay :name passes')]
  public function benchmarkDelayPasses(string $name): void {
    $file = dirname(__DIR__, 3) . '/.bench.env';
    $config = file_exists($file) ? (parse_ini_file($file) ?: []) : [];

    // Selenium ends a session that stays idle past its timeout, so open
    // sessions are closed before the sleep.
    $this->getMink()->stopSessions();

    sleep((int) ($config[$name] ?? 0));
  }

}
