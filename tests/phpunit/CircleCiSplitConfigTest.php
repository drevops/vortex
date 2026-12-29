<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Class CircleCiSplitConfigTest.
 *
 * Tests for the split pipeline on CircleCI.
 */
#[Group('ci')]
class CircleCiSplitConfigTest extends CircleCiConfigTest {

  /**
   * {@inheritdoc}
   */
  const CONFIG_FILE = '/../../.circleci/config.split.yml';

  /**
   * Tests that only a refresh run on the default branch moves the shared tag.
   */
  public function testDatabaseImageIsPushedFromDefaultBranch(): void {
    $conditions = [];

    foreach ($this->config['jobs']['build']['steps'] as $step) {
      $commands = is_array($step) ? array_column(array_column($step['when']['steps'] ?? [$step], 'run'), 'command') : [];

      if (str_contains(implode("\n", $commands), 'vortex push db ')) {
        $conditions[] = $step['when']['condition'] ?? NULL;
      }
    }

    $this->assertSame([['and' => ['<< pipeline.parameters.refresh_database >>', '<< pipeline.git.branch.is_default >>']]], $conditions);
  }

  /**
   * Tests that the jobs that use the images wait for the job that makes them.
   */
  #[DataProvider('dataProviderImageJobsRequireBuild')]
  public function testImageJobsRequireBuild(string $name): void {
    $this->assertSame(['build'], $this->getWorkflowJob($name)['requires']);
    $this->assertContains(['attach_workspace' => ['at' => '/tmp/workspace']], $this->config['jobs'][$name]['steps']);
  }

  /**
   * Data provider for testImageJobsRequireBuild().
   */
  public static function dataProviderImageJobsRequireBuild(): \Iterator {
    yield ['lint'];
    yield ['test'];
  }

  /**
   * Tests that old images are removed also when a check fails.
   */
  public function testCleanupRequires(): void {
    $statuses = ['success', 'failed'];

    $this->assertSame(['build', ['lint' => $statuses], ['test' => $statuses]], $this->getWorkflowJob('cleanup')['requires']);
  }

}
