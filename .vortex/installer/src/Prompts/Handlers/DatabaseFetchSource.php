<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;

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
  public static function processWeight(): int {
    return 160;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): array {
    return [
      self::URL => '1.9.0',
      self::FTP => '1.9.0',
      self::ACQUIA => '1.9.0',
      self::LAGOON => '1.27.4',
      self::CONTAINER_REGISTRY => '1.9.0',
      self::S3 => '1.35.3',
      self::NONE => '1.27.4',
    ];
  }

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
    $value = Env::getFromDotenv('VORTEX_FETCH_DB_SOURCE', $this->destinationDir);

    // An unknown source in .env is ignored, so the default applies.
    return is_string($value) && array_key_exists($value, $this->options([]) ?? []) ? $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsString();
    $t = $this->tmpDir;

    Env::writeValueDotenv('VORTEX_FETCH_DB_SOURCE', $v, $t . '/.env');

    // Lagoon identifies environments by branch name. The shared default
    // (`prod`) is correct for Acquia only.
    if ($v === self::LAGOON) {
      Env::writeValueDotenv('VORTEX_FETCH_DB_ENVIRONMENT', (new ReleaseFlow($this->config))->setResponses($this->responses)->lagoonEnvironment(), $t . '/.env');
    }

    $types = [
      self::URL,
      self::FTP,
      self::ACQUIA,
      self::LAGOON,
      self::CONTAINER_REGISTRY,
      self::S3,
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

    // DB_IN_IMAGE wraps code shared by both databases, so either database
    // stored in an image keeps it.
    $is_migration_in_image = ($this->responses[Migration::id()] ?? NULL) === TRUE && ($this->responses[MigrationFetchSource::id()] ?? NULL) === MigrationFetchSource::CONTAINER_REGISTRY;
    if ($v !== self::CONTAINER_REGISTRY && !$is_migration_in_image) {
      File::removeTokenAsync('DB_IN_IMAGE');
    }
  }

}
