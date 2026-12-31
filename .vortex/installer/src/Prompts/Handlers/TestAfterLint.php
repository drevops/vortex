<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\Yaml;
use Symfony\Component\Yaml\Exception\ParseException;

/**
 * Start the 'build' CI job only after the 'lint' job passes.
 *
 * Adds the 'lint' job to the dependencies of the 'build' job, which builds and
 * tests the site. CI providers resolve job dependencies before they read
 * project variables, so the dependency is written into the configuration.
 */
class TestAfterLint extends AbstractHandler {

  const GHA_CONFIG = '/.github/workflows/build-test-deploy.yml';

  const CIRCLECI_CONFIG = '/.circleci/config.yml';

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    return 105;
  }

  /**
   * {@inheritdoc}
   */
  public function addedAfter(): string {
    return '1.42.0';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Start tests only after linting passes?';
  }

  /**
   * {@inheritdoc}
   */
  public static function description(array $responses): ?string {
    return <<<DOC
The CI job that builds and tests the site runs alongside the `lint` job by default, so every test still runs when the code does not pass linting.

Waiting for the `lint` job saves those runner minutes. A passing run takes longer when linting outlasts the database job.
DOC;
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Saves runner minutes when linting does not pass, but passing runs can take longer.';
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function dependsOn(): ?array {
    return [CiProvider::id() => [CiProvider::GITHUB_ACTIONS, CiProvider::CIRCLECI]];
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRun(array $responses): bool {
    return in_array($responses[CiProvider::id()] ?? NULL, [CiProvider::GITHUB_ACTIONS, CiProvider::CIRCLECI], TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    if (!$this->isInstalled()) {
      return NULL;
    }

    try {
      if (File::exists($this->destinationDir . self::GHA_CONFIG)) {
        $config = Yaml::parseFile($this->destinationDir . self::GHA_CONFIG);

        return in_array('lint', (array) ($config['jobs']['build']['needs'] ?? []), TRUE);
      }

      if (File::exists($this->destinationDir . self::CIRCLECI_CONFIG)) {
        $config = Yaml::parseFile($this->destinationDir . self::CIRCLECI_CONFIG);
        $builds = array_column($config['workflows']['commit']['jobs'] ?? [], 'build');

        $requires = $builds[0]['requires'] ?? [];

        // CircleCI also accepts a job with the statuses that satisfy it.
        return array_filter($requires, fn(mixed $job): bool => $job === 'lint' || (is_array($job) && (array) ($job['lint'] ?? []) === ['success'])) !== [];
      }
    }
    catch (ParseException) {
      return NULL;
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    if ($this->response !== TRUE) {
      return;
    }

    $has_database = ($this->responses[ProvisionType::id()] ?? NULL) !== ProvisionType::PROFILE;

    // CiProvider has already removed the configuration of the other provider.
    if (File::exists($this->tmpDir . self::GHA_CONFIG)) {
      $search = <<<'YAML'
    #;< !PROVISION_TYPE_PROFILE
    needs: fetch-database
    #;> !PROVISION_TYPE_PROFILE

YAML;
      $replace = $has_database ? "    needs: [fetch-database, lint]\n" : "    needs: lint\n";
      File::replaceContentInFile($this->tmpDir . self::GHA_CONFIG, $search, $replace);
    }

    if (File::exists($this->tmpDir . self::CIRCLECI_CONFIG)) {
      $search = <<<'YAML'
          #;< !PROVISION_TYPE_PROFILE
          requires:
            - fetch-database
          #;> !PROVISION_TYPE_PROFILE

YAML;
      $replace = "          requires:\n" . ($has_database ? "            - fetch-database\n" : '') . "            - lint\n";
      File::replaceContentInFile($this->tmpDir . self::CIRCLECI_CONFIG, $search, $replace);
    }
  }

}
