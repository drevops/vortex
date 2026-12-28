<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\Files\FileSource;
use DrevOps\VortexTooling\Files\TarReader;
use DrevOps\VortexTooling\GzipDecoder;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls files from an environment of the project over SSH.
 *
 * Sanitized files come from an export that the environment makes. Real files
 * come from its files directories.
 */
#[AsCommand('pull files environment', 'Pull files from an environment')]
class PullFilesEnvironmentCommand extends PullFilesPlaceCommand {

  use EnvironmentsTrait;
  use ServedCopyTrait {
    describePlace as describeServedCopy;
  }
  use SshTrait;

  #[Setting('VORTEX_FILES_PULL_NEW', 'Make a new sanitized export in the environment, even when it has one', flags: ['new' => '1'])]
  protected bool $isNewWanted = FALSE;

  /**
   * {@inheritdoc}
   */
  public function describePlace(): array {
    return ($this->sanitize ? [] : ['Copy' => 'the files that are there now']) + $this->describeServedCopy();
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    if ($this->isBetweenAcquiaEnvironments()) {
      return $this->createFacts(Reach::Available);
    }

    $this->checkHostBeforeCli();

    return $this->createFacts($this->findEnvironment($this->from));
  }

  /**
   * Creates the facts, with the copy when the environment is known.
   *
   * @param \DrevOps\VortexTooling\Decision\Reach $reach
   *   Whether there is exactly 1 environment.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected function createFacts(Reach $reach): Facts {
    if ($this->environment instanceof HostingEnvironment) {
      $this->sanitize ? $this->findSanitizedCopy($this->environment) : $this->findRawFiles($this->environment);
    }

    $is_production = $this->environment instanceof HostingEnvironment ? $this->isProduction($this->environment) : $this->from->name === 'prod';

    return $this->createPullFacts($is_production ? PlaceType::Production : PlaceType::Environment, $this->getMark(), !$this->isNew && $this->isTooOld($this->copy?->time), $reach);
  }

  /**
   * Checks that the environment can send its real files.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   */
  protected function findRawFiles(HostingEnvironment $environment): void {
    $this->output->writeln(sprintf('Asking "%s" over SSH.', $environment->name));
    // Also checks that it is the environment that the hosting described.
    $this->askForCopies($environment);
    $this->isNew = TRUE;
    $this->copy = new Copy($this->getDataset(), $this->findCopySource($environment), FALSE, new \DateTimeImmutable());
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return match ($decision->reason) {
      Reason::ChooseEnvironment, Reason::NoSuchPlace => $this->explainEnvironment('from'),
      default => parent::explain($decision),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->addExportStep();

    parent::handle();
  }

  /**
   * {@inheritdoc}
   */
  protected function fetch(string $dir): FileSource {
    $environment = $this->environment ?? throw new \LogicException('There is no environment to pull from.');
    $path = $dir . '/archive';
    CopyWriter::createPrivateFile($path);
    $file = GzipDecoder::open($path, 'wb');
    $name = $this->sanitize ? (string) $this->copy : ServeFilesCommand::HEADER;
    $excludes = implode(' ', array_map($this->quoteArgument(...), $this->exclude));
    $command_line = $this->sanitize ? $this->getServeCommand($environment, 'send', $name) : $this->getEnvironmentCommandLine($environment, rtrim(ServeFilesCommand::NAME . ' -- ' . $excludes));

    try {
      $this->receive($environment, $command_line, $name, GzipDecoder::createWriter($file, $path));
    }
    finally {
      fclose($file);
    }

    // The environment's shell can print more after the archive.
    return new TarReader($path, FALSE);
  }

}
