<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class TaskCopyDbAcquiaTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_KEY', 'test-key');
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_SECRET', 'test-secret');
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_APP_NAME', 'myapp');
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_SRC', 'prod');
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_DST', 'dev');
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_NAME', 'mydb');
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_STATUS_RETRIES', '3');
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_STATUS_INTERVAL', '1');
  }

  public function testMissingKey(): void {
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_KEY', '');
    $this->envUnset('VORTEX_ACQUIA_KEY');

    $this->runScriptError('src/vortex-task-copy-db-acquia', 'Missing required value for VORTEX_TASK_COPY_DB_ACQUIA_KEY');
  }

  public function testMissingSecret(): void {
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_SECRET', '');
    $this->envUnset('VORTEX_ACQUIA_SECRET');

    $this->runScriptError('src/vortex-task-copy-db-acquia', 'Missing required value for VORTEX_TASK_COPY_DB_ACQUIA_SECRET');
  }

  public function testMissingAppName(): void {
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_APP_NAME', '');
    $this->envUnset('VORTEX_ACQUIA_APP_NAME');

    $this->runScriptError('src/vortex-task-copy-db-acquia', 'Missing required value for VORTEX_TASK_COPY_DB_ACQUIA_APP_NAME');
  }

  public function testMissingSrc(): void {
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_SRC', '');

    $this->runScriptError('src/vortex-task-copy-db-acquia', 'Missing required value for VORTEX_TASK_COPY_DB_ACQUIA_SRC');
  }

  public function testMissingDst(): void {
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_DST', '');

    $this->runScriptError('src/vortex-task-copy-db-acquia', 'Missing required value for VORTEX_TASK_COPY_DB_ACQUIA_DST');
  }

  public function testMissingDbName(): void {
    $this->envSet('VORTEX_TASK_COPY_DB_ACQUIA_NAME', '');

    $this->runScriptError('src/vortex-task-copy-db-acquia', 'Missing required value for VORTEX_TASK_COPY_DB_ACQUIA_NAME');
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
      // Copy DB request.
      [
        'url' => 'https://cloud.acquia.com/api/environments/env-dst-id/databases',
        'response' => ['body' => json_encode(['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/123']]])],
      ],
      // Polling: notification status (completed); the initial token is reused.
      [
        'url' => 'https://cloud.acquia.com/api/notifications/123',
        'response' => ['body' => json_encode(['status' => 'completed'])],
      ],
    ]);

    $output = $this->runScript('src/vortex-task-copy-db-acquia');

    $this->assertStringContainsString('Started database copying between environments in Acquia.', $output);
    $this->assertStringContainsString('Copied DB from prod to dev environment.', $output);
    $this->assertStringContainsString('Finished database copying between environments in Acquia.', $output);
  }

  public function testPollingTimeout(): void {
    $this->mockSleep();

    $requests = [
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
      // Copy DB request.
      [
        'url' => 'https://cloud.acquia.com/api/environments/env-dst-id/databases',
        'response' => ['body' => json_encode(['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/123']]])],
      ],
    ];

    // 3 polling iterations - only notification requests (the initial token is
    // reused and there is no 401 to trigger a refresh).
    for ($i = 0; $i < 3; $i++) {
      $requests[] = [
        'url' => 'https://cloud.acquia.com/api/notifications/123',
        'response' => ['body' => json_encode(['status' => 'in_progress'])],
      ];
    }

    $this->mockRequestMultiple($requests);

    $this->runScriptError('src/vortex-task-copy-db-acquia', 'Unable to copy DB from prod to dev environment');
  }

  public function testTokenError(): void {
    $this->mockRequestMultiple([
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['ok' => FALSE, 'status' => 401, 'body' => ''],
      ],
    ]);

    $this->runScriptError('src/vortex-task-copy-db-acquia', 'Unable to retrieve a token');
  }

  #[DataProvider('dataProviderApiError')]
  public function testApiError(int $index, array $response, string $expected): void {
    $urls = [
      'https://accounts.acquia.com/api/auth/oauth/token',
      'https://cloud.acquia.com/api/applications?filter=name%3Dmyapp',
      'https://cloud.acquia.com/api/applications/app-uuid-123/environments?filter=name%3Dprod',
      'https://cloud.acquia.com/api/applications/app-uuid-123/environments?filter=name%3Ddev',
      'https://cloud.acquia.com/api/environments/env-dst-id/databases',
    ];

    $bodies = [
      json_encode(['access_token' => 'test-token']),
      json_encode(['_embedded' => ['items' => [['uuid' => 'app-uuid-123']]]]),
      json_encode(['_embedded' => ['items' => [['id' => 'env-src-id']]]]),
      json_encode(['_embedded' => ['items' => [['id' => 'env-dst-id']]]]),
    ];

    // The script stops at the failing request.
    $requests = [];
    for ($i = 0; $i < $index; $i++) {
      $requests[] = ['url' => $urls[$i], 'response' => ['body' => $bodies[$i]]];
    }
    $requests[] = ['url' => $urls[$index], 'response' => $response];

    $this->mockRequestMultiple($requests);

    $this->runScriptError('src/vortex-task-copy-db-acquia', $expected);
  }

  public static function dataProviderApiError(): array {
    return [
      'token error description' => [
        0,
        ['ok' => FALSE, 'status' => 400, 'body' => json_encode(['error' => 'invalid_client', 'error_description' => 'The client credentials are invalid.'])],
        'Unable to retrieve a token. Acquia API error: The client credentials are invalid.',
      ],
      'token error without description' => [
        0,
        ['body' => json_encode(['error' => 'invalid_client'])],
        'Unable to retrieve a token. Acquia API error: invalid_client',
      ],
      'application error message' => [
        1,
        ['ok' => FALSE, 'status' => 403, 'body' => json_encode(['error' => 'forbidden', 'message' => 'You do not have permission.'])],
        'Unable to retrieve an application UUID. Acquia API error: You do not have permission.',
      ],
      'application non-JSON response' => [
        1,
        ['ok' => FALSE, 'status' => 502, 'body' => '<html>Bad Gateway</html>'],
        'Unable to retrieve an application UUID.',
      ],
      'environment error with structured detail' => [
        2,
        ['body' => json_encode(['error' => 'not_found', 'message' => ['code' => 404]])],
        'Unable to retrieve environment ID for prod. Acquia API error: {"code":404}',
      ],
      'copy error message' => [
        4,
        ['ok' => FALSE, 'status' => 400, 'body' => json_encode(['error' => 'validation_failed', 'message' => 'The database does not exist.'])],
        'Failed to copy DB from prod to dev environment. Acquia API error: The database does not exist.',
      ],
      'copy notification URL not a string' => [
        4,
        ['body' => json_encode(['_links' => ['notification' => ['href' => ['url' => 'https://example.com']]]])],
        'Unable to get notification URL for DB copy operation.',
      ],
      'copy non-JSON response' => [
        4,
        ['body' => 'not json'],
        'Unable to get notification URL for DB copy operation.',
      ],
    ];
  }

}
