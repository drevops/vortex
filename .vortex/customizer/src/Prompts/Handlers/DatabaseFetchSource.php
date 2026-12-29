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
    if (Env::getFromDotenv('VORTEX_DB_STORAGE', $this->dstDir) === 'image') {
      return self::CONTAINER_REGISTRY;
    }

    $origin = Env::getFromDotenv('VORTEX_DB_ORIGIN', $this->dstDir);

    if (!empty($origin)) {
      return $origin;
    }

    $from = Env::getFromDotenv('VORTEX_DB_PULL_FROM', $this->dstDir);

    if ($from === '') {
      return self::NONE;
    }

    // Without an origin, the database comes from the project's hosting.
    return is_null($from) ? NULL : (Env::getFromDotenv('VORTEX_HOSTING', $this->dstDir) ?: NULL);
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsString();
    $t = $this->tmpDir;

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

    $is_image = $v === self::CONTAINER_REGISTRY;
    $has_depot = in_array($store, [DatabaseFetchStore::FTP, DatabaseFetchStore::S3], TRUE) && $store !== $v;
    // The project's hosting is not an origin.
    $is_hosting = in_array($v, [self::ACQUIA, self::LAGOON], TRUE) && ($this->responses[HostingProvider::id()] ?? NULL) === $v;
    $origin = $is_image || $is_hosting || $v === self::NONE ? '' : $v;

    $from = match (TRUE) {
      $is_image => 'depot2',
      $has_depot => 'depot',
      $is_hosting => 'prod',
      $origin !== '' => 'origin',
      default => '',
    };

    Env::writeValueDotenv('VORTEX_DB_STORAGE', $is_image ? 'image' : 'dump', $t . '/.env');
    Env::writeValueDotenv('VORTEX_DB_ORIGIN', $origin, $t . '/.env');
    Env::writeValueDotenv('VORTEX_DB_PULL_FROM', $from, $t . '/.env');
    // A depot has sanitized copies. Other places have raw ones.
    Env::writeValueDotenv('VORTEX_DB_PULL_SANITIZE', $has_depot || $is_image ? '1' : '0', $t . '/.env');

    foreach ([self::FTP, self::S3, self::ACQUIA, self::LAGOON] as $type) {
      if ($origin !== $type) {
        File::removeTokenAsync('DB_ORIGIN_' . strtoupper($type));
      }
    }

    foreach ([DatabaseFetchStore::FTP, DatabaseFetchStore::S3] as $type) {
      if (!$has_depot || $store !== $type) {
        File::removeTokenAsync('DB_DEPOT_' . strtoupper($type));
      }
    }

    foreach ($types as $type) {
      $token = 'DB_FETCH_SOURCE_' . strtoupper($type);
      if ($v === $type || $store === $type) {
        File::removeTokenAsync('!' . $token);
      }
      else {
        File::removeTokenAsync($token);
      }
    }

    // Gates the credentials of the place that the database is pulled from, so a
    // project with a depot has no key to the hosting or the origin.
    foreach (['prod', 'origin'] as $place) {
      if ($from !== $place) {
        File::removeTokenAsync('DB_PULL_' . strtoupper($place));
      }
    }

    // Production fills the depot, so only a project with both has copies to
    // make there.
    if (!$is_hosting || !$has_depot) {
      File::removeTokenAsync('PRODUCTION_NIGHTLY');
    }

    // The project configures a depot for the files by itself.
    $has_files_depot = !empty(Env::getFromDotenv('VORTEX_FILES_DEPOT', $this->dstDir));
    File::removeTokenAsync($has_files_depot ? '!FILES_PUSH_DEPOT' : 'FILES_PUSH_DEPOT');

    $migration_source = $this->responses[MigrationFetchSource::id()] ?? NULL;

    // Gates content required when either database is pulled over SSH.
    $ssh_sources = [self::ACQUIA, self::LAGOON];
    $is_pulled_over_ssh = in_array($v, $ssh_sources, TRUE) && !$has_depot;

    if (!$is_pulled_over_ssh && !in_array($migration_source, $ssh_sources, TRUE)) {
      File::removeTokenAsync('DB_PULL_SSH');
    }

    // Gates content shared by both databases, so either database stored in an
    // image keeps it.
    if ($v !== self::CONTAINER_REGISTRY && $migration_source !== MigrationFetchSource::CONTAINER_REGISTRY) {
      File::removeTokenAsync('DB_IN_IMAGE');
    }
  }

}
