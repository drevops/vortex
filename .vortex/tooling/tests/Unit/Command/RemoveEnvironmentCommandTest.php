<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\HostingTrait;
use DrevOps\VortexTooling\Command\RemoveEnvironmentCommand;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex remove environment'.
 */
#[CoversClass(RemoveEnvironmentCommand::class)]
#[CoversTrait(HostingTrait::class)]
#[Group('cli')]
class RemoveEnvironmentCommandTest extends CommandTestCase {

  const PULL_REQUEST = '{"action": "closed", "number": 123}';

  /**
   * The HTTP client of the command.
   */
  protected RecordingHttpClient $http;

  protected function setUp(): void {
    parent::setUp();

    $this->http = new RecordingHttpClient();
    $this->http->responses = [new HttpResponse(200, '{"ok":true}')];

    self::envUnset('ENVIRONMENT_PRODUCTION_BRANCH');
    // GitHub passes a repository variable that is not set as an empty value.
    self::envSetMultiple([
      'COLUMNS' => '1000',
      'GITHUB_EVENT_NAME' => 'delete',
      'GITHUB_EVENT_PATH' => 'event.json',
      'RUNNER_TRACKING_ID' => 'github_abc-123',
      'VORTEX_DEPLOY_SKIP' => '',
      'VORTEX_DEPLOY_SKIP_BRANCHES' => '',
      'VORTEX_HOSTING' => 'lagoon',
      'VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_ENDPOINT' => '',
      'VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN' => 'secret-token',
      'VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES' => '',
    ]);
  }

  public function testClosedPullRequest(): void {
    self::envSet('GITHUB_EVENT_NAME', 'pull_request');
    file_put_contents('event.json', self::PULL_REQUEST);

    $tester = $this->removeEnvironment();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame([
      'method' => 'POST',
      'url' => 'https://webhook.amazeeio.cloud/',
      'headers' => [
        'Content-Type: application/json',
        'X-GitHub-Delivery: abc-123',
        'X-GitHub-Event: pull_request',
        'X-Hub-Signature-256: sha256=' . hash_hmac('sha256', self::PULL_REQUEST, 'secret-token'),
        'X-Hub-Signature: sha1=' . hash_hmac('sha1', self::PULL_REQUEST, 'secret-token'),
      ],
      'body' => self::PULL_REQUEST,
      'timeout' => 60,
    ], $this->http->requests[0]);
    $this->assertStringContainsString('Remove the environment "pr-123"', $tester->getDisplay());
    $this->assertStringContainsString('Lagoon answered 200.', $tester->getDisplay());
    $this->assertStringContainsString('Lagoon accepted the request.', $tester->getDisplay());
    $this->assertStringNotContainsString('secret-token', $tester->getDisplay() . $tester->getErrorOutput());
  }

  public function testDeletedBranch(): void {
    $repository = ['clone_url' => 'https://github.com/org/repo.git', 'ssh_url' => 'git@github.com:org/repo.git'];
    $this->createDeletion('feature/a', ['repository' => $repository, 'sender' => ['login' => 'octocat'], 'pusher_type' => 'user']);
    self::envSetMultiple(['VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_ENDPOINT' => 'https://webhook.example.com/', 'VORTEX_REMOVE_ENVIRONMENT_LAGOON_DELIVERY_ID' => 'delivery-1']);

    $tester = $this->removeEnvironment();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $expected = '{"ref":"refs/heads/feature/a","after":"0000000000000000000000000000000000000000","deleted":true,"repository":{"clone_url":"https://github.com/org/repo.git","ssh_url":"git@github.com:org/repo.git"},"sender":{"login":"octocat"}}';
    $this->assertSame([$expected, 'https://webhook.example.com/'], [$this->http->requests[0]['body'], $this->http->requests[0]['url']]);
    $this->assertContains('X-GitHub-Delivery: delivery-1', $this->http->requests[0]['headers']);
    $this->assertContains('X-GitHub-Event: push', $this->http->requests[0]['headers']);
    $this->assertContains('X-Hub-Signature-256: sha256=' . hash_hmac('sha256', $expected, 'secret-token'), $this->http->requests[0]['headers']);
  }

