<?php

declare(strict_types=1);

use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Class CircleCiConfigTest.
 *
 * Tests for CircleCI configurations.
 *
 * phpcs:disable Drupal.NamingConventions.ValidVariableName.LowerCamelName
 * phpcs:disable Drupal.NamingConventions.ValidGlobal.GlobalUnderScore
 * phpcs:disable Squiz.WhiteSpace.FunctionSpacing.Before
 * phpcs:disable Squiz.WhiteSpace.FunctionSpacing.After
 */
#[Group('ci')]
class CircleCiConfigTest extends TestCase {

  /**
   * Maximum length of a filter pattern accepted by the CircleCI compiler.
   */
  const FILTER_PATTERN_MAX_LENGTH = 128;

  /**
   * Path to the config, relative to this directory.
   */
  const CONFIG_FILE = '/../../.circleci/config.yml';

  /**
   * CircleCI loaded config.
   *
   * @var mixed
   */
  protected $config;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->config = static::loadConfig();
  }

  /**
   * Loads the CircleCI config.
   *
   * @return array<mixed>
   *   Decoded config.
   */
  protected static function loadConfig(): array {
    $file = file_get_contents(__DIR__ . static::CONFIG_FILE);
    if (!$file) {
      throw new \RuntimeException('Unable to read CircleCI config file.');
    }

    return Yaml::decode($file);
  }

  /**
   * Tests for deploy branch regex.
   *
   * @see https://semver.org/
   */
  #[DataProvider('dataProviderDeployBranchRegex')]
  public function testDeployBranchRegex(string $branch, bool $expected = TRUE): void {
    $patterns = $this->getWorkflowJob('deploy')['filters']['branches']['only'];

    $result = FALSE;
    foreach ($patterns as $pattern) {
      if (preg_match($pattern, $branch)) {
        $result = TRUE;
        break;
      }
    }

    $this->assertSame($expected, $result);
  }

  /**
   * Data provider for testDeployBranchRegex().
   */
  public static function dataProviderDeployBranchRegex(): \Iterator {
    // Positive branches.
    yield ['production'];
    yield ['main'];
    yield ['master'];
    yield ['develop'];

    yield ['ci'];
    yield ['cisomething'];

    yield ['release/123.456.789'];
    yield ['release/123.456.789-rc.123'];
    yield ['hotfix/123.456.789'];
    yield ['hotfix/123.456.789-rc.123'];

    yield ['release/2023-04-17'];
    yield ['release/2023-04-17.1'];
    yield ['hotfix/2023-04-17'];
    yield ['hotfix/2023-04-17.1'];

    yield ['feature/description'];
    yield ['feature/Description'];
    yield ['feature/Description-With-Hyphens'];
    yield ['feature/Description-With_Underscores'];
    yield ['feature/123-description'];
    yield ['feature/123-Description'];
    yield ['feature/UNDERSCORES_UNDERSCORES'];
    yield ['feature/123-Description-With_UNDERSCORES'];
    yield ['feature/1.x'];
    yield ['feature/0.x'];
    yield ['feature/0.1.x'];
    yield ['feature/0.1.2.x'];
    yield ['feature/1.x-description'];
    yield ['feature/0.x-description'];
    yield ['feature/0.1.x-description'];
    yield ['feature/0.1.2.x-description'];

    yield ['bugfix/description'];
    yield ['bugfix/Description'];
    yield ['bugfix/Description-With-Hyphens'];
    yield ['bugfix/Description-With_Underscores'];
    yield ['bugfix/123-description'];
    yield ['bugfix/123-Description'];
    yield ['bugfix/UNDERSCORES_UNDERSCORES'];
    yield ['bugfix/123-Description-With_UNDERSCORES'];
    yield ['bugfix/1.x'];
    yield ['bugfix/0.x'];
    yield ['bugfix/0.1.x'];
    yield ['bugfix/0.1.2.x'];
    yield ['bugfix/1.x-description'];
    yield ['bugfix/0.x-description'];
    yield ['bugfix/0.1.x-description'];
    yield ['bugfix/0.1.2.x-description'];

    yield ['project/description'];
    yield ['project/Description'];
    yield ['project/Description-With-Hyphens'];
    yield ['project/123-description'];
    yield ['project/123-Description'];
    yield ['project/1.x'];
    yield ['project/0.x'];
    yield ['project/0.1.x'];
    yield ['project/0.1.2.x'];
    yield ['project/1.x-description'];
    yield ['project/0.x-description'];
    yield ['project/0.1.x-description'];
    yield ['project/0.1.2.x-description'];

    // #;< VORTEX_DEV
    // Vortex version-development branches.
    yield ['2.x'];
    yield ['3.x'];
    yield ['10.x'];
    // #;> VORTEX_DEV.
    // Negative branches.
    yield ['something', FALSE];
    yield ['premain', FALSE];
    yield ['premaster', FALSE];
    yield ['predevelop', FALSE];
    yield ['mainpost', FALSE];
    yield ['masterpost', FALSE];
    yield ['developpost', FALSE];
    yield ['premainpost', FALSE];
    yield ['premasterpost', FALSE];
    yield ['predeveloppost', FALSE];

    yield ['preci', FALSE];
    yield ['precipost', FALSE];

    yield ['deps/something', FALSE];
    yield ['deps', FALSE];
    yield ['predeps', FALSE];
    yield ['depspost', FALSE];
    yield ['predepspost', FALSE];

    yield ['feature', FALSE];
    yield ['release', FALSE];
    yield ['hotfix', FALSE];
    yield ['prefeature', FALSE];
    yield ['prerelease', FALSE];
    yield ['prehotfix', FALSE];
    yield ['featurepost', FALSE];
    yield ['releasepost', FALSE];
    yield ['hotfixpost', FALSE];
    yield ['prefeaturepost', FALSE];
    yield ['prereleasepost', FALSE];
    yield ['prehotfixpost', FALSE];

    yield ['release/123', FALSE];
    yield ['release/123.456', FALSE];
    yield ['hotfix/123', FALSE];
    yield ['hotfix/123.456', FALSE];

    yield ['release/202-04-17', FALSE];
    yield ['release/2023-4-17', FALSE];
    yield ['release/2023-04-1', FALSE];
    yield ['release/pre2023-04-17', FALSE];
    yield ['release/2023-04-17post', FALSE];
    yield ['release/pre2023-04-17post', FALSE];

    yield ['hotfix/202-04-17', FALSE];
    yield ['hotfix/2023-4-17', FALSE];
    yield ['hotfix/2023-04-1', FALSE];
    yield ['hotfix/pre2023-04-17', FALSE];
    yield ['hotfix/2023-04-17post', FALSE];
    yield ['hotfix/pre2023-04-17post', FALSE];

    yield ['release/123.456.789-something', FALSE];
    yield ['release/123.456.789-rc', FALSE];
    yield ['release/123.456.789-rc123', FALSE];
    yield ['release/123.456.789-rc-123', FALSE];
    yield ['release/123.456.789-prerc123', FALSE];
    yield ['release/123.456.789-rcpost123', FALSE];
    yield ['release/123.456.789-prercpost123', FALSE];
    yield ['release/123.456.789-rc123something', FALSE];
    yield ['release/123.456.789-rc.123something', FALSE];
    yield ['release/123.456.789-rc.123-something', FALSE];

    yield ['hotfix/123.456.789-something', FALSE];
    yield ['hotfix/123.456.789-rc', FALSE];
    yield ['hotfix/123.456.789-rc123', FALSE];
    yield ['hotfix/123.456.789-rc-123', FALSE];
    yield ['hotfix/123.456.789-prerc123', FALSE];
    yield ['hotfix/123.456.789-rcpost123', FALSE];
    yield ['hotfix/123.456.789-prercpost123', FALSE];
    yield ['hotfix/123.456.789-rc123something', FALSE];
    yield ['hotfix/123.456.789-rc.123something', FALSE];
    yield ['hotfix/123.456.789-rc.123-something', FALSE];

    yield ['prefeature/something', FALSE];
    yield ['prefbugfix/something', FALSE];
    yield ['prerelease/something', FALSE];
    yield ['prehotfix/something', FALSE];
    yield ['featurepost/something', FALSE];
    yield ['bugfixpost/something', FALSE];
    yield ['releasepost/something', FALSE];
    yield ['hotfixpost/something', FALSE];
    yield ['prefeaturepost/something', FALSE];
    yield ['prebugfixpost/something', FALSE];
    yield ['prereleasepost/something', FALSE];
    yield ['prehotfixpost/something', FALSE];
    yield ['preproject/something', FALSE];
    yield ['projectpost/something', FALSE];
  }

  /**
   * Tests for deploy tag regex.
   *
   * @see https://semver.org/
   */
  #[DataProvider('dataProviderDeployTagRegex')]
  public function testDeployTagRegex(string $branch, bool $expected = TRUE): void {
    $pattern = $this->getWorkflowJob('deploy-tags')['filters']['tags']['only'];
    $result = preg_match($pattern, $branch);
    $this->assertEquals($expected, $result);
  }

  /**
   * Data provider for testDeployTagRegex().
   */
  public static function dataProviderDeployTagRegex(): \Iterator {
    // Positive tags.
    yield ['1.2.3'];
    yield ['1.2.3-rc.123'];
    yield ['2023-04-17'];
    yield ['2023-04-17.123'];

    // Negative tags.
    yield ['123', FALSE];
    yield ['123.456', FALSE];
    yield ['1.2.3-rc123', FALSE];
    yield ['1.2.3-rc.123post', FALSE];
    yield ['1.2.3-prerc.123', FALSE];
    yield ['1.2.3-rcpost.123', FALSE];
    yield ['1.2.3-prercpost.123', FALSE];

    yield ['202-04-17', FALSE];
    yield ['2023-0-17', FALSE];
    yield ['2023-04-1', FALSE];
    yield ['pre2023-04-17', FALSE];
    yield ['2023-04-17post', FALSE];
    yield ['pre2023-04-17post', FALSE];
    yield ['2023-04-17.123.', FALSE];
    yield ['2023-04-17.pre123', FALSE];
    yield ['2023-04-17.pre123post', FALSE];
    yield ['2023-04-17.123post', FALSE];
  }

  /**
   * Tests that a deployment waits for every job that checks the code.
   */
  #[DataProvider('dataProviderDeployRequires')]
  public function testDeployRequires(string $name): void {
    // Only the split pipeline has a 'build' job.
    $expected = isset($this->config['jobs']['build']) ? ['build', 'lint', 'test'] : ['lint', 'test'];

    $this->assertSame($expected, $this->getWorkflowJob($name)['requires']);
  }

  /**
   * Data provider for testDeployRequires().
   */
  public static function dataProviderDeployRequires(): \Iterator {
    yield ['deploy'];
    yield ['deploy-tags'];
  }

  // #;< !PROVISION_TYPE_PROFILE
  /**
   * Tests that a refresh run only refreshes the database.
   */
  public function testRefreshRun(): void {
    $parameter = '<< pipeline.parameters.refresh_database >>';

    $this->assertFalse($this->config['parameters']['refresh_database']['default']);

    $this->assertSame(['not' => $parameter], $this->config['workflows']['build-test-deploy']['when']);
    $this->assertSame($parameter, $this->config['workflows']['refresh-database']['when']);
    // The split pipeline makes its database image in the 'build' job.
    $expected = isset($this->config['jobs']['build']) ? ['build'] : ['refresh-database'];
    $this->assertSame($expected, array_map(static fn(array $job): string => (string) key($job), $this->config['workflows']['refresh-database']['jobs']));
  }

  // #;< !DB_FETCH_SOURCE_CONTAINER_REGISTRY
  /**
   * Tests that only the refresh run saves the database cache.
   */
  public function testDatabaseCacheIsSavedByRefresh(): void {
    $jobs = array_filter($this->config['jobs'], static fn(array $job): bool => array_filter($job['steps'], static fn(mixed $step): bool => is_array($step) && isset($step['save_cache'])) !== []);

    // The split pipeline passes its images through the registry.
    $expected = isset($this->config['jobs']['build']) ? [] : ['refresh-database'];
    $this->assertSame($expected, array_keys($jobs));
  }

  // #;> !DB_FETCH_SOURCE_CONTAINER_REGISTRY
  // #;> !PROVISION_TYPE_PROFILE
  /**
   * Tests that filter patterns are within the supported length.
   */
  #[DataProvider('dataProviderFilterPatternLength')]
  public function testFilterPatternLength(string $pattern): void {
    $regex = preg_match('#^/(.*)/$#', $pattern, $matches) === 1 ? $matches[1] : $pattern;

    $this->assertLessThanOrEqual(static::FILTER_PATTERN_MAX_LENGTH, strlen($regex));
  }

  /**
   * Data provider for testFilterPatternLength().
   */
  public static function dataProviderFilterPatternLength(): \Iterator {
    foreach (static::collectFilterPatterns(static::loadConfig()) as $path => $pattern) {
      yield $path => [$pattern];
    }
  }

  /**
   * Collects the patterns of every workflow filter in the config.
   *
   * @param mixed $config
   *   Config structure to traverse.
   * @param string $path
   *   Path of the structure within the config, used to label the patterns.
   * @param bool $is_filter
   *   Whether the structure is within a filter.
   *
   * @return array<string, string>
   *   Patterns keyed by their path within the config.
   */
  protected static function collectFilterPatterns(mixed $config, string $path = '', bool $is_filter = FALSE): array {
    if (!is_array($config)) {
      return $is_filter ? [$path . ': ' . $config => (string) $config] : [];
    }

    $patterns = [];

    foreach ($config as $key => $value) {
      $child = $path === '' ? (string) $key : $path . '.' . $key;
      $patterns += static::collectFilterPatterns($value, $child, $is_filter || $key === 'filters');
    }

    return $patterns;
  }

  /**
   * Get the configuration of a 'build-test-deploy' workflow job by its name.
   *
   * Looks the job up by name rather than by position, so the assertions stay
   * correct regardless of how many other jobs surround it in the workflow.
   *
   * @param string $name
   *   The job name (the single key of a workflow job entry).
   *
   * @return mixed
   *   The job configuration.
   */
  protected function getWorkflowJob(string $name): mixed {
    $jobs = $this->config['workflows']['build-test-deploy']['jobs'];

    foreach ($jobs as $job) {
      if (is_array($job) && array_key_exists($name, $job)) {
        return $job[$name];
      }
    }

    throw new \RuntimeException(sprintf('Job "%s" not found in the build-test-deploy workflow.', $name));
  }

}
