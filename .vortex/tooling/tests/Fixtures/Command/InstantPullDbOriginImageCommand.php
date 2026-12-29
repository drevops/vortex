<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\PullDbOriginImageCommand;
use DrevOps\VortexTooling\HttpClient;

/**
 * Pulls an image from an origin without waiting between 2 checks.
 */
class InstantPullDbOriginImageCommand extends PullDbOriginImageCommand {

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   * @param int $timeout
   *   Seconds that the spare database has to start in.
   */
  public function __construct(HttpClient $http, protected int $timeout) {
    parent::__construct($http);
  }

  /**
   * {@inheritdoc}
   */
  protected function getSpareTimeout(): int {
    return $this->timeout;
  }

  /**
   * {@inheritdoc}
   */
  protected function waitForSpare(): void {}

}
