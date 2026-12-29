<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\DataFlow;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\PlaceKind;
use DrevOps\VortexTooling\Places;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Brings files to the site, and changes it at once.
 *
 * Only chooses the place. The command of the place does the work.
 */
#[AsCommand('pull files', 'Bring the public and private files to the site')]
class PullFilesCommand extends VortexCommand {

  use AcquiaCopyTrait;

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Files;

  #[Setting('VORTEX_FILES_PULL_FROM', 'Place to pull from: an environment, such as prod or pr-123, a depot or an origin', option: 'from', numberedDescription: 'Place to pull from: a depot or an origin')]
  protected string $from;

  /**
   * The command that pulls from a depot.
   */
  protected PullFilesDepotCommand $depotCommand;

  /**
   * The command that pulls from an environment.
   */
  protected PullFilesEnvironmentCommand $environmentCommand;

  /**
   * The command that pulls from an origin.
   */
  protected PullFilesOriginCommand $originCommand;

  /**
   * The command of the chosen place.
   */
  protected PullFilesPlaceCommand $placeCommand;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(HttpClient $http = new HttpClient()) {
    // The parent reads the settings of these commands.
    $this->depotCommand = new PullFilesDepotCommand($http, $this->dataset);
    $this->environmentCommand = new PullFilesEnvironmentCommand($this->dataset);
    $this->originCommand = new PullFilesOriginCommand($http, $this->dataset);

    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public function getAllSettings(): array {
    return [
      $this->settings,
      $this->depotCommand->getSettings(),
      $this->environmentCommand->getSettings(),
      $this->originCommand->getSettings(),
    ];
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
  protected function choosePlace(): array {
    $places = new Places($this->variables, $this->dataset);
    $problems = $places->findProblems();

    try {
      $place = $places->find($this->from);
    }
    catch (\UnexpectedValueException $exception) {
      return array_values(array_unique([...$problems, $exception->getMessage()]));
    }

    $is_named = $this->input->getOption('from') !== NULL;

    $this->placeCommand = match (TRUE) {
      $place instanceof EnvironmentName => $this->environmentCommand,
      $place->kind === PlaceKind::Depot => $this->depotCommand,
      default => $this->originCommand,
    };
    $this->placeCommand->useDataFlow(new DataFlow($this->variables));
    array_push($problems, ...$this->prepareCommand($this->placeCommand));

    if ($place instanceof EnvironmentName) {
      array_push($problems, ...$this->environmentCommand->useEnvironment($place, $is_named));

      if ($problems === [] && $this->isCopiedByAcquia() && $this->input->getOption('exclude') !== []) {
        $problems[] = '--exclude cannot be used between Acquia environments, because Acquia copies every file.';
      }

      return array_values(array_unique($problems));
    }

    if ($this->input->getOption('new') === TRUE) {
      $problems[] = sprintf('--new needs an environment, but "%s" is %s.', $place->name, $place->kind === PlaceKind::Depot ? 'a depot' : 'an origin');
    }

    $command = $place->kind === PlaceKind::Depot ? $this->depotCommand : $this->originCommand;
    array_push($problems, ...$command->usePlace($place, $is_named));

    return array_values(array_unique($problems));
  }

  /**
   * {@inheritdoc}
   */
  protected function isCopiedByAcquia(): bool {
    return $this->placeCommand === $this->environmentCommand && $this->environmentCommand->isBetweenAcquiaEnvironments();
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    if ($this->isCopiedByAcquia()) {
      $this->checkIsRequested();
    }

    return $this->placeCommand->collectFacts();
  }

  /**
   * {@inheritdoc}
   */
  protected function ask(Decision $decision, Facts $facts): ?Facts {
    return $this->placeCommand->ask($decision, $facts);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkConfiguration(Facts $facts): array {
    // Unlike a pulled database, the files change the site at once.
    return array_merge((new ConfigurationCheck($this->variables))->findUnclearProduction(), $this->placeCommand->checkConfiguration($facts));
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    return $this->placeCommand->getCopy() . ($this->isCopiedByAcquia() ? ', ' . $this->describeAcquiaData() : '');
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
    $details = parent::describe($decision, $facts);

    if ($this->isCopiedByAcquia()) {
      $details['Data'] = $this->describeAcquiaData();
    }

    return $details + $this->placeCommand->describePlace();
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    if ($this->isCopiedByAcquia()) {
      $this->listNoteStep(Dataset::Files);

      return;
    }

    $this->takeSteps($this->placeCommand);
  }

}
