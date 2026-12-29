<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\SignalGuard;
use DrevOps\VortexTooling\TemporaryDirectory;

/**
 * Base class of the internal commands that download a dump from an origin.
 */
abstract class PullDbOriginDumpCommand extends PullDbOriginCommand {

  /**
   * Downloads the real data as plain SQL.
   *
   * @param string $path
   *   Path of an empty file that only its owner can read.
   */
  abstract protected function downloadRaw(string $path): void;

  /**
   * {@inheritdoc}
   */
  protected function download(string $path): void {
    SignalGuard::run(function () use ($path): void {
      if (!$this->sanitize) {
        CopyWriter::createPrivateFile($path);
        $this->downloadRaw($path);
        $this->checkDump($path);

        return;
      }

      $directory = new TemporaryDirectory(dirname($path), '.origin');
      $raw = $directory->path . '/raw.sql';
      CopyWriter::createPrivateFile($raw);
      $this->downloadRaw($raw);
      $this->checkDump($raw);
      $this->sanitizeDump($raw, $path);
    });
  }

}
