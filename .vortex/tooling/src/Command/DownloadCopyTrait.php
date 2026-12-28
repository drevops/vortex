<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;

/**
 * Downloads a copy that is a file, unless it is already here.
 *
 * @phpstan-require-extends \DrevOps\VortexTooling\Command\PullDbPlaceCommand
 */
trait DownloadCopyTrait {

  /**
   * Downloads the copy.
   *
   * @param string $path
   *   Path to write to.
   */
  abstract protected function download(string $path): void;

  /**
   * {@inheritdoc}
   */
  public function getPath(): string {
    return Copy::getDir($this->variables, $this->getDataset()) . '/' . $this->copy;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $name = (string) $this->copy;
    $path = $this->getPath();
    $contract = new Contract($path . ' is complete and is the copy pulled last', fn(): bool => $this->isPulledLast($path), ['VORTEX_STEP_FILE' => $path]);

    if ($this->isHere($path)) {
      $this->step('use-copy', sprintf('Use %s, which is already here', $name), function () use ($path): void {
        CopyWriter::markPulled($path);
        $this->printNote('Copy: ' . $path);
      }, changes: 'the date of the copy', contract: $contract);

      return;
    }

    $this->step('download-copy', $this->describeDownload(), function () use ($path): void {
      CopyWriter::savePulled($path, $this->download(...));
      $this->printNote('Copy: ' . $path);
    }, changes: 'the copies on this machine', contract: $contract);
  }

  /**
   * Describes the step that downloads the copy.
   *
   * @return string
   *   The description.
   */
  protected function describeDownload(): string {
    return sprintf('Download %s from %s', $this->copy, $this->getLabel());
  }

  /**
   * Checks that a copy is complete and is the one that was pulled last.
   *
   * @param string $path
   *   Path of the copy.
   *
   * @return bool
   *   TRUE if it was pulled last. A copy that is not complete throws.
   */
  protected function isPulledLast(string $path): bool {
    CopyWriter::check($path);

    return (string) Copy::findPulledLast(dirname($path), $this->getDataset()) === basename($path);
  }

  /**
   * Checks whether a complete copy is already on this machine.
   *
   * @param string $path
   *   Path of the copy.
   *
   * @return bool
   *   TRUE if it is.
   */
  protected function isHere(string $path): bool {
    try {
      CopyWriter::check($path);
    }
    catch (\RuntimeException) {
      return FALSE;
    }

    return TRUE;
  }

}
