<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Remote;

use DrevOps\VortexTooling\Decision\Level;

/**
 * What a person approved for a command in another environment.
 *
 * The environment works out the same values and runs the command only when all
 * of them are equal.
 */
readonly class Approved {

  /**
   * Constructs the approval.
   *
   * @param string $command
   *   The command line.
   * @param string $copy
   *   The copy that the command uses, or an empty string if it uses none.
   * @param string $environment
   *   Name and type of the environment.
   * @param \DrevOps\VortexTooling\Decision\Level $level
   *   The approval level.
   */
  public function __construct(
    public string $command,
    public string $copy,
    public string $environment,
    public Level $level,
  ) {}

  /**
   * Creates the approval from decoded JSON.
   *
   * @param array<mixed> $data
   *   The data that toArray() returned.
   *
   * @return self
   *   The approval.
   */
  public static function fromArray(array $data): self {
    $level = is_string($data['level'] ?? NULL) ? Level::tryFrom($data['level']) : NULL;

    foreach (['command', 'copy', 'environment'] as $name) {
      if (!is_string($data[$name] ?? NULL) || !$level instanceof Level) {
        throw new \UnexpectedValueException('The approval is not complete.');
      }
    }

    return new self($data['command'], $data['copy'], $data['environment'], $level);
  }

  /**
   * Gets the values to encode as JSON.
   *
   * @return array<string, string>
   *   The values, keyed by name.
   */
  public function toArray(): array {
    return [
      'command' => $this->command,
      'copy' => $this->copy,
      'environment' => $this->environment,
      'level' => $this->level->value,
    ];
  }

  /**
   * Compares the approval with what would run.
   *
   * @param self $actual
   *   What the environment would run now.
   *
   * @return list<string>
   *   A line for each value that differs. Empty if the approval is valid.
   */
  public function findDifferences(self $actual): array {
    $now = $actual->toArray();
    $lines = [];

    foreach ($this->toArray() as $name => $value) {
      if ($value !== $now[$name]) {
        // The arguments of a command line can hold secrets.
        $lines[] = $name === 'command' ? 'command: the command line is not the one that was approved' : sprintf('%s: approved "%s", but it is "%s" now', $name, $value, $now[$name]);
      }
    }

    return $lines;
  }

}
