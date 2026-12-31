<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use AlexSkrypnyk\PhpunitHelpers\Traits\EnvTrait;
use AlexSkrypnyk\PhpunitHelpers\Traits\StringTrait;
use AlexSkrypnyk\PhpunitHelpers\UnitTestCase as UpstreamUnitTestCase;
use DrevOps\VortexTooling\Tests\Traits\MockTrait;
use DrevOps\VortexTooling\Tests\Traits\ProgramTrait;

/**
 * Abstract base class for unit tests with helper methods.
 */
abstract class UnitTestCase extends UpstreamUnitTestCase {

  use MockTrait;
  use EnvTrait;
  use ProgramTrait;
  use StringTrait;

  /**
   * Search path for executables to return to after a test.
   */
  protected string $originalPath;

  /**
   * Home directory to return to after a test.
   */
  protected ?string $originalHome;

  protected function setUp(): void {
    parent::setUp();

    $this->originalPath = (string) getenv('PATH');
    $this->originalHome = getenv('HOME') ?: NULL;

    // Unset variables of the host that the commands would read.
    self::envUnsetPrefix('S3_');
    self::envUnsetPrefix('LAGOON_');
    self::envUnsetPrefix('NEWRELIC_');
    self::envUnsetPrefix('DOCKER_');
    self::envUnsetPrefix('DATABASE_');
    self::envUnsetPrefix('DRUPAL_');
    self::envUnsetPrefix('COMPOSE_');
    self::envUnsetMultiple([
      'GITHUB_TOKEN',
    ]);
  }

  protected function tearDown(): void {
    self::envReset();
    // The reset removes a changed variable instead of restoring it.
    putenv('PATH=' . $this->originalPath);
    putenv($this->originalHome === NULL ? 'HOME' : 'HOME=' . $this->originalHome);

    parent::tearDown();
  }

  /**
   * Create a directory structure from a nested array definition.
   *
   * @param string $base_path
   *   Directory to create the structure under.
   * @param array $structure
   *   Nested array where a string value is a file with that content and an
   *   array value is a subdirectory.
   */
  protected function createDirectoryStructure(string $base_path, array $structure): void {
    if (!is_dir($base_path)) {
      mkdir($base_path, 0755, TRUE);
    }

    foreach ($structure as $name => $content) {
      $path = $base_path . '/' . $name;
      if (is_array($content)) {
        mkdir($path, 0755, TRUE);
        $this->createDirectoryStructure($path, $content);
      }
      else {
        file_put_contents($path, $content);
      }
    }
  }

}
