<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts\Handlers;

use DrevOps\VortexCustomizer\Utils\Env;

class DatabaseFetchStore extends AbstractHandler {

  const NONE = 'none';

  const FTP = 'ftp';

  const S3 = 's3';

  /**
   * Database sources that a store can be filled from.
   */
  const SOURCES = [
    DatabaseFetchSource::URL,
    DatabaseFetchSource::FTP,
    DatabaseFetchSource::ACQUIA,
    DatabaseFetchSource::LAGOON,
    DatabaseFetchSource::S3,
  ];

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Database store';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆ and ⬇ to select where developers fetch the sanitized database from.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    $options = [
      self::NONE => 'None, fetch from the source',
      self::FTP => 'FTP server',
      self::S3 => 'S3 bucket',
    ];

    // The scheduled refresh fetches from the source and pushes to the store,
    // so the 2 must differ.
    if (isset($responses[DatabaseFetchSource::id()]) && is_string($responses[DatabaseFetchSource::id()])) {
      unset($options[$responses[DatabaseFetchSource::id()]]);
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function dependsOn(): ?array {
    return [DatabaseFetchSource::id() => static::SOURCES];
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRun(array $responses): bool {
    return in_array($responses[DatabaseFetchSource::id()] ?? NULL, static::SOURCES, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return self::NONE;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    $value = Env::getFromDotenv('VORTEX_FETCH_DB_STORE', $this->dstDir);

    return in_array($value, [self::FTP, self::S3], TRUE) ? $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = in_array($this->response, [self::FTP, self::S3], TRUE) && $this->response !== ($this->responses[DatabaseFetchSource::id()] ?? NULL) ? $this->getResponseAsString() : '';

    Env::writeValueDotenv('VORTEX_FETCH_DB_STORE', $v, $this->tmpDir . '/.env');
  }

}
