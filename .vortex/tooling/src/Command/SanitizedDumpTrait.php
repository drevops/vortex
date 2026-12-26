<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\LoadedCopy;
use DrevOps\VortexTooling\Setting;

/**
 * Writes a sanitized dump of the site's database.
 */
trait SanitizedDumpTrait {

  use SanitizerTrait;

  /**
   * Names of the tables. '*' stands for any characters.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_DB_EXPORT_STRUCTURE_TABLES', 'Tables to export without their data')]
  protected array $structureTables = ['cache*'];

  /**
   * Writes a sanitized dump.
   *
   * @param string $path
   *   Path to write to.
   */
  protected function writeSanitizedDump(string $path): void {
    $this->writeDump($this->getSanitizerCommand(), 'sanitizer', $path);
  }

  /**
   * Writes the dump that a program prints.
   *
   * The data arrives through the standard output, because a file that a tool
   * writes in the container is not always on this machine.
   *
   * @param list<string> $command
   *   The program and its arguments.
   * @param string $name
   *   The name of the program for an error.
   * @param string $path
   *   Path to write to.
   */
  protected function writeDump(array $command, string $name, string $path): void {
    $file = @fopen($path, 'wb');

    if ($file === FALSE) {
      throw new \RuntimeException(sprintf('Unable to write to %s.', dirname($path)));
    }

    try {
      $process = $this->streamProcess($command, $this->variables->all(), static function (string $data) use ($file, $path): void {
        if (@fwrite($file, $data) !== strlen($data)) {
          // @codeCoverageIgnoreStart
          throw new \RuntimeException(sprintf('Unable to write to %s. The disk can be full.', dirname($path)));
          // @codeCoverageIgnoreEnd
        }
      });
    }
    finally {
      fclose($file);
    }

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('%s failed with exit code %d.', $name, $process->getExitCode()));
    }
  }

  /**
   * Gets the command that writes a sanitized dump to the standard output.
   *
   * @return list<string>
   *   The command and its arguments.
   */
  protected function getSanitizerCommand(): array {
    $command = [$this->installSanitizer(), 'export', 'db', '--profile=site', '--exclude-tables=' . LoadedCopy::TABLE];

    // An empty option is an error.
    if ($this->structureTables !== []) {
      $command[] = '--structure-tables=' . implode(',', $this->structureTables);
    }

    return $this->container->wrap($command);
  }

}
