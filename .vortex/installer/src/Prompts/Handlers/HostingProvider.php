<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\JsonManipulator;

class HostingProvider extends AbstractHandler {

  const NONE = 'none';

  const LAGOON = 'lagoon';

  const ACQUIA = 'acquia';

  const QUANT_HOSTING = 'quant_hosting';

  const OTHER = 'other';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 200;
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Hosting provider';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆, ⬇ and Space bar to select your hosting provider.';
  }

  /**
   * {@inheritdoc}
   */
  public function isRequired(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    return [
      self::ACQUIA => 'Acquia Cloud',
      self::LAGOON => 'Lagoon',
      self::QUANT_HOSTING => 'Quant Hosting',
      self::OTHER => 'Other',
      self::NONE => 'None',
    ];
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
    if (File::exists($this->destinationDir . '/hooks') || Env::getFromDotenv('VORTEX_FETCH_DB_SOURCE', $this->destinationDir) === DatabaseFetchSource::ACQUIA) {
      return self::ACQUIA;
    }

    if (File::exists($this->destinationDir . '/.lagoon.yml')) {
      return self::LAGOON;
    }

    // The platform reads its settings from the labels in the Compose file.
    $compose = $this->destinationDir . '/docker-compose.yml';
    if (File::exists($compose) && File::contains($compose, 'x-quant-labels')) {
      return self::QUANT_HOSTING;
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsString();
    $t = $this->tmpDir;
    $w = $this->webroot;

    if ($v === self::ACQUIA) {
      File::removeTokenAsync('!HOSTING_ACQUIA');
      File::removeTokenAsync('!SETTINGS_PROVIDER_ACQUIA');

      $this->setFilesFetchSource(self::ACQUIA);

      // Acquia accepts only RSA user keys.
      Env::writeValueDotenv('VORTEX_SSH_ALLOW_LEGACY_KEY', '1', $t . '/.env');

      $this->removeLagoon();
      $this->removeQuantHosting();
    }
    elseif ($v === self::LAGOON) {
      File::removeTokenAsync('!HOSTING_LAGOON');
      File::removeTokenAsync('!SETTINGS_PROVIDER_LAGOON');

      $this->setFilesFetchSource(self::LAGOON);

      $this->removeAcquia();
      $this->removeQuantHosting();

      File::remove(sprintf('%s/%s/.htaccess', $t, $w));

      JsonManipulator::updateFile($t . '/composer.json', function (JsonManipulator $cj): void {
        $cj->addLink('require', 'drupal/lagoon_logs', '^3', TRUE);
      });
    }
    elseif ($v === self::QUANT_HOSTING) {
      // The stack and the layout are produced by the HostingQuantHosting
      // handler. The web server is Apache, so '.htaccess' stays.
      File::removeTokenAsync('!HOSTING_QUANT_HOSTING');

      $this->removeAcquia();
      $this->removeLagoon();
    }
    else {
      $this->removeAcquia();
      $this->removeLagoon();
      $this->removeQuantHosting();

      File::removeTokenAsync('HOSTING');

      File::remove(sprintf('%s/%s/.htaccess', $t, $w));
    }
  }

  protected function setFilesFetchSource(string $source): void {
    Env::writeValueDotenv('VORTEX_FETCH_FILES_SOURCE', $source, $this->tmpDir . '/.env');

    File::removeTokenAsync('FILES_FETCH_SOURCE_URL');
  }

  protected function removeAcquia(): void {
    File::remove($this->tmpDir . '/hooks');
    File::remove(sprintf('%s/%s/sites/default/includes/providers/settings.acquia.php', $this->tmpDir, $this->webroot));

    File::removeTokenAsync('HOSTING_ACQUIA');
    File::removeTokenAsync('SETTINGS_PROVIDER_ACQUIA');
  }

  protected function removeLagoon(): void {
    File::remove($this->tmpDir . '/drush/sites/lagoon.site.yml');
    File::remove($this->tmpDir . '/.lagoon.yml');
    File::remove($this->tmpDir . '/.github/workflows/close-pull-request.yml');
    File::remove(sprintf('%s/%s/sites/default/includes/providers/settings.lagoon.php', $this->tmpDir, $this->webroot));

    File::removeTokenAsync('HOSTING_LAGOON');
    File::removeTokenAsync('SETTINGS_PROVIDER_LAGOON');
  }

  protected function removeQuantHosting(): void {
    // The Quant Hosting files are in the overlay directory, removed by the
    // HostingQuantHosting handler.
    File::removeTokenAsync('HOSTING_QUANT_HOSTING');
  }

  /**
   * {@inheritdoc}
   */
  public function postBuild(string $result): ?string {
    if ($this->isInstalled()) {
      return NULL;
    }

    $v = $this->getResponseAsString();

    if ($v === self::ACQUIA) {
      return 'Setup Acquia hosting:' . PHP_EOL
        . '  https://www.vortextemplate.com/docs/hosting/acquia#onboarding' . PHP_EOL
        . PHP_EOL;
    }

    if ($v === self::LAGOON) {
      return 'Setup Lagoon hosting:' . PHP_EOL
        . '  https://www.vortextemplate.com/docs/hosting/lagoon#onboarding' . PHP_EOL
        . PHP_EOL;
    }

    return NULL;
  }

}
