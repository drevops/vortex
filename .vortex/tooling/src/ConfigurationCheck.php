<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\VortexTooling\Decision\Location;

/**
 * Finds settings that work but weaken the data flow, or that cannot work.
 *
 * Only findPublicCache() uses the network.
 */
class ConfigurationCheck {

  /**
   * Seconds after which the newest copy in a depot is too old.
   */
  const STALE_AFTER = 2 * 86400;

  /**
   * The data flow of the project.
   */
  protected DataFlow $flow;

  /**
   * Constructs the check.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   */
  public function __construct(protected Variables $variables) {
    $this->flow = new DataFlow($variables);
  }

  /**
   * Finds everything that the settings alone show.
   *
   * @return list<\DrevOps\VortexTooling\Finding>
   *   The findings.
   */
  public function findInSettings(): array {
    $findings = [];

    foreach (Dataset::cases() as $dataset) {
      if (!$this->isSanitized($dataset, 'PUSH')) {
        array_push($findings, ...$this->findRawDepots($dataset, $this->findPushedDepots($dataset)));
      }
    }

    return array_merge($findings, $this->findMixedPresets(), $this->findProductionPulls(), $this->findProductionImage(), $this->findUnclearProduction());
  }

  /**
   * Finds the depots that get real data and that developers read.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param array<string, \DrevOps\VortexTooling\Place> $depots
   *   The depots that get real data.
   *
   * @return list<\DrevOps\VortexTooling\Finding>
   *   A finding for each of them.
   */
  public function findRawDepots(Dataset $dataset, array $depots): array {
    $needs = $this->flow->findNeeds(EnvironmentKind::Local, $dataset);
    $findings = [];

    foreach ($depots as $depot) {
      if (isset($needs[AccessNeed::getKey($depot)])) {
        $findings[] = new Finding(Rule::DepotRaw, sprintf('Real data can be sent to %s, which developers read. Send only sanitized copies: set %s to 1.', $depot->getFullLabel(), $dataset->variable('PUSH_SANITIZE')));
      }
    }

    return $findings;
  }

  /**
   * Finds the settings that belong to different data flows.
   *
   * A depot next to a pull from Production has a rule of its own.
   *
   * @return list<\DrevOps\VortexTooling\Finding>
   *   A finding for each conflict.
   */
  public function findMixedPresets(): array {
    $texts = [];

    foreach (Dataset::cases() as $dataset) {
      $type = $this->flow->getType($dataset);

      if ($type instanceof DataFlowType) {
        array_push($texts, ...$this->findUnfilledDepots($dataset, $type), ...($dataset->isDatabase() ? $this->findMixedStorage($dataset, $type) : []));
      }
    }

    $db = $this->flow->getType();
    $files = $this->flow->getType(Dataset::Files);

    if ($db instanceof DataFlowType && $files instanceof DataFlowType && $this->getWay($db) !== $this->getWay($files)) {
      $texts[] = sprintf('The database and the files leave Production in different ways: %s and %s. Make VORTEX_DB_PULL_* and VORTEX_FILES_PULL_* agree.', $db->value, $files->value);
    }

    return array_map(static fn(string $text): Finding => new Finding(Rule::PresetsMixed, $text), $texts);
  }

  /**
   * Finds the depots of a dataset that nothing pushes to.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param \DrevOps\VortexTooling\DataFlowType $type
   *   The way that it leaves Production.
   *
   * @return list<string>
   *   A text for each problem.
   */
  protected function findUnfilledDepots(Dataset $dataset, DataFlowType $type): array {
    $from = $dataset->variable('PULL_FROM');
    $word = $this->flow->findValue($from);
    $depots = (new Places($this->variables, $dataset))->getDepots();

    if ($type->isPull()) {
      // The nightly fills the depots of a numbered dataset from its origin.
      return $depots === [] || $dataset->getUnnumbered() instanceof Dataset || $this->isProduction($word) ? [] : [
        sprintf('%s is set, but %s is "%s", and a project that pulls from there has nothing that pushes to a depot. Set %s to a depot, or remove the depot.', reset($depots)->variable, $from, Redactor::redactUrls($word), $from),
      ];
    }

    $to = $dataset->variable('PUSH_TO');

    // CI names the depot of the image when it pushes one.
    if ($type !== DataFlowType::SanitizedPush || !isset($this->variables->all()[$to]) || in_array($word, $this->parseList($this->flow->findValue($to)), TRUE)) {
      return [];
    }

    return [sprintf('Nothing pushes to %s, which %s names, because %s leaves it out. Add it there, or unset the variable.', $word, $from, $to)];
  }

