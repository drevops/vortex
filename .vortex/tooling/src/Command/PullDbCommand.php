<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\DataFlow;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\EnvironmentName;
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

  #[Setting('VORTEX_DB_PULL_FROM', 'Place to pull from: an environment, such as prod or pr-123, a depot or an origin', option: 'from', numberedDescription: 'Place to pull from: a depot or an origin')]
  protected string $from;

  /**
   * The commands that pull from a depot, keyed by provider.
   *
   * @var array<string, \DrevOps\VortexTooling\Command\PullDbConfiguredCommand>
   */
  protected array $depotCommands;

  /**
   * The commands that pull from an origin, keyed by provider.
   *
   * @var array<string, \DrevOps\VortexTooling\Command\PullDbConfiguredCommand>
   */
  protected array $originCommands;

  /**
   * The command that makes a sanitized dump from an image in an origin.
   */
  protected PullDbOriginImageCommand $originImageCommand;

  /**
   * The command that pulls from an environment.
   */
  protected PullDbEnvironmentCommand $environmentCommand;

  /**
   * The command of the chosen place.
   */
  protected PullDbPlaceCommand $placeCommand;

  /**
   * The depot with dumps that replaces the usual one, which holds images.
   *
   * NULL if the usual place is used.
   */
  protected ?Place $dumpDepot = NULL;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http = new HttpClient()) {
    // The parent reads the settings of these commands.
    $this->depotCommands = [
      Provider::Ftp->value => new PullDbFtpCommand($this->dataset),
      Provider::Registry->value => new PullDbRegistryCommand($this->dataset),
      Provider::S3->value => new PullDbS3Command($http, $this->dataset),
    ];
    $file = new PullDbOriginFileCommand($http, $this->dataset);
    $hosting = new PullDbOriginHostingCommand($http, $this->dataset);
    $this->originCommands = [
      Provider::Acquia->value => $hosting,
      Provider::Ftp->value => $file,
      Provider::Lagoon->value => $hosting,
      Provider::Registry->value => $this->depotCommands[Provider::Registry->value],
      Provider::S3->value => $file,
      Provider::Url->value => $file,
    ];
    $this->originImageCommand = new PullDbOriginImageCommand($http, $this->dataset);
    $this->environmentCommand = new PullDbEnvironmentCommand($http, $this->dataset);

    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public function getAllSettings(): array {
    $commands = [
      ...array_values($this->depotCommands),
      $this->environmentCommand,
      $this->originCommands[Provider::Url->value],
      $this->originCommands[Provider::Acquia->value],
    ];

    $settings = array_map(static fn(PullDbPlaceCommand $command): Settings => $command->getSettings(), $commands);

    return [$this->settings, ...$settings];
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
   * @param \DrevOps\VortexTooling\DataFlow|null $flow
   *   The data flow of the project, or NULL to read it from the variables.
   *
   * @return list<string>
   *   Every problem found, each naming its variable or the place.
   */
  public function choosePlace(?DataFlow $flow = NULL): array {
    $flow ??= new DataFlow($this->variables);
    $places = new Places($this->variables, $this->dataset);
    $problems = $places->findProblems();

    try {
      $place = $places->find($this->from);
    }
    catch (\UnexpectedValueException $exception) {
      return array_values(array_unique([...$problems, $exception->getMessage()]));
    }

    $is_named = $this->input->getOption('from') !== NULL;
    $this->dumpDepot = NULL;

    if ($place instanceof EnvironmentName) {
      $this->placeCommand = $this->environmentCommand;
      $this->environmentCommand->useDataFlow($flow);
      array_push($problems, ...$this->prepareCommand($this->environmentCommand));
      array_push($problems, ...$this->environmentCommand->useEnvironment($place, $is_named));

      return array_values(array_unique($problems));
    }

    $is_depot = $place->kind === PlaceKind::Depot;

    if ($this->input->getOption('new') === TRUE) {
      $problems[] = sprintf('--new needs an environment, but "%s" is %s.', $place->name, $is_depot ? 'a depot' : 'an origin');
    }

    $this->dumpDepot = $is_named || !$is_depot || $place->provider !== Provider::Registry ? NULL : $this->findDumpDepot($places);
    $place = $this->dumpDepot ?? $place;

    $command = ($is_depot ? $this->depotCommands : $this->originCommands)[$place->provider->value];
    array_push($problems, ...$this->prepareCommand($command));

    // The mark is known only after the command has read its settings.
    if (!$is_depot && $place->provider === Provider::Registry && $command->getMark() === Mark::Sanitized) {
      $command = $this->originImageCommand;
      array_push($problems, ...$this->prepareCommand($command));
    }

    $this->placeCommand = $command;
    $command->useDataFlow($flow);
    array_push($problems, ...$command->usePlace($place, $is_named));

    return array_values(array_unique($problems));
  }

  /**
   * Checks whether only Acquia itself can bring the database here.
   *
   * @return bool
   *   TRUE for a pull between 2 environments on Acquia.
   */
  public function isBetweenAcquiaEnvironments(): bool {
    return $this->placeCommand === $this->environmentCommand && $this->environmentCommand->isBetweenAcquiaEnvironments();
  }

  /**
   * Finds the depot to use on hosting, which cannot load a database image.
   *
   * @param \DrevOps\VortexTooling\Places $places
   *   The places.
   *
   * @return \DrevOps\VortexTooling\Place|null
   *   The first depot with dumps whose settings are complete. NULL if there is
   *   none, or if the command does not run on hosting.
   */
  protected function findDumpDepot(Places $places): ?Place {
    if (!Location::detect($this->variables->all())->isHosting()) {
      return NULL;
    }

    foreach ($places->getDepots() as $depot) {
      if ($depot->provider !== Provider::Registry && $depot->findMissing(TRUE) === []) {
        return $depot;
      }
    }

    return NULL;
  }

  /**
   * Gets the path that the copy has on this machine after the pull.
   *
   * @return string
   *   The path, or an empty string for a database image. It is known after
   *   collectFacts().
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
    $facts = $this->placeCommand->collectFacts();

    if (!$this->dumpDepot instanceof Place) {
      return $facts;
    }

    return new Facts(
      Operation::Pull,
      $facts->location,
      dataset: $facts->dataset,
      place: PlaceType::ImageDepot,
      mark: $facts->mark,
      isMarkNamed: $facts->isMarkNamed,
      copy: $facts->copy,
      isCopyTooOld: $facts->isCopyTooOld,
      hasDumpDepot: TRUE,
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function correct(Decision $decision): string {
    $command = sprintf('vendor/bin/vortex %s --from=%s', $this->getName(), $this->dumpDepot->name ?? '');

    if ($this->input->getOption('sanitized') === TRUE) {
      $command .= ' --sanitized';
    }

    $max_age = $this->input->getOption('max-age-hours');

    return is_string($max_age) ? $command . ' --max-age-hours=' . $max_age : $command;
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
    // CI saves a pulled dump to its cache, but not an image, which has no path.
    $raw = $facts->mark === Mark::Raw && $this->getPath() !== '' ? [$facts->dataset] : [];

    return array_merge($this->placeCommand->checkConfiguration($facts), (new ConfigurationCheck($this->variables))->findPublicCache($this->http, ...$raw));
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
