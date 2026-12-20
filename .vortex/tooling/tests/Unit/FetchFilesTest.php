<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class FetchFilesTest extends UnitTestCase {

  /**
   * Path to the src directory.
   */
  protected static string $srcDir;

  protected function setUp(): void {
    parent::setUp();

    self::$srcDir = (string) realpath(__DIR__ . '/../../src');

    $this->envSetMultiple([
      'VORTEX_FETCH_FILES_SOURCE' => 'url',
      'VORTEX_FETCH_FILES_PROCEED' => '1',
      'VORTEX_FETCH_FILES_DIR' => self::$tmp . '/files',
      'VORTEX_FETCH_FILES_SEMAPHORE' => '',
    ]);
  }

  public function testProceedNotSet(): void {
    $this->envSet('VORTEX_FETCH_FILES_PROCEED', '0');

    $this->runScriptEarlyPass('src/vortex-fetch-files', 'Skipped files fetch as VORTEX_FETCH_FILES_PROCEED is not set to 1.');
  }

  public function testUnsupportedSource(): void {
    $this->envSet('VORTEX_FETCH_FILES_SOURCE', 'ftp');

    $this->runScriptError('src/vortex-fetch-files', 'Unsupported files source "ftp" in VORTEX_FETCH_FILES_SOURCE. Use one of: url, acquia, lagoon, none.');
  }

  public function testNoneSource(): void {
    $this->envSet('VORTEX_FETCH_FILES_SOURCE', 'none');

    $this->runScriptEarlyPass('src/vortex-fetch-files', 'Skipped fetching as VORTEX_FETCH_FILES_SOURCE is set to "none".');
  }

  #[DataProvider('dataProviderSource')]
  public function testSource(string $source, string $script): void {
    $this->envSetMultiple([
      'VORTEX_FETCH_FILES_SOURCE' => $source,
      'VORTEX_FETCH_FILES_SEMAPHORE' => self::$tmp . '/semaphore',
    ]);

    $this->mockPassthru(['cmd' => self::$srcDir . '/' . $script, 'result_code' => 0]);

    $output = $this->runScript('src/vortex-fetch-files');

    $this->assertStringContainsString('Started files fetch.', $output);
    $this->assertStringContainsString(sprintf('Created directory %s/files.', self::$tmp), $output);
    $this->assertStringContainsString(sprintf('Fetched files from the "%s" source.', $source), $output);
    $this->assertStringContainsString('Finished files fetch.', $output);
    $this->assertDirectoryExists(self::$tmp . '/files');
    $this->assertFileExists(self::$tmp . '/semaphore');
    $this->assertSame(self::$tmp . '/files', getenv('VORTEX_FETCH_FILES_DIR'));
  }

  public static function dataProviderSource(): array {
    return [
      'url' => ['url', 'vortex-fetch-files-url'],
      'acquia' => ['acquia', 'vortex-fetch-files-acquia'],
      'lagoon' => ['lagoon', 'vortex-fetch-files-lagoon'],
    ];
  }

  public function testDefaultDirFromWebroot(): void {
    $this->envUnset('VORTEX_FETCH_FILES_DIR');
    $this->envSet('WEBROOT', 'docroot');

    mkdir(self::$tmp . '/docroot/sites/default/files', 0755, TRUE);

    $this->mockPassthru(['cmd' => self::$srcDir . '/vortex-fetch-files-url', 'result_code' => 0]);

    $output = $this->runScript('src/vortex-fetch-files', NULL, self::$tmp);

    $this->assertStringNotContainsString('Created directory', $output);
    $this->assertStringContainsString('Finished files fetch.', $output);
    $this->assertSame('./docroot/sites/default/files', getenv('VORTEX_FETCH_FILES_DIR'));
  }

  public function testSourceFails(): void {
    $this->mockPassthru(['cmd' => self::$srcDir . '/vortex-fetch-files-url', 'result_code' => 1]);

    $this->runScriptError('src/vortex-fetch-files', 'Failed to fetch files from source "url".');
  }

}
