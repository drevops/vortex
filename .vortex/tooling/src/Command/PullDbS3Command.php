<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Storage\S3Storage;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls a database from a depot in an S3 bucket.
 */
#[AsCommand('pull db s3', 'Pull a database from a depot in an S3 bucket')]
class PullDbS3Command extends PullDbDumpCommand {

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   * @param \DrevOps\VortexTooling\Dataset|null $dataset
   *   The dataset to pull, or NULL for the one without a number.
   */
  public function __construct(protected HttpClient $http, ?Dataset $dataset = NULL) {
    parent::__construct($dataset);
  }

  /**
   * {@inheritdoc}
   */
  protected function createStorage(Place $place): Storage {
    return new S3Storage($place, $this->http);
  }

}
