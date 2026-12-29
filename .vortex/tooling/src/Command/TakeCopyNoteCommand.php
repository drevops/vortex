<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\CopyNote;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\Variables;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints what a copy that Acquia made has to be, and removes the note about it.
 *
 * It prints 'raw' for real data and on Production, and 'sanitized' otherwise.
 */
#[AsCommand(self::NAME, 'Read and remove the note about a copy that Acquia made', hidden: TRUE)]
class TakeCopyNoteCommand extends Command {

  /**
   * The command name.
   */
  const NAME = 'take copy-note';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addArgument('dataset', InputArgument::REQUIRED, 'db or files');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $variables = Variables::load((string) getcwd())->all();
    $note = CopyNote::createHere($input->getArgument('dataset'));
    $mark = $note->read(EnvironmentName::findHostingName($variables));
    $note->remove();

    $output->writeln($mark === Mark::Raw || Location::detect($variables) === Location::Production ? Mark::Raw->value : Mark::Sanitized->value);

    return self::SUCCESS;
  }

}
