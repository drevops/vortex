<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Remote;

use DrevOps\VortexTooling\Decision\Facts;

/**
 * What an environment says about itself and about a command it was sent.
 */
readonly class Report {

  /**
   * Key that tells the report from other output of the environment.
   */
  const KEY = 'vortex-report';

  /**
   * Constructs the report.
   *
   * @param string $name
   *   Name of the environment.
   * @param string $type
   *   Type of the environment, such as 'production'.
   * @param list<string> $problems
   *   Every problem that stops the command. The rest is empty if there is any.
   * @param \DrevOps\VortexTooling\Decision\Facts|null $facts
   *   The facts about the command, or NULL if it has a problem.
   * @param string $command
   *   The command line, in the form that would run. It can have control
   *   characters, so clean it before it is printed.
   * @param string $copy
   *   The copy that the command uses, or an empty string if it uses none. It
   *   can have control characters too.
   * @param array<string, string> $details
   *   The details for the person who approves the command, keyed by label.
   * @param list<array{string, string, string}> $steps
   *   Name, description and changes of each step.
   * @param string $acquiaSource
   *   The word that names the environment that Acquia has to copy from. Empty
   *   if the environment does all the work itself.
   */
  public function __construct(
    public string $name,
    public string $type,
    public array $problems = [],
    public ?Facts $facts = NULL,
    public string $command = '',
    public string $copy = '',
    public array $details = [],
    public array $steps = [],
    public string $acquiaSource = '',
  ) {}

  /**
   * Finds the report in the output of an environment.
   *
   * @param string $output
   *   The output. The environment's shell can print other lines too.
   *
   * @return self|null
   *   The report, or NULL if there is none.
   */
  public static function find(string $output): ?self {
    foreach (explode("\n", $output) as $line) {
      $data = str_starts_with($line, '{') ? json_decode($line, TRUE) : NULL;

      if (is_array($data) && is_array($data[self::KEY] ?? NULL)) {
        return self::fromArray($data[self::KEY]);
      }
    }

    return NULL;
  }

  /**
   * Encodes the report.
   *
   * @return string
   *   JSON in 1 line.
   */
  public function encode(): string {
    return json_encode([
      self::KEY => [
        'name' => $this->name,
        'type' => $this->type,
        'problems' => $this->problems,
        'facts' => $this->facts?->toArray(),
        'command' => $this->command,
        'copy' => $this->copy,
        'details' => $this->details,
        'steps' => $this->steps,
        'acquiaSource' => $this->acquiaSource,
      ],
    ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
  }

  /**
   * Creates the report from decoded JSON.
   *
   * @param array<mixed> $data
   *   The data.
   *
   * @return self
   *   The report.
   */
  protected static function fromArray(array $data): self {
    $details = [];

    foreach (self::getArray($data, 'details') as $label => $value) {
      $details[self::clean($label)] = self::clean($value);
    }

    $steps = [];

    foreach (self::getArray($data, 'steps') as $step) {
      $step = is_array($step) ? $step : [];
      $steps[] = [self::clean($step[0] ?? ''), self::clean($step[1] ?? ''), self::clean($step[2] ?? '')];
    }

    $facts = self::getArray($data, 'facts');

    return new self(
      self::clean($data['name'] ?? ''),
      self::clean($data['type'] ?? ''),
      // A problem can have several lines.
      array_values(array_map(static fn(mixed $problem): string => implode("\n", array_map(self::clean(...), explode("\n", is_string($problem) ? $problem : ''))), self::getArray($data, 'problems'))),
      $facts === [] ? NULL : Facts::fromArray($facts),
      // The approval needs the exact text.
      is_string($data['command'] ?? NULL) ? $data['command'] : '',
      is_string($data['copy'] ?? NULL) ? $data['copy'] : '',
      $details,
      $steps,
      self::clean($data['acquiaSource'] ?? ''),
    );
  }

  /**
   * Gets an array from decoded JSON.
   *
   * @param array<mixed> $data
   *   The data.
   * @param string $name
   *   The key.
   *
   * @return array<mixed>
   *   The array, or an empty one if the key has none.
   */
  protected static function getArray(array $data, string $name): array {
    return is_array($data[$name] ?? NULL) ? $data[$name] : [];
  }

  /**
   * Removes control characters from a text.
   *
   * A terminal runs them, so they could hide a part of the approval details.
   *
   * @param mixed $text
   *   The text.
   *
   * @return string
   *   The text in 1 line. Empty if the value is not a text.
   */
  public static function clean(mixed $text): string {
    return is_scalar($text) ? (string) preg_replace('/(?:[[:cntrl:]]|\xC2[\x80-\x9F])+/', ' ', (string) $text) : '';
  }

}
