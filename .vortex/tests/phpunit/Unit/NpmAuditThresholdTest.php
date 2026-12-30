<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Unit;

use AlexSkrypnyk\File\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

/**
 * Tests that the npm audit steps fail when no severity threshold is set.
 */
class NpmAuditThresholdTest extends TestCase {

  /**
   * CI configuration files with the npm audit steps.
   */
  const FILES = ['.github/workflows/audit.yml', '.circleci/config.yml'];

  /**
   * Directory of each audited tree, keyed by the name of its audit step.
   */
  const STEPS = [
    'Audit npm packages' => '',
    'Audit npm packages of the theme' => 'web/themes/custom/test_theme',
  ];

  /**
   * Temporary directory that stands in for the project root.
   */
  protected string $directory;

  protected function setUp(): void {
    parent::setUp();

    $this->directory = dirname(__DIR__, 4) . '/.artifacts/tmp/npm-audit-' . uniqid();
    File::dump($this->directory . '/bin/npx', "#!/usr/bin/env bash\necho \"npx called in \${PWD##*/}: \$*\"\nexit \"\${NPX_EXIT_CODE}\"\n");
    chmod($this->directory . '/bin/npx', 0755);
  }

  protected function tearDown(): void {
    File::rmdir($this->directory);

    parent::tearDown();
  }

  #[DataProvider('dataProviderThreshold')]
  public function testThreshold(string $file, string $step, ?string $config, bool $is_audited): void {
    $process = $this->runStep($file, $step, $config);

    if ($is_audited) {
      $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
      $this->assertStringContainsString('--config package-audit.jsonc', $process->getOutput());
      $this->assertStringNotContainsString('No severity threshold', $process->getOutput());

      return;
    }

    $path = ltrim(self::STEPS[$step] . '/package-audit.jsonc', '/');
    $this->assertSame(1, $process->getExitCode());
    $this->assertStringContainsString(sprintf("No severity threshold is set in '%s'. Add '\"high\": true' to it.", $path), $process->getOutput());
    $this->assertStringNotContainsString('npx called', $process->getOutput());
  }

  public static function dataProviderThreshold(): \Iterator {
    $root = dirname(__DIR__, 4);

    $configs = [
      'shipped root file' => [File::read($root . '/package-audit.jsonc'), TRUE],
      'shipped theme file' => [File::read($root . '/web/themes/custom/your_site_theme/package-audit.jsonc'), TRUE],
      'low' => ["{\n  \"low\": true\n}\n", TRUE],
      'moderate' => ["{\n  \"moderate\" : true\n}\n", TRUE],
      'critical' => ["{\n  \"critical\":true\n}\n", TRUE],
      'single line' => ['{"allowlist": [], "high": true}', TRUE],
      'allowlist only' => ["{\n  \"allowlist\": [\"GHSA-1111-1111-1111\"]\n}\n", FALSE],
      'threshold turned off' => ["{\n  \"high\": false\n}\n", FALSE],
      'threshold commented out' => ["{\n  // \"high\": true,\n  \"allowlist\": []\n}\n", FALSE],
      'threshold in a trailing comment' => ["{\n  \"allowlist\": [] // \"high\": true\n}\n", FALSE],
      'empty file' => ['', FALSE],
      'missing file' => [NULL, FALSE],
    ];

    foreach (self::FILES as $file) {
      foreach (array_keys(self::STEPS) as $step) {
        foreach ($configs as $name => [$config, $is_audited]) {
          yield sprintf('%s, %s, %s', $file, $step, $name) => [$file, $step, $config, $is_audited];
        }
      }
    }
  }

  #[DataProvider('dataProviderAuditFailure')]
  public function testAuditFailure(string $file, string $step): void {
    $process = $this->runStep($file, $step, '{"high": true}', ['NPX_EXIT_CODE' => '1']);

    $this->assertSame(1, $process->getExitCode());
    $this->assertStringContainsString('npx called', $process->getOutput());
  }

  public static function dataProviderAuditFailure(): \Iterator {
    foreach (self::FILES as $file) {
      foreach (array_keys(self::STEPS) as $step) {
        yield sprintf('%s, %s', $file, $step) => [$file, $step];
      }
    }
  }

  #[DataProvider('dataProviderIgnoredFailure')]
  public function testIgnoredFailure(string $step, string $config, string $expected): void {
    $process = $this->runStep('.circleci/config.yml', $step, $config, ['NPX_EXIT_CODE' => '1', 'VORTEX_CI_NPM_AUDIT_IGNORE_FAILURE' => '1']);

    $this->assertSame(0, $process->getExitCode());
    $this->assertStringContainsString($expected, $process->getOutput());
  }

  public static function dataProviderIgnoredFailure(): \Iterator {
    foreach (array_keys(self::STEPS) as $step) {
      yield $step . ', advisory found' => [$step, '{"high": true}', 'npx called'];

      yield $step . ', no threshold' => [$step, '{"allowlist": []}', 'No severity threshold'];
    }
  }

  /**
   * Runs an audit step the way a CI provider runs it, with 'npx' mocked.
   *
   * @param string $file
   *   The CI configuration file.
   * @param string $step
   *   The name of the step.
   * @param string|null $config
   *   The content of 'package-audit.jsonc', or NULL to leave the file out.
   * @param array<string, string> $env
   *   Additional environment variables.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function runStep(string $file, string $step, ?string $config, array $env = []): Process {
    $audited = rtrim($this->directory . '/' . self::STEPS[$step], '/');
    File::mkdir($audited);

    if ($config !== NULL) {
      File::dump($audited . '/package-audit.jsonc', $config);
    }

    $process = new Process(['bash', '--noprofile', '--norc', '-eo', 'pipefail', '-c', $this->stepCommand($file, $step)], $this->directory, $env + [
      'PATH' => $this->directory . '/bin:' . getenv('PATH'),
      'WEBROOT' => 'web',
      'DRUPAL_THEME' => 'test_theme',
      'NPX_EXIT_CODE' => '0',
      'VORTEX_CI_NPM_AUDIT_IGNORE_FAILURE' => '0',
    ]);
    $process->run();

    return $process;
  }

  /**
   * Returns the command of a step of the 'audit' job.
   */
  protected function stepCommand(string $file, string $name): string {
    $config = Yaml::parseFile(dirname(__DIR__, 4) . '/' . $file);
    $jobs = is_array($config) ? ($config['jobs'] ?? NULL) : NULL;
    $job = is_array($jobs) ? ($jobs['audit'] ?? NULL) : NULL;
    $steps = is_array($job) ? ($job['steps'] ?? NULL) : NULL;

    if (!is_array($steps)) {
      $this->fail(sprintf('The "%s" file has no "audit" job with steps.', $file));
    }

    foreach ($steps as $step) {
      if (!is_array($step)) {
        continue;
      }

      // CircleCI nests the name and the command of a step under 'run'.
      $definition = is_array($step['run'] ?? NULL) ? $step['run'] : $step;
      $command = $definition['command'] ?? $definition['run'] ?? NULL;

      if (($definition['name'] ?? NULL) === $name && is_string($command)) {
        return $command;
      }
    }

    $this->fail(sprintf('The "%s" file has no "%s" step with a command.', $file, $name));
  }

}
