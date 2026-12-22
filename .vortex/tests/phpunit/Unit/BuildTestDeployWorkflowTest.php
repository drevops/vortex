<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Tests the pull request skip conditions of the 'build-test-deploy' workflow.
 */
class BuildTestDeployWorkflowTest extends TestCase {

  /**
   * Condition of every job that a pull request from a built branch skips.
   */
  const SKIP_CONDITION = "\${{ !inputs.deploy_target && (github.event.pull_request.head.repo.full_name != github.repository || !(startsWith(github.head_ref, 'project/') || contains(vars.VORTEX_CI_PR_SKIP_BRANCH_PREFIXES, 'hotfix/') && startsWith(github.head_ref, 'hotfix/') || contains(vars.VORTEX_CI_PR_SKIP_BRANCH_PREFIXES, 'release/') && startsWith(github.head_ref, 'release/'))) }}";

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

  public function testShouldRunAnchor(): void {
    $env = $this->workflow['env'] ?? NULL;

    if (!is_array($env)) {
      $this->fail('The workflow has no "env" map.');
    }

    $this->assertSame(self::SKIP_CONDITION, $this->stringValue($env, '_VORTEX_CI_SHOULD_RUN'));
  }

  #[DataProvider('dataProviderJobSkipsBuiltBranchPullRequests')]
  public function testJobSkipsBuiltBranchPullRequests(string $job): void {
    $this->assertSame(self::SKIP_CONDITION, $this->stringValue($this->job($job), 'if'));
  }

  public static function dataProviderJobSkipsBuiltBranchPullRequests(): \Iterator {
    yield 'lint' => ['lint'];

    yield 'fetch-database' => ['fetch-database'];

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
    $jobs = $this->workflow['jobs'] ?? NULL;
    $job = is_array($jobs) ? ($jobs[$name] ?? NULL) : NULL;

    if (!is_array($job)) {
      $this->fail(sprintf('The workflow has no "%s" job.', $name));
    }

    return $job;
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
