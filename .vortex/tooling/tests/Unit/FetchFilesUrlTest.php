<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class FetchFilesUrlTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envSetMultiple([
      'VORTEX_FETCH_FILES_URL' => 'https://example.com/files.tar.gz',
      'VORTEX_FETCH_FILES_DIR' => self::$tmp . '/files',
      'VORTEX_FETCH_FILES_TMP_DIR' => self::$tmp . '/tmp',
    ]);
  }

  public function testMissingUrl(): void {
    $this->envUnset('VORTEX_FETCH_FILES_URL');

    $this->runScriptError('src/vortex-fetch-files-url', 'Missing required value for VORTEX_FETCH_FILES_URL');
  }

  public function testMissingTar(): void {
    $this->mockCommandExists();
    $this->mockCommandMissing('tar');

    $this->runScriptError('src/vortex-fetch-files-url', "Command 'tar' is not available.");
  }

  public function testSuccess(): void {
    $this->mockCommandExists();

    $archive = self::$tmp . '/tmp/fetch-files-' . getmypid() . '.tar';

    $this->mockRequest('https://example.com/files.tar.gz', ['method' => 'GET'], ['body' => 'ARCHIVE']);
    $this->mockPassthru([
      'cmd' => sprintf('tar -xf %s -C %s', escapeshellarg($archive), escapeshellarg(self::$tmp . '/files')),
      'result_code' => 0,
    ]);

    $output = $this->runScript('src/vortex-fetch-files-url');

    $this->assertStringContainsString('Started files fetch from URL.', $output);
    $this->assertStringContainsString('Fetched files archive.', $output);
    $this->assertStringContainsString(sprintf('Extracted files archive into %s/files.', self::$tmp), $output);
    $this->assertStringContainsString('Finished files fetch from URL.', $output);
    $this->assertDirectoryExists(self::$tmp . '/files');
    $this->assertFileDoesNotExist($archive);
  }

  public function testDownloadFails(): void {
    $this->mockCommandExists();

    $this->mockRequest('https://example.com/files.tar.gz', ['method' => 'GET'], ['ok' => FALSE, 'status' => 404, 'body' => '']);

    $this->runScriptError('src/vortex-fetch-files-url', 'Unable to fetch files archive from the URL in VORTEX_FETCH_FILES_URL.');

    $this->assertFileDoesNotExist(self::$tmp . '/tmp/fetch-files-' . getmypid() . '.tar');
  }

  public function testExtractFails(): void {
    $this->mockCommandExists();

    $archive = self::$tmp . '/tmp/fetch-files-' . getmypid() . '.tar';

    $this->mockRequest('https://example.com/files.tar.gz', ['method' => 'GET'], ['body' => 'NOT AN ARCHIVE']);
    $this->mockPassthru([
      'cmd' => sprintf('tar -xf %s -C %s', escapeshellarg($archive), escapeshellarg(self::$tmp . '/files')),
      'result_code' => 2,
    ]);

    $this->runScriptError('src/vortex-fetch-files-url', sprintf('Unable to extract files archive into %s/files.', self::$tmp));
  }

  public function testUnableToCreateDir(): void {
    $this->mockCommandExists();

    // A file in place of the parent directory makes the directory impossible
    // to create.
    file_put_contents(self::$tmp . '/blocker', '');
    $this->envSet('VORTEX_FETCH_FILES_DIR', self::$tmp . '/blocker/files');

    $this->runScriptError('src/vortex-fetch-files-url', sprintf('Unable to create directory %s/blocker/files.', self::$tmp));
  }

}
