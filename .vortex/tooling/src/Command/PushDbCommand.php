<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Sends a copy of the database to the depots, and removes their old copies.
 */
#[AsCommand('push db', 'Send a copy of the database that is already here to the depots')]
class PushDbCommand extends PushCommand {

  /**
   * Names of the depots, or NULL for every depot that can be used here.
   *
   * @var list<string>|null
   */
  #[Setting('VORTEX_DB_PUSH_TO', 'Depots to send to, such as depot or depot2. When it is not set, every depot on ftp or s3 whose keys are set here', option: 'to')]
  protected ?array $to = NULL;

  #[Setting('VORTEX_DB_PUSH_SANITIZE', 'Send a sanitized copy, not real data', flags: ['sanitized' => '1', 'raw' => '0'])]
  protected bool $sanitize = TRUE;

  /**
   * Path of the copy, or an empty string if there is none to send.
   */
  protected string $path = '';

  /**
   * Whether the copy was given on the command line.
   */
  protected bool $isCopyNamed = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('copy', InputArgument::OPTIONAL, 'A name in VORTEX_DB_DIR, or a path with a slash in it. The newest copy that was exported here or pulled from an origin by default');
  }

  /**
   * {@inheritdoc}
   */
  protected function getDataset(): Dataset {
    return Dataset::Db;
  }

  /**
   * {@inheritdoc}
   */
  protected function findCopy(): void {
    $name = $this->input->getArgument('copy');
    $this->isCopyNamed = is_string($name);

    if ($name === '') {
      throw new \RuntimeException('The name of the copy is empty.');
    }

    if (!is_string($name)) {
      $name = (string) Copy::findForPush(Copy::getDir($this->variables), Dataset::Db, $this->sanitize);
    }

    $this->path = $name === '' ? '' : Copy::findPath($this->variables, $name);

    if ($this->path !== '') {
      $this->checkCopy();
    }
  }

  /**
   * Checks that the copy is a complete dump of this database.
   */
  protected function checkCopy(): void {
    CopyWriter::checkDump($this->path, Dataset::Db);

    // A pull never finds a copy with another extension.
    if ((Copy::parse(basename($this->path))->extension ?? 'sql') !== 'sql') {
      throw new \RuntimeException(sprintf('%s is not a dump. The name of a dump ends with ".sql".', $this->path));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    return new Facts(
      Operation::Push,
      Location::detect($this->variables->all()),
      place: PlaceType::DumpDepot,
      isPlaceNamed: isset($this->settings->findGiven($this->input)['VORTEX_DB_PUSH_TO']),
      mark: $this->sanitize ? Mark::Sanitized : Mark::Raw,
      isMarkNamed: isset($this->settings->findGiven($this->input)['VORTEX_DB_PUSH_SANITIZE']),
      copy: $this->findMark(),
      isCopyNamed: $this->isCopyNamed,
    );
  }

  /**
   * Finds the mark of the copy.
   *
   * @return \DrevOps\VortexTooling\Decision\Mark|null
   *   The mark. When there is no copy with the right one, the other mark if
   *   there is a copy with it, or NULL.
   */
  protected function findMark(): ?Mark {
    if ($this->path !== '') {
      return Copy::parse(basename($this->path))?->sanitized ? Mark::Sanitized : Mark::Raw;
    }

    if (!Copy::findForPush(Copy::getDir($this->variables), Dataset::Db, !$this->sanitize) instanceof Copy) {
      return NULL;
    }

    return $this->sanitize ? Mark::Raw : Mark::Sanitized;
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    $mark = $this->sanitize ? 'sanitized' : 'raw';

    if ($decision->reason === Reason::NoCopy) {
      return sprintf('There is no %s copy in %s that was exported here or pulled from an origin. Run "vortex export db%s" first, or name a copy.', $mark, Copy::getDir($this->variables), $this->sanitize ? '' : ' --raw');
    }

    if ($decision->reason !== Reason::WrongMark) {
      return parent::explain($decision);
    }

    if ($this->path === '') {
      return sprintf('There is no %s copy to send in %s, only %s ones.', $mark, Copy::getDir($this->variables), $this->sanitize ? 'raw' : 'sanitized');
    }

    return $this->sanitize
      ? sprintf('%s counts as real data, because its name does not say that it is sanitized. Use --raw to send real data.', $this->path)
      : sprintf('%s is sanitized, but a raw copy was asked for. Use --sanitized to send it.', $this->path);
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    return parent::describe($decision, $facts) + ['Copy' => $this->path, 'To' => $this->describeDepots()];
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    // The approval of 1 depot does not count for another one.
    return $this->path === '' ? '' : sprintf('%s to %s', $this->path, $this->describeDepots());
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $copy = basename($this->path);
    $this->listPushSteps($copy, ['VORTEX_STEP_FILE' => $this->path]);
  }

  /**
   * {@inheritdoc}
   */
  protected function upload(Storage $storage, string $name): void {
    // A project's script can change the file after the first check.
    $this->checkCopy();
    $storage->upload($this->path, $name);
  }

}
