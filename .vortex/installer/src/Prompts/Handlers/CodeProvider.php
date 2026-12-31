<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\File;

class CodeProvider extends AbstractHandler {

  const GITHUB = 'github';

  const OTHER = 'other';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 250;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): array {
    return [
      self::GITHUB => '1.27.4',
      self::OTHER => '1.27.4',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Repository provider';
  }

  /**
   * {@inheritdoc}
   */
  public static function description(array $responses): ?string {
    return 'Vortex offers full automation with GitHub, while support for other providers is limited.';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆ and ⬇ to select your code repository provider.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    return [
      self::GITHUB => 'GitHub',
      self::OTHER => 'Other',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return self::GITHUB;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    if (File::exists($this->destinationDir . '/.github')) {
      return self::GITHUB;
    }

    return $this->isInstalled() && File::exists($this->destinationDir . '/.git') ? self::OTHER : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsString();
    $t = $this->tmpDir;

    if ($v === self::GITHUB) {
      File::remove($t . '/.github/PULL_REQUEST_TEMPLATE.md');

      if (File::exists($t . '/.github/PULL_REQUEST_TEMPLATE.dist.md')) {
        File::rename($t . '/.github/PULL_REQUEST_TEMPLATE.dist.md', $t . '/.github/PULL_REQUEST_TEMPLATE.md');
      }
    }
    else {
      File::remove($t . '/.github');
    }
  }

}
