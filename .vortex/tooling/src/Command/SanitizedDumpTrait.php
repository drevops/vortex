<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\LoadedCopy;
use DrevOps\VortexTooling\Setting;

/**
 * Writes a sanitized dump of the site's database.
 */
trait SanitizedDumpTrait {

  use MigrationConnectionTrait;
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
    $login = $this->dataset === Dataset::Db2 ? $this->findSanitizerLogin() : [];
    // The login of the site must not fill the gaps in the one of a migration.
    $unset = $login === [] ? [] : array_fill_keys(array_keys(self::SANITIZER_LOGIN), FALSE);
    $this->writeDump($this->getSanitizerCommand(array_keys($login)), 'sanitizer', $path, $login + $unset);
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
   * @param array<string, string|false> $env
   *   More environment variables, keyed by name. FALSE removes a variable.
   */
  protected function writeDump(array $command, string $name, string $path, array $env = []): void {
    $file = @fopen($path, 'wb');

    if ($file === FALSE) {
      throw new \RuntimeException(sprintf('Unable to write to %s.', dirname($path)));
    }

    try {
      $process = $this->streamProcess($command, $env + $this->variables->all(), static function (string $data) use ($file, $path): void {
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
   * @param list<string> $variables
   *   Names of the variables with the login of the database.
   *
   * @return list<string>
   *   The command and its arguments.
   */
  protected function getSanitizerCommand(array $variables): array {
    $profile = '--profile=' . $this->dataset->getProfile();
    $command = [$this->installSanitizer(), 'export', 'db', $profile, '--exclude-tables=' . LoadedCopy::TABLE];

    // An empty option is an error.
    if ($this->structureTables !== []) {
      $command[] = '--structure-tables=' . implode(',', $this->structureTables);
    }

    return $this->container->wrap($command, $variables);
  }

}
