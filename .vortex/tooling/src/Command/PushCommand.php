<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Places;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Base class of the commands that send a copy to the depots.
 *
 * Each command declares the settings of '$to' and '$sanitize'.
 */
abstract class PushCommand extends VortexCommand {

  /**
   * Names of the depots, or NULL for every depot that can be used here.
   *
   * @var list<string>|null
   */
  protected ?array $to = NULL;

  /**
   * Whether to send sanitized data.
   */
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
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http = new HttpClient()) {
    parent::__construct();
  }

  /**
   * Gets the dataset to send.
   *
   * @return \DrevOps\VortexTooling\Dataset
   *   The dataset.
   */
  abstract protected function getDataset(): Dataset;

  /**
   * Finds the copy to send and checks that it is complete.
   *
   * @throws \RuntimeException
   *   When the copy cannot be sent.
   */
  abstract protected function findCopy(): void;

  /**
   * Sends the copy to a depot.
   *
   * @param \DrevOps\VortexTooling\Storage\Storage $storage
   *   The depot.
   * @param string $name
   *   The name of the copy in the depot.
   */
  abstract protected function upload(Storage $storage, string $name): void;

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    if ($problems !== []) {
      return $problems;
    }

    $places = new Places($this->variables, $this->getDataset());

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
      throw new \UnexpectedValueException(sprintf('%s is empty, so there is no depot to send to.', $this->getDataset()->variable('PUSH_TO')));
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
      $problems[] = sprintf('There is no depot to send to. Set %s to ftp or s3.', $this->getDataset()->variable('DEPOT'));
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

    return sprintf('"vortex %s" cannot send to %s yet. Name a depot on ftp or s3.', $this->getName(), $place->getLabel());
  }

  /**
   * {@inheritdoc}
   */
  protected function checkConfiguration(Facts $facts): array {
    return $this->sanitize ? [] : (new ConfigurationCheck($this->variables))->findRawDepots($this->getDataset(), array_map(static fn(Storage $storage): Place => $storage->place, $this->depots));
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
   * Lists the steps that send a copy and remove the old ones.
   *
   * @param string $name
   *   The name of the copy in the depots.
   * @param array<string, string> $given
   *   Variables for the scripts of the steps that send it, keyed by name.
   */
  protected function listPushSteps(string $name, array $given): void {
    foreach ($this->depots as $depot => $storage) {
      $label = $storage->place->getLabel();
      $contract = new Contract(
        sprintf('%s has %s', $label, $name),
        static fn(): bool => in_array($name, $storage->listNames($name), TRUE),
        $given + ['VORTEX_STEP_DEPOT' => $depot],
      );

      $this->step('upload-to-' . $depot, sprintf('Send %s to %s', $name, $label), fn() => $this->upload($storage, $name), changes: 'the copies in ' . $label, contract: $contract);
    }

    foreach ($this->depots as $depot => $storage) {
      $days = $this->keepDays[$depot];

      if ($days !== NULL) {
        $label = $storage->place->getLabel();
        $this->step('remove-old-from-' . $depot, sprintf('Remove copies older than %d days from %s, but not the newest ones', $days, $label), fn() => $this->removeOldCopies($storage, $days, $name), changes: 'the copies in ' . $label);
      }
    }
  }

  /**
   * Removes the copies in a depot that are too old.
   *
   * @param \DrevOps\VortexTooling\Storage\Storage $storage
   *   The depot.
   * @param int $days
   *   The age to keep, in days.
   * @param string $sent
   *   The name of the copy that was sent.
   */
  protected function removeOldCopies(Storage $storage, int $days, string $sent): void {
    foreach (Copy::findOld($storage->listCopies(), $storage->place->dataset, new \DateTimeImmutable('@' . (time() - $days * 86400))) as $copy) {
      // An old copy that somebody has just sent stays until the next push.
      if ((string) $copy === $sent) {
        continue;
      }

      $storage->remove((string) $copy);
      $this->output->writeln('       ' . OutputFormatter::escape('Removed ' . $copy));
    }
  }

}
