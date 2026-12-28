<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\EnvironmentTypeDetector;
use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\Files\FileTree;
use DrevOps\VortexTooling\Files\TarWriter;
use DrevOps\VortexTooling\GzipDecoder;
use DrevOps\VortexTooling\GzipEncoder;
use DrevOps\VortexTooling\Remote\CopyOffer;
use DrevOps\VortexTooling\Variables;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Gives the sanitized exports of an environment to another machine.
 *
 * It never sends a raw or a pulled copy, or a file with any other name.
 *
 * @see \DrevOps\VortexTooling\Command\ServedCopyTrait
 */
#[AsCommand(self::NAME, 'Find, make or send a sanitized copy for "vortex pull"', hidden: TRUE)]
class ServeCopyCommand extends Command {

  /**
   * The command name.
   */
  const NAME = 'serve copy';

  /**
   * Extensions of the copies that can be sent, keyed by dataset.
   *
   * A copy of files is a directory.
   */
  const EXTENSIONS = ['DB' => 'sql', 'FILES' => ''];

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addArgument('action', InputArgument::REQUIRED, 'find, export or send');
    $this->addArgument('name', InputArgument::OPTIONAL, 'Name of the copy. "find" also takes "files" for the newest copy of the files, and nothing for the newest one of the database', '');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $action = $input->getArgument('action');
    $name = $input->getArgument('name');
    $name = is_string($name) ? $name : '';
    $variables = Variables::load((string) getcwd());

    $asked = $name === 'files' ? Dataset::Files : Dataset::Db;

    if ($action === 'find' && ($name === '' || $asked === Dataset::Files)) {
      $this->find($variables, $asked, Copy::findNewestExport(Copy::getDir($variables, $asked), $asked, TRUE), $output);

      return self::SUCCESS;
    }

    $copy = Copy::parse($name);
    $extension = self::EXTENSIONS[$copy?->dataset->value] ?? NULL;

    if (!$copy instanceof Copy || !$copy->sanitized || $copy->extension !== $extension) {
      throw new \UnexpectedValueException('Only a sanitized copy of the database or of the files can be found, exported or sent.');
    }

    $path = Copy::getDir($variables, $copy->dataset) . '/' . $name;

    if ($action === 'find') {
      $this->find($variables, $copy->dataset, file_exists($path) && Copy::isExport($name, (int) filemtime($path)) ? $copy : NULL, $output);

      return self::SUCCESS;
    }

    if ($action === 'export') {
      return $this->export($copy, $output);
    }

    if ($action !== 'send') {
      throw new \UnexpectedValueException('The action must be find, export or send.');
    }

    $this->send($path, $output);

    return self::SUCCESS;
  }

  /**
   * Prints which environment this is and which copies it can send.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset of the copies.
   * @param \DrevOps\VortexTooling\Copy|null $found
   *   The copy that was found, or NULL if there is none.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output.
   */
  protected function find(Variables $variables, Dataset $dataset, ?Copy $found, OutputInterface $output): void {
    $here = EnvironmentTypeDetector::detectHere();
    $new = new Copy($dataset, EnvironmentName::detect($variables->all())->name, TRUE, new \DateTimeImmutable(), self::EXTENSIONS[$dataset->value] ?? '');
    $offer = new CopyOffer($here->name, $here->type, (string) $found, (string) $new);

    // Other output can end without a line break.
    $output->writeln(['', $offer->encode()], OutputInterface::OUTPUT_RAW);
  }

  /**
   * Exports the site's data, as 'vortex export db' or 'export files' does.
   *
   * @param \DrevOps\VortexTooling\Copy $copy
   *   The copy.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output.
   *
   * @return int
   *   The exit code.
   */
  protected function export(Copy $copy, OutputInterface $output): int {
    $application = $this->getApplication() ?? throw new \LogicException('The command needs its application.');
    $is_database = $copy->dataset === Dataset::Db;
    $name = $is_database ? 'export db' : 'export files';

    if (!$application->has($name)) {
      throw new \RuntimeException(sprintf('The version of Vortex in this environment has no command "%s".', $name));
    }

    $command = $application->find($name);
    $target = $is_database ? ['form' => 'dump', 'target' => (string) $copy] : ['directory' => (string) $copy];
    $input = new ArrayInput(['command' => $name, '--sanitized' => TRUE] + $target);
    $input->setInteractive(FALSE);

    return $command->run($input, $output);
  }

  /**
   * Prints a line with the name of a copy, and then its gzip data.
   *
   * A directory is sent as a tar archive.
   *
   * @param string $path
   *   Path of the copy.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output.
   */
  protected function send(string $path, OutputInterface $output): void {
    CopyWriter::check($path);

    if (!Copy::isExport(basename($path), (int) filemtime($path))) {
      throw new \UnexpectedValueException(sprintf('%s was not exported in this environment.', basename($path)));
    }

    $write = static fn(string $data) => $output->write($data, FALSE, OutputInterface::OUTPUT_RAW);
    $write("\n" . CopyOffer::createHeader(basename($path)));
    $encoder = new GzipEncoder($write);

    if (is_dir($path)) {
      $archive = new TarWriter($encoder->add(...));
      $archive->addTree(new FileTree(new FilesLayout($path)));
      $archive->finish();
    }
    else {
      $file = GzipDecoder::open($path, 'rb');

      while (!feof($file)) {
        $encoder->add(GzipDecoder::read($file, $path));
      }

      fclose($file);
    }

    $encoder->finish();
  }

}
