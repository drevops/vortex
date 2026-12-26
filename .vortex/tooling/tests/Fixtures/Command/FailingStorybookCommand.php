<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\RunStorybookCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

/**
 * A 'run storybook' command whose development server cannot be launched.
 */
#[AsCommand('run storybook')]
class FailingStorybookCommand extends RunStorybookCommand {

  /**
   * {@inheritdoc}
   */
  protected function start(array $command_line): Process {
    if (in_array('npm', $command_line, TRUE)) {
      throw new RuntimeException('Unable to launch a new process.');
    }

    return parent::start($command_line);
  }

}
