<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\File;

/**
 * Scan code for vulnerabilities with CodeQL.
 *
 * Ships a 'scan-code' job in the GitHub Actions security audit workflow that
 * scans the workflows and the JavaScript and TypeScript code. When disabled,
 * the job is removed.
 */
class Codeql extends AbstractHandler {

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 88;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): string {
    return '1.42.0';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Scan code for vulnerabilities with CodeQL?';
  }

  /**
   * {@inheritdoc}
   */
  public static function description(array $responses): ?string {
    return <<<DOC
CodeQL scans the GitHub Actions workflows and the JavaScript and TypeScript code, and reports its findings to code scanning.

Runs on public repositories. A private repository needs a GitHub Code Security license, so the scan runs there only when the `VORTEX_CI_CODE_SCANNING_ENABLED` repository variable is set to `1`.
DOC;
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Adds a CodeQL job to the security audit workflow.';
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function dependsOn(): ?array {
    return [CiProvider::id() => [CiProvider::GITHUB_ACTIONS]];
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRun(array $responses): bool {
    return isset($responses[CiProvider::id()]) && $responses[CiProvider::id()] === CiProvider::GITHUB_ACTIONS;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    if (!$this->isInstalled()) {
      return NULL;
    }

    return File::contains($this->destinationDir . '/.github/workflows/audit.yml', 'github/codeql-action/init');
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    // A CI provider other than GitHub Actions never reaches the prompt and
    // removes the workflow that holds the token.
    if ($this->response === TRUE) {
      return;
    }

    File::removeTokenAsync('CI_CODEQL');
  }

}
