<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * The variables of the shell, '.env.local' and '.env', in that order.
 *
 * The first source that has a variable gives its value, even an empty one.
 */
class Variables {

  /**
   * Values of each source, keyed by source and variable name.
   *
   * @var array<string, array<string, string>>
   */
  protected array $sources;

  /**
   * Constructs the variables.
   *
   * @param array<string, string> $shell
   *   Variables of the process, which CI and hosting also set.
   * @param array<string, string> $env_local
   *   Variables of '.env.local'.
   * @param array<string, string> $env
   *   Variables of the committed '.env'.
   */
  public function __construct(array $shell, array $env_local, protected array $env) {
    $this->sources = ['shell' => $shell, '.env.local' => $env_local, '.env' => $env];
  }

  /**
   * Loads the variables of a project.
   *
   * @param string $dir
   *   The project's root directory.
   *
   * @return self
   *   The variables.
   */
  public static function load(string $dir): self {
    foreach (['.env.local', '.env'] as $file) {
      if (file_exists($dir . '/' . $file) && !is_readable($dir . '/' . $file)) {
        throw new \RuntimeException(sprintf('%s exists but cannot be read.', $file));
      }
    }

    return new self(getenv(), DotEnv::parse($dir . '/.env.local'), DotEnv::parse($dir . '/.env'));
  }

  /**
   * Gets a variable.
   *
   * @param string $name
   *   The variable name.
   *
   * @return \DrevOps\VortexTooling\Variable|null
   *   The value and its source, or NULL if the variable is unset.
   */
  public function get(string $name): ?Variable {
    foreach ($this->sources as $source => $values) {
      if (array_key_exists($name, $values)) {
        return new Variable($values[$name], $source);
      }
    }

    return NULL;
  }

  /**
   * Gets the value in use of every variable.
   *
   * @return array<string, string>
   *   Values keyed by variable name.
   */
  public function all(): array {
    return $this->sources['shell'] + $this->sources['.env.local'] + $this->sources['.env'];
  }

  /**
   * Gets what the committed '.env' itself contains.
   *
   * @return array<string, string>
   *   Values keyed by variable name.
   */
  public function committed(): array {
    return $this->env;
  }

}
