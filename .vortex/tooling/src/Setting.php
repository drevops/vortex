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
   * @param bool $secret
   *   Whether the value is a secret that the variable's name does not reveal.
   */
  public function __construct(
    public readonly string $variable,
    public readonly string $description,
    public readonly ?string $option = NULL,
    public readonly array $flags = [],
    protected bool $secret = FALSE,
  ) {}

  /**
   * Checks whether the value must never be printed.
   *
   * @return bool
   *   TRUE if the value is a secret.
   */
  public function isSecret(): bool {
    return $this->secret || Redactor::isSecretName($this->variable);
  }

}
