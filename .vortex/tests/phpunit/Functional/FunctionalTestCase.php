<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Functional;

use AlexSkrypnyk\File\File;
use AlexSkrypnyk\File\Testing\DirectoryAssertionsTrait;
use AlexSkrypnyk\File\Testing\FileAssertionsTrait;
use AlexSkrypnyk\PhpunitHelpers\Traits\AssertArrayTrait;
use AlexSkrypnyk\PhpunitHelpers\Traits\EnvTrait;
use AlexSkrypnyk\PhpunitHelpers\Traits\LocationsTrait;
use AlexSkrypnyk\PhpunitHelpers\UnitTestCase;
use DrevOps\Vortex\Tests\Traits\GitTrait;
use DrevOps\Vortex\Tests\Traits\HelpersTrait;
use DrevOps\Vortex\Tests\Traits\ProcessTrait;
use DrevOps\Vortex\Tests\Traits\SutTrait;
use PHPUnit\Framework\TestStatus\Error;
use PHPUnit\Framework\TestStatus\Failure;

class FunctionalTestCase extends UnitTestCase {

  use AssertArrayTrait;
  use DirectoryAssertionsTrait;
  use EnvTrait;
  use FileAssertionsTrait;
  use GitTrait;
  use HelpersTrait;
  use LocationsTrait;
  use ProcessTrait;
  use SutTrait;

  protected function setUp(): void {
    // Initialize locations with the project root as the base directory.
    self::locationsInit(File::cwd() . '/../..');

    // Test assertions are 'Star Wars'-themed, so the SUT directory is given
    // a name the installer gathers the answers from.
    static::$sut = static::locationsMkdir(static::$workspace . '/star_wars');

    // A test that installs another stack sets its own layout.
    $this->resetSutLayout();

    // The export takes only the committed state, so changes under test must
    // be committed first.
    $this->fixtureExportCodebase(static::$root, static::$repo);

    $this->logSetVerbose(TRUE);

    $this->processStreamingOutput = static::isDebug();

    static::$logStepMethodPrefix = 'subtest';

    static::logSection('TEST START | ' . $this->name(), double_border: TRUE);

    chdir(static::$sut);
  }

  protected function tearDown(): void {
    static::logSection('TEST DONE | ' . $this->name(), double_border: TRUE);

    $test_failed = $this->status() instanceof Failure || $this->status() instanceof Error;

    // Collect SUT test artifacts before cleanup.
    $this->collectSutArtifacts($test_failed);

    if ($test_failed) {
      $this->logNote('Skipping cleanup as test has failed.');
      $this->log(static::locationsInfo());
    }
    elseif (static::isDebug()) {
      $this->logNote('Skipping cleanup as debug mode is on.');
      $this->log(static::locationsInfo());
    }
    else {
      $this->removeMountedPublicFiles();
      $this->dockerCleanup();
      $this->processTearDown();
    }

    parent::tearDown();
  }

  protected function collectSutArtifacts(bool $test_failed): void {
    // On failure, containers are still running but syncToHost() may not have
    // been called before the failure. Try to sync artifacts from the container.
    if ($test_failed && !$this->volumesMounted()) {
      try {
        $this->syncToHost('.logs');
      }
      catch (\Throwable) {
        // Ignore - container may not be running or .logs may not exist.
      }
    }

    $sut_logs = static::$sut . '/.logs';
    if (!is_dir($sut_logs)) {
      return;
    }

    $class_name = (new \ReflectionClass($this))->getShortName();
    $test_id = $class_name . '_' . $this->name() . '_' . uniqid();
    $test_id = (string) preg_replace('/[^a-zA-Z0-9_-]/', '_', $test_id);

    $dest = dirname(__DIR__, 2) . '/.logs/sut/' . $test_id;
    File::copy($sut_logs, $dest);

    $this->logNote('SUT test artifacts copied to: ' . $dest);
  }

  /**
   * {@inheritdoc}
   */
  public static function locationsFixturesDir(): string {
    return '.vortex/tests/phpunit/Fixtures';
  }

  public function fixtureExportCodebase(string $src, string $dst): void {
    $current_dir = File::cwd();
    if (!File::exists($dst)) {
      throw new \RuntimeException('Fixture export destination directory does not exist: ' . $dst);
    }
    chdir($src);
    shell_exec(sprintf('git archive --format=tar HEAD | (cd %s && tar -xf -)', escapeshellarg($dst)));
    chdir($current_dir);
  }

  /**
   * {@inheritdoc}
   */
  public static function isDebug(): bool {
    return !empty(getenv('TEST_VORTEX_DEBUG')) || parent::isDebug();
  }

  /**
   * {@inheritdoc}
   */
  public function ignoredPaths(): array {
    return [
      '.7z',
      '.avif',
      '.bz2',
      '.gz',
      '.heic',
      '.heif',
      '.pdf',
      '.rar',
      '.tar',
      '.woff',
      '.woff2',
      '.xz',
      '.zip',
      '.bmp',
      '.gif',
      '.ico',
      '.jpeg',
      '.jpg',
      '.png',
      '.svg',
      '.svgz',
      '.tif',
      '.tiff',
      '.webp',
      '/core/',
      '/libraries/',
      '/modules/contrib/',
      'modules.README.txt',
      'modules/README.txt',
      '/themes/contrib/',
      'themes.README.txt',
      'themes/README.txt',
    ];
  }

  /**
   * Remove the public files of the Quant Hosting stack from the host.
   *
   * Docker creates the mounted public files directory as root, so its content
   * can only be removed from within the container. The emptied directory is
   * then removed with the workspace.
   */
  protected function removeMountedPublicFiles(): void {
    if (static::$sutAppDir === '' || !$this->volumesMounted() || !is_dir(static::$sut)) {
      return;
    }

    shell_exec(sprintf('cd %s && docker compose exec -T --user root cli find %s -mindepth 1 -delete > /dev/null 2>&1', escapeshellarg(static::$sut), escapeshellarg($this->containerPath($this->app('web/sites/default/files')))));
  }

  public function dockerCleanup(): void {
    shell_exec(sprintf('docker compose -p %s down --remove-orphans --volumes --timeout 1 > /dev/null 2>&1', escapeshellarg(basename(static::$sut))));
  }

}
