<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class TaskPurgeCacheAcquiaTest extends UnitTestCase {

  protected const DOMAINS_URL = 'https://cloud.acquia.com/api/environments/env-id-dev/domains?limit=100&offset=0';

  protected const PURGE_URL = 'https://cloud.acquia.com/api/environments/env-id-dev/actions/clear-caches';

  protected function setUp(): void {
    parent::setUp();

    $this->envSet('VORTEX_TASK_PURGE_CACHE_ACQUIA_KEY', 'test-key');
    $this->envSet('VORTEX_TASK_PURGE_CACHE_ACQUIA_SECRET', 'test-secret');
    $this->envSet('VORTEX_TASK_PURGE_CACHE_ACQUIA_APP_NAME', 'myapp');
    $this->envSet('VORTEX_TASK_PURGE_CACHE_ACQUIA_ENV', 'dev');
    $this->envSet('VORTEX_TASK_PURGE_CACHE_ACQUIA_STATUS_RETRIES', '2');
    $this->envSet('VORTEX_TASK_PURGE_CACHE_ACQUIA_STATUS_INTERVAL', '1');
  }

  public function testMissingKey(): void {
    $this->envSet('VORTEX_TASK_PURGE_CACHE_ACQUIA_KEY', '');
    $this->envUnset('VORTEX_ACQUIA_KEY');

    $this->runScriptError('src/vortex-task-purge-cache-acquia', 'Missing required value for VORTEX_TASK_PURGE_CACHE_ACQUIA_KEY');
  }

  public function testMissingSecret(): void {
    $this->envSet('VORTEX_TASK_PURGE_CACHE_ACQUIA_SECRET', '');
    $this->envUnset('VORTEX_ACQUIA_SECRET');

    $this->runScriptError('src/vortex-task-purge-cache-acquia', 'Missing required value for VORTEX_TASK_PURGE_CACHE_ACQUIA_SECRET');
  }

  public function testMissingAppName(): void {
    $this->envSet('VORTEX_TASK_PURGE_CACHE_ACQUIA_APP_NAME', '');
    $this->envUnset('VORTEX_ACQUIA_APP_NAME');

    $this->runScriptError('src/vortex-task-purge-cache-acquia', 'Missing required value for VORTEX_TASK_PURGE_CACHE_ACQUIA_APP_NAME');
  }

  public function testMissingEnv(): void {
    $this->envSet('VORTEX_TASK_PURGE_CACHE_ACQUIA_ENV', '');

    $this->runScriptError('src/vortex-task-purge-cache-acquia', 'Missing required value for VORTEX_TASK_PURGE_CACHE_ACQUIA_ENV');
  }

  public function testSuccess(): void {
    $this->mockSleep();

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody(['dev.example.com'], 1)],
      ],
      [
        'url' => self::PURGE_URL,
        'method' => 'POST',
        'response' => ['body' => json_encode(['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/purge-1']]])],
      ],
      // Polling: status completed (reuses existing token).
      [
        'url' => 'https://cloud.acquia.com/api/notifications/purge-1',
        'response' => ['body' => json_encode(['status' => 'completed'])],
      ],
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertSame(json_encode(['domains' => ['dev.example.com']]), $this->getMockRequestBody(4));
    $this->assertStringContainsString('Started cache purging in Acquia.', $output);
    $this->assertStringContainsString('Retrieved 1 domain(s) attached to dev environment.', $output);
    $this->assertStringContainsString('Purged cache for dev environment domain dev.example.com.', $output);
    $this->assertStringContainsString('Finished cache purging in Acquia.', $output);
  }

  public function testWildcardDomainsSkipped(): void {
    $this->mockSleep();

    $items = [
      ['hostname' => 'dev.example.com'],
      ['hostname' => '*.example.com'],
      ['hostname' => 'wild.example.com', 'flags' => ['wildcard' => TRUE]],
      ['hostname' => ''],
      'not-an-item',
    ];

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => json_encode(['_embedded' => ['items' => $items]])],
      ],
      [
        'url' => self::PURGE_URL,
        'response' => ['body' => json_encode(['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/purge-1']]])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/notifications/purge-1',
        'response' => ['body' => json_encode(['status' => 'completed'])],
      ],
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Retrieved 1 domain(s) attached to dev environment.', $output);
    $this->assertStringContainsString('Purged cache for dev environment domain dev.example.com.', $output);
    $this->assertStringNotContainsString('*.example.com', $output);
    $this->assertStringNotContainsString('wild.example.com', $output);
  }

  public function testDomainsPaginatedWithTotal(): void {
    $this->mockSleep();

    $page_1 = array_map(fn(int $i): string => sprintf('d%d.example.com', $i), range(1, 2));

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      // The API caps the page below the requested limit, so the total drives
      // the pagination.
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody($page_1, 3)],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/environments/env-id-dev/domains?limit=100&offset=2',
        'response' => ['body' => $this->domainsBody(['d3.example.com'], 3)],
      ],
      ...$this->mockPurgeRequests(['d1.example.com', 'd2.example.com', 'd3.example.com']),
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Retrieved 3 domain(s) attached to dev environment.', $output);
    $this->assertStringContainsString('Purged cache for dev environment domain d3.example.com.', $output);
    $this->assertStringContainsString('Finished cache purging in Acquia.', $output);
  }

  public function testDomainsPaginatedWithoutTotal(): void {
    $this->mockSleep();

    $page_1 = array_map(fn(int $i): string => sprintf('d%d.example.com', $i), range(1, 100));

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody($page_1)],
      ],
      // A short page without a total marks the end.
      [
        'url' => 'https://cloud.acquia.com/api/environments/env-id-dev/domains?limit=100&offset=100',
        'response' => ['body' => $this->domainsBody(['d101.example.com'])],
      ],
      ...$this->mockPurgeRequests(array_merge($page_1, ['d101.example.com'])),
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Retrieved 101 domain(s) attached to dev environment.', $output);
    $this->assertStringContainsString('Purged cache for dev environment domain d101.example.com.', $output);
  }

  public function testDomainsEmptyPageEndsPagination(): void {
    $this->mockSleep();

    $page_1 = array_map(fn(int $i): string => sprintf('d%d.example.com', $i), range(1, 100));

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody($page_1)],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/environments/env-id-dev/domains?limit=100&offset=100',
        'response' => ['body' => $this->domainsBody([])],
      ],
      ...$this->mockPurgeRequests($page_1),
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Retrieved 100 domain(s) attached to dev environment.', $output);
  }

  public function testDomainsRepeatedPageEndsPagination(): void {
    $this->mockSleep();

    $page = array_map(fn(int $i): string => sprintf('d%d.example.com', $i), range(1, 100));

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody($page)],
      ],
      // An API that ignores the offset returns the same page again.
      [
        'url' => 'https://cloud.acquia.com/api/environments/env-id-dev/domains?limit=100&offset=100',
        'response' => ['body' => $this->domainsBody($page)],
      ],
      ...$this->mockPurgeRequests($page),
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Retrieved 100 domain(s) attached to dev environment.', $output);
  }

  public function testDomainsRetrievalFailed(): void {
    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['ok' => FALSE, 'status' => 403, 'body' => '{"error":"forbidden","message":"Access denied."}'],
      ],
    ]));

    $this->runScriptError('src/vortex-task-purge-cache-acquia', 'Unable to retrieve domains attached to dev environment. API response: {"error":"forbidden","message":"Access denied."}');
  }

  public function testDomainsRetrievalFailedNoBody(): void {
    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['ok' => FALSE, 'status' => 0, 'error' => 'Connection timed out', 'body' => ''],
      ],
    ]));

    $this->runScriptError('src/vortex-task-purge-cache-acquia', 'Unable to retrieve domains attached to dev environment. API response: Connection timed out');
  }

  public function testDomainsRetrievalInvalidResponse(): void {
    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => 'not json'],
      ],
    ]));

    $this->runScriptError('src/vortex-task-purge-cache-acquia', 'Unable to retrieve domains attached to dev environment. API response: not json');
  }

  public function testNoDomains(): void {
    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody([], 0)],
      ],
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Retrieved 0 domain(s) attached to dev environment.', $output);
    $this->assertStringContainsString('No domains to purge cache for dev environment.', $output);
    $this->assertStringContainsString('Finished cache purging in Acquia.', $output);
  }

  public function testDomainPurgeRejected(): void {
    $this->mockSleep();

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody(['dev.example.com', 'dev2.example.com'], 2)],
      ],
      // The purge is rejected without a notification URL.
      [
        'url' => self::PURGE_URL,
        'response' => ['body' => '{"message":"Rejected."}'],
      ],
      // The next domain is still purged.
      ...$this->mockPurgeRequests(['dev2.example.com']),
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Unable to purge cache for dev environment domain dev.example.com. API response: {"message":"Rejected."}', $output);
    $this->assertStringContainsString('Purged cache for dev environment domain dev2.example.com.', $output);
    $this->assertStringContainsString('Finished cache purging in Acquia.', $output);
  }

  public function testDomainPurgeFailedResponse(): void {
    $this->mockSleep();

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody(['dev.example.com'], 1)],
      ],
      [
        'url' => self::PURGE_URL,
        'response' => ['ok' => FALSE, 'status' => 500, 'error' => 'Internal Server Error', 'body' => ''],
      ],
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Failed to purge cache for dev environment domain dev.example.com: Internal Server Error', $output);
    $this->assertStringContainsString('Finished cache purging in Acquia.', $output);
  }

  public function testDomainPurgeApiError(): void {
    $this->mockSleep();

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody(['dev.example.com'], 1)],
      ],
      [
        'url' => self::PURGE_URL,
        'response' => ['ok' => FALSE, 'status' => 400, 'body' => '{"error":"validation_failed","message":"The domain is not valid."}'],
      ],
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Failed to purge cache for dev environment domain dev.example.com: HTTP 400 Acquia API error: The domain is not valid.', $output);
    $this->assertStringContainsString('Finished cache purging in Acquia.', $output);
  }

  public function testTokenApiError(): void {
    $this->mockRequestMultiple([
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['ok' => FALSE, 'status' => 400, 'body' => '{"error":"invalid_client","error_description":"The client credentials are invalid."}'],
      ],
    ]);

    $this->runScriptError('src/vortex-task-purge-cache-acquia', 'Unable to retrieve a token. Acquia API error: The client credentials are invalid.');
  }

  public function testDomainPurgeStatusTimeout(): void {
    $this->mockSleep();

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody(['dev.example.com'], 1)],
      ],
      [
        'url' => self::PURGE_URL,
        'response' => ['body' => json_encode(['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/purge-1']]])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/notifications/purge-1',
        'response' => ['body' => json_encode(['status' => 'in-progress'])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/notifications/purge-1',
        'response' => ['body' => json_encode(['status' => 'in-progress'])],
      ],
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Unable to purge cache for dev environment domain dev.example.com.', $output);
    $this->assertStringContainsString('Finished cache purging in Acquia.', $output);
  }

  public function testDomainPurgeRefreshesTokenOn401(): void {
    $this->mockSleep();

    $this->mockRequestMultiple(array_merge($this->mockSetupRequests(), [
      [
        'url' => self::DOMAINS_URL,
        'response' => ['body' => $this->domainsBody(['dev.example.com'], 1)],
      ],
      // First purge POST fails with an expired-token 401.
      [
        'url' => self::PURGE_URL,
        'response' => ['ok' => FALSE, 'status' => 401, 'body' => ''],
      ],
      // Token is refreshed.
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['body' => json_encode(['access_token' => 'test-token-refreshed'])],
      ],
      // Retry purge POST succeeds with the fresh token.
      ...$this->mockPurgeRequests(['dev.example.com']),
    ]));

    $output = $this->runScript('src/vortex-task-purge-cache-acquia');

    $this->assertStringContainsString('Purged cache for dev environment domain dev.example.com.', $output);
    $this->assertStringContainsString('Finished cache purging in Acquia.', $output);
  }

  public function testTokenError(): void {
    $this->mockRequestMultiple([
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['ok' => FALSE, 'status' => 401, 'body' => ''],
      ],
    ]);

    $this->runScriptError('src/vortex-task-purge-cache-acquia', 'Unable to retrieve a token');
  }

  /**
   * Mock the token, application UUID and environment ID requests.
   */
  protected function mockSetupRequests(): array {
    return [
      [
        'url' => 'https://accounts.acquia.com/api/auth/oauth/token',
        'response' => ['body' => json_encode(['access_token' => 'test-token'])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/applications?filter=name%3Dmyapp',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['uuid' => 'app-uuid-123']]]])],
      ],
      [
        'url' => 'https://cloud.acquia.com/api/applications/app-uuid-123/environments?filter=name%3Ddev',
        'response' => ['body' => json_encode(['_embedded' => ['items' => [['id' => 'env-id-dev']]]])],
      ],
    ];
  }

  /**
   * Mock a successful purge and status check for each domain.
   */
  protected function mockPurgeRequests(array $domains): array {
    $requests = [];

    foreach (array_keys($domains) as $index) {
      $requests[] = [
        'url' => self::PURGE_URL,
        'response' => ['body' => json_encode(['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/purge-' . $index]]])],
      ];
      $requests[] = [
        'url' => 'https://cloud.acquia.com/api/notifications/purge-' . $index,
        'response' => ['body' => json_encode(['status' => 'completed'])],
      ];
    }

    return $requests;
  }

  /**
   * Build a domains API response body.
   */
  protected function domainsBody(array $hostnames, ?int $total = NULL): string {
    $data = ['_embedded' => ['items' => array_map(fn(string $hostname): array => ['hostname' => $hostname], $hostnames)]];

    if ($total !== NULL) {
      $data['pagination'] = ['total' => $total];
    }

    return (string) json_encode($data);
  }

}
