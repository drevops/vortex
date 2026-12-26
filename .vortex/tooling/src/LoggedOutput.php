<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Symfony\Component\Console\Output\Output;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints to another output, and adds the same text to a log.
 */
class LoggedOutput extends Output {

  /**
   * Constructs the output.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output to print to.
   * @param \DrevOps\VortexTooling\LogFile $log
   *   The log.
   */
  public function __construct(public readonly OutputInterface $output, protected LogFile $log) {
    parent::__construct($output->getVerbosity(), $output->isDecorated(), $output->getFormatter());
  }

  /**
   * {@inheritdoc}
   */
  protected function doWrite(string $message, bool $newline): void {
    // The message is formatted already.
    $this->output->write($message, $newline, OutputInterface::OUTPUT_RAW);
    $this->log->write(preg_replace('/\e\[[\d;]*m/', '', $message) . ($newline ? PHP_EOL : ''));
  }

}
