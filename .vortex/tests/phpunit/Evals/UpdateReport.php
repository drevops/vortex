<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Evals;

/**
 * Results of the runs, with a pass rate for each case.
 *
 * @phpstan-type Run array{case: string, run: int, failures: array<int, string>, error: string|null, cost: float, seconds: int, models: array<int, string>}
 */
final class UpdateReport {

  /**
   * The finished runs.
   *
   * @var array<int, Run>
   */
  protected array $runs = [];

  /**
   * Constructs an UpdateReport.
   *
   * @param array<string, string> $context
   *   What the results depend on, such as the commit, keyed by label.
   */
  public function __construct(
    protected readonly array $context = [],
  ) {}

  /**
   * Add a finished run.
   *
   * @param Run $run
   *   The run. A run with an error is not a pass, because its result was
   *   never checked.
   */
  public function add(array $run): void {
    $this->runs[] = $run;
  }

  /**
   * Check whether a run passed.
   *
   * @param Run $run
   *   The run.
   */
  public static function isPassed(array $run): bool {
    return $run['error'] === NULL && $run['failures'] === [];
  }

  /**
   * Get the results of each case.
   *
   * @return array<string, array{passed: int, errors: int, runs: int, rate: int, cost: float, failures: array<string, int>}>
   *   Results keyed by case. Failures hold the number of runs for each reason.
   */
  public function results(): array {
    $results = [];

    foreach (array_keys(UpdateCases::all()) as $name) {
      $runs = array_filter($this->runs, fn(array $run): bool => $run['case'] === $name);

      if ($runs === []) {
        continue;
      }

      $passed = count(array_filter($runs, self::isPassed(...)));
      $errors = array_filter(array_column($runs, 'error'), is_string(...));

      $results[$name] = [
        'passed' => $passed,
        'errors' => count($errors),
        'runs' => count($runs),
        'rate' => intdiv($passed * 100, count($runs)),
        'cost' => array_sum(array_column($runs, 'cost')),
        'failures' => array_count_values([...$errors, ...array_merge(...array_column($runs, 'failures'))]),
      ];
    }

    return $results;
  }

  /**
   * Check whether the pass rate of every case reaches the threshold.
   */
  public function isPassing(int $threshold): bool {
    $results = $this->results();

    return $results !== [] && min(array_column($results, 'rate')) >= $threshold;
  }

  /**
   * Render the results as JSON.
   */
  public function toJson(): string {
    return json_encode(['context' => $this->describeContext(), 'cases' => $this->results(), 'runs' => $this->runs], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
  }

  /**
   * Render the results as Markdown.
   */
  public function toMarkdown(): string {
    $cases = UpdateCases::all();
    $results = $this->results();

    $content = "# Evals of the update-consumer-vortex skill\n\n";
    foreach ($this->describeContext() as $label => $value) {
      $content .= sprintf("- %s: %s\n", $label, $value);
    }

    $content .= "\n| Case | Expected result | Passed | Pass rate | Cost |\n|---|---|---|---|---|\n";
    foreach ($results as $name => $result) {
      $errors = $result['errors'] > 0 ? sprintf(' (%d not checked)', $result['errors']) : '';
      $content .= sprintf("| `%s` | %s | %d of %d%s | %d%% | $%.2f |\n", $name, $cases[$name]->expectation, $result['passed'], $result['runs'], $errors, $result['rate'], $result['cost']);
    }

    $content .= sprintf("\nTotal cost: $%.2f\n", array_sum(array_column($results, 'cost')));

    $failed = array_filter($results, fn(array $result): bool => $result['failures'] !== []);
    if ($failed === []) {
      return $content;
    }

    $content .= "\n## Failures\n";
    foreach ($failed as $name => $result) {
      $content .= sprintf("\n### %s\n\n", $name);
      foreach ($result['failures'] as $reason => $count) {
        $content .= sprintf("- %s (%d of %d runs)\n", $reason, $count, $result['runs']);
      }
    }

    return $content;
  }

  /**
   * Describe what the results depend on, with the models that ran.
   *
   * @return array<string, string>
   *   Values keyed by label.
   */
  protected function describeContext(): array {
    $models = array_unique(array_merge(...array_column($this->runs, 'models')));
    sort($models);

    return $this->context + ['Models' => $models === [] ? 'none' : implode(', ', $models)];
  }

}
