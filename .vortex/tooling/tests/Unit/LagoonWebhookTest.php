<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\LagoonWebhook;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests deploying to Lagoon with a signed event.
 */
#[CoversClass(LagoonWebhook::class)]
#[Group('cli')]
class LagoonWebhookTest extends UnitTestCase {

  #[DataProvider('dataProviderConvertRemote')]
  public function testConvertRemote(string $remote, string $expected): void {
    $this->assertSame($expected, LagoonWebhook::convertRemote($remote));
  }

  public static function dataProviderConvertRemote(): array {
    $expected = 'git@github.com:org/repo.git';

    return [
      'short form' => ['git@github.com:org/repo.git', $expected],
      'short form without a suffix' => ['git@github.com:org/repo', $expected],
      'short form without a user' => ['github.com:org/repo.git', $expected],
      'URL of Git over SSH' => ['git+ssh://git@github.com/org/repo.git', $expected],
      'HTTPS' => ['https://github.com/org/repo.git', $expected],
      'HTTPS without a suffix' => ['https://github.com/org/repo/', $expected],
      'HTTPS with a token' => ['https://x-access-token:secret@github.com/org/repo', $expected],
      'HTTPS with an at sign in the password' => ['https://user:p@ss@github.com/org/repo', $expected],
      'SSH URL' => ['ssh://git@github.com/org/repo.git', $expected],
      'SSH URL with a port' => ['ssh://git@example.com:2222/org/repo.git', 'ssh://git@example.com:2222/org/repo.git'],
      'SSH URL with a port and a password' => ['ssh://git:p@ss@example.com:2222/org/repo.git', 'ssh://git@example.com:2222/org/repo.git'],
      'group' => ['https://gitlab.com/org/group/repo.git', 'git@gitlab.com:org/group/repo.git'],
      'file URL' => ['file:///srv/repo.git', ''],
      'path' => ['/srv/repo.git', ''],
      'none' => ['', ''],
    ];
  }

  public function testSignature(): void {
    $http = new RecordingHttpClient();
    $http->responses = [new HttpResponse(200, 'OK')];

    (new LagoonWebhook($http, 'https://webhook.example.com', 'secret', 'git@github.com:org/repo.git'))->deployBranch('feature/a');

    $request = $http->requests[0];
    $body = (string) $request['body'];
    $this->assertSame('{"ref":"refs/heads/feature/a","repository":{"ssh_url":"git@github.com:org/repo.git","clone_url":"git@github.com:org/repo.git"},"sender":{"login":"vortex"}}', $body);
    $this->assertSame(['POST', 'https://webhook.example.com'], [$request['method'], $request['url']]);
    $this->assertMatchesRegularExpression('/^X-GitHub-Delivery: [0-9a-f]{32}$/', $request['headers'][1]);
    $this->assertSame([
      'X-GitHub-Event: push',
      'X-Hub-Signature-256: sha256=' . hash_hmac('sha256', $body, 'secret'),
      'X-Hub-Signature: sha1=' . hash_hmac('sha1', $body, 'secret'),
    ], array_slice($request['headers'], 2));
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(HttpResponse $response, string $expected): void {
    $http = new RecordingHttpClient();
    $http->responses = [$response];
    $webhook = new LagoonWebhook($http, 'https://webhook.example.com', 'secret', 'https://user:password@example.com/repo.git');

    try {
      $webhook->deployPullRequest(12, 'main', 'feature/a', 'abc');
      $this->fail('The deployment was accepted.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringStartsWith('Lagoon did not accept the deployment. ' . $expected . ' Check that', $exception->getMessage());
      $this->assertStringContainsString('"https://[redacted]@example.com/repo.git"', $exception->getMessage());
      $this->assertStringNotContainsString('private-key', $exception->getMessage());
    }
  }

  public static function dataProviderRefused(): array {
    return [
      'wrong token' => [new HttpResponse(400, '{"error":"unable to resolve project for webhook"}'), 'Status: 400. Error: unable to resolve project for webhook.'],
      'error with the Git URL' => [new HttpResponse(400, '{"error":"no project for https://user:password@example.com/repo.git"}'), 'Status: 400. Error: no project for https://[redacted]@example.com/repo.git.'],
      'error with a successful status' => [new HttpResponse(200, '{"error":"invalid resquest payload"}'), 'Status: 200. Error: invalid resquest payload.'],
      'error without a text' => [new HttpResponse(200, '{"error":{},"response":"private-key"}'), 'Status: 200.'],
      'no JSON' => [new HttpResponse(502, 'private-key'), 'Status: 502.'],
      'no response' => [new HttpResponse(0, '', 'Timed out'), 'Status: 0 (Timed out).'],
    ];
  }

}
