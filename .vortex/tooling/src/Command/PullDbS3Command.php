<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Storage\S3Storage;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls a database from a depot in an S3 bucket.
 */
#[AsCommand('pull db s3', 'Pull a database from a depot in an S3 bucket')]
class PullDbS3Command extends PullDbPlaceCommand {

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function createStorage(Place $place): Storage {
    return new S3Storage($place, $this->http);
  }

}
