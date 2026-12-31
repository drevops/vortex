<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Traits;

/**
 * Creates PHP programs that stand in for the programs that commands run.
 */
trait ProgramTrait {

  /**
   * Creates a PHP program.
   *
   * The program can use only the functions that are compiled into PHP.
   *
   * @param string $path
   *   The path.
   * @param string $code
   *   The code.
   */
  protected function createProgram(string $path, string $code): void {
    // Loading 'php.ini' and the shared extensions takes most of the run time
    // of a program this small, and a test can run dozens of them.
    file_put_contents($path, sprintf("#!%s -n\n<?php\n%s\n", PHP_BINARY, $code));
    chmod($path, 0755);
  }

}
