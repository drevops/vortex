<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;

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
  public static function processWeight(): int {
    return 130;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): array {
    return [
      self::URL => '1.35.3',
      self::FTP => '1.35.3',
      self::ACQUIA => '1.35.3',
      self::LAGOON => '1.35.3',
      self::CONTAINER_REGISTRY => '1.37.0',
      self::S3 => '1.35.3',
    ];
  }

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
    $value = Env::getFromDotenv('VORTEX_FETCH_DB2_SOURCE', $this->destinationDir);

    // An unknown source in .env is ignored, so the default applies.
    return is_string($value) && array_key_exists($value, $this->options([]) ?? []) ? $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $t = $this->tmpDir;

    $v = NULL;
    if (!empty($this->response)) {
      $v = $this->getResponseAsString();

      Env::writeValueDotenv('VORTEX_FETCH_DB2_SOURCE', $v, $t . '/.env');

      // Lagoon identifies environments by branch name. The shared default
      // (`prod`) is correct for Acquia only.
      if ($v === self::LAGOON) {
        Env::writeValueDotenv('VORTEX_FETCH_DB2_ENVIRONMENT', (new ReleaseFlow($this->config))->setResponses($this->responses)->lagoonEnvironment(), $t . '/.env');
      }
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
    $store = in_array($v, MigrationFetchStore::SOURCES, TRUE) ? ($this->responses[MigrationFetchStore::id()] ?? NULL) : NULL;

    foreach ($types as $type) {
      $token = 'MIGRATION_DB_FETCH_SOURCE_' . strtoupper($type);
      if ($v === $type || $store === $type) {
        File::removeTokenAsync('!' . $token);
      }
      else {
        File::removeTokenAsync($token);
      }
    }
  }

}
