<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\VortexTooling\Decision\Mark;

/**
 * How data leaves Production, and what each environment reaches for that.
 */
class DataFlow {

  /**
   * What each environment has to reach, and nothing more.
   *
   * Keyed by the kind of environment and the way that a dataset moves. The
   * column 'migration' is for the numbered datasets, which come from an origin.
   */
  const TABLE = [
    EnvironmentKind::Local->value => [
      'pull' => [Access::ReadSource],
      'push' => [Access::ReadDumpDepot],
      'image' => [Access::ReadImageDepot],
      'migration' => [Access::ReadSource],
    ],
    EnvironmentKind::CiData->value => [
      'pull' => [Access::ReadSource],
      'push' => [Access::ReadDumpDepot],
      'image' => [Access::ReadDumpDepot, Access::ReadImageDepot],
      'migration' => [Access::ReadSource],
    ],
    EnvironmentKind::CiNightly->value => [
      'pull' => [Access::ReadSource],
      'push' => [Access::ReadDumpDepot],
      'image' => [Access::ReadDumpDepot, Access::ReadImageDepot, Access::WriteImageDepot],
      'migration' => [Access::ReadOrigin, Access::WriteDumpDepot, Access::WriteImageDepot],
    ],
    EnvironmentKind::CiDeploy->value => [
      'pull' => [Access::Deploy],
      'push' => [Access::Deploy],
      'image' => [Access::Deploy],
      'migration' => [],
    ],
    EnvironmentKind::CiOther->value => [
      'pull' => [],
      'push' => [],
      'image' => [],
      'migration' => [],
    ],
    EnvironmentKind::Lagoon->value => [
      'pull' => [Access::ReadSource],
      'push' => [Access::ReadDumpDepot],
      'image' => [Access::ReadDumpDepot, Access::ReadImageDepot],
      'migration' => [Access::ReadSource],
    ],
    // Acquia copies the site's data between its environments itself.
    EnvironmentKind::Acquia->value => [
      'pull' => [],
      'push' => [],
      'image' => [],
      'migration' => [Access::ReadSource],
    ],
    EnvironmentKind::Production->value => [
      'pull' => [],
      'push' => [Access::WriteDumpDepot],
      'image' => [Access::WriteDumpDepot],
      'migration' => [Access::ReadOrigin],
    ],
  ];

  /**
   * Constructs the data flow.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   */
  public function __construct(protected Variables $variables) {}

  /**
   * Finds the way that a dataset leaves Production.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return \DrevOps\VortexTooling\DataFlowType|null
   *   The way, or NULL if the project does not say or says it wrongly.
   */
  public function getType(Dataset $dataset = Dataset::Db): ?DataFlowType {
    try {
      $source = $this->findSource($dataset);
    }
    catch (\UnexpectedValueException) {
      return NULL;
    }

    if ($source === NULL) {
      return NULL;
    }

    if ($source instanceof Place && $source->kind === PlaceKind::Depot) {
      return $source->provider === Provider::Registry ? DataFlowType::SanitizedPushWithImage : DataFlowType::SanitizedPush;
    }

    return $this->findValue($dataset->variable('PULL_SANITIZE'), '1') === '1' ? DataFlowType::SanitizedPull : DataFlowType::RawPull;
  }

