<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * The settings that an object declares with '#[Setting]' attributes.
 */
class Settings {

  /**
   * Source of a value that was given as a command line option.
   */
  const COMMAND_LINE = 'command line';

  /**
   * The settings, keyed by property name.
   *
   * @var array<string, \DrevOps\VortexTooling\Setting>
   */
  protected array $settings = [];

  /**
   * The properties, keyed by property name.
   *
   * @var array<string, \ReflectionProperty>
   */
  protected array $properties = [];

  /**
   * Constructs the settings.
   *
   * @param object $owner
   *   The object with the settings.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset whose variables give the values.
   */
  public function __construct(protected object $owner, Dataset $dataset = Dataset::Db) {
    foreach ((new \ReflectionObject($owner))->getProperties() as $property) {
      foreach ($property->getAttributes(Setting::class) as $attribute) {
        $this->settings[$property->getName()] = $attribute->newInstance()->forDataset($dataset);
        $this->properties[$property->getName()] = $property;
      }
    }
  }

  /**
   * Gets the settings.
   *
   * @return array<string, \DrevOps\VortexTooling\Setting>
   *   The settings, keyed by property name.
   */
  public function all(): array {
    return $this->settings;
  }

  /**
   * Gets a setting's shipped default, as it would be written in '.env'.
   *
   * @param string $name
   *   The property name.
   *
   * @return string|null
   *   The default, or NULL if the setting is required.
   */
  public function getDefault(string $name): ?string {
    if (!$this->properties[$name]->hasDefaultValue()) {
      return NULL;
    }

    return $this->format($this->properties[$name]->getDefaultValue());
  }

  /**
   * Formats a property's value as it would be written in '.env'.
   *
   * @param mixed $value
   *   The value.
   *
   * @return string
   *   The formatted value.
   */
  protected function format(mixed $value): string {
    return match (TRUE) {
      is_bool($value) => $value ? '1' : '0',
      is_array($value) => implode(',', array_filter($value, is_scalar(...))),
      is_scalar($value) => (string) $value,
      default => '',
    };
  }

  /**
   * Gets the values in use, as they would be written in '.env'.
   *
   * @return array<string, string>
   *   Values keyed by variable name. A setting without a value is left out.
   */
  public function getValues(): array {
    $values = [];

    foreach ($this->settings as $name => $setting) {
      $property = $this->properties[$name];

      if (!$property->isInitialized($this->owner)) {
        continue;
      }

      $value = $property->getValue($this->owner);

      // NULL turns a setting with a default off, as an empty value does.
      if ($value !== NULL || $property->getDefaultValue() !== NULL) {
        $values[$setting->variable] = $this->format($value);
      }
    }

    return $values;
  }

  /**
   * Creates the command line options of the settings.
   *
   * @return list<\Symfony\Component\Console\Input\InputOption>
   *   The options.
   */
  public function createOptions(): array {
    $options = [];

    foreach ($this->settings as $name => $setting) {
      if ($setting->option !== NULL) {
        $mode = $this->getTypeName($name) === 'array' ? InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY : InputOption::VALUE_REQUIRED;
        $options[] = new InputOption($setting->option, $setting->shortcuts[$setting->option] ?? NULL, $mode, $setting->description);
      }

      foreach ($setting->flags as $flag => $value) {
        $options[] = new InputOption($flag, $setting->shortcuts[$flag] ?? NULL, InputOption::VALUE_NONE, sprintf('Same as %s=%s', $setting->variable, $value));
      }
    }

    return $options;
  }

