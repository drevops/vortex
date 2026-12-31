<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Converter;
use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;

class DeployTypes extends AbstractHandler {

  const ARTIFACT = 'artifact';

  const LAGOON = 'lagoon';

  const WEBHOOK = 'webhook';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 190;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): array {
    return [
      self::ARTIFACT => '1.9.0',
      self::LAGOON => '1.10.0',
      self::WEBHOOK => '1.9.0',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Deployment types';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆, ⬇ and Space bar to select one or more deployment types.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    $options = [
      self::ARTIFACT => 'Code artifact',
      self::LAGOON => 'Lagoon webhook',
      self::WEBHOOK => 'Custom webhook',
    ];

    if (isset($responses[HostingProvider::id()]) && $responses[HostingProvider::id()] === HostingProvider::ACQUIA) {
      unset($options[self::LAGOON]);
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    $defaults = [];

    if (isset($responses[HostingProvider::id()])) {
      if ($responses[HostingProvider::id()] === HostingProvider::LAGOON) {
        $defaults[] = self::LAGOON;
      }

      if ($responses[HostingProvider::id()] === HostingProvider::ACQUIA) {
        $defaults[] = self::ARTIFACT;
      }
    }

    if (empty($defaults)) {
      $defaults[] = self::WEBHOOK;
    }

    return $defaults;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    $types = Env::getFromDotenv('VORTEX_DEPLOY_TYPES', $this->destinationDir);

    if (!empty($types)) {
      $types = Converter::fromList($types);
      sort($types);

      return $types;
    }

    // Without deployment types, the installer removes both the variable and
    // the deployment page from the project documentation.
    $docs = $this->destinationDir . '/docs';

    return $this->isInstalled() && File::isDir($docs) && !File::exists($docs . '/deployment.md') ? [] : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsArray();
    $t = $this->tmpDir;

    if (!empty($v)) {
      Env::writeValueDotenv('VORTEX_DEPLOY_TYPES', Converter::toList($v), $t . '/.env');

      if (!in_array(self::ARTIFACT, $v)) {
        File::remove($t . '/.gitignore.deployment');
        File::remove($t . '/.gitignore.artifact');
      }

      File::removeTokenAsync('!DEPLOYMENT');
    }
    else {
      File::remove($t . '/docs/deployment.md');
      File::remove($t . '/.gitignore.deployment');
      File::remove($t . '/.gitignore.artifact');

      File::removeTokenAsync('DEPLOYMENT');
    }
  }

}
