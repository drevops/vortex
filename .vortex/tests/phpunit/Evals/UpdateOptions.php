<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Evals;

/**
 * Options of the 'eval-update-skill' command.
 */
final readonly class UpdateOptions {

  /**
   * Constructs UpdateOptions.
   *
   * @param array<int, string> $cases
   *   Names of the cases to run.
   * @param int $runs
   *   Number of runs of each case.
   * @param int $jobs
   *   Number of runs at the same time.
   * @param string $model
   *   Model of the agent.
   * @param float $budget
   *   Highest cost of 1 run, in US dollars.
   * @param int $threshold
   *   Lowest pass rate of a case, in percent.
   * @param bool $keep
   *   Keep the projects of the runs that passed.
   */
  public function __construct(
    public array $cases,
    public int $runs = 3,
    public int $jobs = 4,
    public string $model = 'sonnet',
    public float $budget = 5.0,
    public int $threshold = 100,
    public bool $keep = FALSE,
  ) {}

  /**
   * Create options from command line arguments.
   *
   * @param array<int, string> $arguments
   *   Arguments without the script name.
   */
  public static function fromArguments(array $arguments): self {
    $values = [];

    foreach ($arguments as $argument) {
      if (preg_match('/^--(?:(keep)|(case|runs|jobs|model|budget|threshold)=(.+))$/', $argument, $matches) !== 1) {
        throw new \InvalidArgumentException(sprintf('Unknown option "%s". Run with --help to list the options.', $argument));
      }

      $values[$matches[2] ?? 'keep'] = $matches[3] ?? '';
    }

    $names = array_keys(UpdateCases::all());
    $cases = isset($values['case']) ? array_values(array_unique(explode(',', $values['case']))) : $names;
    $unknown = array_diff($cases, $names);

    if ($unknown !== []) {
      throw new \InvalidArgumentException(sprintf('Unknown case "%s". The cases are: %s.', implode('", "', $unknown), implode(', ', $names)));
    }

    return new self(
      cases: $cases,
      runs: self::integer($values, 'runs', 3, 1, 50),
      jobs: self::integer($values, 'jobs', 4, 1, 8),
      model: $values['model'] ?? 'sonnet',
      budget: self::budget($values['budget'] ?? '5'),
      threshold: self::integer($values, 'threshold', 100, 0, 100),
      keep: array_key_exists('keep', $values),
    );
  }

  /**
   * Read a whole number within a range.
   *
   * @param array<string, string> $values
   *   Option values keyed by name.
   * @param string $name
   *   Name of the option.
   * @param int $default
   *   Value when the option is not set.
   * @param int $min
   *   Lowest value.
   * @param int $max
   *   Highest value.
   */
  protected static function integer(array $values, string $name, int $default, int $min, int $max): int {
    $value = filter_var($values[$name] ?? $default, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

    if ($value === FALSE) {
      throw new \InvalidArgumentException(sprintf('The option --%s takes a whole number from %d to %d.', $name, $min, $max));
    }

    return $value;
  }

  protected static function budget(string $value): float {
    $budget = filter_var($value, FILTER_VALIDATE_FLOAT);

    if ($budget === FALSE || $budget <= 0) {
      throw new \InvalidArgumentException('The option --budget takes an amount above 0.');
    }

    return $budget;
  }

}