  /**
   * Finds the settings of database images that do not fit the data flow.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The database.
   * @param \DrevOps\VortexTooling\DataFlowType $type
   *   The way that it leaves Production.
   *
   * @return list<string>
   *   A text for each problem.
   */
  protected function findMixedStorage(Dataset $dataset, DataFlowType $type): array {
    $storage = $dataset->variable('STORAGE');
    $from = $dataset->variable('PULL_FROM');
    $places = new Places($this->variables, $dataset);
    $is_pulled = $type === DataFlowType::SanitizedPushWithImage;
    $is_stored = $this->flow->findValue($storage) === 'image';
    $texts = [];

    if ($is_pulled && !$is_stored) {
      $texts[] = sprintf('%s names a registry, but %s is not "image". Set it to "image", or pull from another depot.', $from, $storage);
    }

    // Without a registry, 'image-no-registry' reports the storage.
    if ($is_stored && !$is_pulled && !$places->findMissingRegistry() instanceof Finding) {
      $texts[] = sprintf('%s is "image", but %s does not name the depot on a registry. Set it to that depot, or set the storage to "dump".', $storage, $from);
    }

    $dumps = array_filter($places->getDepots(), static fn(Place $depot): bool => $depot->provider !== Provider::Registry);

    if ($is_pulled && $dataset === Dataset::Db && $dumps === []) {
      $texts[] = sprintf('%s names a registry, but there is no depot on ftp or s3 with the dumps that the image is built from. Add one.', $from);
    }

    return $texts;
  }

  /**
   * Finds the datasets that are pulled from Production although a depot exists.
   *
   * @return list<\DrevOps\VortexTooling\Finding>
   *   A finding for each of them.
   */
  public function findProductionPulls(): array {
    $findings = [];

    foreach (Dataset::cases() as $dataset) {
      $depots = (new Places($this->variables, $dataset))->getDepots();
      $from = $dataset->variable('PULL_FROM');

      if ($depots !== [] && $this->isProduction($this->variables->get($from)->value ?? '')) {
        $findings[] = new Finding(Rule::PullProduction, sprintf('"vortex pull %s" reads Production, although %s is there. Set %s to %s.', strtolower($dataset->value), reset($depots)->getFullLabel(), $from, reset($depots)->name));
      }
    }

    return $findings;
  }

  /**
   * Finds out whether the newest copy in a depot is too old.
   *
   * @param \DrevOps\VortexTooling\Place $depot
   *   The depot.
   * @param \DrevOps\VortexTooling\Copy|null $copy
   *   The newest copy, or NULL if there is none.
   *
   * @return list<\DrevOps\VortexTooling\Finding>
   *   The finding, or an empty array.
   */
  public function findStaleCopy(Place $depot, ?Copy $copy): array {
    $age = $copy instanceof Copy ? time() - $copy->time->getTimestamp() : 0;

    if ($age <= self::STALE_AFTER) {
      return [];
    }

    return [new Finding(Rule::CopyStale, sprintf('The newest copy in %s is %d days old. Check that the nightly job which fills the depot still works.', $depot->getFullLabel(), intdiv($age, 86400)))];
  }

  /**
   * Finds out whether the cache of CI would show real data to everyone.
   *
   * It asks GitHub only when a dataset would be in the cache.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   * @param \DrevOps\VortexTooling\Dataset ...$datasets
   *   The databases that are pulled as real data.
   *
   * @return list<\DrevOps\VortexTooling\Finding>
   *   The finding, or an empty array.
   */
  public function findPublicCache(HttpClient $http, Dataset ...$datasets): array {
    // CI keeps images in the registry, and pulls no files.
    $cached = array_filter($datasets, fn(Dataset $dataset): bool => $dataset->isDatabase() && ($this->variables->get($dataset->variable('STORAGE'))->value ?? '') !== 'image');

    if ($cached === [] || Location::detect($this->variables->all()) !== Location::Ci) {
      return [];
    }

    $names = implode(' and ', array_map(static fn(Dataset $dataset): string => $dataset->variable('PULL_SANITIZE'), $cached));
    $fix = sprintf('Pull sanitized copies: set %s to 1, and do not use --raw. Or make the repository private.', $names);

    try {
      return (new Repository($this->variables, $http))->isPublic() ? [new Finding(Rule::CachePublic, 'The cache of CI would hold real data, and everyone can read it, because the repository is public. ' . $fix)] : [];
    }
    catch (\RuntimeException $exception) {
      return [new Finding(Rule::CachePublic, sprintf('The cache of CI would hold real data, which must not happen in a public repository. %s Run the job again. %s', $exception->getMessage(), $fix))];
    }
  }

