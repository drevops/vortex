<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Remote\CopyOffer;
use DrevOps\VortexTooling\Remote\Report;
use Symfony\Component\Process\Process;

/**
 * Receives data that a command in an environment prints.
 *
 * The command has to use SshTrait too.
 *
 * @phpstan-require-extends \DrevOps\VortexTooling\Command\VortexCommand
 */
trait ReceivesCopyTrait {

  /**
   * Bytes that an environment can print before the copy.
   */
  const PREAMBLE_LIMIT = 1048576;

  /**
   * {@inheritdoc}
   *
   * An environment must not control the terminal.
   */
  protected function printOutput(string $data): void {
    parent::printOutput(implode("\n", array_map(Report::clean(...), explode("\n", $data))));
  }

  /**
   * Runs a command over SSH and hands over the data that it sends.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param list<string> $command_line
   *   The SSH client and its arguments.
   * @param string $name
   *   The name in the header that comes before the data.
   * @param \Closure $write
   *   Receives each part of the data after the header.
   */
  protected function receive(HostingEnvironment $environment, array $command_line, string $name, \Closure $write): void {
    $header = CopyOffer::createHeader($name);
    $preamble = '';
    $is_started = FALSE;

    $process = $this->streamProcess($command_line, [], static function (string $data) use ($write, $header, &$preamble, &$is_started): void {
      if (!$is_started) {
        $preamble .= $data;
        $position = strpos($preamble, $header);

        if ($position === FALSE) {
          if (strlen($preamble) > self::PREAMBLE_LIMIT) {
            throw new \RuntimeException('The environment sent something else than a copy.');
          }

          return;
        }

        $is_started = TRUE;
        $data = substr($preamble, $position + strlen($header));
        $preamble = '';
      }

      $write($data);
    });

    $this->checkResult($environment, $process);
  }

  /**
   * Checks that a command succeeded in the environment.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param \Symfony\Component\Process\Process $process
   *   The finished SSH client.
   */
  protected function checkResult(HostingEnvironment $environment, Process $process): void {
    if (!$process->isSuccessful()) {
      throw new \RuntimeException($this->explainFailedConnection($environment, $process) ?? sprintf('The command failed in "%s" with exit code %d.', $environment->name, $process->getExitCode()));
    }
  }

}
