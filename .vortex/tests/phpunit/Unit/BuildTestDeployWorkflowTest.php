<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

/**
 * Tests the pull request skip logic of the 'build-test-deploy' workflow.
 */
class BuildTestDeployWorkflowTest extends TestCase {

  /**
   * Decoded workflow.
   *
   * @var array<mixed>
   */
  protected array $workflow;

  protected function setUp(): void {
    parent::setUp();

    $workflow = Yaml::parseFile(dirname(__DIR__, 4) . '/.github/workflows/build-test-deploy.yml');

    if (!is_array($workflow)) {
      $this->fail('The workflow does not decode to an array.');
    }

    $this->workflow = $workflow;
  }

  #[DataProvider('dataProviderPrSkip')]
  public function testPrSkip(string $event, string $head_ref, string $prefixes, bool $expected, string $head_repo = 'acme/site'): void {
    $script = $this->stringValue($this->preflightStep(), 'run');

    // Mirrors the GitHub Actions 'bash' shell invocation.
    $process = new Process(['bash', '--noprofile', '--norc', '-eo', 'pipefail', '-c', $script], NULL, [
      'GITHUB_EVENT_NAME' => $event,
      'GITHUB_OUTPUT' => '/dev/null',
      'GITHUB_REPOSITORY' => 'acme/site',
      'PR_HEAD_REF' => $head_ref,
      'PR_HEAD_REPO' => $head_repo,
      'VORTEX_CI_PR_SKIP_BRANCH_PREFIXES' => $prefixes,
    ]);
    $process->run();

    $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
    $this->assertSame('skip=' . ($expected ? 'true' : 'false') . "\n", $process->getOutput());
  }

  public static function dataProviderPrSkip(): \Iterator {
    yield 'push from a listed branch' => ['push', '', 'project/', FALSE, ''];

    yield 'fork, listed branch' => ['pull_request', 'project/big-feature', 'project/', FALSE, 'contributor/site'];

    yield 'fork, hotfix listed' => ['pull_request', 'hotfix/1.2.4', 'project/,hotfix/', FALSE, 'contributor/site'];

    yield 'default list, project branch' => ['pull_request', 'project/big-feature', 'project/', TRUE];

    yield 'default list, feature branch' => ['pull_request', 'feature/login', 'project/', FALSE];

    yield 'default list, hotfix branch' => ['pull_request', 'hotfix/1.2.4', 'project/', FALSE];

    yield 'default list, prefix inside the name' => ['pull_request', 'myproject/x', 'project/', FALSE];

    yield 'hotfix listed, hotfix branch' => ['pull_request', 'hotfix/1.2.4', 'project/,hotfix/', TRUE];

    yield 'hotfix listed, project branch' => ['pull_request', 'project/big-feature', 'project/,hotfix/', TRUE];

    yield 'hotfix listed, feature branch' => ['pull_request', 'feature/login', 'project/,hotfix/', FALSE];

    yield 'spaces after commas' => ['pull_request', 'release/1.3.0', 'project/, hotfix/, release/', TRUE];

    yield 'empty entries ignored' => ['pull_request', 'feature/login', 'project/,,hotfix/,', FALSE];

    yield 'empty entries, listed branch' => ['pull_request', 'hotfix/1.2.4', ',project/,,hotfix/', TRUE];

    yield 'prefix without a slash' => ['pull_request', 'hotfix-1.2.4', 'hotfix', TRUE];

    yield 'dash builds every pull request' => ['pull_request', 'project/big-feature', '-', FALSE];

    yield 'dash is not a prefix' => ['pull_request', '-x', '-', FALSE];

    yield 'dash entry ignored in a list' => ['pull_request', 'hotfix/1.2.4', '-,hotfix/', TRUE];

    yield 'glob characters match literally' => ['pull_request', 'feature/login', 'f*', FALSE];

    yield 'glob characters, literal match' => ['pull_request', 'f*/login', 'f*', TRUE];

    yield 'shell syntax in the branch name' => ['pull_request', 'feature/$(echo hi)', 'project/', FALSE];
  }

  public function testPrSkipInputs(): void {
    $env = $this->arrayValue($this->preflightStep(), 'env');
    $outputs = $this->arrayValue($this->job('preflight'), 'outputs');

    $this->assertSame("\${{ vars.VORTEX_CI_PR_SKIP_BRANCH_PREFIXES || 'project/' }}", $this->stringValue($env, 'VORTEX_CI_PR_SKIP_BRANCH_PREFIXES'));
    $this->assertSame('${{ github.head_ref }}', $this->stringValue($env, 'PR_HEAD_REF'));
    $this->assertSame('${{ github.event.pull_request.head.repo.full_name }}', $this->stringValue($env, 'PR_HEAD_REPO'));
    $this->assertSame('${{ steps.pr-skip.outputs.skip }}', $this->stringValue($outputs, 'skip'));
  }

  #[DataProvider('dataProviderJobsHonorPrSkip')]
  public function testJobsHonorPrSkip(string $job): void {
    $definition = $this->job($job);
    $condition = $this->stringValue($definition, 'if');

    $this->assertContains('preflight', (array) $definition['needs']);
    $this->assertStringContainsString("needs.preflight.outputs.skip != 'true'", $condition);
    $this->assertStringNotContainsString('project/', $condition);
  }

  public static function dataProviderJobsHonorPrSkip(): \Iterator {
    yield 'lint' => ['lint'];

    yield 'database' => ['database'];

    yield 'build' => ['build'];
  }

  public function testDeployFollowsSkippedJobs(): void {
    $definition = $this->job('deploy');
    $condition = $this->stringValue($definition, 'if');

    $this->assertSame(['build', 'lint'], $definition['needs']);
    $this->assertStringContainsString('success()', $condition);
    $this->assertStringNotContainsString('project/', $condition);
  }

  /**
   * Returns a job of the workflow.
   *
   * @return array<mixed>
   *   The job definition.
   */
  protected function job(string $name): array {
    return $this->arrayValue($this->arrayValue($this->workflow, 'jobs'), $name);
  }

  /**
   * Returns the step of the 'preflight' job that decides the skip.
   *
   * @return array<mixed>
   *   The step definition.
   */
  protected function preflightStep(): array {
    foreach ($this->arrayValue($this->job('preflight'), 'steps') as $step) {
      if (is_array($step) && ($step['id'] ?? NULL) === 'pr-skip') {
        return $step;
      }
    }

    $this->fail('The preflight job has no step with the "pr-skip" ID.');
  }

  /**
   * Returns an array value of a decoded YAML map.
   *
   * @param array<mixed> $data
   *   The decoded map.
   * @param string $key
   *   The key to read.
   *
   * @return array<mixed>
   *   The value.
   */
  protected function arrayValue(array $data, string $key): array {
    $value = $data[$key] ?? NULL;

    if (!is_array($value)) {
      $this->fail(sprintf('The "%s" key does not hold a map or a list.', $key));
    }

    return $value;
  }

  /**
   * Returns a string value of a decoded YAML map.
   *
   * @param array<mixed> $data
   *   The decoded map.
   * @param string $key
   *   The key to read.
   *
   * @return string
   *   The value.
   */
  protected function stringValue(array $data, string $key): string {
    $value = $data[$key] ?? NULL;

    if (!is_string($value)) {
      $this->fail(sprintf('The "%s" key does not hold a string.', $key));
    }

    return $value;
  }

}