  #[DataProvider('dataProviderRemoved')]
  public function testRemoved(string $branch, array $env): void {
    $this->createDeletion($branch);
    self::envSetMultiple($env);

    $tester = $this->removeEnvironment();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertCount(1, $this->http->requests);
  }

  public static function dataProviderRemoved(): array {
    return [
      'name that contains a skipped one' => ['feature/develop', []],
      'default name with a list of the project' => ['develop', ['VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES' => 'staging']],
      'deployments are not skipped' => ['feature/a', ['VORTEX_DEPLOY_SKIP' => '0']],
    ];
  }

  #[DataProvider('dataProviderKept')]
  public function testKept(array $event, array $env, string $expected): void {
    file_put_contents('event.json', json_encode($event));
    // A project without the token keeps its environments too.
    self::envSetMultiple($env + ['VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN' => '']);

    $tester = $this->removeEnvironment();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString($expected, $tester->getDisplay());
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderKept(): array {
    $in_list = 'The environment of the branch "%s" stays, because the branch is in VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES or VORTEX_DEPLOY_SKIP_BRANCHES.';

    return [
      'default list, production' => [['ref_type' => 'branch', 'ref' => 'production'], [], sprintf($in_list, 'production')],
      'default list, main' => [['ref_type' => 'branch', 'ref' => 'main'], [], sprintf($in_list, 'main')],
      'default list, master' => [['ref_type' => 'branch', 'ref' => 'master'], [], sprintf($in_list, 'master')],
      'default list, develop' => [['ref_type' => 'branch', 'ref' => 'develop'], [], sprintf($in_list, 'develop')],
      'default list, another case' => [['ref_type' => 'branch', 'ref' => 'Develop'], [], sprintf($in_list, 'Develop')],
      'list of the project' => [['ref_type' => 'branch', 'ref' => 'staging'], ['VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES' => 'release, staging'], sprintf($in_list, 'staging')],
      'branch that is not deployed' => [['ref_type' => 'branch', 'ref' => 'feature/a'], ['VORTEX_DEPLOY_SKIP_BRANCHES' => 'feature/b,feature/a'], sprintf($in_list, 'feature/a')],
      'no deployments' => [['ref_type' => 'branch', 'ref' => 'feature/a'], ['VORTEX_DEPLOY_SKIP' => '1'], 'The environment of the branch "feature/a" stays, because VORTEX_DEPLOY_SKIP is 1.'],
      'tag' => [['ref_type' => 'tag', 'ref' => '1.0.0'], [], 'A tag has no environment.'],
      'no type' => [['ref' => '1.0.0'], [], 'A reference that is not a branch has no environment.'],
    ];
  }

  #[DataProvider('dataProviderProductionIsNeverRemoved')]
  public function testProductionIsNeverRemoved(string $branch, string $env): void {
    $this->createDeletion($branch);
    file_put_contents('.env', $env);
    // The project's list replaces the default one, which has the usual names.
    self::envSet('VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES', 'staging');

    $tester = $this->removeEnvironment(['--yes' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString(sprintf('"%s" is the Production environment, which is never removed.', $branch), $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderProductionIsNeverRemoved(): array {
    return [
      'default branch' => ['main', ''],
      'branch of the project' => ['live', 'ENVIRONMENT_PRODUCTION_BRANCH=live'],
      'name of the project' => ['live', "ENVIRONMENT_PRODUCTION_BRANCH=main\nVORTEX_ENVIRONMENT_PROD=live"],
      'another case' => ['Main', ''],
      'other punctuation' => ['release_1', 'ENVIRONMENT_PRODUCTION_BRANCH=release/1'],
      'another case of a name' => ['LIVE', 'VORTEX_ENVIRONMENT_PROD="production, live"'],
      'other punctuation in a pattern' => ['Live_1', 'VORTEX_ENVIRONMENT_PROD="production, live/*"'],
      'pattern of the project' => ['live/1', 'VORTEX_ENVIRONMENT_PROD="production, live/*"'],
    ];
  }

  #[DataProvider('dataProviderInvalid')]
  public function testInvalid(?string $event, array $env, string $expected): void {
    if ($event !== NULL) {
      file_put_contents('event.json', $event);
    }

    self::envSetMultiple($env);

    $tester = $this->removeEnvironment();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderInvalid(): array {
    $branch = '{"ref_type": "branch", "ref": "feature/a"}';
    $pull_request = ['GITHUB_EVENT_NAME' => 'pull_request'];

    return [
      'no file name' => [$branch, ['GITHUB_EVENT_PATH' => ''], 'VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE or GITHUB_EVENT_PATH is required'],
      'no file' => [NULL, [], 'The event file event.json does not exist.'],
      'not JSON' => ['text', [], 'The event file event.json does not contain a JSON object.'],
      'other event' => [$branch, ['GITHUB_EVENT_NAME' => 'push'], 'The event must be pull_request or delete, but it is "push".'],
      'opened pull request' => ['{"action": "opened", "number": 123}', $pull_request, 'The event is not of a closed pull request.'],
      'pull request without a number' => ['{"action": "closed"}', $pull_request, 'The event is not of a closed pull request.'],
      'no branch' => ['{"ref_type": "branch"}', [], 'The event does not name the deleted branch.'],
      'branch with a control character' => ['{"ref_type": "branch", "ref": "main\u001b[2K"}', [], 'The event does not name the deleted branch.'],
      'no token' => [$branch, ['VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN' => ''], "VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN is required to call Lagoon's webhook"],
      'Acquia' => [$branch, ['VORTEX_HOSTING' => 'acquia'], 'Only a Lagoon environment can be removed. Set VORTEX_HOSTING to lagoon.'],
      'no hosting' => [$branch, ['VORTEX_HOSTING' => ''], 'Only a Lagoon environment can be removed. Set VORTEX_HOSTING to lagoon.'],
      'unknown hosting' => [$branch, ['VORTEX_HOSTING' => 'example'], 'VORTEX_HOSTING must be lagoon or acquia, but it is "example".'],
    ];
  }

  #[DataProvider('dataProviderResponse')]
  public function testResponse(HttpResponse $response, int $expected_code, string $expected): void {
    $this->createDeletion('feature/a');
    $this->http->responses = [$response];

    $tester = $this->removeEnvironment();

    $this->assertSame($expected_code, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertStringNotContainsString('private-key', $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderResponse(): array {
    return [
      'no such environment' => [new HttpResponse(200, '{"error":"invalid resquest payload"}'), 0, 'Lagoon removed no environment.'],
      'accepted with a secret' => [new HttpResponse(200, '{"response":"private-key"}'), 0, 'Lagoon accepted the request.'],
      'rejected' => [new HttpResponse(200, '{"error":"signature mismatch","response":"private-key"}'), 1, 'Lagoon rejected the request.'],
      'rejected, with the reason' => [new HttpResponse(200, '{"error":"no project\u001b[2K for https://user:password@example.com/repo.git"}'), 1, 'Error: no project [2K for https://[redacted]@example.com/repo.git'],
      'rejected without a text' => [new HttpResponse(200, '{"error":{}}'), 1, 'Lagoon rejected the request.'],
      'failed status' => [new HttpResponse(403, 'private-key'), 1, 'Lagoon answered 403.'],
      'no response' => [new HttpResponse(0, error: 'Could not resolve host'), 1, "The request to Lagoon's webhook failed."],
    ];
  }

  public function testDryRun(): void {
    $this->createDeletion('feature/a');

    $tester = $this->removeEnvironment(['--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/^ *Removes +feature\/a *$/m', $tester->getDisplay());
    $this->assertStringContainsString('The approval level is "confirm".', $tester->getDisplay());
    $this->assertSame([], $this->http->requests);
  }

  /**
   * Writes the event of a deleted branch.
   *
   * @param string $branch
   *   The branch.
   * @param array<string, mixed> $more
   *   More of the event.
   */
  protected function createDeletion(string $branch, array $more = []): void {
    file_put_contents('event.json', json_encode(['ref' => $branch, 'ref_type' => 'branch'] + $more));
  }

  /**
   * Runs the command.
   *
   * @param array<string, mixed> $input
   *   The options.
   */
  protected function removeEnvironment(array $input = []): ApplicationTester {
    return $this->runCommand(['command' => 'remove environment'] + $input, new RemoveEnvironmentCommand($this->http));
  }

}
