<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * The origins and depots of a dataset, found from the variables.
 */
class Places {

  /**
   * The places, keyed by name.
   *
   * @var array<string, \DrevOps\VortexTooling\Place>
   */
  protected array $places = [];

  /**
   * Problems of the places that are configured wrongly, keyed by name.
   *
   * @var array<string, string>
   */
  protected array $invalid = [];

  /**
   * Constructs the places.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   */
  public function __construct(protected Variables $variables, protected Dataset $dataset) {
    foreach (array_keys($variables->all()) as $name) {
      if (preg_match('/^' . $dataset->variable('(ORIGIN|DEPOT)(\d*)') . '$/D', (string) $name, $matches) !== 1) {
        continue;
      }

      $variable = $variables->get($name);

      if (!$variable instanceof Variable || $variable->value === '') {
        continue;
      }

      $kind = PlaceKind::from($matches[1]);
      $key = strtolower($matches[1]) . $matches[2];

      try {
        $this->checkNumber($matches[2], $name, $dataset->variable($matches[1]));
        $this->places[$key] = new Place($dataset, $kind, $matches[2], $this->parseProvider($name, $variable, $kind), $variables);
      }
      catch (\UnexpectedValueException $exception) {
        $this->invalid[$key] = $exception->getMessage();
      }
    }

    ksort($this->places, SORT_NATURAL);
    ksort($this->invalid, SORT_NATURAL);
  }

  /**
   * Gets every place.
   *
   * @return array<string, \DrevOps\VortexTooling\Place>
   *   The places, keyed by name.
   */
  public function all(): array {
    return $this->places;
  }

  /**
   * Gets every depot.
   *
   * @return array<string, \DrevOps\VortexTooling\Place>
   *   The depots, keyed by name.
   */
  public function getDepots(): array {
    return array_filter($this->places, static fn(Place $place): bool => $place->kind === PlaceKind::Depot);
  }

  /**
   * Finds the place that a word after '--from' names.
   *
   * @param string $word
   *   An origin, a depot, a role, a branch or a pull request.
   *
   * @return \DrevOps\VortexTooling\Place|\DrevOps\VortexTooling\EnvironmentName
   *   The origin or depot, or the name of an environment.
   *
   * @throws \UnexpectedValueException
   *   When the place is not configured, or the word cannot name a place.
   */
  public function find(string $word): Place|EnvironmentName {
    if (preg_match('/^(origin|depot)(\d*)$/D', $word, $matches) === 1) {
      $this->checkNumber($matches[2], $word, $matches[1]);

      return $this->places[$word] ?? throw new \UnexpectedValueException($this->invalid[$word] ?? $this->describeMissing($word));
    }

    if ($word === '') {
      throw new \UnexpectedValueException('The place to pull from is empty. Name an environment, a depot or an origin.');
    }

    $this->refuseProvider($word);

    // An environment has no copies of the data that a migration reads.
    if ($this->dataset->getUnnumbered() instanceof Dataset) {
      throw new \UnexpectedValueException(sprintf('"%s" is not a place for %s, which only comes from an origin or a depot. Name one of them, such as "origin".', Redactor::redactUrls($word), $this->dataset->getName()));
    }

    return new EnvironmentName($word);
  }

  /**
   * Finds the depots that the words after '--to' name.
   *
   * @param list<string> $words
   *   The names, such as 'depot2'.
   *
   * @return array<string, \DrevOps\VortexTooling\Place>
   *   The depots, keyed by name.
   *
   * @throws \UnexpectedValueException
   *   When a word does not name a configured depot.
   */
  public function findDepots(array $words): array {
    $depots = [];

    foreach ($words as $word) {
      $place = $word === '' ? NULL : $this->find($word);

      if (!$place instanceof Place || $place->kind !== PlaceKind::Depot) {
        throw new \UnexpectedValueException(sprintf('"%s" is not a depot. Name a depot that %s or a numbered variable like it configures, such as "depot".', Redactor::redactUrls($word), $this->dataset->variable('DEPOT')));
      }

      $depots[$word] = $place;
    }

    return $depots;
  }

  /**
   * Finds the settings that break the rules for the dataset's places.
   *
   * @return list<string>
   *   Every problem found, each naming its variables.
   */
  public function findProblems(): array {
    $problems = array_values($this->invalid);

    $missing_registry = $this->findMissingRegistry();

    if ($missing_registry instanceof Finding) {
      $problems[] = $missing_registry->describe();
    }

    // A dataset without a usual place to pull from does not exist.
    if (($this->variables->get($this->dataset->variable('PULL_FROM'))->value ?? '') === '') {
      return $problems;
    }

    $unnumbered = $this->dataset->getUnnumbered();
    $unnumbered_depots = $unnumbered instanceof Dataset ? (new self($this->variables, $unnumbered))->getDepots() : [];

    if ($unnumbered_depots !== [] && $this->getDepots() === []) {
      $problems[] = sprintf('%s is required, because %s is set.', $this->dataset->variable('DEPOT'), reset($unnumbered_depots)->variable);
    }

    foreach ($this->places as $place) {
      array_push($problems, ...$place->findMissing());
    }

    return $problems;
  }

