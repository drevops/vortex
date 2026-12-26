<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * The systems that can hold an origin or a depot.
 *
 * The value is what the variable of a place contains.
 */
enum Provider: string {

  case Acquia = 'acquia';
  case Ftp = 'ftp';
  case Lagoon = 'lagoon';
  case Registry = 'registry';
  case S3 = 's3';
  case Url = 'url';

  /**
   * Settings that only the route a command takes needs, where it takes it.
   */
  const CREDENTIALS = ['KEY', 'SECRET', 'USER', 'PASS'];

  /**
   * Checks whether the provider can hold a kind of place.
   *
   * @param \DrevOps\VortexTooling\PlaceKind $kind
   *   The kind of place.
   *
   * @return bool
   *   TRUE if it can.
   */
  public function supports(PlaceKind $kind): bool {
    return $kind === PlaceKind::Origin || in_array($this, [self::Ftp, self::Registry, self::S3], TRUE);
  }

  /**
   * Gets the settings that have no default.
   *
   * @param \DrevOps\VortexTooling\PlaceKind $kind
   *   The kind of place that the provider holds.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset of the place.
   *
   * @return list<string>
   *   The setting names.
   */
  public function getRequired(PlaceKind $kind, Dataset $dataset): array {
    $file = $kind === PlaceKind::Origin ? ['FILE'] : [];

    return match ($this) {
      self::Acquia => ['KEY', 'SECRET', 'APP_NAME', 'ENVIRONMENT', $dataset->isDatabase() ? 'DB_NAME' : 'REMOTE_DIR'],
      self::Ftp => ['HOST', 'USER', 'PASS', ...$file],
      self::Lagoon => ['PROJECT', 'ENVIRONMENT'],
      self::Registry => ['HOST', 'REPOSITORY', 'USER', 'PASS', ...($kind === PlaceKind::Depot ? ['BASE'] : [])],
      self::S3 => ['KEY', 'SECRET', 'BUCKET', 'REGION', ...$file],
      self::Url => ['ADDRESS'],
    };
  }

  /**
   * Gets the settings that can be left unset, with their shipped defaults.
   *
   * @param \DrevOps\VortexTooling\PlaceKind $kind
   *   The kind of place that the provider holds.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset of the place.
   *
   * @return array<string, string|null>
   *   Defaults keyed by setting name. NULL means that an unset value has a
   *   meaning of its own, different from an empty one.
   */
  public function getDefaults(PlaceKind $kind, Dataset $dataset): array {
    $ssh = ['SSH_FILE' => NULL, 'SSH_FINGERPRINT' => '', 'SSH_KEY' => ''];

    return match ($this) {
      self::Acquia => $ssh + ($dataset->isDatabase() ? ['BACKUP_WAIT_INTERVAL' => '10', 'BACKUP_MAX_WAIT' => '600'] : []),
      self::Ftp => ['PORT' => '21', 'TLS' => '1', 'DIR' => ''],
      self::Lagoon => [
        'INSTANCE' => 'amazeeio',
        'INSTANCE_GRAPHQL' => 'https://api.lagoon.amazeeio.cloud/graphql',
        'SSH_HOST' => 'ssh.lagoon.amazeeio.cloud',
        'SSH_PORT' => '32222',
      ] + $ssh + ($dataset->isDatabase() ? [
        'REUSE_MAX_AGE' => '86400',
        'STATUS_RETRIES' => '600',
        'STATUS_INTERVAL' => '10',
        'DOWNLOAD_TIMEOUT' => '600',
      ] : ['REMOTE_DIR' => '/app/web/sites/default/files']),
      self::Registry => [],
      self::S3 => ['PREFIX' => ''] + ($kind === PlaceKind::Depot ? ['STORAGE_CLASS' => 'STANDARD'] : []),
      self::Url => ['UNZIP_PASSWORD' => ''],
    };
  }

  /**
   * Gets the settings that together say where a depot is.
   *
   * @return list<string>
   *   The setting names, or an empty array if the provider holds no depots.
   */
  public function getLocationSettings(): array {
    return match ($this) {
      self::Ftp => ['HOST', 'DIR'],
      self::Registry => ['HOST', 'REPOSITORY'],
      self::S3 => ['BUCKET', 'PREFIX'],
      default => [],
    };
  }

}