  /**
   * Sets every property from its option, its variable or its default.
   *
   * A property keeps its default when its setting has a problem.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The command input.
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  public function fill(InputInterface $input, Variables $variables): array {
    $problems = [];

    foreach ($this->settings as $name => $setting) {
      if ($this->properties[$name]->hasDefaultValue()) {
        $this->properties[$name]->setValue($this->owner, $this->properties[$name]->getDefaultValue());
      }

      try {
        $variable = $this->findOption($setting, $input) ?? $setting->findValue($variables);

        if ($this->getDefault($name) === NULL && ($variable->value ?? '') === '') {
          $names = implode(' or ', [$setting->variable, ...$setting->fallbacks]);

          throw new \UnexpectedValueException(sprintf('%s is required, but it is %s. %s.', $names, $variable instanceof Variable ? 'empty in ' . $variable->source : 'not set', $setting->description));
        }

        if ($variable instanceof Variable) {
          $this->properties[$name]->setValue($this->owner, $this->convert($name, $variable));
        }
      }
      catch (\UnexpectedValueException $exception) {
        $problems[] = $exception->getMessage();
      }
    }

    return $problems;
  }

  /**
   * Finds the values that were given on the command line.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The command input.
   *
   * @return array<string, string>
   *   Values keyed by variable name.
   */
  public function findGiven(InputInterface $input): array {
    $given = [];

    foreach ($this->settings as $setting) {
      $variable = $this->findOption($setting, $input);

      if ($variable instanceof Variable) {
        $given[$setting->variable] = $variable->value;
      }
    }

    return $given;
  }

  /**
   * Finds the value of a setting on the command line.
   *
   * @param \DrevOps\VortexTooling\Setting $setting
   *   The setting.
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The command input.
   *
   * @return \DrevOps\VortexTooling\Variable|null
   *   The value, or NULL if no option of the setting was given.
   */
  protected function findOption(Setting $setting, InputInterface $input): ?Variable {
    $given = [];

    $value = $setting->option === NULL ? NULL : $input->getOption($setting->option);

    // The option of a list can be repeated.
    if (is_array($value) && $value !== []) {
      $value = implode(',', array_filter($value, is_string(...)));
    }

    if (is_string($value)) {
      $given[(string) $setting->option] = $value;
    }

    foreach ($setting->flags as $flag => $value) {
      if ($input->getOption($flag) === TRUE) {
        $given[$flag] = $value;
      }
    }

    if (count($given) > 1) {
      throw new \UnexpectedValueException(sprintf('--%s cannot be used together: each one sets %s.', implode(' and --', array_keys($given)), $setting->variable));
    }

    return $given === [] ? NULL : new Variable(reset($given), self::COMMAND_LINE);
  }

  /**
   * Converts a value to the type of its property.
   *
   * @param string $name
   *   The property name.
   * @param \DrevOps\VortexTooling\Variable $variable
   *   The value.
   *
   * @return bool|int|string|list<string>|null
   *   The converted value.
   */
  protected function convert(string $name, Variable $variable): bool|int|string|array|null {
    $value = $variable->value;

    switch ($this->getTypeName($name)) {
      case 'bool':
        return in_array($value, ['0', '1', ''], TRUE) ? $value === '1' : $this->reject($name, $variable, '0 or 1');

      case 'int':
        if ($value === '' && $this->properties[$name]->getType()?->allowsNull()) {
          return NULL;
        }

        $number = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($number) ? $number : $this->reject($name, $variable, 'a whole number');

      case 'array':
        return array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn(string $item): bool => $item !== ''));

      default:
        return $value;
    }
  }

  /**
   * Gets the name of a property's type.
   *
   * @param string $name
   *   The property name.
   *
   * @return string
   *   The type, such as 'bool', or an empty string if it has no single type.
   */
  protected function getTypeName(string $name): string {
    $type = $this->properties[$name]->getType();

    return $type instanceof \ReflectionNamedType ? $type->getName() : '';
  }

  /**
   * Reports a value that does not fit its setting.
   *
   * @param string $name
   *   The property name.
   * @param \DrevOps\VortexTooling\Variable $variable
   *   The value.
   * @param string $expected
   *   What the value has to be.
   */
  protected function reject(string $name, Variable $variable, string $expected): never {
    $setting = $this->settings[$name];
    $value = $setting->isSecret() ? Redactor::REPLACEMENT : Redactor::redactUrls($variable->value);

    throw new \UnexpectedValueException(sprintf('%s must be %s, but it is "%s" (%s).', $setting->variable, $expected, $value, $variable->source));
  }

}
