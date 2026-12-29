<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\PullDbOriginImageCommand;
use DrevOps\VortexTooling\Dataset;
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
   * @param \DrevOps\VortexTooling\Dataset|null $dataset
   *   The dataset to pull, or NULL for the one without a number.
   */
  public function __construct(HttpClient $http, protected int $timeout, ?Dataset $dataset = NULL) {
    parent::__construct($http, $dataset);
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
