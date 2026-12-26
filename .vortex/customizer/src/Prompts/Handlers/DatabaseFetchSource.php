<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts\Handlers;

use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;

class DatabaseFetchSource extends AbstractHandler {

  const URL = 'url';

  const FTP = 'ftp';

  const ACQUIA = 'acquia';

  const LAGOON = 'lagoon';

  const CONTAINER_REGISTRY = 'container_registry';

  const S3 = 's3';

  const NONE = 'none';

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Database source';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆ and ⬇ to select the database fetch source.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    $options = [
      self::URL => 'URL download',
      self::FTP => 'FTP download',
      self::ACQUIA => 'Acquia backup',
      self::LAGOON => 'Lagoon environment',
      self::CONTAINER_REGISTRY => 'Container registry',
      self::S3 => 'S3 bucket',
      self::NONE => 'None',
    ];

    if (isset($responses[HostingProvider::id()])) {
      if ($responses[HostingProvider::id()] === HostingProvider::ACQUIA) {
        unset($options[self::LAGOON]);
      }

      if ($responses[HostingProvider::id()] === HostingProvider::LAGOON) {
        unset($options[self::ACQUIA]);
      }
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function dependsOn(): ?array {
    return [ProvisionType::id() => [ProvisionType::DATABASE]];
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRun(array $responses): bool {
    return isset($responses[ProvisionType::id()]) && $responses[ProvisionType::id()] !== ProvisionType::PROFILE;
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    if (isset($responses[HostingProvider::id()])) {
      return match ($responses[HostingProvider::id()]) {
        HostingProvider::ACQUIA => self::ACQUIA,
        HostingProvider::LAGOON => self::LAGOON,
        default => self::URL,
      };
    }

    return self::URL;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    return Env::getFromDotenv('VORTEX_FETCH_DB_SOURCE', $this->dstDir);
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsString();
    $t = $this->tmpDir;

    Env::writeValueDotenv('VORTEX_FETCH_DB_SOURCE', $v, $t . '/.env');

    // Lagoon identifies environments by branch name; the production branch
    // is `main`. The shared default (`prod`) is correct for Acquia only.
    if ($v === self::LAGOON) {
      Env::writeValueDotenv('VORTEX_FETCH_DB_ENVIRONMENT', 'main', $t . '/.env');
    }

    $types = [
      DatabaseFetchSource::URL,
      DatabaseFetchSource::FTP,
      DatabaseFetchSource::ACQUIA,
      DatabaseFetchSource::LAGOON,
      DatabaseFetchSource::CONTAINER_REGISTRY,
      DatabaseFetchSource::S3,
    ];

    // The store reads the connection settings of the source type it names.
    $store = in_array($v, DatabaseFetchStore::SOURCES, TRUE) ? ($this->responses[DatabaseFetchStore::id()] ?? NULL) : NULL;

    foreach ($types as $type) {
      $token = 'DB_FETCH_SOURCE_' . strtoupper($type);
      if ($v === $type || $store === $type) {
        File::removeTokenAsync('!' . $token);
      }
      else {
        File::removeTokenAsync($token);
      }
    }

    // Gates content required when either the primary or the migration
    // database is fetched from Lagoon.
    $migration_source = $this->responses[MigrationFetchSource::id()] ?? NULL;

    if ($v !== self::LAGOON && $migration_source !== MigrationFetchSource::LAGOON) {
      File::removeTokenAsync('DB_FETCH_ANY_SOURCE_LAGOON');
    }

    // Gates content required only for the hosting-connected fetch sources.
    if ($v !== self::ACQUIA && $v !== self::LAGOON) {
      File::removeTokenAsync('DB_FETCH_SOURCE_HOSTED');
    }

    // Gates content shared by both databases, so either database stored in an
    // image keeps it.
    if ($v !== self::CONTAINER_REGISTRY && $migration_source !== MigrationFetchSource::CONTAINER_REGISTRY) {
      File::removeTokenAsync('DB_IN_IMAGE');
    }
  }

}
