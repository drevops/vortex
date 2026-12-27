<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * An origin or a depot that is configured for a dataset.
 */
class Place {

  /**
   * Days that a depot keeps copies when its variable is unset.
   */
  const KEEP_DAYS = 3;

  /**
   * Word that names the place on the command line, such as 'depot2'.
   */
  public readonly string $name;

  /**
   * Variable that configures the place, such as 'VORTEX_DB_DEPOT2'.
   */
  public readonly string $variable;

  /**
   * Constructs a place.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   * @param \DrevOps\VortexTooling\PlaceKind $kind
   *   The kind of place.
   * @param string $number
   *   The number, or an empty string for the first place of its kind.
   * @param \DrevOps\VortexTooling\Provider $provider
   *   The provider that holds the place.
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables with the settings of the place.
   */
  public function __construct(
    public readonly Dataset $dataset,
    public readonly PlaceKind $kind,
    string $number,
    public readonly Provider $provider,
    protected Variables $variables,
  ) {
    $this->name = strtolower($kind->value) . $number;
    $this->variable = $dataset->variable($kind->value . $number);
  }

  /**
   * Gets the name of the place for people.
   *
   * @return string
   *   The name and the provider, such as 'depot2 (s3)'.
   */
  public function getLabel(): string {
    return sprintf('%s (%s)', $this->name, $this->provider->value);
  }

  /**
   * Gets the name of the place for people, with its dataset.
   *
   * @return string
   *   The label, such as 'files depot (s3)'. The database is not named.
   */
  public function getFullLabel(): string {
    return ($this->dataset === Dataset::Db ? '' : strtolower($this->dataset->value) . ' ') . $this->getLabel();
  }

  /**
   * Builds the variable name of a setting.
   *
   * @param string $setting
   *   The setting, such as 'BUCKET'.
   *
   * @return string
   *   The variable name, such as 'VORTEX_DB_DEPOT_S3_BUCKET'.
   */
  public function settingVariable(string $setting): string {
    return sprintf('%s_%s_%s', $this->variable, strtoupper($this->provider->value), $setting);
  }

  /**
   * Gets the value of a setting.
   *
   * @param string $setting
   *   The setting, such as 'BUCKET'.
   *
   * @return string
   *   The value.
   *
   * @throws \UnexpectedValueException
   *   When the setting needs a value and has none.
   */
  public function get(string $setting): string {
    $variable = $this->find($setting);

    if (!$variable instanceof Variable || ($variable->value === '' && $this->isRequired($setting))) {
      throw new \UnexpectedValueException(sprintf('%s is required, but it is %s.', $this->settingVariable($setting), $variable instanceof Variable ? 'empty in ' . $variable->source : 'not set'));
    }

    return $variable->value;
  }

  /**
   * Finds the value of a setting: its variable, its fallback or its default.
   *
   * @param string $setting
   *   The setting, such as 'BUCKET'.
   *
   * @return \DrevOps\VortexTooling\Variable|null
   *   The value and its source, or NULL if there is none.
   */
  public function find(string $setting): ?Variable {
    $defaults = $this->provider->getDefaults($this->kind, $this->dataset);

    if (!array_key_exists($setting, $defaults) && !$this->isRequired($setting)) {
      throw new \LogicException(sprintf('%s is not a setting of %s.', $this->settingVariable($setting), $this->variable));
    }

    $variable = $this->variables->get($this->settingVariable($setting));

    if ($variable instanceof Variable) {
      return $variable;
    }

    if ($setting === 'BASE') {
      return $this->findUnnumberedBase();
    }

    return isset($defaults[$setting]) ? new Variable($defaults[$setting], 'default') : NULL;
  }

  /**
   * Finds the required settings that have no value.
   *
   * @param bool $is_used
   *   Whether the command reads or writes the place. Otherwise credentials are
   *   left out, because a machine has only the ones it uses.
   *
   * @return list<string>
   *   A problem for each setting without a value, naming its variable.
   */
  public function findMissing(bool $is_used = FALSE): array {
    $problems = [];

    foreach (array_diff($this->provider->getRequired($this->kind, $this->dataset), $is_used ? [] : Provider::CREDENTIALS) as $setting) {
      try {
        $this->get($setting);
      }
      catch (\UnexpectedValueException $exception) {
        $problems[] = $exception->getMessage();
      }
    }

    return $problems;
  }

  /**
   * Gets the number of days that a depot keeps copies.
   *
   * @return int|null
   *   The days, or NULL if copies are never removed.
   */
  public function getKeepDays(): ?int {
    if ($this->kind !== PlaceKind::Depot) {
      throw new \LogicException(sprintf('%s is not a depot.', $this->variable));
    }

    $name = $this->variable . '_KEEP_DAYS';
    $variable = $this->variables->get($name);

    if (!$variable instanceof Variable) {
      return self::KEEP_DAYS;
    }

    if ($variable->value === '') {
      return NULL;
    }

    $days = filter_var($variable->value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

    if (!is_int($days)) {
      throw new \UnexpectedValueException(sprintf('%s must be a whole number of days, but it is "%s" (%s).', $name, Redactor::redactUrls($variable->value), $variable->source));
    }

    return $days;
  }

  /**
   * Checks whether another place is at the same location.
   *
   * @param self $other
   *   The other place.
   *
   * @return bool
   *   TRUE if both are configured with the same location.
   */
  public function sharesLocationWith(self $other): bool {
    $location = $this->getLocation();

    return $location !== NULL && $this->provider === $other->provider && $location === $other->getLocation();
  }

  /**
   * Gets the location in a form that can be compared.
   *
   * @return list<string>|null
   *   The values, or NULL if the location is not completely configured.
   */
  protected function getLocation(): ?array {
    $location = [];

    foreach ($this->provider->getLocationSettings() as $setting) {
      $value = $this->find($setting)->value ?? '';

      if ($value === '' && $this->isRequired($setting)) {
        return NULL;
      }

      // A leading slash is part of an S3 key.
      $value = $setting === 'PREFIX' ? rtrim($value, '/') : trim($value, '/');
      $location[] = $setting === 'HOST' ? strtolower($value) : $value;
    }

    return $location === [] ? NULL : $location;
  }

  /**
   * Checks whether a setting needs a value.
   *
   * @param string $setting
   *   The setting, such as 'BUCKET'.
   *
   * @return bool
   *   TRUE if it does.
   */
  protected function isRequired(string $setting): bool {
    return in_array($setting, $this->provider->getRequired($this->kind, $this->dataset), TRUE);
  }

  /**
   * Finds the base image of the unnumbered dataset's first registry depot.
   *
   * @return \DrevOps\VortexTooling\Variable|null
   *   The base image, or NULL if there is none.
   */
  protected function findUnnumberedBase(): ?Variable {
    $unnumbered = $this->dataset->getUnnumbered();

    if (!$unnumbered instanceof Dataset) {
      return NULL;
    }

    foreach ((new Places($this->variables, $unnumbered))->getDepots() as $depot) {
      if ($depot->provider === Provider::Registry) {
        return $depot->find('BASE');
      }
    }

    return NULL;
  }

}
