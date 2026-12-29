<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\CopyNote;
use DrevOps\VortexTooling\EnvironmentTypeDetector;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes the note about a copy that Acquia did not start.
 *
 * It needs no approval: a copy without a note is sanitized. It keeps a note
 * with another mark, which belongs to another copy.
 *
 * @see \DrevOps\VortexTooling\Command\RemoteCommand
 */
#[AsCommand(self::NAME, 'Remove the note about a copy that did not start', hidden: TRUE)]
class RemoveCopyNoteCommand extends Command {

  /**
   * The command name.
   */
  const NAME = 'remove copy-note';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addArgument('dataset', InputArgument::REQUIRED, 'db or files');
    $this->addArgument('mark', InputArgument::REQUIRED, 'sanitized or raw');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    // Refuses to run anywhere but on hosting.
    $here = EnvironmentTypeDetector::detectHere();
    $note = CopyNote::createHere($input->getArgument('dataset'));

    if ($note->read($here->name)?->value === $input->getArgument('mark')) {
      $note->remove();
    }

    return self::SUCCESS;
  }

}
