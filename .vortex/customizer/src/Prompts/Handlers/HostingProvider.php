<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts\Handlers;

use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\JsonManipulator;

class HostingProvider extends AbstractHandler {

  const NONE = 'none';

  const LAGOON = 'lagoon';

  const ACQUIA = 'acquia';

  const OTHER = 'other';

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
      self::OTHER => 'Other',
      self::NONE => 'None',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return 'none';
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    $hosting = Env::getFromDotenv('VORTEX_HOSTING', $this->dstDir);

    if (is_readable($this->dstDir . '/hooks') || $hosting === self::ACQUIA) {
      return self::ACQUIA;
    }

    if (is_readable($this->dstDir . '/.lagoon.yml') || $hosting === self::LAGOON) {
      return self::LAGOON;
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

    if ($v === static::ACQUIA) {
      File::removeTokenAsync('!HOSTING_ACQUIA');
      File::removeTokenAsync('!SETTINGS_PROVIDER_ACQUIA');

      // Acquia accepts only RSA user keys.
      Env::writeValueDotenv('VORTEX_SSH_ALLOW_LEGACY_KEY', '1', $t . '/.env');

      $this->setHosting(static::ACQUIA);

      $this->removeLagoon();
    }
    elseif ($v === static::LAGOON) {
      File::removeTokenAsync('!HOSTING_LAGOON');
      File::removeTokenAsync('!SETTINGS_PROVIDER_LAGOON');

      $this->setHosting(static::LAGOON);

      $this->removeAcquia();

      File::remove(sprintf('%s/%s/.htaccess', $t, $w));

      $cj = JsonManipulator::fromFile($t . '/composer.json');
      $cj->addLink('require', 'drupal/lagoon_logs', '^3', TRUE);
      file_put_contents($t . '/composer.json', $cj->getContents());
    }
    else {
      $this->removeAcquia();
      $this->removeLagoon();

      File::removeTokenAsync('HOSTING');

      File::remove(sprintf('%s/%s/.htaccess', $t, $w));
    }
  }

  protected function setHosting(string $hosting): void {
    Env::writeValueDotenv('VORTEX_HOSTING', $hosting, $this->tmpDir . '/.env');
    Env::writeValueDotenv('VORTEX_FILES_PULL_FROM', 'prod', $this->tmpDir . '/.env');

    File::removeTokenAsync('FILES_FETCH_SOURCE_URL');
  }

  protected function removeAcquia(): void {
    File::remove($this->tmpDir . '/hooks');

    File::removeTokenAsync('HOSTING_ACQUIA');
    File::removeTokenAsync('SETTINGS_PROVIDER_ACQUIA');
  }

  protected function removeLagoon(): void {
    File::remove($this->tmpDir . '/drush/sites/lagoon.site.yml');
    File::remove($this->tmpDir . '/.lagoon.yml');
    File::remove($this->tmpDir . '/.github/workflows/close-pull-request.yml');
    File::remove($this->tmpDir . '/.github/workflows/delete-branch.yml');

    File::removeTokenAsync('HOSTING_LAGOON');
    File::removeTokenAsync('SETTINGS_PROVIDER_LAGOON');
  }

  /**
   * {@inheritdoc}
   */
  public function postInstall(): ?string {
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
