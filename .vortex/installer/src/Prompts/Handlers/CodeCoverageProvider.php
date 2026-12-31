<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\File;

class CodeCoverageProvider extends AbstractHandler {

  const NONE = 'none';

  const CODECOV = 'codecov';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 70;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): array {
    return [
      self::CODECOV => '1.37.0',
      self::NONE => '1.37.0',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Code coverage provider';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆ and ⬇ to select the code coverage provider.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    return [
      self::CODECOV => 'Codecov',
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
    if (!$this->isInstalled()) {
      return NULL;
    }

    $gha_files = glob($this->destinationDir . '/.github/workflows/*.{yml,yaml}', GLOB_BRACE) ?: [];
    foreach ($gha_files as $gha_file) {
      if (File::contains($gha_file, 'codecov/codecov-action')) {
        return self::CODECOV;
      }
    }

    $circle = $this->destinationDir . '/.circleci/config.yml';
    if (File::contains($circle, 'codecov -Z -s')) {
      return self::CODECOV;
    }

    return self::NONE;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsString();

    if ($v === self::CODECOV) {
      File::removeTokenAsync('!CODE_COVERAGE_PROVIDER_CODECOV');
    }
    else {
      File::removeTokenAsync('CODE_COVERAGE_PROVIDER_CODECOV');
    }
  }

}
