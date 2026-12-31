<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;

class ReleaseFlow extends AbstractHandler {

  const DIRECT = 'direct';

  const PROMOTED = 'promoted';

  const BRANCH_MAIN = 'main';

  const BRANCH_PRODUCTION = 'production';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    // The token markers sit on 'phpcs:ignore' lines that Tools deletes when
    // PHP CodeSniffer is deselected, so the token is removed before Tools
    // queues its own content edits.
    return 207;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): array {
    return [
      self::DIRECT => '1.42.0',
      self::PROMOTED => '1.42.0',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Release flow';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'How a release reaches production.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    return [
      self::DIRECT => 'Direct: main is production',
      self::PROMOTED => "Promoted: main is UAT, 'production' is production",
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return self::DIRECT;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    $branch = $this->discoverProductionBranch();

    if ($branch !== NULL) {
      return $branch === self::BRANCH_MAIN ? self::DIRECT : self::PROMOTED;
    }

    // The installer removes the UAT config split in the direct flow.
    if (File::isDir($this->destinationDir . '/config/uat')) {
      return self::PROMOTED;
    }

    return $this->isInstalled() ? self::DIRECT : NULL;
  }

  /**
   * Get the branch deployed to the production environment.
   *
   * @return string
   *   'main' in the direct flow. In the promoted flow, the production branch
   *   discovered in the destination project, or 'production'.
   */
  public function productionBranch(): string {
    if (($this->responses[self::id()] ?? self::DIRECT) !== self::PROMOTED) {
      return self::BRANCH_MAIN;
    }

    $branch = $this->discoverProductionBranch();

    return $branch !== NULL && $branch !== self::BRANCH_MAIN ? $branch : self::BRANCH_PRODUCTION;
  }

  /**
   * Get the name of the Lagoon environment for the production branch.
   *
   * @return string
   *   The production branch in lowercase, with every character other than a
   *   letter, digit or '-' replaced by '-', as Lagoon names environments.
   */
  public function lagoonEnvironment(): string {
    return (string) preg_replace('/[^a-z0-9-]/', '-', strtolower($this->productionBranch()));
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $t = $this->tmpDir;

    if ($this->getResponseAsString() === self::PROMOTED) {
      File::removeTokenAsync('!RELEASE_FLOW_PROMOTED');
    }
    else {
      File::removeTokenAsync('RELEASE_FLOW_PROMOTED');
      File::remove($t . '/config/uat');
    }

    if (($this->responses[HostingProvider::id()] ?? NULL) !== HostingProvider::LAGOON) {
      return;
    }

    $branch = $this->productionBranch();

    Env::writeValueDotenv('VORTEX_LAGOON_PRODUCTION_BRANCH', $branch, $t . '/.env');

    if ($branch === self::BRANCH_MAIN) {
      return;
    }

    $this->processLagoonConfig($t . '/.lagoon.yml', $branch);
  }

  /**
   * Point the Lagoon production environment at the production branch.
   *
   * @param string $file
   *   Path to the Lagoon configuration file.
   * @param string $branch
   *   The production branch.
   */
  protected function processLagoonConfig(string $file, string $branch): void {
    if (!File::exists($file)) {
      return;
    }

    $content = str_replace('${VORTEX_LAGOON_PRODUCTION_BRANCH:-main}', '${VORTEX_LAGOON_PRODUCTION_BRANCH:-' . $branch . '}', File::read($file));

    if ($branch !== self::BRANCH_PRODUCTION) {
      // Only the 'environments' block is edited: 'tasks' and 'routes' hold
      // 2-space keys that a branch name can match.
      $content = (string) preg_replace_callback('/^environments:\n(?:(?: .*)?\n)*/m', function (array $matches) use ($branch): string {
        // Drop an existing entry for the branch, so the renamed production
        // entry is its only key.
        $block = (string) preg_replace('/^(?:  #.*\n)?  ' . preg_quote($branch, '/') . ':\n(?: {4}.*\n)*/m', '', $matches[0]);

        // Quote the key, so a branch such as 'true' or '2.0' stays a string.
        return str_replace("  # Production environment.\n  production:", "  # Production environment.\n  \"" . $branch . '":', $block);
      }, $content);
    }

    File::dump($file, $content);
  }

  /**
   * Discover the Lagoon production branch of the destination project.
   *
   * @return string|null
   *   The branch, or NULL when the project does not set one.
   *
   * @throws \RuntimeException
   *   When the branch has characters that are unsafe in '.lagoon.yml'.
   */
  protected function discoverProductionBranch(): ?string {
    // Read raw, so a branch named like an INI keyword such as 'off' is kept.
    $value = Env::getRawFromDotenv('VORTEX_LAGOON_PRODUCTION_BRANCH', $this->destinationDir);

    if (!is_string($value) || $value === '') {
      return NULL;
    }

    // The value becomes a YAML key and a default in double-quoted shell, so
    // only characters safe in both are accepted. Falling back to the default
    // would move production to another branch, so the update stops instead.
    if (!preg_match('#^[A-Za-z0-9._+/-]+\z#', $value)) {
      throw new \RuntimeException(sprintf('Invalid value "%s" discovered for "%s" in the destination project: only letters, numbers, ".", "_", "+", "-" and "/" are allowed. Correct the value in the project and run the installer again.', $value, $this->label()));
    }

    return $value;
  }

}
