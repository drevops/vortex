<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts\Handlers;

use DrevOps\VortexCustomizer\Utils\File;

class Pipeline extends AbstractHandler {

  const COMBINED = 'combined';

  const SPLIT = 'split';

  /**
   * CI providers that have pipelines.
   */
  const array PROVIDERS = [CiProvider::GITHUB_ACTIONS, CiProvider::CIRCLECI];

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Pipeline';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use ⬆ and ⬇ to select the pipeline. The split one needs a database image.';
  }

  /**
   * {@inheritdoc}
   *
   * The split pipeline passes the database between its jobs in an image, so it
   * is offered only with the data flow that has one.
   */
  public function options(array $responses): ?array {
    $options = [
      self::COMBINED => 'Combined: every job builds the site',
      self::SPLIT => 'Split: 1 job builds the images for the others',
    ];

    if (!array_key_exists(CiProvider::id(), $responses)) {
      return $options;
    }

    $is_image = ($responses[DataFlow::id()] ?? NULL) === DataFlow::SANITIZED_PUSH_IMAGE;
    unset($options[$is_image ? self::COMBINED : self::SPLIT]);

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function dependsOn(): ?array {
    return [CiProvider::id() => static::PROVIDERS];
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRun(array $responses): bool {
    return in_array($responses[CiProvider::id()] ?? NULL, static::PROVIDERS, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return ($responses[DataFlow::id()] ?? NULL) === DataFlow::SANITIZED_PUSH_IMAGE ? self::SPLIT : self::COMBINED;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    if (!$this->isInstalled()) {
      return NULL;
    }

    $has_combined = is_readable($this->dstDir . '/.github/workflows/build-test-deploy.combined.yml');
    $has_split = is_readable($this->dstDir . '/.github/workflows/build-test-deploy.split.yml');

    $pipeline = NULL;
    if ($has_combined !== $has_split) {
      $pipeline = $has_split ? self::SPLIT : self::COMBINED;
    }
    elseif (!$has_combined && is_readable($this->dstDir . '/.circleci/config.yml')) {
      // CircleCI has 1 name for its configuration, so only the content tells
      // the pipelines apart.
      $pipeline = File::contains($this->dstDir . '/.circleci/config.yml', 'VORTEX_CI_IMAGE_REPOSITORY') ? self::SPLIT : self::COMBINED;
    }

    // A pipeline that the data flow does not allow is not an answer.
    return $pipeline !== NULL && array_key_exists($pipeline, (array) $this->options($this->responses ?? [])) ? $pipeline : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $is_split = $this->getResponseAsString() === self::SPLIT;

    if (($this->responses[CiProvider::id()] ?? NULL) === CiProvider::CIRCLECI) {
      $this->processCircleci($is_split);

      return;
    }

    $this->processGithubActions($is_split);
  }

  /**
   * Keep the chosen workflow of GitHub Actions and link the badge to it.
   */
  protected function processGithubActions(bool $is_split): void {
    $dir = $this->tmpDir . '/.github/workflows';
    $combined = 'build-test-deploy.combined.yml';
    $split = 'build-test-deploy.split.yml';
    [$kept, $removed] = $is_split ? [$split, $combined] : [$combined, $split];

    // An installed project has only 1 of the files, and it must not lose it.
    if (!file_exists($dir . '/' . $kept)) {
      return;
    }

    File::remove($dir . '/' . $removed);

    // The labels tell the 2 pipelines of the template apart.
    if ($is_split) {
      File::replaceContentInFile($dir . '/' . $split, ' (split)', '');
    }

    foreach (['README.dist.md', 'README.md'] as $file) {
      if (file_exists($this->tmpDir . '/' . $file)) {
        File::replaceContentInFile($this->tmpDir . '/' . $file, $removed, $kept);
      }
    }
  }

  /**
   * Put the chosen configuration of CircleCI in place.
   */
  protected function processCircleci(bool $is_split): void {
    $split = $this->tmpDir . '/.circleci/config.split.yml';
    $test = $this->tmpDir . '/tests/phpunit/CircleCiSplitConfigTest.php';

    // An installed project already has 1 configuration.
    if (!file_exists($split)) {
      return;
    }

    if (!$is_split) {
      File::remove($split);
      File::remove($test);

      return;
    }

    rename($split, $this->tmpDir . '/.circleci/config.yml');
    File::replaceContentInFile($test, 'config.split.yml', 'config.yml');
  }

}
