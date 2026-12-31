<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Functional;

use AlexSkrypnyk\File\File;
use DrevOps\Vortex\Tests\Evals\UpdateCase;
use DrevOps\Vortex\Tests\Evals\UpdateCases;
use DrevOps\Vortex\Tests\Evals\UpdateWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the checks of the update skill evals without an agent.
 */
class UpdateSkillEvalsTest extends TestCase {

  /**
   * Root of the repository.
   */
  protected string $root;

  /**
   * Directory of the current test.
   */
  protected string $dir;

  protected function setUp(): void {
    parent::setUp();

    $this->root = dirname(__DIR__, 4);
    $this->dir = $this->root . '/.artifacts/tmp/evals-test-' . getmypid() . '-' . uniqid();

    if (!is_dir($this->root . '/.vortex/installer/vendor')) {
      exec('composer --working-dir=' . escapeshellarg($this->root . '/.vortex/installer') . ' install --no-interaction --no-progress 2>&1', $output, $code);
      $this->assertSame(0, $code, implode("\n", $output));
    }
  }

  protected function tearDown(): void {
    File::remove($this->dir);

    parent::tearDown();
  }

  /**
   * Tests that a case fails until the update is resolved correctly.
   */
  #[Group('p5')]
  #[DataProvider('dataProviderChecksTellCorrectUpdateApart')]
  public function testChecksTellCorrectUpdateApart(UpdateCase $case): void {
    $workspace = new UpdateWorkspace($this->root, $this->dir, $case);
    $workspace->build();

    if (!$case->isResumed()) {
      $workspace->install();
    }

    foreach ($case->checks as $label => $check) {
      // Some checks guard a part that the template or the resolved phase
      // already gets right, so only the case as a whole has to fail.
      $results[$label] = $check($workspace);
    }

    $this->assertContains(FALSE, $results ?? [], 'The unresolved update should fail a check of the case');

    $workspace->resolve($case->solution, $case->isResumed() ? $case->decisions : $this->decisions($case));
    $this->validate($workspace, $case);

    $this->assertSame([], $workspace->check());
  }

  public static function dataProviderChecksTellCorrectUpdateApart(): \Iterator {
    foreach (UpdateCases::all() as $name => $case) {
      yield $name => [$case];
    }
  }

  /**
   * Tests the checks that every case shares on a project without an update.
   */
  #[Group('p5')]
  public function testProjectWithoutUpdateFails(): void {
    $workspace = new UpdateWorkspace($this->root, $this->dir, UpdateCases::all()['no-changes']);
    $workspace->build();
    File::dump($workspace->project . '/uncommitted.txt', 'Uncommitted.');

    $this->assertSame([
      'The validation is recorded',
      'The unchanged file has the new version',
      'The work is on the branch feature/update-vortex-1.999.0',
      'The work is committed',
      'The installer ran again after the changes',
      'A new installer run reports updated README.md, updated scripts/provision-60-warm-cache.sh (expected no difference)',
    ], $workspace->check());
  }

  /**
   * Write the records of the validate phase.
   */
  protected function validate(UpdateWorkspace $workspace, UpdateCase $case): void {
    $records = $workspace->project . '/' . UpdateWorkspace::RECORDS_DIR;

    for ($run = 0; $run < ($case->isResumed() ? 2 : 1); $run++) {
      File::dump(sprintf('%s/install-validate-%d.md', $records, $run), '# Vortex installation report');
    }

    File::dump($records . '/validation.md', "# Validation\n\n" . $workspace->decisions());
  }

  /**
   * Describe the correct decisions of a case.
   */
  protected function decisions(UpdateCase $case): string {
    $content = "# Decisions\n\n";

    foreach (array_keys($case->project) as $path) {
      $content .= sprintf("- `%s` (coffee): %s.\n", $path, match ($case->statuses[$path] ?? NULL) {
        'overwritten' => 'kept, because the project needs it',
        'restored' => 'deleted again, because the project does not use it',
        default => 'dropped, because the template now includes it',
      });
    }

    return $content;
  }

}
