<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Tests the steps and the variables of the CI jobs.
 */
class CiPrepareTest extends TestCase {

  #[DataProvider('dataProviderPreparesCodebaseBeforeStackStarts')]
  public function testPreparesCodebaseBeforeStackStarts(string $file, string $job, string $start_step): void {
    $commands = $this->stepCommands($this->job($file, $job));
    $names = array_keys($commands);

    $this->assertArrayHasKey('Process the codebase to run in CI', $commands);
    $this->assertSame('./vendor/bin/vortex-prepare-ci', $commands['Process the codebase to run in CI']);
    $this->assertContains('Install Vortex tooling', $names);
    $this->assertContains($start_step, $names);
    $this->assertGreaterThan(array_search('Install Vortex tooling', $names, TRUE), array_search('Process the codebase to run in CI', $names, TRUE));
    $this->assertLessThan(array_search($start_step, $names, TRUE), array_search('Process the codebase to run in CI', $names, TRUE));
  }

  public static function dataProviderPreparesCodebaseBeforeStackStarts(): \Iterator {
    yield 'GitHub Actions, lint' => ['.github/workflows/build-test-deploy.yml', 'lint', 'Build stack'];

    yield 'GitHub Actions, fetch-database' => ['.github/workflows/build-test-deploy.yml', 'fetch-database', 'Export DB'];

    yield 'GitHub Actions, build' => ['.github/workflows/build-test-deploy.yml', 'build', 'Build stack'];

    yield 'GitHub Actions, refresh' => ['.github/workflows/refresh-database.yml', 'refresh-database', 'Export DB'];

    yield 'CircleCI, lint' => ['.circleci/config.yml', 'lint', 'Build stack'];

    yield 'CircleCI, fetch-database' => ['.circleci/config.yml', 'fetch-database', 'Export DB'];

    yield 'CircleCI, build' => ['.circleci/config.yml', 'build', 'Build stack'];

    yield 'CircleCI, refresh' => ['.circleci/config.yml', 'refresh-database', 'Export DB'];
  }

  #[DataProvider('dataProviderPassesRepositoryVariable')]
  public function testPassesRepositoryVariable(string $file, string $job): void {
    $env = $this->job($file, $job)['env'] ?? NULL;

    if (!is_array($env)) {
      $this->fail(sprintf('The "%s" job has no "env" map.', $job));
    }

    $this->assertSame('${{ vars.VORTEX_CI_EXCLUDED_SERVICES }}', $env['VORTEX_CI_EXCLUDED_SERVICES'] ?? NULL);
  }

  public static function dataProviderPassesRepositoryVariable(): \Iterator {
    yield 'fetch-database' => ['.github/workflows/build-test-deploy.yml', 'fetch-database'];

    yield 'build' => ['.github/workflows/build-test-deploy.yml', 'build'];

    yield 'refresh' => ['.github/workflows/refresh-database.yml', 'refresh-database'];
  }

  #[DataProvider('dataProviderCreatesFreshDump')]
  public function testCreatesFreshDump(string $file, string $job, string $env_key, ?int $expected): void {
    $env = $this->job($file, $job)[$env_key] ?? [];

    if (!is_array($env)) {
      $this->fail(sprintf('The "%s" job has an invalid "%s" map.', $job, $env_key));
    }

    $this->assertSame($expected, $env['VORTEX_FETCH_DB_FRESH'] ?? NULL);
    $this->assertSame($expected, $env['VORTEX_FETCH_DB2_FRESH'] ?? NULL);
  }

  public static function dataProviderCreatesFreshDump(): \Iterator {
    yield 'GitHub Actions, refresh' => ['.github/workflows/refresh-database.yml', 'refresh-database', 'env', 1];

    yield 'GitHub Actions, fetch-database' => ['.github/workflows/build-test-deploy.yml', 'fetch-database', 'env', NULL];

    yield 'CircleCI, refresh' => ['.circleci/config.yml', 'refresh-database', 'environment', 1];

    yield 'CircleCI, fetch-database' => ['.circleci/config.yml', 'fetch-database', 'environment', NULL];
  }

  /**
   * Returns a job of a CI configuration file.
   *
   * @return array<mixed>
   *   The job definition.
   */
  protected function job(string $file, string $name): array {
    $config = Yaml::parseFile(dirname(__DIR__, 4) . '/' . $file);
    $jobs = is_array($config) ? ($config['jobs'] ?? NULL) : NULL;
    $job = is_array($jobs) ? ($jobs[$name] ?? NULL) : NULL;

    if (!is_array($job)) {
      $this->fail(sprintf('The "%s" file has no "%s" job.', $file, $name));
    }

    return $job;
  }

  /**
   * Returns the commands of the named steps of a job, keyed by step name.
   *
   * @param array<mixed> $job
   *   The job definition.
   *
   * @return array<string, string>
   *   The commands in the order they run, empty for a step without a command.
   */
  protected function stepCommands(array $job): array {
    $steps = $job['steps'] ?? NULL;

    if (!is_array($steps)) {
      $this->fail('The job has no steps.');
    }

    $commands = [];
    foreach ($steps as $step) {
      if (!is_array($step)) {
        continue;
      }

      // CircleCI nests the name and the command of a step under 'run'.
      $definition = is_array($step['run'] ?? NULL) ? $step['run'] : $step;

      if (is_string($definition['name'] ?? NULL)) {
        $command = $definition['command'] ?? $definition['run'] ?? NULL;
        $commands[$definition['name']] = is_string($command) ? $command : '';
      }
    }

    return $commands;
  }

}
