<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts\Handlers;

use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;

class MigrationFetchSource extends AbstractHandler {

  const URL = 'url';

  const FTP = 'ftp';

  const ACQUIA = 'acquia';

  const LAGOON = 'lagoon';

  const CONTAINER_REGISTRY = 'container_registry';

  const S3 = 's3';

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Migration database source';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆ and ⬇ to select the migration database fetch source.';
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
    return [Migration::id() => [TRUE]];
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRun(array $responses): bool {
    return isset($responses[Migration::id()]) && $responses[Migration::id()] === TRUE;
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
    if (Env::getFromDotenv('VORTEX_DB2_STORAGE', $this->dstDir) === 'image') {
      return self::CONTAINER_REGISTRY;
    }

    return Env::getFromDotenv('VORTEX_DB2_ORIGIN', $this->dstDir) ?: NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $t = $this->tmpDir;

    $v = NULL;
    if (!empty($this->response)) {
      $v = $this->getResponseAsString();
    }

    $types = [
      MigrationFetchSource::URL,
      MigrationFetchSource::FTP,
      MigrationFetchSource::ACQUIA,
      MigrationFetchSource::LAGOON,
      MigrationFetchSource::CONTAINER_REGISTRY,
      MigrationFetchSource::S3,
    ];

    // The store reads the connection settings of the source type it names.
    $store = in_array($v, MigrationFetchStore::SOURCES, TRUE) ? ($this->responses[MigrationFetchStore::id()] ?? NULL) : NULL;

    $is_image = $v === self::CONTAINER_REGISTRY;
    $has_depot = in_array($store, [MigrationFetchStore::FTP, MigrationFetchStore::S3], TRUE) && $store !== $v;

    if ($v !== NULL) {
      // The migrated site is another project, so it is always an origin.
      Env::writeValueDotenv('VORTEX_DB2_STORAGE', $is_image ? 'image' : 'dump', $t . '/.env');
      Env::writeValueDotenv('VORTEX_DB2_ORIGIN', $is_image ? '' : $v, $t . '/.env');
      Env::writeValueDotenv('VORTEX_DB2_PULL_FROM', $is_image ? 'depot2' : ($has_depot ? 'depot' : 'origin'), $t . '/.env');
    }

    foreach ([self::FTP, self::S3, self::ACQUIA, self::LAGOON] as $type) {
      if ($v !== $type) {
        File::removeTokenAsync('DB2_ORIGIN_' . strtoupper($type));
      }
    }

    foreach ([MigrationFetchStore::FTP, MigrationFetchStore::S3] as $type) {
      if (!$has_depot || $store !== $type) {
        File::removeTokenAsync('DB2_DEPOT_' . strtoupper($type));
      }
    }

    foreach ($types as $type) {
      $token = 'DB2_FETCH_SOURCE_' . strtoupper($type);
      if ($v === $type || $store === $type) {
        File::removeTokenAsync('!' . $token);
      }
      else {
        File::removeTokenAsync($token);
      }
    }
  }

}
