<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;

class Profile extends AbstractHandler {

  const STANDARD = 'standard';

  const MINIMAL = 'minimal';

  const DEMO_UMAMI = 'demo_umami';

  const CUSTOM = 'custom';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 290;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): array {
    return [
      self::STANDARD => '1.27.4',
      self::MINIMAL => '1.27.4',
      self::DEMO_UMAMI => '1.27.4',
      self::CUSTOM => '1.27.4',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Profile';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆ and ⬇ to select which Drupal profile to use.';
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
      self::STANDARD => 'Standard',
      self::MINIMAL => 'Minimal',
      self::DEMO_UMAMI => 'Demo Umami',
      self::CUSTOM => 'Custom (next prompt)',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return self::STANDARD;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    $value = $this->discoverName();

    if ($value !== NULL) {
      return in_array($value, [self::STANDARD, self::MINIMAL, self::DEMO_UMAMI], TRUE) ? $value : self::CUSTOM;
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resolvedValue(array $responses): null|string|bool|array {
    $discovered = $this->discover();

    if ($discovered !== NULL) {
      return $discovered;
    }

    if (($responses[Starter::id()] ?? '') === Starter::INSTALL_PROFILE_DRUPALCMS) {
      return Starter::INSTALL_PROFILE_DRUPALCMS_PATH;
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resolvedMessage(array $responses, mixed $resolved): ?string {
    if (is_string($resolved)) {
      return sprintf('Profile will be set to "%s".', $resolved);
    }

    return NULL;
  }

  /**
   * Discover the profile name from the filesystem or environment.
   *
   * @return null|string|bool|array
   *   The profile name if found, NULL if not found.
   */
  public function discoverName(): null|string|bool|array {
    if ($this->isInstalled()) {
      $value = Env::getFromDotenv('DRUPAL_PROFILE', $this->destinationDir);
      if (!empty($value)) {
        return $value;
      }
    }

    $locations = [
      $this->destinationDir . sprintf('/%s/profiles/*/*.info', $this->webroot),
      $this->destinationDir . sprintf('/%s/profiles/*/*.info.yml', $this->webroot),
      $this->destinationDir . sprintf('/%s/profiles/custom/*/*.info', $this->webroot),
      $this->destinationDir . sprintf('/%s/profiles/custom/*/*.info.yml', $this->webroot),
    ];

    $path = File::findMatchingPath($locations);

    if (empty($path)) {
      return NULL;
    }

    return str_replace(['.info.yml', '.info'], '', basename($path));
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsString();

    if ($v === self::CUSTOM && isset($this->responses[ProfileCustom::id()])) {
      $v = $this->responses[ProfileCustom::id()];
    }

    $t = $this->tmpDir;
    $w = $this->webroot;

    Env::writeValueDotenv('DRUPAL_PROFILE', $v, $t . '/.env');

    // Assume that profiles provided as a path are contrib profiles. The path is
    // read inside the containers, so it uses '/' on every host.
    $is_contrib_profile = str_contains($v, '/');

    if (in_array($v, [self::STANDARD, self::MINIMAL, self::DEMO_UMAMI]) || $is_contrib_profile) {
      File::remove(sprintf('%s/%s/profiles/your_site_profile', $t, $w));
      File::remove(sprintf('%s/%s/profiles/custom/your_site_profile', $t, $w));

      File::replaceContentAsync([
        '/profiles/your_site_profile,' => '',
        '/profiles/custom/your_site_profile,' => '',
      ]);
    }
    else {
      File::replaceContentAsync('your_site_profile', $v);
      File::renameInDir($t, 'your_site_profile', $v);
    }
  }

}
