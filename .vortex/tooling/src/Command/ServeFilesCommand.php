<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\EnvironmentTypeDetector;
use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\Files\FileTree;
use DrevOps\VortexTooling\Files\TarWriter;
use DrevOps\VortexTooling\GzipEncoder;
use DrevOps\VortexTooling\Remote\CopyOffer;
use DrevOps\VortexTooling\Variables;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Sends the real files of an environment to another machine.
 *
 * It leaves out the copies directory, whose place only the environment knows.
 *
 * @see \DrevOps\VortexTooling\Command\PullFilesEnvironmentCommand
 */
#[AsCommand(self::NAME, 'Send the real files for "vortex pull files --raw"', hidden: TRUE)]
class ServeFilesCommand extends Command {

  /**
   * The command name.
   */
  const NAME = 'serve files';

  /**
   * The name in the header that comes before the archive.
   */
  const HEADER = 'files';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addArgument('exclude', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'Paths to leave out');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    // Refuses to run anywhere but on hosting.
    EnvironmentTypeDetector::detectHere();
    $excludes = array_values(array_filter((array) $input->getArgument('exclude'), is_string(...)));
    $layout = FilesLayout::create(Variables::load((string) getcwd()), $excludes);

    $write = static fn(string $data) => $output->write($data, FALSE, OutputInterface::OUTPUT_RAW);
    $write("\n" . CopyOffer::createHeader(self::HEADER));
    $encoder = new GzipEncoder($write);
    $archive = new TarWriter($encoder->add(...));
    $archive->addTree(new FileTree($layout));
    $archive->finish();
    $encoder->finish();

    return self::SUCCESS;
  }

}
