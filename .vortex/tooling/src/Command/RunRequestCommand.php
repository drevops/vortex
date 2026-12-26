<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\EnvironmentTypeDetector;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Remote\Request;
use DrevOps\VortexTooling\Variables;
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
    $command->useRequest($request, $this->detectEnvironment());

    $command_input = new ArrayInput(['command' => $request->command] + $request->parameters);
    $command_input->setInteractive(FALSE);

    return $command->run($command_input, $output);
  }

  /**
   * Finds out which environment this is.
   *
   * @return \DrevOps\VortexTooling\HostingEnvironment
   *   The environment, with its type.
   */
  protected function detectEnvironment(): HostingEnvironment {
    $dir = (string) getcwd();
    $variables = Variables::load($dir);
    $all = $variables->all();
    $name = ($all['AH_SITE_ENVIRONMENT'] ?? '') !== '' ? $all['AH_SITE_ENVIRONMENT'] : $all['LAGOON_GIT_BRANCH'] ?? '';

    if ($name === '') {
      throw new \RuntimeException('This is not an environment on Lagoon or Acquia.');
    }

    $environment = new HostingEnvironment($name, $name, '', $all);

    return $environment->withType((new EnvironmentTypeDetector($variables, $dir))->detect($environment));
  }

}