  /**
   * Finds the databases that the settings pull as real data.
   *
   * @return list<\DrevOps\VortexTooling\Dataset>
   *   The databases.
   */
  public function findRawDatabases(): array {
    return array_values(array_filter(Dataset::cases(), fn(Dataset $dataset): bool => $dataset->isDatabase() && ($this->variables->get($dataset->variable('PULL_FROM'))->value ?? '') !== '' && !$this->isSanitized($dataset, 'PULL')));
  }

  /**
   * Finds a database image that Production would start from.
   *
   * @return list<\DrevOps\VortexTooling\Finding>
   *   The finding, or an empty array.
   */
  public function findProductionImage(): array {
    $variables = $this->variables->all();
    $name = Dataset::Db->variable('IMAGE');

    // Acquia never starts a database from an image.
    if (EnvironmentKind::detect($variables) !== EnvironmentKind::Production || ($variables['AH_SITE_ENVIRONMENT'] ?? '') !== '' || ($variables[$name] ?? '') === '') {
      return [];
    }

    return [new Finding(Rule::ImageProduction, sprintf("%s has a value on Production, so Production's database would come from a depot. Set it to an empty value in the variables of the Production environment.", $name))];
  }

  /**
   * Finds out whether it is unclear that this environment is Production.
   *
   * @return list<\DrevOps\VortexTooling\Finding>
   *   The finding, or an empty array. It is always empty outside hosting.
   */
  public function findUnclearProduction(): array {
    $variables = $this->variables->all();
    $by_hosting = Location::isProductionByHosting($variables);
    $by_name = Location::isProductionByName($variables);

    if ($by_hosting === NULL || $by_name === NULL || $by_hosting === $by_name) {
      return [];
    }

    $name = EnvironmentName::findHostingName($variables);
    $text = $by_hosting ? 'The hosting says that "%s" is Production, but %s does not name it.' : 'The hosting says that "%s" is not Production, but %s names it.';

    return [new Finding(Rule::ProductionUnclear, sprintf($text . ' Vortex protects it as Production. Correct the variable or the hosting.', $name, EnvironmentName::getVariable('prod')))];
  }

  /**
   * Checks whether a setting asks for sanitized data.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param string $verb
   *   The verb of the setting, such as 'PULL'.
   *
   * @return bool
   *   TRUE if it does, or is not set.
   */
  public function isSanitized(Dataset $dataset, string $verb): bool {
    // An empty value turns sanitizing off too.
    return ($this->variables->get($dataset->variable($verb . '_SANITIZE'))->value ?? '1') === '1';
  }

  /**
   * Finds the depots that a push sends to when it names none.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return array<string, \DrevOps\VortexTooling\Place>
   *   The depots, keyed by name.
   */
  protected function findPushedDepots(Dataset $dataset): array {
    $depots = (new Places($this->variables, $dataset))->getDepots();
    $to = $this->variables->get($dataset->variable('PUSH_TO'));

    return $to instanceof Variable ? array_intersect_key($depots, array_flip($this->parseList($to->value))) : $depots;
  }

  /**
   * Checks whether a word after '--from' names Production.
   *
   * @param string $word
   *   The word.
   *
   * @return bool
   *   TRUE for the role, and for a name that the project gives to Production.
   */
  protected function isProduction(string $word): bool {
    return $word === 'prod' || ($word !== '' && NamePatterns::matches($this->variables->get(EnvironmentName::getVariable('prod'))->value ?? '', $word));
  }

  /**
   * Gets the part of a data flow that the database and the files share.
   *
   * @param \DrevOps\VortexTooling\DataFlowType $type
   *   The way that a dataset leaves Production.
   *
   * @return \DrevOps\VortexTooling\DataFlowType
   *   The way without an image, because files have none.
   */
  protected function getWay(DataFlowType $type): DataFlowType {
    return $type === DataFlowType::SanitizedPushWithImage ? DataFlowType::SanitizedPush : $type;
  }

  /**
   * Splits a list of names.
   *
   * @param string $value
   *   The names, separated by commas.
   *
   * @return list<string>
   *   The names.
   */
  protected function parseList(string $value): array {
    return array_map(trim(...), explode(',', $value));
  }

}
