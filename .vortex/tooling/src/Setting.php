<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Declares a command's property as a setting.
 *
 * The property's type says which values are allowed, and its default is the
 * shipped default. A setting without a default is required.
 *
 * @code
 * #[Setting('VORTEX_PROVISION_OVERRIDE_DB', 'Replace the database of an existing site', flags: ['keep-db' => '0'])]
 * protected bool $overrideDb = FALSE;
 * @endcode
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
class Setting {

  /**
   * Constructs a setting.
   *
   * @param string $variable
   *   The environment variable.
   * @param string $description
   *   What the setting does.
   * @param string|null $option
   *   Name of the command line option that takes a value.
   * @param array<string, string> $flags
   *   Values set by command line options that take none, keyed by option name.
   * @param array<string, string> $shortcuts
   *   The 1-letter forms of the options, keyed by option name.
   * @param bool|null $secret
   *   Whether the value is a secret, or NULL to tell by the variable's name.
   * @param list<string> $fallbacks
   *   Variables that give the value, in this order, when the setting's own
   *   variable is unset or empty.
   * @param string|null $numberedDescription
   *   What the setting does for a numbered dataset, or NULL if it is the same.
   */
  public function __construct(
    public readonly string $variable,
    public readonly string $description,
    public readonly ?string $option = NULL,
    public readonly array $flags = [],
    public readonly array $shortcuts = [],
    protected ?bool $secret = NULL,
    public readonly array $fallbacks = [],
    protected ?string $numberedDescription = NULL,
  ) {}

  /**
   * Gets the same setting for a dataset.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The dataset.
   *
   * @return self
   *   The setting with the variable of a numbered dataset. The same one for a
   *   dataset without a number, and when the variable is not of a dataset.
   */
  public function forDataset(Dataset $dataset): self {
    $prefix = (string) $dataset->getUnnumbered()?->variable('');

    if ($prefix === '' || !str_starts_with($this->variable, $prefix)) {
      return $this;
    }

    return new self($dataset->variable(substr($this->variable, strlen($prefix))), $this->numberedDescription ?? $this->description, $this->option, $this->flags, $this->shortcuts, $this->secret, $this->fallbacks);
  }

  /**
   * Finds the value in the variables.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   *
   * @return \DrevOps\VortexTooling\Variable|null
   *   The value, or NULL if there is none. The source of a fallback's value is
   *   the name of the fallback.
   */
  public function findValue(Variables $variables): ?Variable {
    $variable = $variables->get($this->variable);

    if ($this->fallbacks === [] || ($variable->value ?? '') !== '') {
      return $variable;
    }

    foreach ($this->fallbacks as $fallback) {
      $value = $variables->get($fallback)->value ?? '';

      if ($value !== '') {
        return new Variable($value, $fallback);
      }
    }

    return NULL;
  }

  /**
   * Checks whether the value must never be printed.
   *
   * @return bool
   *   TRUE if the value is a secret.
   */
  public function isSecret(): bool {
    return $this->secret ?? Redactor::isSecretName($this->variable);
  }

}
