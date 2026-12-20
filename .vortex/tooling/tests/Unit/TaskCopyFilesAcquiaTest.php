<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class TaskCopyFilesAcquiaTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_KEY', 'test-key');
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_SECRET', 'test-secret');
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_APP_NAME', 'myapp');
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_SRC', 'prod');
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_DST', 'dev');
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_STATUS_RETRIES', '3');
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_STATUS_INTERVAL', '1');
  }

  public function testMissingKey(): void {
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_KEY', '');
    $this->envUnset('VORTEX_ACQUIA_KEY');

    $this->runScriptError('src/vortex-task-copy-files-acquia', 'Missing required value for VORTEX_TASK_COPY_FILES_ACQUIA_KEY');
  }

  public function testMissingSecret(): void {
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_SECRET', '');
    $this->envUnset('VORTEX_ACQUIA_SECRET');

    $this->runScriptError('src/vortex-task-copy-files-acquia', 'Missing required value for VORTEX_TASK_COPY_FILES_ACQUIA_SECRET');
  }

  public function testMissingAppName(): void {
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_APP_NAME', '');
    $this->envUnset('VORTEX_ACQUIA_APP_NAME');

    $this->runScriptError('src/vortex-task-copy-files-acquia', 'Missing required value for VORTEX_TASK_COPY_FILES_ACQUIA_APP_NAME');
  }

  public function testMissingSrc(): void {
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_SRC', '');

    $this->runScriptError('src/vortex-task-copy-files-acquia', 'Missing required value for VORTEX_TASK_COPY_FILES_ACQUIA_SRC');
  }

  public function testMissingDst(): void {
    $this->envSet('VORTEX_TASK_COPY_FILES_ACQUIA_DST', '');

    $this->runScriptError('src/vortex-task-copy-files-acquia', 'Missing required value for VORTEX_TASK_COPY_FILES_ACQUIA_DST');
  }

  public function testSuccess(): void {
    $this->mockSleep();

    $this->mockRequestMultiple([
      // Token.
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['body' => json_encode(['access_token' => 'test-token'])],
      ],
      // App UUID.
      [
        'url' => 'https://cloud.acquia.com/api/applications?filter=name%3Dmyapp',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['uuid' => 'app-uuid-123']]]])],
      ],
      // Source env ID.
      [
        'url' => 'https://cloud.acquia.com/api/applications/app-uuid-123/environments?filter=name%3Dprod',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['id' => 'env-src-id']]]])],
      ],
      // Destination env ID.
      [
        'url' => 'https://cloud.acquia.com/api/applications/app-uuid-123/environments?filter=name%3Ddev',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['id' => 'env-dst-id']]]])],
      ],
      // Copy files request.
      [
        'url' => 'https://cloud.acquia.com/api/environments/env-dst-id/files',
        'response' => ['body' => json_encode(['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/456']]])],
      ],
      // Polling: notification status (completed); the initial token is reused.
      [
        'url' => 'https://cloud.acquia.com/api/notifications/456',
        'response' => ['body' => json_encode(['status' => 'completed'])],
      ],
    ]);

    $output = $this->runScript('src/vortex-task-copy-files-acquia');

    $this->assertStringContainsString('Started files copying between environments in Acquia.', $output);
    $this->assertStringContainsString('Copied files from prod to dev environment.', $output);
    $this->assertStringContainsString('Finished files copying between environments in Acquia.', $output);
  }

  public function testPollingTimeout(): void {
    $this->mockSleep();

    $requests = [
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['body' => json_encode(['access_token' => 'test-token'])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/applications?filter=name%3Dmyapp',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['uuid' => 'app-uuid-123']]]])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/applications/app-uuid-123/environments?filter=name%3Dprod',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['id' => 'env-src-id']]]])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/applications/app-uuid-123/environments?filter=name%3Ddev',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['id' => 'env-dst-id']]]])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/environments/env-dst-id/files',
        'response' => ['body' => json_encode(['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/456']]])],
      ],
    ];

    // 3 polling iterations - only notification requests (the initial token is
    // reused and there is no 401 to trigger a refresh).
    for ($i = 0; $i < 3; $i++) {
      $requests[] = [
        'url' => 'https://cloud.acquia.com/api/notifications/456',
        'response' => ['body' => json_encode(['status' => 'in_progress'])],
      ];
    }

    $this->mockRequestMultiple($requests);

    $this->runScriptError('src/vortex-task-copy-files-acquia', 'Unable to copy files from prod to dev environment');
  }

  public function testTokenError(): void {
    $this->mockRequestMultiple([
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['ok' => FALSE, 'status' => 401, 'body' => ''],
      ],
    ]);

    $this->runScriptError('src/vortex-task-copy-files-acquia', 'Unable to retrieve a token');
  }

  #[DataProvider('dataProviderCopyError')]
  public function testCopyError(array $response, string $expected): void {
    $this->mockRequestMultiple([
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['body' => json_encode(['access_token' => 'test-token'])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/applications?filter=name%3Dmyapp',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['uuid' => 'app-uuid-123']]]])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/applications/app-uuid-123/environments?filter=name%3Dprod',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['id' => 'env-src-id']]]])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/applications/app-uuid-123/environments?filter=name%3Ddev',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['id' => 'env-dst-id']]]])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/environments/env-dst-id/files',
        'response' => $response,
      ],
    ]);

    $this->runScriptError('src/vortex-task-copy-files-acquia', $expected);
  }

  public static function dataProviderCopyError(): array {
    return [
      'API error message' => [
        ['ok' => FALSE, 'status' => 409, 'body' => json_encode(['error' => 'conflict', 'message' => 'A files copy is already running.'])],
        'Failed to copy files from prod to dev environment. Acquia API error: A files copy is already running.',
      ],
      'error without body' => [
        ['ok' => FALSE, 'status' => 500, 'body' => ''],
        'Failed to copy files from prod to dev environment.',
      ],
      'notification URL not a string' => [
        ['body' => json_encode(['_links' => ['notification' => ['href' => 123]]])],
        'Unable to get notification URL for files copy operation.',
      ],
      'error in a successful response' => [
        ['body' => json_encode(['error' => 'system', 'message' => 'Unexpected error.'])],
        'Unable to get notification URL for files copy operation. Acquia API error: Unexpected error.',
      ],
    ];
  }

}