  /**
   * Finds the settings that the data flow cannot be worked out from.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  public function findProblems(): array {
    $problems = [];

    foreach (Dataset::cases() as $dataset) {
      try {
        $this->findSource($dataset);
      }
      catch (\UnexpectedValueException $exception) {
        $problems[] = sprintf('%s is wrong. %s', $dataset->variable('PULL_FROM'), $exception->getMessage());
      }
    }

    $has_database = $this->findValue('VORTEX_PROVISION_TYPE', 'database') !== 'profile';

    if ($has_database && $this->findValue(Dataset::Db->variable('PULL_FROM')) === '') {
      $problems[] = sprintf('%s is required to work out the data flow, but it has no value. Set it in .env, such as to "depot" or "prod".', Dataset::Db->variable('PULL_FROM'));
    }

    return $problems;
  }

  /**
   * Finds what an environment reaches.
   *
   * @param \DrevOps\VortexTooling\EnvironmentKind $kind
   *   The kind of environment.
   * @param \DrevOps\VortexTooling\Dataset ...$datasets
   *   The datasets, or none for all of them.
   *
   * @return array<string, \DrevOps\VortexTooling\AccessNeed>
   *   The needs, keyed by AccessNeed::getKey().
   */
  public function findNeeds(EnvironmentKind $kind, Dataset ...$datasets): array {
    $needs = [];

    foreach ($datasets === [] ? Dataset::cases() : $datasets as $dataset) {
      foreach ($this->findDatasetNeeds($kind, $dataset) as $need) {
        $key = AccessNeed::getKey($need->target);
        $needs[$key] = isset($needs[$key]) ? $needs[$key]->merge($need) : $need;
      }
    }

    // A project that installs its site from a profile deploys too.
    if ($kind === EnvironmentKind::CiDeploy) {
      $needs += [AccessNeed::getKey(NULL) => new AccessNeed(NULL, TRUE, FALSE, FALSE, FALSE)];
    }

    return $needs;
  }

  /**
   * Checks whether a pull is part of the data flow.
   *
   * @param \DrevOps\VortexTooling\EnvironmentKind $kind
   *   The kind of environment that pulls.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param \DrevOps\VortexTooling\Place|\DrevOps\VortexTooling\EnvironmentName $place
   *   The place to pull from.
   * @param \DrevOps\VortexTooling\Decision\Mark $mark
   *   The mark of the copy.
   *
   * @return bool
   *   TRUE if it is, or if the project has no data flow to compare with.
   */
  public function includesPull(EnvironmentKind $kind, Dataset $dataset, Place|EnvironmentName $place, Mark $mark): bool {
    $type = $this->getType($dataset);

    if (!$type instanceof DataFlowType) {
      return TRUE;
    }

    // Hosting has no spare database to sanitize a migration's origin in.
    $is_raw_expected = $dataset->getUnnumbered() instanceof Dataset && $kind->isHosting() && $place instanceof Place && $place->kind === PlaceKind::Origin;

    if ($mark === Mark::Raw && $type !== DataFlowType::RawPull && !$is_raw_expected) {
      return FALSE;
    }

    $need = $this->findNeeds($kind, $dataset)[AccessNeed::getKey($place)] ?? NULL;

    return $need instanceof AccessNeed && $need->isRead;
  }

  /**
   * Finds what an environment reaches for 1 dataset.
   *
   * @param \DrevOps\VortexTooling\EnvironmentKind $kind
   *   The kind of environment.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return list<\DrevOps\VortexTooling\AccessNeed>
   *   The needs. Several can have the same target.
   */
  protected function findDatasetNeeds(EnvironmentKind $kind, Dataset $dataset): array {
    $type = $this->getType($dataset);

    if (!$type instanceof DataFlowType) {
      return [];
    }

    $column = match (TRUE) {
      $dataset->getUnnumbered() instanceof Dataset => 'migration',
      $type->isPull() => 'pull',
      $type === DataFlowType::SanitizedPush => 'push',
      default => 'image',
    };

    $needs = [];

    foreach (self::TABLE[$kind->value][$column] as $access) {
      array_push($needs, ...$this->createNeeds($access, $dataset, $this->isRequired($kind, $dataset, $access)));
    }

    // The secrets of a CI provider have 1 value for every job, and the nightly
    // needs them to read the origin and to write to the depots.
    if ($kind === EnvironmentKind::CiData && $column === 'migration') {
      foreach ([Access::ReadOrigin, Access::WriteDumpDepot, Access::WriteImageDepot] as $access) {
        array_push($needs, ...$this->createNeeds($access, $dataset, FALSE));
      }
    }

    return $needs;
  }

