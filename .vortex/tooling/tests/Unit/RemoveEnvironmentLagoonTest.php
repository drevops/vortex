<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('scripts')]
#[RunTestsInSeparateProcesses]
class RemoveEnvironmentLagoonTest extends UnitTestCase {

  protected const PAYLOAD = '{"action":"closed","number":123}';

  protected function setUp(): void {
    parent::setUp();

    file_put_contents(self::$tmp . '/event.json', self::PAYLOAD);

    $this->envSetMultiple([
      'VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN' => 'secret-token',
      'VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_ENDPOINT' => '',
      'VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE' => '',
      'VORTEX_REMOVE_ENVIRONMENT_LAGOON_DELIVERY_ID' => '',
      'VORTEX_REMOVE_ENVIRONMENT_LAGOON_EVENT' => '',
      'GITHUB_EVENT_NAME' => '',
      'GITHUB_EVENT_PATH' => self::$tmp . '/event.json',
      'RUNNER_TRACKING_ID' => 'github_abc-123',
    ]);
  }

  public function testMissingToken(): void {
    $this->envUnset('VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN');

    $this->runScriptError('src/vortex-remove-environment-lagoon', 'Missing required value for VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN');
  }

  public function testMissingPayloadFile(): void {
    $this->envUnset('GITHUB_EVENT_PATH');

    $this->runScriptError('src/vortex-remove-environment-lagoon', 'Missing required value for VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE, GITHUB_EVENT_PATH');
  }

  public function testPayloadFileDoesNotExist(): void {
    $this->envSet('VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE', self::$tmp . '/missing.json');

    $this->runScriptError('src/vortex-remove-environment-lagoon', sprintf('Payload file %s/missing.json does not exist.', self::$tmp));
  }

  public function testSuccess(): void {
    $this->mockRequestMultiple([
      [
        'url' => 'https://webhook.amazeeio.cloud/',
        'method' => 'POST',
        'response' => ['body' => '{"ok":true}'],
      ],
    ]);

    $output = $this->runScript('src/vortex-remove-environment-lagoon');

    $this->assertSame(self::PAYLOAD, $this->getMockRequestBody(0));

    $headers = $this->requestHeaders(0);
    $this->assertContains('Content-Type: application/json', $headers);
    $this->assertContains('X-GitHub-Delivery: abc-123', $headers);
    $this->assertContains('X-GitHub-Event: pull_request', $headers);
    $this->assertContains('X-Hub-Signature-256: sha256=' . hash_hmac('sha256', self::PAYLOAD, 'secret-token'), $headers);
    $this->assertContains('X-Hub-Signature: sha1=' . hash_hmac('sha1', self::PAYLOAD, 'secret-token'), $headers);

    $this->assertStringContainsString('Started Lagoon environment removal.', $output);
    $this->assertStringContainsString('Lagoon response: {"ok":true}', $output);
    $this->assertStringContainsString('Lagoon accepted the environment removal.', $output);
    $this->assertStringContainsString('Finished Lagoon environment removal.', $output);
    $this->assertStringNotContainsString('secret-token', $output);
  }

  public function testCustomEndpointPayloadAndDelivery(): void {
    file_put_contents(self::$tmp . '/custom.json', '{"custom":true}');

    $this->envSetMultiple([
      'VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_ENDPOINT' => 'https://webhook.example.com/',
      'VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE' => self::$tmp . '/custom.json',
      'VORTEX_REMOVE_ENVIRONMENT_LAGOON_DELIVERY_ID' => 'delivery-1',
    ]);

    $this->mockRequestMultiple([
      [
        'url' => 'https://webhook.example.com/',
        'response' => ['body' => '{}'],
      ],
    ]);

    $this->runScript('src/vortex-remove-environment-lagoon');

    $this->assertSame('{"custom":true}', $this->getMockRequestBody(0));
    $this->assertContains('X-GitHub-Delivery: delivery-1', $this->requestHeaders(0));
  }

  public function testUnsupportedEvent(): void {
    $this->envSet('GITHUB_EVENT_NAME', 'push');

    $this->runScriptError('src/vortex-remove-environment-lagoon', 'Unsupported event "push". Use one of: pull_request, delete.');
  }

