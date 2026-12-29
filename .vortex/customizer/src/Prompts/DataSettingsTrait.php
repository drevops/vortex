<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts;

use DrevOps\VortexCustomizer\Prompts\Handlers\MachineName;
use DrevOps\VortexCustomizer\Prompts\Handlers\Migration;
use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;

/**
 * Reads and writes the settings of the places that data is kept in.
 *
 * @package DrevOps\VortexCustomizer\Prompts
 */
trait DataSettingsTrait {

  /**
   * Providers that an origin can have.
   */
  const array ORIGIN_PROVIDERS = ['url', 'ftp', 's3', 'acquia', 'lagoon'];

  /**
   * Providers that a dump depot can have.
   */
  const array DEPOT_PROVIDERS = ['ftp', 's3'];

  /**
   * Origin providers that are reached over SSH.
   */
  const array SSH_PROVIDERS = ['acquia', 'lagoon'];

  /**
   * Get a setting of the existing project.
   *
   * @param string $name
   *   The variable name.
   *
   * @return string
   *   The value, or an empty string when it is not set or the project is new.
   */
  protected function getExisting(string $name): string {
    return $this->isInstalled() ? (string) Env::getFromDotenv($name, $this->dstDir) : '';
  }

  /**
   * Get the provider of a dump depot.
   *
   * @param string $dataset
   *   The dataset as in variable names, such as 'DB'.
   *
   * @return string
   *   The provider that the existing project has, or 's3'.
   */
  protected function getDepotProvider(string $dataset): string {
    foreach ([$dataset, 'DB'] as $name) {
      $provider = $this->getExisting('VORTEX_' . $name . '_DEPOT');

      if (in_array($provider, static::DEPOT_PROVIDERS, TRUE)) {
        return $provider;
      }
    }

    return 's3';
  }

  /**
   * Get the provider of the migration database's origin.
   *
   * @return string
   *   The provider, or an empty string when there is no origin.
   */
  protected function getMigrationOrigin(): string {
    if (($this->responses[Migration::id()] ?? NULL) !== TRUE) {
      return '';
    }

    $provider = $this->getExisting('VORTEX_DB2_ORIGIN');

    if (in_array($provider, static::ORIGIN_PROVIDERS, TRUE)) {
      return $provider;
    }

    return $this->isMigrationInImage() ? '' : 'url';
  }

  /**
   * Check if the migration database is kept in an image.
   */
  protected function isMigrationInImage(): bool {
    return ($this->responses[Migration::id()] ?? NULL) === TRUE && $this->getExisting('VORTEX_DB2_STORAGE') === 'image';
  }

  /**
   * Get the name of an S3 bucket that belongs to this project.
   *
   * A bucket name cannot have underscores.
   */
  protected function getBucketName(string $suffix): string {
    return str_replace('_', '-', (string) ($this->responses[MachineName::id()] ?? '')) . '-' . $suffix;
  }

  /**
   * Write a setting.
   */
  protected function writeSetting(string $name, string $value): void {
    Env::writeValueDotenv($name, $value, $this->tmpDir . '/.env');
  }

  /**
   * Write a setting only if it has no value yet.
   */
  protected function writeSettingIfEmpty(string $name, string $value): void {
    if (($this->getSettings()[$name] ?? '') === '') {
      $this->writeSetting($name, $value);
    }
  }

  /**
   * Write a setting only if the file already has it.
   *
   * An installed project has no fences, so a setting that no longer applies is
   * set to a neutral value instead of being removed.
   */
  protected function writeSettingIfPresent(string $name, string $value): void {
    if (array_key_exists($name, $this->getSettings())) {
      $this->writeSetting($name, $value);
    }
  }

  /**
   * Get the settings as they are in the processed file.
   *
   * @return array<string,string>
   *   The values keyed by variable name.
   */
  protected function getSettings(): array {
    return Env::parseDotenv($this->tmpDir . '/.env');
  }

  /**
   * Remove the fenced content of the providers that are not used.
   *
   * @param string $prefix
   *   The token without the provider, such as 'DB_ORIGIN'.
   * @param string[] $providers
   *   All providers that have such a token.
   * @param string $used
   *   The provider in use, or an empty string for none.
   */
  protected function removeUnusedProviders(string $prefix, array $providers, string $used): void {
    foreach ($providers as $provider) {
      if ($provider !== $used) {
        File::removeTokenAsync($prefix . '_' . strtoupper($provider));
      }
    }
  }

}
