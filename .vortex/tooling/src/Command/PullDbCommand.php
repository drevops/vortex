<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\PlaceKind;
use DrevOps\VortexTooling\Places;
use DrevOps\VortexTooling\Provider;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Settings;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Brings a copy of the database to where the command runs.
 *
 * Only chooses the place. The command of the place's provider does the work.
 */
#[AsCommand('pull db', 'Bring a copy of the database here, without changing the site')]
class PullDbCommand extends VortexCommand {

  #[Setting('VORTEX_DB_PULL_FROM', 'Place to pull from, such as depot or depot2', option: 'from')]
  protected string $from;

  /**
   * The commands that pull from a depot, keyed by provider.
   *
   * @var array<string, \DrevOps\VortexTooling\Command\PullDbPlaceCommand>
   */
  protected array $placeCommands;

  /**
   * The command of the chosen place.
   */
  protected PullDbPlaceCommand $placeCommand;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(HttpClient $http = new HttpClient()) {
    // The parent reads the settings of these commands.
    $this->placeCommands = [
      Provider::Ftp->value => new PullDbFtpCommand(),
      Provider::S3->value => new PullDbS3Command($http),
    ];

    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public function getAllSettings(): array {
    $settings = array_map(static fn(PullDbPlaceCommand $command): Settings => $command->getSettings(), $this->placeCommands);

    return [$this->settings, ...array_values($settings)];
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    return $problems === [] ? $this->choosePlace() : $problems;
  }

  /**
   * Chooses the command that pulls from the place in the settings.
   *
   * @return list<string>
   *   Every problem found, each naming its variable or the place.
   */
  public function choosePlace(): array {
    $places = new Places($this->variables, Dataset::Db);
    $problems = $places->findProblems();

    try {
      $place = $places->find($this->from);
    }
    catch (\UnexpectedValueException $exception) {
      return array_values(array_unique([...$problems, $exception->getMessage()]));
    }

    if (!$place instanceof Place || $place->kind !== PlaceKind::Depot || !isset($this->placeCommands[$place->provider->value])) {
      $problems[] = sprintf('"vortex pull db" cannot pull from "%s" yet. Name a depot on ftp or s3.', $place->name);

      return $problems;
    }

    $this->placeCommand = $this->placeCommands[$place->provider->value];
    array_push($problems, ...$this->prepareCommand($this->placeCommand));
    array_push($problems, ...$this->placeCommand->usePlace($place, $this->input->getOption('from') !== NULL));

    return array_values(array_unique($problems));
  }

  /**
   * Gets the path that the copy has on this machine after the pull.
   *
   * @return string
   *   The path. It is known after collectFacts().
   */
  public function getPath(): string {
    return $this->placeCommand->getPath();
  }

  /**
   * Describes the place and the copy for the approval details.
   *
   * @return array<string, string>
   *   The details, keyed by label.
   */
  public function describePlace(): array {
    return $this->placeCommand->describePlace();
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    return $this->placeCommand->collectFacts();
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    return $this->placeCommand->getCopy();
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return $this->placeCommand->explain($decision);
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    return parent::describe($decision, $facts) + $this->describePlace();
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->takeSteps($this->placeCommand);
  }

}