  /**
   * Finds out whether database images are used without a registry for them.
   *
   * @return \DrevOps\VortexTooling\Finding|null
   *   The finding, or NULL if there is no such problem.
   */
  public function findMissingRegistry(): ?Finding {
    if (!$this->hasImageStorage() || $this->hasRegistryDepot()) {
      return NULL;
    }

    return new Finding(Rule::ImageNoRegistry, sprintf('%s is "image", so 1 depot has to be a registry. Set %s, or a numbered one, to "registry".', $this->dataset->variable('STORAGE'), $this->dataset->variable('DEPOT')));
  }

  /**
   * Finds the places of any dataset that are at the same location as a depot.
   *
   * @param \DrevOps\VortexTooling\Place $depot
   *   The depot to push to.
   *
   * @return list<string>
   *   A problem for each of those places, naming both variables.
   */
  public function findSharedLocations(Place $depot): array {
    $problems = [];

    foreach (Dataset::cases() as $dataset) {
      foreach ((new self($this->variables, $dataset))->all() as $place) {
        if ($place->variable !== $depot->variable && $depot->sharesLocationWith($place)) {
          $settings = array_map($depot->settingVariable(...), $depot->provider->getLocationSettings());
          $problems[] = sprintf('%s and %s have the same location. Change %s.', $depot->variable, $place->variable, implode(' or ', $settings));
        }
      }
    }

    return $problems;
  }

  /**
   * Checks the number of a place.
   *
   * @param string $number
   *   The number, or an empty string.
   * @param string $name
   *   The name with the number.
   * @param string $first
   *   The name without the number.
   */
  protected function checkNumber(string $number, string $name, string $first): void {
    if ($number === '1' || str_starts_with($number, '0')) {
      throw new \UnexpectedValueException(sprintf('%s has a wrong number: the first one is %s and the next one is %s2.', $name, $first, $first));
    }
  }

  /**
   * Reads the provider of a place.
   *
   * @param string $name
   *   The variable of the place.
   * @param \DrevOps\VortexTooling\Variable $variable
   *   The value.
   * @param \DrevOps\VortexTooling\PlaceKind $kind
   *   The kind of place.
   *
   * @return \DrevOps\VortexTooling\Provider
   *   The provider.
   */
  protected function parseProvider(string $name, Variable $variable, PlaceKind $kind): Provider {
    $provider = Provider::tryFrom($variable->value);

    if ($provider === Provider::Registry && !$this->dataset->isDatabase()) {
      throw new \UnexpectedValueException(sprintf('%s is "registry" (%s), but a registry only holds databases.', $name, $variable->source));
    }

    if (!$provider instanceof Provider || !$provider->supports($kind)) {
      $allowed = array_filter(Provider::cases(), fn(Provider $case): bool => $case->supports($kind) && ($case !== Provider::Registry || $this->dataset->isDatabase()));

      throw new \UnexpectedValueException(sprintf('%s must be 1 of %s, but it is "%s" (%s).', $name, implode(', ', array_column($allowed, 'value')), Redactor::redactUrls($variable->value), $variable->source));
    }

    return $provider;
  }

  /**
   * Refuses a word that is the name of a provider.
   *
   * @param string $word
   *   The word.
   */
  protected function refuseProvider(string $word): void {
    if (Provider::tryFrom(strtolower($word)) instanceof Provider) {
      throw new \UnexpectedValueException(sprintf('"%s" is a provider, not a place. Name the place, such as "depot", and set its provider in %s.', $word, $this->dataset->variable('DEPOT')));
    }
  }

  /**
   * Describes why an origin or a depot is not there.
   *
   * @param string $word
   *   The name of the place.
   *
   * @return string
   *   The problem, naming the variable.
   */
  protected function describeMissing(string $word): string {
    $name = $this->dataset->variable(strtoupper($word));
    $variable = $this->variables->get($name);

    return sprintf('"%s" is not configured: %s is %s.', $word, $name, $variable instanceof Variable ? 'empty in ' . $variable->source : 'not set');
  }

  /**
   * Checks whether the project uses database images for the dataset.
   *
   * @return bool
   *   TRUE if it does.
   */
  protected function hasImageStorage(): bool {
    return $this->dataset->isDatabase() && $this->variables->get($this->dataset->variable('STORAGE'))?->value === 'image';
  }

  /**
   * Checks whether any depot is on a registry.
   *
   * @return bool
   *   TRUE if one is.
   */
  protected function hasRegistryDepot(): bool {
    return array_filter($this->getDepots(), static fn(Place $depot): bool => $depot->provider === Provider::Registry) !== [];
  }

}
