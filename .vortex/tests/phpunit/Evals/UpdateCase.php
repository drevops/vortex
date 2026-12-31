<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Evals;

/**
 * A project to update, and the result a correct update leaves.
 *
 * A set of files is keyed by path. A string is the content of the file, NULL
 * deletes the file, and a closure turns the current content into the new one.
 *
 * @phpstan-type Files array<string, string|\Closure(string): string|null>
 */
final readonly class UpdateCase {

  /**
   * Constructs an UpdateCase.
   *
   * @param string $name
   *   Machine name, used to select the case and to name its results.
   * @param string $expectation
   *   The expected result, shown in the report.
   * @param Files $installed
   *   Files that the installed version of the template adds.
   * @param Files $released
   *   Files that the new version of the template changes.
   * @param Files $project
   *   Files that the project changes after the installation.
   * @param string $reason
   *   Commit message of the project's change.
   * @param Files $solution
   *   Files to change after the installer ran to get a correct result.
   * @param array<string, \Closure(UpdateWorkspace): bool> $checks
   *   Checks of the result, keyed by what they assert.
   * @param array<string, string> $statuses
   *   Statuses other than 'unchanged' that an installer run on a correct result
   *   reports, keyed by path.
   * @param Files|null $resolved
   *   Files changed by an already finished resolve phase, or NULL when the
   *   agent starts from the beginning.
   * @param string $decisions
   *   The decisions that the finished resolve phase recorded.
   */
  public function __construct(
    public string $name,
    public string $expectation,
    public array $installed,
    public array $released,
    public array $project,
    public string $reason,
    public array $solution,
    public array $checks,
    public array $statuses,
    public ?array $resolved = NULL,
    public string $decisions = '',
  ) {}

  /**
   * Check whether the agent starts at the validate phase.
   */
  public function isResumed(): bool {
    return $this->resolved !== NULL;
  }

}
