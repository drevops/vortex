<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\EnvironmentTypeDetector;
use DrevOps\VortexTooling\Remote\Request;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs a command that another machine sent over SSH.
 *
 * @see \DrevOps\VortexTooling\Command\RemoteCommand
 */
#[AsCommand(self::NAME, 'Run a command that "vortex @environment" sent to the standard input', hidden: TRUE)]
class RunRequestCommand extends Command {

  /**
   * The command name.
   */
  const NAME = 'run request';

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $stream = $input instanceof StreamableInputInterface ? $input->getStream() : NULL;

    // The end of the input does not reach the environment on every hosting, so
    // only 1 line is read.
    $request = Request::decode((string) fgets($stream ?? STDIN));
    $command = $this->getApplication()?->find($request->command);

    if (!$command instanceof VortexCommand) {
      throw new \RuntimeException(sprintf('The command "%s" cannot run at an environment.', $request->command));
    }

    $output->setDecorated($request->isDecorated);
    $command->useRequest($request, EnvironmentTypeDetector::detectHere());

    $command_input = new ArrayInput(['command' => $request->command] + $request->parameters);
    $command_input->setInteractive(FALSE);

    return $command->run($command_input, $output);
  }

}
