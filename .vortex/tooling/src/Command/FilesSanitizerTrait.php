<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\Files\FilesSanitizer;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Process\Process;

/**
 * Sanitizes the files of the site.
 */
trait FilesSanitizerTrait {

  use SanitizerTrait;

  #[Setting('VORTEX_FILES_DIR', "The site's public files directory. Empty for sites/default/files in the web root", numberedDescription: 'Directory for the files that a migration reads. Empty for files2 next to the copies')]
  protected string $filesDir = '';

  /**
   * Creates the sanitized files of the site.
   *
   * @param \DrevOps\VortexTooling\Files\FilesLayout $layout
   *   Where the files are.
   *
   * @return \DrevOps\VortexTooling\Files\FilesSanitizer
   *   The files, which are sanitized each time they are read.
   */
  protected function createFilesSanitizer(FilesLayout $layout): FilesSanitizer {
    // The container does not mount the project in CI, so this runs here.
    $program = $this->findSanitizer();

    return new FilesSanitizer($layout, fn(string ...$arguments): \Generator => $this->runFilesSanitizer($program, ...$arguments));
  }

  /**
   * Runs 'sanitizer' and hands over its standard output as it arrives.
   *
   * @param string $program
   *   Path of 'sanitizer'.
   * @param string ...$arguments
   *   The options and the directory.
   *
   * @return \Generator<int, string>
   *   The parts of the output. It throws at the end when the program failed.
   */
  protected function runFilesSanitizer(string $program, string ...$arguments): \Generator {
    $command = [$program, 'export', 'files', '--profile=' . $this->dataset->getProfile(), ...array_values($arguments)];
    $process = new Process($command, env: $this->variables->all(), timeout: NULL);
    $process->start();

    // The iterator removes each part from the process once it was used.
    foreach ($process as $type => $data) {
      if ($type === Process::ERR) {
        $this->printOutput($data);
      }
      else {
        yield $data;
      }
    }

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('sanitizer failed with exit code %d.', $process->getExitCode()));
    }
  }

}
