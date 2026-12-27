<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\Contract;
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
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Places;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Sends a copy of the database to the depots, and removes their old copies.
 */
#[AsCommand('push db', 'Send a copy of the database that is already here to the depots')]
class PushDbCommand extends VortexCommand {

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
   * The depots to send to, keyed by name.
   *
   * @var array<string, \DrevOps\VortexTooling\Storage\Storage>
   */
  protected array $depots = [];

  /**
   * Days that each depot keeps copies, keyed by name. NULL to keep them all.
   *
   * @var array<string, int|null>
   */
  protected array $keepDays = [];

  /**
   * Path of the copy, or an empty string if there is none to send.
   */
  protected string $path = '';

  /**
   * Whether the copy was given on the command line.
   */
  protected bool $isCopyNamed = FALSE;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http = new HttpClient()) {
    parent::__construct();
  }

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
  protected function startup(): array {
    $problems = parent::startup();

    if ($problems !== []) {
      return $problems;
    }

    $places = new Places($this->variables, Dataset::Db);

    try {
      $problems = array_merge($places->findProblems(), $this->useDepots($places));
    }
    catch (\UnexpectedValueException $exception) {
      $problems = [...$places->findProblems(), $exception->getMessage()];
    }

    try {
      $this->findCopy();
    }
    catch (\RuntimeException $exception) {
      $problems[] = $exception->getMessage();
    }

    return array_values(array_unique($problems));
  }

  /**
   * Sets the depots to send to.
   *
   * @param \DrevOps\VortexTooling\Places $places
   *   The configured places.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   *
   * @throws \UnexpectedValueException
   *   When there is no depot to send to, or a setting has a wrong value.
   */
  protected function useDepots(Places $places): array {
    $this->depots = [];
    $this->keepDays = [];

    if ($this->to === []) {
      throw new \UnexpectedValueException('VORTEX_DB_PUSH_TO is empty, so there is no depot to send to.');
    }

    $problems = [];
    $unusable = [];

    foreach ($this->to === NULL ? $places->getDepots() : $places->findDepots($this->to) as $name => $place) {
      $storage = Storage::create($place, $this->http);

      if (!$storage instanceof Storage) {
        $unusable[] = $this->explainRegistry($place);

        continue;
      }

      $missing_keys = array_diff($place->findMissing(TRUE), $place->findMissing());

      if ($missing_keys !== []) {
        array_push($unusable, ...$missing_keys);

        continue;
      }

      $this->depots[$name] = $storage;
      $this->keepDays[$name] = $place->getKeepDays();
      array_push($problems, ...$storage->findProblems(), ...$places->findSharedLocations($place));
    }

    // A depot that was asked for is never left out.
    if ($this->to !== NULL || $this->depots === []) {
      array_push($problems, ...$unusable);
    }

    if ($this->depots === [] && $unusable === []) {
      $problems[] = sprintf('There is no depot to send to. Set %s to ftp or s3.', Dataset::Db->variable('DEPOT'));
    }

    return $problems;
  }

  /**
   * Explains why nothing can be sent to a registry.
   *
   * @param \DrevOps\VortexTooling\Place $place
   *   The depot.
   *
   * @return string
   *   The explanation.
   */
  protected function explainRegistry(Place $place): string {
    if (Location::detect($this->variables->all())->isHosting()) {
      return sprintf('Nothing can be sent to %s. %s', $place->getLabel(), Reason::ImageNotOnHosting->message());
    }

    return sprintf('"vortex push db" cannot send to %s yet. Name a depot on ftp or s3.', $place->getLabel());
  }

  /**
   * Finds the copy to send and checks that it is complete.
   *
   * @throws \RuntimeException
   *   When the copy cannot be sent.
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
   * {@inheritdoc}
   */
  protected function checkConfiguration(Facts $facts): array {
    return $this->sanitize ? [] : (new ConfigurationCheck($this->variables))->findRawDepots(Dataset::Db, array_map(static fn(Storage $storage): Place => $storage->place, $this->depots));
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
   * Describes the depots to send to.
   *
   * @return string
   *   The labels.
   */
  protected function describeDepots(): string {
    return implode(', ', array_map(static fn(Storage $storage): string => $storage->place->getLabel(), $this->depots));
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $copy = basename($this->path);

    foreach ($this->depots as $name => $storage) {
      $label = $storage->place->getLabel();
      $contract = new Contract(
        sprintf('%s has %s', $label, $copy),
        static fn(): bool => in_array($copy, $storage->listNames($copy), TRUE),
        ['VORTEX_STEP_FILE' => $this->path, 'VORTEX_STEP_DEPOT' => $name],
      );

      $this->step('upload-to-' . $name, sprintf('Send %s to %s', $copy, $label), fn() => $this->upload($storage), changes: 'the copies in ' . $label, contract: $contract);
    }

    foreach ($this->depots as $name => $storage) {
      $days = $this->keepDays[$name];

      if ($days !== NULL) {
        $label = $storage->place->getLabel();
        $this->step('remove-old-from-' . $name, sprintf('Remove copies older than %d days from %s, but not the newest ones', $days, $label), fn() => $this->removeOldCopies($storage, $days), changes: 'the copies in ' . $label);
      }
    }
  }

  /**
   * Sends the copy to a depot.
   *
   * @param \DrevOps\VortexTooling\Storage\Storage $storage
   *   The depot.
   */
  protected function upload(Storage $storage): void {
    // A project's script can change the file after the first check.
    $this->checkCopy();
    $storage->upload($this->path, basename($this->path));
  }

  /**
   * Removes the copies in a depot that are too old.
   *
   * @param \DrevOps\VortexTooling\Storage\Storage $storage
   *   The depot.
   * @param int $days
   *   The age to keep, in days.
   */
  protected function removeOldCopies(Storage $storage, int $days): void {
    foreach (Copy::findOld($storage->listCopies(), $storage->place->dataset, new \DateTimeImmutable('@' . (time() - $days * 86400))) as $copy) {
      // An old copy that somebody has just sent stays until the next push.
      if ((string) $copy === basename($this->path)) {
        continue;
      }

      $storage->remove((string) $copy);
      $this->output->writeln('       ' . OutputFormatter::escape('Removed ' . $copy));
    }
  }

}
