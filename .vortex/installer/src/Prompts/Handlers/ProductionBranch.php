<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;

class ProductionBranch extends AbstractHandler {

  const MAIN = 'main';

  const PRODUCTION = 'production';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 305;
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Production branch';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Branch deployed to the production environment.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    return [
      self::MAIN => 'main',
      self::PRODUCTION => 'production',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return self::MAIN;
  }

  /**
   * {@inheritdoc}
   */
  public function dependsOn(): ?array {
    return [HostingProvider::id() => [HostingProvider::LAGOON]];
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRun(array $responses): bool {
    return ($responses[HostingProvider::id()] ?? NULL) === HostingProvider::LAGOON;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    $value = Env::getFromDotenv('VORTEX_LAGOON_PRODUCTION_BRANCH', $this->destinationDir);

    // The value becomes a YAML key and a default in double-quoted shell, so
    // only characters safe in both are accepted.
    return is_string($value) && preg_match('#^[A-Za-z0-9._/-]+\z#', $value) ? $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resolvedValue(array $responses): null|string|bool|array {
    $discovered = $this->discover();

    // A branch outside the options is kept as the project has it, since the
    // select cannot offer it.
    if (is_string($discovered) && !array_key_exists($discovered, $this->options($responses) ?? [])) {
      return $discovered;
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resolvedMessage(array $responses, mixed $resolved): ?string {
    return is_string($resolved) ? sprintf('Production branch will be set to "%s".', $resolved) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    if (($this->responses[HostingProvider::id()] ?? NULL) !== HostingProvider::LAGOON) {
      return;
    }

    $v = $this->getResponseAsString();
    $t = $this->tmpDir;

    Env::writeValueDotenv('VORTEX_LAGOON_PRODUCTION_BRANCH', $v, $t . '/.env');

    if ($v === self::MAIN) {
      return;
    }

    File::replaceContentInFile($t . '/.lagoon.yml', '${VORTEX_LAGOON_PRODUCTION_BRANCH:-main}', '${VORTEX_LAGOON_PRODUCTION_BRANCH:-' . $v . '}');
    // Drop an existing entry for the branch, so the renamed production entry
    // is its only key.
    File::replaceContentInFile($t . '/.lagoon.yml', '/^(?:  #.*\n)?  ' . preg_quote($v, '/') . ':\n(?: {4}.*\n)*/m', '');
    File::replaceContentInFile($t . '/.lagoon.yml', "  # Branch name that represents production environment.\n  main:", "  # Branch name that represents production environment.\n  " . $v . ':');
  }

}