  /**
   * Checks whether an environment uses a dataset.
   *
   * @param \DrevOps\VortexTooling\EnvironmentKind $kind
   *   The kind of environment.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return bool
   *   TRUE if it does.
   */
  public function usesDataset(EnvironmentKind $kind, Dataset $dataset): bool {
    return match ($kind) {
      EnvironmentKind::CiDeploy, EnvironmentKind::CiOther => FALSE,
      // No CI job pulls files. The nightly only sends the ones of a migration.
      EnvironmentKind::CiData => $dataset->isDatabase(),
      EnvironmentKind::CiNightly => $dataset !== Dataset::Files,
      default => TRUE,
    };
  }

  /**
   * Checks whether an access in the table has to work.
   *
   * @param \DrevOps\VortexTooling\EnvironmentKind $kind
   *   The kind of environment.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param \DrevOps\VortexTooling\Access $access
   *   The access.
   *
   * @return bool
   *   TRUE if it has to. FALSE if the environment does not use its variables.
   */
  protected function isRequired(EnvironmentKind $kind, Dataset $dataset, Access $access): bool {
    return match ($kind) {
      // Lagoon logs in to the registry itself, before the environment starts.
      EnvironmentKind::Lagoon => $access !== Access::ReadImageDepot,
      EnvironmentKind::CiData, EnvironmentKind::CiNightly => $this->usesDataset($kind, $dataset),
      default => TRUE,
    };
  }

  /**
   * Finds the places that an access is for.
   *
   * @param \DrevOps\VortexTooling\Access $access
   *   The access.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param bool $is_required
   *   Whether the access has to work.
   *
   * @return list<\DrevOps\VortexTooling\AccessNeed>
   *   A need for each place. Only the first one can be required, because the
   *   data flow uses 1 depot of each type.
   */
  protected function createNeeds(Access $access, Dataset $dataset, bool $is_required): array {
    if ($access === Access::Deploy) {
      return [new AccessNeed(NULL, $is_required, FALSE, FALSE, FALSE)];
    }

    $source = $this->findSource($dataset);
    $places = new Places($this->variables, $dataset);
    $is_image = $access === Access::ReadImageDepot || $access === Access::WriteImageDepot;

    $targets = match ($access) {
      Access::ReadSource => [$source],
      Access::ReadOrigin => array_filter($places->all(), static fn(Place $place): bool => $place->kind === PlaceKind::Origin),
      default => array_filter($places->getDepots(), static fn(Place $place): bool => ($place->provider === Provider::Registry) === $is_image),
    };

    // The usual place to pull from comes first.
    usort($targets, static fn(Place|EnvironmentName|null $a, Place|EnvironmentName|null $b): int => ($b?->name === $source?->name) <=> ($a?->name === $source?->name));

    $needs = [];

    foreach ($targets as $index => $target) {
      $is_needed = $is_required && $index === 0;
      $needs[] = new AccessNeed($target, $is_needed, !$access->isWrite(), $access->isWrite() && $is_needed, $access->isWrite());
    }

    return $needs;
  }

  /**
   * Finds the usual place to pull a dataset from.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return \DrevOps\VortexTooling\Place|\DrevOps\VortexTooling\EnvironmentName|null
   *   The place, or NULL if the project does not have the dataset.
   *
   * @throws \UnexpectedValueException
   *   When the setting does not name a place.
   */
  protected function findSource(Dataset $dataset): Place|EnvironmentName|null {
    $word = $this->findValue($dataset->variable('PULL_FROM'));

    return $word === '' ? NULL : (new Places($this->variables, $dataset))->find($word);
  }

  /**
   * Finds a setting of the project.
   *
   * The committed '.env' comes first, because a person or an environment that
   * uses another value does not change the data flow of the project.
   *
   * @param string $name
   *   The variable name.
   * @param string $default
   *   The shipped default.
   *
   * @return string
   *   The value.
   */
  public function findValue(string $name, string $default = ''): string {
    return $this->variables->committed()[$name] ?? $this->variables->get($name)->value ?? $default;
  }

}
