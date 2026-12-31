<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\File;

class PreserveDocsProject extends AbstractHandler {

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 40;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): string {
    return '1.27.4';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Preserve project documentation?';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Helps to maintain the project documentation within the repository.';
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
  public function discover(): null|string|bool|array {
    if (!$this->isInstalled()) {
      return NULL;
    }

    return File::exists($this->destinationDir . '/docs/README.md');
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsString();
    $t = $this->tmpDir;

    if (!empty($v)) {
      File::removeTokenAsync('!DOCS_PROJECT');
    }
    else {
      File::remove($t . '/docs');
      File::removeTokenAsync('DOCS_PROJECT');
    }
  }

}