  public function testBranchDeletion(): void {
    $this->envSet('GITHUB_EVENT_NAME', 'delete');

    file_put_contents(self::$tmp . '/event.json', (string) json_encode([
      'ref' => 'feature/my-branch',
      'ref_type' => 'branch',
      'pusher_type' => 'user',
      'repository' => ['clone_url' => 'https://github.com/org/repo.git', 'ssh_url' => 'git@github.com:org/repo.git'],
      'sender' => ['login' => 'octocat'],
    ]));

    $this->mockRequestMultiple([
      [
        'url' => 'https://webhook.amazeeio.cloud/',
        'response' => ['body' => '{}'],
      ],
    ]);

    $output = $this->runScript('src/vortex-remove-environment-lagoon');

    $expected = '{"ref":"refs/heads/feature/my-branch","after":"0000000000000000000000000000000000000000","deleted":true,"repository":{"clone_url":"https://github.com/org/repo.git","ssh_url":"git@github.com:org/repo.git"},"sender":{"login":"octocat"}}';
    $this->assertSame($expected, $this->getMockRequestBody(0));

    $headers = $this->requestHeaders(0);
    $this->assertContains('X-GitHub-Event: push', $headers);
    $this->assertContains('X-Hub-Signature-256: sha256=' . hash_hmac('sha256', $expected, 'secret-token'), $headers);

    $this->assertStringContainsString('Branch: feature/my-branch', $output);
    $this->assertStringContainsString('Converted the branch deletion into a push event.', $output);
    $this->assertStringContainsString('Lagoon accepted the environment removal.', $output);
  }

  #[DataProvider('dataProviderBranchDeletionSkipped')]
  public function testBranchDeletionSkipped(string $payload, string $expected): void {
    $this->envSet('VORTEX_REMOVE_ENVIRONMENT_LAGOON_EVENT', 'delete');
    file_put_contents(self::$tmp . '/event.json', $payload);

    $this->runScriptEarlyPass('src/vortex-remove-environment-lagoon', $expected);
  }

  public static function dataProviderBranchDeletionSkipped(): array {
    return [
      'tag' => ['{"ref":"1.0.0","ref_type":"tag"}', 'Skipped environment removal for a deleted tag reference.'],
      'unknown reference type' => ['{"ref":"1.0.0"}', 'Skipped environment removal for a deleted unknown reference.'],
    ];
  }

  public function testBranchDeletionInvalidPayload(): void {
    $this->envSet('VORTEX_REMOVE_ENVIRONMENT_LAGOON_EVENT', 'delete');
    file_put_contents(self::$tmp . '/event.json', 'not json');

    $this->runScriptError('src/vortex-remove-environment-lagoon', sprintf('Unable to read the payload file %s/event.json.', self::$tmp));
  }

  public function testNothingRemoved(): void {
    $this->mockRequestMultiple([
      [
        'url' => 'https://webhook.amazeeio.cloud/',
        'response' => ['body' => '{"error":"invalid resquest payload"}'],
      ],
    ]);

    $this->runScriptEarlyPass('src/vortex-remove-environment-lagoon', 'Lagoon removed no environment.');
  }

  #[DataProvider('dataProviderFailure')]
  public function testFailure(array $response, string $expected): void {
    $this->mockRequestMultiple([
      [
        'url' => 'https://webhook.amazeeio.cloud/',
        'response' => $response,
      ],
    ]);

    $this->runScriptError('src/vortex-remove-environment-lagoon', $expected);
  }

  public static function dataProviderFailure(): array {
    return [
      'rejected with HTTP 200' => [['body' => '{"error":"signature mismatch"}'], 'Lagoon rejected the environment removal.'],
      'HTTP error with body' => [['ok' => FALSE, 'status' => 403, 'body' => 'Forbidden'], 'Lagoon response: Forbidden'],
      'HTTP error without body' => [['ok' => FALSE, 'status' => 502, 'body' => ''], 'Lagoon response: HTTP 502'],
      'transport error' => [['ok' => FALSE, 'status' => 0, 'body' => '', 'error' => 'Could not resolve host'], 'Unable to call Lagoon webhook.'],
    ];
  }

  /**
   * Get the headers a mocked request was sent with.
   *
   * @return array<int, string>
   *   The request headers.
   */
  protected function requestHeaders(int $index): array {
    $headers = $this->mockRequestOptions[$index][CURLOPT_HTTPHEADER] ?? [];

    return is_array($headers) ? array_values(array_filter($headers, is_string(...))) : [];
  }

}
