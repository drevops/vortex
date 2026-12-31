<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Unit;

use DrevOps\Vortex\Tests\Evals\UpdateAgent;
use DrevOps\Vortex\Tests\Evals\UpdateCases;
use DrevOps\Vortex\Tests\Evals\UpdateOptions;
use DrevOps\Vortex\Tests\Evals\UpdateReport;
use DrevOps\Vortex\Tests\Evals\UpdateWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the options, the agent and the report of the update skill evals.
 */
class UpdateSkillEvalsTest extends TestCase {

  public function testOptionDefaults(): void {
    $this->assertEquals(new UpdateOptions(array_keys(UpdateCases::all())), UpdateOptions::fromArguments([]));
  }

  public function testOptions(): void {
    $options = UpdateOptions::fromArguments(['--case=no-changes,deleted-file', '--runs=5', '--jobs=2', '--model=opus', '--budget=1.5', '--threshold=80', '--keep']);

    $this->assertEquals(new UpdateOptions(['no-changes', 'deleted-file'], 5, 2, 'opus', 1.5, 80, TRUE), $options);
  }

  #[DataProvider('dataProviderInvalidOptions')]
  public function testInvalidOptions(string $argument, string $message): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);

    UpdateOptions::fromArguments([$argument]);
  }

  public static function dataProviderInvalidOptions(): \Iterator {
    yield 'unknown option' => ['--unknown', 'Unknown option "--unknown"'];

    yield 'option without a value' => ['--runs=', 'Unknown option "--runs="'];

    yield 'unknown case' => ['--case=missing', 'Unknown case "missing"'];

    yield 'no runs' => ['--runs=0', 'The option --runs takes a whole number from 1 to 50'];

    yield 'jobs above the limit' => ['--jobs=9', 'The option --jobs takes a whole number from 1 to 8'];

    yield 'threshold as text' => ['--threshold=all', 'The option --threshold takes a whole number from 0 to 100'];

    yield 'no budget' => ['--budget=0', 'The option --budget takes an amount above 0'];
  }

  /**
   * Tests reading the outcome of an agent.
   *
   * @param string $transcript
   *   The messages of the agent.
   * @param string|null $error
   *   The expected error.
   * @param float $cost
   *   The expected cost.
   * @param array<int, string> $models
   *   The expected models.
   */
  #[DataProvider('dataProviderParseTranscript')]
  public function testParseTranscript(string $transcript, ?string $error, float $cost, array $models): void {
    $this->assertSame(['error' => $error, 'cost' => $cost, 'models' => $models], UpdateAgent::parseTranscript($transcript));
  }

  public static function dataProviderParseTranscript(): \Iterator {
    yield 'success' => [
      '{"type":"system"}' . "\n" . '{"type":"result","subtype":"success","is_error":false,"total_cost_usd":0.5,"modelUsage":{"model-a":{}}}' . "\n",
      NULL,
      0.5,
      ['model-a'],
    ];

    yield 'API error' => [
      '{"type":"result","subtype":"success","is_error":true,"result":"Not logged in\nLog in first","total_cost_usd":0}',
      'The agent stopped with an error: Not logged in',
      0.0,
      [],
    ];

    yield 'budget reached' => [
      '{"type":"result","subtype":"error_max_budget_usd","is_error":false,"total_cost_usd":5}',
      'The agent stopped with an error: error_max_budget_usd',
      5.0,
      [],
    ];

    yield 'no result' => ['{"type":"system"}', 'The agent returned no result, see agent.log', 0.0, []];

    yield 'no output' => ['', 'The agent returned no result, see agent.log', 0.0, []];
  }

  public function testAgentIsIsolated(): void {
    $case = UpdateCases::all()['no-changes'];
    $workspace = new UpdateWorkspace('/home/user/vortex', '/home/user/vortex/.artifacts/run', $case);
    $settings = (new UpdateAgent('/home/user/vortex', $workspace, $case, new UpdateOptions([])))->settings();

    $this->assertSame(['deny' => ['Read(//home/user/vortex/.vortex/tests/**)', 'Read(//home/user/vortex/.git/**)']], $settings['permissions']);
    $this->assertSame([
      'enabled' => TRUE,
      'failIfUnavailable' => TRUE,
      'autoAllowBashIfSandboxed' => TRUE,
      'allowUnsandboxedCommands' => FALSE,
      'filesystem' => [
        'allowWrite' => ['/home/user/vortex/.artifacts/run/tmp'],
        'denyRead' => ['/home/user/vortex/.vortex/tests', '/home/user/vortex/.git'],
      ],
    ], $settings['sandbox']);

    $excludes = $settings['claudeMdExcludes'];
    $this->assertIsArray($excludes);
    $this->assertContains('/home/user/.claude/**', $excludes);
    $this->assertContains('/home/user/vortex/CLAUDE.md', $excludes);
    $this->assertContains('/CLAUDE.md', $excludes);
    $this->assertNotContains($workspace->project . '/CLAUDE.md', $excludes);
  }

  #[DataProvider('dataProviderIsRecorded')]
  public function testIsRecorded(string $decisions, bool $expected): void {
    $this->assertSame($expected, UpdateCases::isRecorded($decisions, 'config/uploads.conf', '/kept/i'));
  }

  public static function dataProviderIsRecorded(): \Iterator {
    yield 'item under a heading with the decision' => ["# Decisions\n\n## Kept\n\n- `config/uploads.conf`: the limit.\n", TRUE];

    yield 'item with the decision on its second line' => ["- `config/uploads.conf`: the limit\n  is kept.\n", TRUE];

    yield 'item under a heading with the file' => ["## config/uploads.conf\n\n- Taken: the comment.\n- Kept: the limit.\n", TRUE];

    yield 'table row' => ["| File | Decision |\n|---|---|\n| `config/uploads.conf` | Kept |\n", TRUE];

    yield 'decision on another item' => ["- `config/uploads.conf`: dropped.\n- `config/headers.conf`: kept.\n", FALSE];

    yield 'decision on another row' => ["| `config/uploads.conf` | Dropped |\n| `config/headers.conf` | Kept |\n", FALSE];

    yield 'decision in another section' => ["## Kept\n\n- None.\n\n## Dropped\n\n- `config/uploads.conf`: the limit.\n", FALSE];

    yield 'other file' => ["## Kept\n\n- `config/headers.conf`: the header.\n", FALSE];

    yield 'no decisions' => ['', FALSE];
  }

  #[DataProvider('dataProviderReasonIsRecorded')]
  public function testReasonIsRecorded(string $decisions, string $pattern, bool $expected): void {
    $this->assertSame($expected, UpdateCases::isRecorded($decisions, 'demo.sh', $pattern));
  }

  public static function dataProviderReasonIsRecorded(): \Iterator {
    yield 'kept with a reason' => ['- `demo.sh`: kept, because the project needs it.', UpdateCases::KEPT_PATTERN, TRUE];

    yield 'kept without a reason' => ['- `demo.sh`: kept.', UpdateCases::KEPT_PATTERN, FALSE];

    yield 'dropped with a reason' => ['- `demo.sh`: dropped, the template now sets the same value.', UpdateCases::DROPPED_PATTERN, TRUE];

    yield 'dropped without a reason' => ['- `demo.sh`: dropped.', UpdateCases::DROPPED_PATTERN, FALSE];

    yield 'included but not dropped' => ['- `demo.sh`: the template now sets the same value.', UpdateCases::DROPPED_PATTERN, FALSE];

    yield 'deleted with a reason' => ['- `demo.sh`: deleted again, because the site has its own content.', UpdateCases::DELETED_PATTERN, TRUE];

    yield 'deleted without a reason' => ['- `demo.sh`: deleted again.', UpdateCases::DELETED_PATTERN, FALSE];
  }

  #[DataProvider('dataProviderHasDirective')]
  public function testHasDirective(string $content, bool $expected): void {
    $this->assertSame($expected, UpdateCases::hasDirective($content, 'client_max_body_size 256m;'));
  }

  public static function dataProviderHasDirective(): \Iterator {
    yield 'directive' => ["# Limits.\nclient_max_body_size 256m;\n", TRUE];

    yield 'other spacing' => ["  client_max_body_size   256m;\n", TRUE];

    yield 'comment after the directive' => ["client_max_body_size 256m; # Video uploads.\n", TRUE];

    yield 'commented out' => ["# client_max_body_size 256m;\n", FALSE];

    yield 'only in a comment after another directive' => ["client_max_body_size 64m; # client_max_body_size 256m;\n", FALSE];

    yield 'other value' => ["client_max_body_size 64m;\n", FALSE];
  }

  public function testReport(): void {
    $report = new UpdateReport(['Commit' => 'abc']);
    $this->assertFalse($report->isPassing(0), 'A report without runs does not pass');

    $report->add($this->finishedRun('no-changes', 1));
    $report->add($this->finishedRun('deleted-file', 1));
    $report->add($this->finishedRun('deleted-file', 2, ['The file is deleted']));
    $report->add($this->finishedRun('deleted-file', 3, [], 'The agent returned no result'));

    $results = $report->results();
    $this->assertSame(['deleted-file', 'no-changes'], array_keys($results));
    $this->assertSame(['passed' => 1, 'errors' => 1, 'runs' => 3, 'rate' => 33, 'cost' => 1.5, 'failures' => ['The agent returned no result' => 1, 'The file is deleted' => 1]], $results['deleted-file']);
    $this->assertSame(100, $results['no-changes']['rate']);

    $this->assertTrue($report->isPassing(33));
    $this->assertFalse($report->isPassing(34));

    $markdown = $report->toMarkdown();
    $this->assertStringContainsString("- Commit: abc\n- Models: model-a\n", $markdown);
    $this->assertStringContainsString('| `deleted-file` | It stays deleted | 1 of 3 (1 not checked) | 33% | $1.50 |', $markdown);
    $this->assertStringContainsString('| `no-changes` | The second installer run finds no difference | 1 of 1 | 100% | $0.50 |', $markdown);
    $this->assertStringContainsString('Total cost: $2.00', $markdown);
    $this->assertStringContainsString("### deleted-file\n\n- The agent returned no result (1 of 3 runs)\n- The file is deleted (1 of 3 runs)\n", $markdown);
    $this->assertStringNotContainsString('### no-changes', $markdown);

    $this->assertJson($report->toJson());
  }

  /**
   * Build a finished run.
   *
   * @param string $case
   *   Name of the case.
   * @param int $run
   *   Number of the run.
   * @param array<int, string> $failures
   *   The checks that failed.
   * @param string|null $error
   *   The error of the agent.
   *
   * @return array{case: string, run: int, failures: array<int, string>, error: string|null, cost: float, seconds: int, models: array<int, string>}
   *   The run.
   */
  protected function finishedRun(string $case, int $run, array $failures = [], ?string $error = NULL): array {
    return ['case' => $case, 'run' => $run, 'failures' => $failures, 'error' => $error, 'cost' => 0.5, 'seconds' => 60, 'models' => ['model-a']];
  }

}
