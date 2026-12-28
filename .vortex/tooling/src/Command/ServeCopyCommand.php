<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\EnvironmentTypeDetector;
use DrevOps\VortexTooling\GzipDecoder;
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
 * @see \DrevOps\VortexTooling\Command\PullDbEnvironmentCommand
 */
#[AsCommand(self::NAME, 'Find, make or send a sanitized copy for "vortex pull db"', hidden: TRUE)]
class ServeCopyCommand extends Command {

  /**
   * The command name.
   */
  const NAME = 'serve copy';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addArgument('action', InputArgument::REQUIRED, 'find, export or send');
    $this->addArgument('name', InputArgument::OPTIONAL, 'Name of the copy. Without it, "find" finds the newest one', '');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $action = $input->getArgument('action');
    $name = $input->getArgument('name');
    $name = is_string($name) ? $name : '';
    $variables = Variables::load((string) getcwd());

    if ($action === 'find' && $name === '') {
      $this->find($variables, Copy::findNewestExport(Copy::getDir($variables), Dataset::Db, TRUE), $output);

      return self::SUCCESS;
    }

    $copy = Copy::parse($name);

    if (!$copy instanceof Copy || !$copy->sanitized || $copy->dataset !== Dataset::Db || $copy->extension !== 'sql') {
      throw new \UnexpectedValueException('Only a sanitized copy of the database can be found, exported or sent.');
    }

    $path = Copy::getDir($variables) . '/' . $name;

    if ($action === 'find') {
      $this->find($variables, is_file($path) && Copy::isExport($name, (int) filemtime($path)) ? $copy : NULL, $output);

      return self::SUCCESS;
    }

    if ($action === 'export') {
      return $this->export($name, $output);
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
   * @param \DrevOps\VortexTooling\Copy|null $found
   *   The copy that was found, or NULL if there is none.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output.
   */
  protected function find(Variables $variables, ?Copy $found, OutputInterface $output): void {
    $here = EnvironmentTypeDetector::detectHere();
    $new = new Copy(Dataset::Db, EnvironmentName::detect($variables->all())->name, TRUE, new \DateTimeImmutable(), 'sql');
    $offer = new CopyOffer($here->name, $here->type, (string) $found, (string) $new);

    // Other output can end without a line break.
    $output->writeln(['', $offer->encode()], OutputInterface::OUTPUT_RAW);
  }

  /**
   * Exports the site's database, as 'vortex export db' does.
   *
   * @param string $name
   *   Name of the copy.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output.
   *
   * @return int
   *   The exit code.
   */
  protected function export(string $name, OutputInterface $output): int {
    $command = $this->getApplication()?->find('export db') ?? throw new \LogicException('The command needs its application.');
    $input = new ArrayInput(['command' => 'export db', 'form' => 'dump', 'target' => $name, '--sanitized' => TRUE]);
    $input->setInteractive(FALSE);

    return $command->run($input, $output);
  }

  /**
   * Prints a line with the name of a copy, and then its gzip data.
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

    $file = GzipDecoder::open($path, 'rb');
    $context = deflate_init(ZLIB_ENCODING_GZIP);

    // @codeCoverageIgnoreStart
    if ($context === FALSE) {
      throw new \RuntimeException('Unable to compress the copy.');
    }
    // @codeCoverageIgnoreEnd

    $output->write("\n" . CopyOffer::createHeader(basename($path)), FALSE, OutputInterface::OUTPUT_RAW);

    while (!feof($file)) {
      $output->write((string) deflate_add($context, GzipDecoder::read($file, $path), ZLIB_NO_FLUSH), FALSE, OutputInterface::OUTPUT_RAW);
    }

    $output->write((string) deflate_add($context, '', ZLIB_FINISH), FALSE, OutputInterface::OUTPUT_RAW);
    fclose($file);
  }

}
