<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\VortexTooling\Command\DeployArtifactTrait;
use DrevOps\VortexTooling\Command\DeployCommand;
use DrevOps\VortexTooling\HostingCli\AcquiaCli;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\HostingCli\InstantAcquiaCli;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Tests 'vortex deploy'.
 *
 * The project is a Git repository on the branch 'feature/a'. The stand-in for
 * Git Artifact writes how it was called to 'artifact.json'.
 */
#[CoversClass(DeployCommand::class)]
#[CoversTrait(DeployArtifactTrait::class)]
#[Group('cli')]
class DeployCommandTest extends EnvironmentsTestCase {

  use PromptyTestTrait;

  const ARTIFACT = [
    'VORTEX_DEPLOY_TYPES' => 'artifact',
    'VORTEX_DEPLOY_ARTIFACT_SRC' => 'build',
    'VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => 'mysite@svn.example.com:mysite.git',
    'VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL' => 'deploy@example.com',
  ];

  const WEBHOOK = ['VORTEX_DEPLOY_TYPES' => 'webhook', 'VORTEX_DEPLOY_WEBHOOK_URL' => 'https://hooks.example.com/hidden'];

  const LAGOON_WEBHOOK = ['VORTEX_DEPLOY_TYPES' => 'lagoon', 'VORTEX_DEPLOY_LAGOON_WEBHOOK_TOKEN' => 'hidden-token'];

  const SLOTS = ['dev' => 'develop', 'test' => 'main', 'prod' => 'tags/1.0'];

  const TASK = ['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/task-1']]];

  /**
   * The HTTP client of the command.
   */
  protected RecordingHttpClient $http;

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // The variables of the machine's own Git would reach the repository.
    self::envUnsetPrefix('GIT_');
  }

  protected function setUp(): void {
    $git = (string) (new ExecutableFinder())->find('git');

    parent::setUp();

    self::envUnsetPrefix('LAGOON_');
    self::envUnsetPrefix('GIT_');
    self::envSet('COLUMNS', '1000');
    self::envSet('GIT_CONFIG_NOSYSTEM', '1');
    symlink($git, 'bin/git');

    mkdir('project');
    rename('web', 'project/web');
    rename('bin', 'project/bin');
    self::envSet('PATH', self::$tmp . '/project/bin');
    mkdir('home/.ssh', 0700, TRUE);
    mkdir('build');
    chdir('project');
    rename('../build', '../code');

    $this->git('init', '--quiet', '--initial-branch=feature/a');
    $this->git('remote', 'add', 'origin', 'https://user:hidden@github.com/org/mysite.git');
    file_put_contents('.gitignore.artifact', "vendor\n");

    $this->createProgram('bin/ssh-keygen', 'echo "256 SHA256:abc deploy@example.com (" . trim((string) file_get_contents($argv[3])) . ")\n";');
    $this->createProgram('bin/git-artifact', <<<'PHP'
    $ssh = (string) getenv("GIT_SSH_COMMAND");
    $hosts = preg_match("/UserKnownHostsFile=\"([^\"]+)\"/", $ssh, $matches) === 1 ? file_get_contents($matches[1]) : NULL;
    $env = array_filter(getenv(), static fn(string $name): bool => preg_match("/^GIT_(AUTHOR|COMMITTER)/", $name) === 1, ARRAY_FILTER_USE_KEY);
    file_put_contents("artifact.json", json_encode(["arguments" => array_slice($argv, 1), "ssh" => $ssh, "hosts" => $hosts, "env" => $env]));
    echo "Pushed to $argv[1].\n";
    echo "Last line of $argv[1]";
    exit(file_exists("fail-artifact") ? 1 : 0);
    PHP);

    $this->http = new RecordingHttpClient();
  }

  protected function tearDown(): void {
    $this->promptyTearDown();

    parent::tearDown();
  }

  #[DataProvider('dataProviderSkip')]
  public function testSkip(array $env, string $expected): void {
    self::envSetMultiple($env);

    $tester = $this->deploy();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame('Nothing is deployed. ' . $expected . PHP_EOL, $tester->getDisplay());
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderSkip(): array {
    $list = ['VORTEX_DEPLOY_ALLOW_SKIP' => '1'] + self::WEBHOOK;
    $label = ['VORTEX_DEPLOY_ALLOW_LABEL' => 'deploy', 'VORTEX_DEPLOY_PR' => '12'] + self::WEBHOOK;

    return [
      'everything' => [['VORTEX_DEPLOY_SKIP' => '1'] + self::WEBHOOK, 'VORTEX_DEPLOY_SKIP is set.'],
      'everything, with another value' => [['VORTEX_DEPLOY_SKIP' => 'true'] + self::WEBHOOK, 'VORTEX_DEPLOY_SKIP is set.'],
      'everything, without settings' => [['VORTEX_DEPLOY_SKIP' => '1'], 'VORTEX_DEPLOY_SKIP is set.'],
      'type' => [['VORTEX_DEPLOY_TYPES' => 'none'], 'The type is "none".'],
      'pull request' => [['VORTEX_DEPLOY_PR' => '12', 'VORTEX_DEPLOY_SKIP_PRS' => '11, 12'] + $list, 'VORTEX_DEPLOY_SKIP_PRS has the pull request 12.'],
      'branch' => [['VORTEX_DEPLOY_BRANCH' => 'feature/b', 'VORTEX_DEPLOY_SKIP_BRANCHES' => 'main,feature/b'] + $list, 'VORTEX_DEPLOY_SKIP_BRANCHES has the branch "feature/b".'],
      'current branch' => [['VORTEX_DEPLOY_SKIP_BRANCHES' => 'feature/a'] + $list, 'VORTEX_DEPLOY_SKIP_BRANCHES has the branch "feature/a".'],
      'no labels' => [$label, 'The pull request 12 does not have the label "deploy".'],
      'other labels' => [['VORTEX_DEPLOY_PR_LABELS' => 'deploy-later,bug'] + $label, 'The pull request 12 does not have the label "deploy".'],
      'tag on Lagoon' => [['VORTEX_DEPLOY_TYPES' => 'lagoon', 'VORTEX_DEPLOY_MODE' => 'tag'], 'Lagoon cannot deploy a tag.'],
    ];
  }

  #[DataProvider('dataProviderNotSkipped')]
  public function testNotSkipped(array $env): void {
    self::envSetMultiple($env + self::WEBHOOK);
    $this->http->responses = [new HttpResponse(200)];

    $tester = $this->deploy();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertCount(1, $this->http->requests);
  }

  public static function dataProviderNotSkipped(): array {
    return [
      'turned off' => [['VORTEX_DEPLOY_SKIP' => '0']],
      'lists that are turned off' => [['VORTEX_DEPLOY_PR' => '12', 'VORTEX_DEPLOY_SKIP_PRS' => '12', 'VORTEX_DEPLOY_SKIP_BRANCHES' => 'feature/a']],
      'beginning of a branch' => [['VORTEX_DEPLOY_ALLOW_SKIP' => '1', 'VORTEX_DEPLOY_SKIP_BRANCHES' => 'feature']],
      'other pull request' => [['VORTEX_DEPLOY_ALLOW_SKIP' => '1', 'VORTEX_DEPLOY_PR' => '1', 'VORTEX_DEPLOY_SKIP_PRS' => '12']],
      'label' => [['VORTEX_DEPLOY_ALLOW_LABEL' => 'deploy', 'VORTEX_DEPLOY_PR' => '12', 'VORTEX_DEPLOY_PR_LABELS' => 'bug,deploy']],
      'label of a branch' => [['VORTEX_DEPLOY_ALLOW_LABEL' => 'deploy']],
    ];
  }

  #[DataProvider('dataProviderProblem')]
  public function testProblem(array $env, array $input, string $expected): void {
    self::envSetMultiple($env);

    $tester = $this->deploy($input);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertFileDoesNotExist('artifact.json');
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderProblem(): array {
    $artifact = ['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code'] + self::ARTIFACT;
    $acquia = ['VORTEX_HOSTING' => 'acquia'] + $artifact;
    $token = '--to needs the name of a branch, so it cannot be used for a tag';

    return [
      'no type' => [[], [], 'VORTEX_DEPLOY_TYPES is required, but it has no value. Use artifact, webhook, lagoon.'],
      'unknown type' => [self::WEBHOOK, ['--type' => ['ftp']], 'VORTEX_DEPLOY_TYPES has an unknown type "ftp".'],
      'unknown mode' => [['VORTEX_DEPLOY_MODE' => 'commit'] + self::WEBHOOK, [], 'VORTEX_DEPLOY_MODE must be branch or tag, but it is "commit".'],
      'pull request that is not a number' => [['VORTEX_DEPLOY_PR' => 'pr-12'] + self::WEBHOOK, [], 'VORTEX_DEPLOY_PR must be a number, but it is "pr-12".'],
      'empty branch' => [self::WEBHOOK, ['branch' => ''], 'The branch and the environment after --to cannot be empty.'],
      'empty environment' => [self::WEBHOOK, ['--to' => ''], 'The branch and the environment after --to cannot be empty.'],
      'branch like an option' => [['VORTEX_DEPLOY_BRANCH' => '--force'] + self::WEBHOOK, [], 'The name of the branch is not valid.'],
      'no webhook' => [['VORTEX_DEPLOY_TYPES' => 'webhook'], [], 'VORTEX_DEPLOY_WEBHOOK_URL is required'],
      'no artifact settings' => [['VORTEX_DEPLOY_TYPES' => 'artifact'], [], "VORTEX_DEPLOY_ARTIFACT_SRC is required to deploy an artifact, but it has no value.\n[FAIL] VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE is required to deploy an artifact, but it has no value.\n[FAIL] VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL"],
      'missing source' => [['VORTEX_DEPLOY_ARTIFACT_SRC' => '../missing'] + $artifact, [], 'VORTEX_DEPLOY_ARTIFACT_SRC is not a directory: "../missing".'],
      'missing root' => [['VORTEX_DEPLOY_ARTIFACT_ROOT' => '../missing'] + $artifact, [], 'VORTEX_DEPLOY_ARTIFACT_ROOT is not a directory: "../missing".'],
      'source is the project' => [['VORTEX_DEPLOY_ARTIFACT_SRC' => '.'] + $artifact, [], 'must be a copy of the code outside the project, because Git Artifact deletes files in it.'],
      'source has the project' => [['VORTEX_DEPLOY_ARTIFACT_SRC' => '..'] + $artifact, [], 'must be a copy of the code outside the project'],
      'source in the project' => [['VORTEX_DEPLOY_ARTIFACT_SRC' => 'web'] + $artifact, [], 'must be a copy of the code outside the project'],
      'age' => [['VORTEX_DEPLOY_ARTIFACT_CLEANUP_PATTERN' => 'feature/*', 'VORTEX_DEPLOY_ARTIFACT_CLEANUP_AGE' => '0'] + $artifact, [], 'VORTEX_DEPLOY_ARTIFACT_CLEANUP_AGE must be 1 or more, but it is "0".'],
      'missing key' => [['VORTEX_SSH_FILE' => 'missing'] + $artifact, [], 'The SSH key file "missing" does not exist.'],
      'hosts not pinned in CI' => [['CI' => 'true'] + $artifact, [], 'The SSH host keys are not pinned. Set VORTEX_SSH_KNOWN_HOSTS'],
      'pinned hosts that SSH would ignore' => [['GIT_SSH_COMMAND' => 'ssh -o stricthostkeychecking=no', 'VORTEX_SSH_KNOWN_HOSTS' => 'a ssh-ed25519 AAA'] + $artifact, [], 'VORTEX_SSH_KNOWN_HOSTS has no effect, because the SSH command of Git sets'],
      'artifact of another branch' => [$artifact, ['branch' => 'main'], 'An artifact holds the checked-out code, which is the branch "feature/a". Check out "main" and build it first.'],
      'environment for a branch that is not checked out' => [['VORTEX_DEPLOY_BRANCH' => 'main'] + $acquia, ['--to' => 'stage'], 'An artifact holds the checked-out code, which is the branch "feature/a". Check out "main" and build it first.'],
      'environment without hosting' => [$artifact, ['--to' => 'stage'], 'VORTEX_HOSTING is required for --to, but it has no value.'],
      'unknown hosting' => [['VORTEX_HOSTING' => 'other'] + $artifact, ['--to' => 'stage'], 'VORTEX_HOSTING must be lagoon or acquia'],
      'environment for a tag' => [['VORTEX_DEPLOY_MODE' => 'tag'] + $acquia, ['--to' => 'stage'], $token],
      'environment for a branch with a token' => [['VORTEX_DEPLOY_ARTIFACT_DST_BRANCH' => '[branch]-[timestamp:Y]'] + $acquia, ['--to' => 'stage'], $token],
      'no Lagoon project' => [['VORTEX_DEPLOY_TYPES' => 'lagoon'], [], 'VORTEX_HOSTING_LAGOON_PROJECT is required to reach Lagoon, but it has no value.'],
      'other environment on Lagoon' => [['VORTEX_HOSTING' => 'lagoon'] + self::LAGOON_WEBHOOK, ['--to' => 'main'], 'On Lagoon a branch is its own environment, so --to cannot name a different one.'],
      'branch of a pull request on Lagoon' => [['VORTEX_HOSTING' => 'lagoon', 'VORTEX_DEPLOY_PR' => '12'] + self::LAGOON_WEBHOOK, ['--to' => 'feature/a'], 'On Lagoon a branch is its own environment'],
    ];
  }

  public function testNoBranch(): void {
    $this->detachHead();
    self::envSetMultiple(self::LAGOON_WEBHOOK);

    $tester = $this->deploy();
    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('There is no branch to deploy. Name it, or set VORTEX_DEPLOY_BRANCH.', $tester->getErrorOutput());

    self::envSetMultiple(['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code'] + self::ARTIFACT);
    $tester = $this->deploy(['branch' => 'main']);
    $this->assertStringContainsString('the checked-out code, which is not on a branch. Check out "main"', $tester->getErrorOutput());
  }

  public function testNoGitUrl(): void {
    $this->git('remote', 'set-url', 'origin', '/srv/git/mysite');
    self::envSetMultiple(self::LAGOON_WEBHOOK);

    $tester = $this->deploy();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('VORTEX_DEPLOY_LAGOON_WEBHOOK_GIT_URL is required', $tester->getErrorOutput());
  }

  public function testWebhook(): void {
    self::envSetMultiple(['VORTEX_DEPLOY_WEBHOOK_METHOD' => 'POST', 'VORTEX_DEPLOY_WEBHOOK_RESPONSE_STATUS' => '202'] + self::WEBHOOK);
    $this->http->responses = [new HttpResponse(202), new HttpResponse(200)];

    $tester = $this->deploy();
    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['POST'], array_column($this->http->requests, 'method'));
    $this->assertSame(['https://hooks.example.com/hidden'], array_column($this->http->requests, 'url'));
    $this->assertStringNotContainsString('hidden', $tester->getDisplay());

    $tester = $this->deploy();
    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The deployment webhook gave the status 200, and not 202.', $tester->getErrorOutput());
    $this->assertStringNotContainsString('hidden', $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderLagoonWebhook')]
  public function testLagoonWebhook(array $env, array $input, string $expected_event, array $expected): void {
    self::envSetMultiple($env + self::LAGOON_WEBHOOK);
    $this->http->responses = [new HttpResponse(200, '{"response":[{"project":"mysite","response":"private-key"}]}')];

    $tester = $this->deploy($input);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame([], $this->getCliCalls(), 'No login is used.');
    $this->assertStringNotContainsString('private-key', $tester->getDisplay());
    $this->assertStringNotContainsString('hidden', $tester->getDisplay());

    $request = $this->http->requests[0];
    $this->assertSame('https://webhook.amazeeio.cloud/', $request['url']);
    $this->assertContains('X-GitHub-Event: ' . $expected_event, $request['headers']);
    $this->assertContains('X-Hub-Signature-256: sha256=' . hash_hmac('sha256', (string) $request['body'], 'hidden-token'), $request['headers']);

    $body = (array) json_decode((string) $request['body'], TRUE);
    $this->assertSame($expected, array_intersect_key($body, $expected));
    $this->assertSame(['ssh_url' => 'git@github.com:org/mysite.git', 'clone_url' => 'git@github.com:org/mysite.git'], $body['repository']);
  }

  public static function dataProviderLagoonWebhook(): array {
    $pull_request = static fn(string $base, string $commit): array => [
      'number' => 12,
      'pull_request' => [
        'number' => 12,
        'title' => 'pr-12',
        'state' => 'open',
        'head' => ['ref' => 'feature/b', 'sha' => $commit],
        'base' => ['ref' => $base, 'sha' => 'origin/' . $base],
      ],
    ];
    $pr = ['VORTEX_DEPLOY_PR' => '12', 'VORTEX_DEPLOY_BRANCH' => 'feature/b'];

    return [
      'current branch' => [[], [], 'push', ['ref' => 'refs/heads/feature/a']],
      'branch of CI' => [['VORTEX_DEPLOY_BRANCH' => 'feature/b'], [], 'push', ['ref' => 'refs/heads/feature/b']],
      'named branch' => [['VORTEX_DEPLOY_BRANCH' => 'feature/b'], ['branch' => 'main'], 'push', ['ref' => 'refs/heads/main']],
      'own environment' => [['VORTEX_HOSTING' => 'lagoon'], ['--to' => 'feature/a'], 'push', ['ref' => 'refs/heads/feature/a']],
      'pull request' => [['VORTEX_DEPLOY_PR_HEAD' => 'abc', 'VORTEX_DEPLOY_PR_BASE_BRANCH' => 'main'] + $pr, [], 'pull_request', $pull_request('main', 'abc')],
      'pull request without a commit' => [$pr, [], 'pull_request', $pull_request('develop', 'origin/feature/b')],
      'own environment of a pull request' => [['VORTEX_HOSTING' => 'lagoon'] + $pr, ['--to' => 'pr-12'], 'pull_request', $pull_request('develop', 'origin/feature/b')],
    ];
  }

  #[DataProvider('dataProviderLagoonCli')]
  public function testLagoonCli(array $env, array $environments, array $expected): void {
    $this->createLagoonProject($environments, 'VORTEX_DEPLOY_TYPES=lagoon');
    self::envSetMultiple($env);

    $tester = $this->deploy();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $calls = array_map(static fn(array $call): string => explode(' --project mysite ', implode(' ', $call['arguments']))[1] ?? '', $this->getCliCalls());
    $this->assertSame($expected, array_slice($calls, 1));
    $this->assertStringContainsString('Lagoon started the deployment of', $tester->getDisplay());
  }

  public static function dataProviderLagoonCli(): array {
    return [
      'new branch' => [[], ['main' => 'production'], ['list environments', 'deploy branch --branch feature/a']],
      'deployed branch' => [[], ['feature/a' => 'development'], ['list environments', 'deploy latest --environment feature/a']],
      'pull request' => [
        ['VORTEX_DEPLOY_PR' => '12', 'VORTEX_DEPLOY_PR_HEAD' => 'abc'],
        [],
        ['deploy pullrequest --number 12 --base-branch-name develop --base-branch-ref origin/develop --head-branch-name feature/a --head-branch-ref abc --title pr-12'],
      ],
    ];
  }

  #[DataProvider('dataProviderLagoonCliFails')]
  public function testLagoonCliFails(string $error, array $env, int $expected_code, string $expected): void {
    $this->createFakeCli('bin/lagoon', ['data' => []], $error);
    file_put_contents('.env', self::LAGOON . 'VORTEX_DEPLOY_TYPES=lagoon');
    self::envSetMultiple($env);

    $tester = $this->deploy();

    $this->assertSame($expected_code, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertStringNotContainsString('Lagoon started', $tester->getDisplay());
  }

  public static function dataProviderLagoonCliFails(): array {
    $limit = 'would exceed the configured limit of 5 development environments';

    return [
      'limit' => [$limit, [], 0, 'Nothing was deployed: the Lagoon project cannot have more environments.'],
      'limit of the organization' => ['Environment would exceed organization environment quota: 5/5', [], 0, 'the Lagoon project cannot have more environments.'],
      'limit that fails' => [$limit, ['VORTEX_DEPLOY_LAGOON_FAIL_ENV_LIMIT_EXCEEDED' => '1'], 1, $limit],
      'other error' => ['connection refused', [], 1, 'connection refused'],
      'timeout' => ['context deadline exceeded', [], 1, 'context deadline exceeded'],
      'other error of a branch named like the limit' => ['cannot deploy fix/exceeded', ['VORTEX_DEPLOY_BRANCH' => 'fix/exceeded'], 1, 'cannot deploy fix/exceeded'],
    ];
  }

  #[DataProvider('dataProviderRoleOnLagoon')]
  public function testRoleOnLagoon(string $branch, int $expected_code): void {
    $this->createLagoonProject(['main' => 'production', 'release/1' => 'development', 'hotfix/2' => 'development']);
    self::envSetMultiple(self::LAGOON_WEBHOOK);
    $this->http->responses = [new HttpResponse(200)];

    $tester = $this->deploy(['branch' => $branch, '--to' => 'stage']);

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
  }

  public static function dataProviderRoleOnLagoon(): array {
    return [
      'own role' => ['release/1', 0],
      'own role, shared with another branch' => ['hotfix/2', 0],
      'other role' => ['main', 1],
    ];
  }

  #[DataProvider('dataProviderArtifact')]
  public function testArtifact(array $env, array $input, array $expected): void {
    self::envSetMultiple($env + ['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code'] + self::ARTIFACT);

    $tester = $this->deploy($input);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $root = realpath('.');
    $source = realpath('../code');
    $this->assertSame([
      'mysite@svn.example.com:mysite.git',
      '--root=' . $root,
      '--source=' . $source,
      '--branch=' . ($expected['branch'] ?? '[branch]'),
      '--gitignore=' . $source . '/.gitignore.artifact',
      '--log=' . ($expected['log'] ?? $root . '/deployment_log.txt'),
      ...$expected['options'] ?? [],
      '-vvv',
    ], $this->readArtifact()['arguments']);
    $this->assertFileEquals('.gitignore.artifact', '../code/.gitignore.artifact');
    $this->assertFileEquals('.git/HEAD', '../code/.git/HEAD');
    $this->assertSame('feature/a', $this->git('-C', '../code', 'symbolic-ref', '--short', 'HEAD'));
    $this->assertSame([], glob('.artifacts/tmp/*'));
  }

  public static function dataProviderArtifact(): array {
    return [
      'defaults' => [[], [], []],
      'checked-out branch' => [[], ['branch' => 'feature/a'], []],
      'branch of CI' => [['VORTEX_DEPLOY_BRANCH' => 'feature/b'], [], []],
      'tag' => [['VORTEX_DEPLOY_MODE' => 'tag', 'VORTEX_DEPLOY_ARTIFACT_DST_BRANCH' => 'main'], [], ['branch' => 'deployment/[tags:-]']],
      'tag, with Lagoon' => [['VORTEX_DEPLOY_MODE' => 'tag', 'VORTEX_DEPLOY_TYPES' => 'lagoon,artifact'], [], ['branch' => 'deployment/[tags:-]']],
      'settings' => [
        [
          'VORTEX_DEPLOY_ARTIFACT_DST_BRANCH' => 'main',
          'VORTEX_DEPLOY_ARTIFACT_LOG' => 'log.txt',
          'VORTEX_DEPLOY_ARTIFACT_CLEANUP_PATTERN' => 'feature/*,bugfix/*',
          'VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE' => '1',
        ],
        [],
        ['branch' => 'main', 'log' => 'log.txt', 'options' => ['--allow-classical-kex', '--cleanup-stale', '--cleanup-pattern=feature/*,bugfix/*', '--cleanup-age=7']],
      ],
      'age of the branches to delete' => [['VORTEX_DEPLOY_ARTIFACT_CLEANUP_PATTERN' => 'feature/*', 'VORTEX_DEPLOY_ARTIFACT_CLEANUP_AGE' => '30'], [], ['options' => ['--cleanup-stale', '--cleanup-pattern=feature/*', '--cleanup-age=30']]],
    ];
  }

  public function testArtifactFromHome(): void {
    rename('../code', '../home/code');
    self::envSetMultiple(['VORTEX_DEPLOY_ARTIFACT_SRC' => '~/code'] + self::ARTIFACT);

    $tester = $this->deploy();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertContains('--source=' . realpath('../home/code'), $this->readArtifact()['arguments']);
  }

  #[DataProvider('dataProviderCommitter')]
  public function testCommitter(array $config, array $expected): void {
    foreach ($config as $name => $value) {
      $this->git('config', $name, $value);
    }

    self::envSetMultiple(['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code'] + self::ARTIFACT);

    $this->assertSame(0, $this->deploy()->getStatusCode());
    $this->assertEquals($expected, $this->readArtifact()['env']);
    $this->assertFileDoesNotExist('../home/.gitconfig');
  }

  public static function dataProviderCommitter(): array {
    $name = ['GIT_AUTHOR_NAME' => 'Deployment Robot', 'GIT_COMMITTER_NAME' => 'Deployment Robot'];
    $email = ['GIT_AUTHOR_EMAIL' => 'deploy@example.com', 'GIT_COMMITTER_EMAIL' => 'deploy@example.com'];

    return [
      'none' => [[], $name + $email],
      'only a name' => [['user.name' => 'Own'], $email],
      'both' => [['user.name' => 'Own', 'user.email' => 'own@example.com'], []],
    ];
  }

  #[DataProvider('dataProviderSsh')]
  public function testSsh(array $env, string $config, string $expected, ?string $expected_hosts = NULL): void {
    file_put_contents('../home/.ssh/id_ed25519', 'ED25519');
    file_put_contents('../home/.ssh/id_deploy', 'ED25519');

    if ($config !== '') {
      $this->git('config', 'core.sshCommand', $config);
    }

    self::envSetMultiple($env + ['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code'] + self::ARTIFACT);
    $tester = $this->deploy();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $artifact = $this->readArtifact();
    $this->assertIsString($artifact['ssh']);
    $ssh = str_replace(realpath('../home') . '/', '~/', $artifact['ssh']);
    $this->assertSame($expected, preg_replace('/UserKnownHostsFile="[^"]+"/', 'UserKnownHostsFile="FILE"', $ssh));
    $this->assertSame($expected_hosts, $artifact['hosts']);
    $this->assertSame(['.', '..', 'id_deploy', 'id_ed25519'], scandir('../home/.ssh'));
  }

  public static function dataProviderSsh(): array {
    $default = " -i '~/.ssh/id_ed25519'";
    $off = ' -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null';
    $hosts = "a ssh-ed25519 AAA\nb ssh-ed25519 BBB\n";
    $pinned = " -o StrictHostKeyChecking=yes -o 'UserKnownHostsFile=\"FILE\"'";

    return [
      'default key' => [[], '', 'ssh' . $default],
      'agent' => [['VORTEX_DEPLOY_SSH_FILE' => 'false'], '', 'ssh'],
      'named key' => [['VORTEX_SSH_FILE' => '../home/.ssh/id_deploy'], '', "ssh -i '~/.ssh/id_deploy' -o IdentitiesOnly=yes"],
      'pinned hosts in CI' => [['CI' => 'true', 'VORTEX_SSH_KNOWN_HOSTS' => 'a ssh-ed25519 AAA\nb ssh-ed25519 BBB'], '', 'ssh' . $default . $pinned, $hosts],
      'pinned hosts come first' => [['VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1', 'VORTEX_SSH_KNOWN_HOSTS' => "a ssh-ed25519 AAA\nb ssh-ed25519 BBB"], '', 'ssh' . $default . $pinned, $hosts],
      'hosts not verified' => [['CI' => 'true', 'VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1'], '', 'ssh' . $default . $off],
      'command of the repository' => [[], 'ssh -v', 'ssh -v' . $default],
      'command of the shell' => [['GIT_SSH_COMMAND' => 'ssh -4', 'GIT_SSH' => '/bin/other'], 'ssh -v', 'ssh -4' . $default],
      'program of the shell' => [['GIT_SSH' => '/bin/my ssh'], '', "'/bin/my ssh'" . $default],
      'no SSH' => [['VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => 'https://example.com/a.git', 'CI' => 'true'], '', ''],
    ];
  }

  public function testArtifactHidesCredentials(): void {
    self::envSetMultiple(['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code', 'VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE' => 'https://user:hidden@example.com/a.git'] + self::ARTIFACT);

    $tester = $this->deploy();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertContains('https://user:hidden@example.com/a.git', $this->readArtifact()['arguments']);
    $this->assertStringContainsString("Pushed to https://[redacted]@example.com/a.git.\nLast line of https://[redacted]@example.com/a.git", $tester->getDisplay());
    $this->assertStringNotContainsString('hidden', $tester->getDisplay() . $tester->getErrorOutput());
  }

  public function testArtifactFails(): void {
    touch('fail-artifact');
    self::envSetMultiple(['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code', 'VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING' => '1'] + self::ARTIFACT);

    $tester = $this->deploy(['--type' => ['webhook', 'artifact']] + ['branch' => 'feature/a']);
    $this->assertStringContainsString('VORTEX_DEPLOY_WEBHOOK_URL is required', $tester->getErrorOutput());

    self::envSet('VORTEX_DEPLOY_WEBHOOK_URL', 'https://example.com');
    $tester = $this->deploy(['--type' => ['webhook', 'artifact']]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Git Artifact failed with exit code 1.', $tester->getErrorOutput());
    $this->assertStringContainsString('The SSH host is not verified', $tester->getDisplay());
    $this->assertSame([], $this->http->requests, 'The artifact comes before the webhook.');
  }

  public function testArtifactAfterFailedPush(): void {
    self::envSetMultiple(['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code'] + self::ARTIFACT);
    mkdir('../code/.git/refs/heads/feature', 0755, TRUE);
    touch('../code/.git/refs/heads/feature/a-artifact');

    foreach (['.git', '../code/.git'] as $directory) {
      mkdir($directory . '/objects/ab', 0755, TRUE);
      file_put_contents($directory . '/objects/ab/cdef', $directory);
      chmod($directory . '/objects/ab/cdef', 0440);
    }

    $tester = $this->deploy();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile('../code/.git/objects/ab/cdef', '.git');
    $this->assertSame(0640, fileperms('../code/.git/objects/ab/cdef') & 0777);
    $this->assertFileDoesNotExist('../code/.git/refs/heads/feature/a-artifact');
  }

  public function testSwitchWithoutCheckedOutBranch(): void {
    $this->detachHead();
    $this->createSlots([self::TASK, ['status' => 'completed']]);
    self::envSet('VORTEX_DEPLOY_BRANCH', 'feature/b');

    $tester = $this->deploy(['--to' => 'stage']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertContains('--branch=feature/b', $this->readArtifact()['arguments']);
  }

  public function testArtifactThatCannotBeCopied(): void {
    mkdir('../code/.gitignore.artifact');
    self::envSetMultiple(['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code'] + self::ARTIFACT);

    $tester = $this->deploy();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Cannot copy "', $tester->getErrorOutput());
    $this->assertFileDoesNotExist('artifact.json');
  }

  #[DataProvider('dataProviderSwitch')]
  public function testSwitch(array $env, array $input, array $expected, bool $is_switched): void {
    $this->createSlots($is_switched ? [self::TASK, ['status' => 'completed']] : []);
    self::envSetMultiple($env);

    $tester = $this->deploy($input);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertContains('--fail-on-missing-branch', $this->readArtifact()['arguments']);
    $this->assertContains('--branch=' . $expected['branch'], $this->readArtifact()['arguments']);
    $this->assertMatchesRegularExpression('/^ *To +' . preg_quote($expected['to'], '/') . ' *$/m', $tester->getDisplay());
    $this->assertMatchesRegularExpression('/^ *Replaces +' . preg_quote($expected['replaces'], '/') . ' *$/m', $tester->getDisplay());
    $this->assertMatchesRegularExpression('/^ *Keeps +the database and files of the environment *$/m', $tester->getDisplay());

    $calls = array_map(static fn(array $call): string => implode(' ', array_slice($call['arguments'], 2)), $this->getCliCalls());
    $this->assertSame($is_switched ? ['api:environments:code-switch id-test ' . $expected['branch'], 'api:notifications:find task-1'] : [], array_slice($calls, 2));
  }

  public static function dataProviderSwitch(): array {
    $to = 'test: the Stage environment (stage), branch main';

    return [
      'role' => [[], ['--to' => 'stage'], ['branch' => 'feature/a', 'to' => $to, 'replaces' => 'branch main'], TRUE],
      'branch that it runs' => [[], ['branch' => 'feature/a', '--to' => 'main'], ['branch' => 'feature/a', 'to' => $to, 'replaces' => 'branch main'], TRUE],
      'other name of the pushed branch' => [['VORTEX_DEPLOY_ARTIFACT_DST_BRANCH' => 'ci/[branch]'], ['--to' => 'stage'], ['branch' => 'ci/feature/a', 'to' => $to, 'replaces' => 'branch main'], TRUE],
      'runs the branch already' => [['VORTEX_DEPLOY_ARTIFACT_DST_BRANCH' => 'main'], ['--to' => 'stage'], ['branch' => 'main', 'to' => $to, 'replaces' => 'nothing: the environment runs this branch already'], FALSE],
    ];
  }

  public function testSwitchFails(): void {
    $this->createSlots([self::TASK, ['status' => 'failed']]);

    $tester = $this->deploy(['--to' => 'stage']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The Acquia task "task-1" failed.', $tester->getErrorOutput());
  }

  public function testAcquiaWithoutEnvironmentNeedsNoLogin(): void {
    self::envSetMultiple(['VORTEX_HOSTING' => 'acquia', 'VORTEX_DEPLOY_ARTIFACT_SRC' => '../code'] + self::ARTIFACT);

    $tester = $this->deploy();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame([], $this->getCliCalls());
  }

  #[DataProvider('dataProviderSlotNotFound')]
  public function testSlotNotFound(string $to, string $expected): void {
    $this->createSlots([]);

    $tester = $this->deploy(['--to' => $to]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringContainsString('test: the Stage environment (stage), branch main', $tester->getErrorOutput());
    $this->assertFileDoesNotExist('artifact.json');
  }

  public static function dataProviderSlotNotFound(): array {
    return [
      'role' => ['uat', 'No environment matches "uat". To name one, set VORTEX_ENVIRONMENT_UAT. The hosting has:'],
      'other branch' => ['feature/b', 'No environment matches "feature/b". The hosting has:'],
      'own branch, without a terminal' => ['feature/a', 'No environment matches "feature/a". The hosting has:'],
    ];
  }

  #[DataProvider('dataProviderChooseSlot')]
  public function testChooseSlot(array $slots, string $to, string $keys, int $expected_code, string $expected): void {
    $this->createSlots([self::TASK, ['status' => 'completed']], $slots);
    $this->promptyInput($keys);

    $tester = $this->deploy(['--to' => $to, '--yes' => TRUE], TRUE);

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderChooseSlot(): array {
    return [
      'any' => [self::SLOTS, 'feature/a', self::KEY_DOWN . self::KEY_ENTER, 0, 'Put the branch "feature/a" on the environment "test"'],
      'none' => [self::SLOTS, 'feature/a', '', 1, 'No environment matches "feature/a".'],
      'no environments' => [[], 'feature/a', self::KEY_ENTER, 1, 'The hosting has no environments.'],
      'several' => [['dev' => 'main', 'ode1' => 'main'], 'main', self::KEY_DOWN . self::KEY_ENTER, 0, 'on the environment "ode1"'],
    ];
  }

  #[DataProvider('dataProviderConfirm')]
  public function testConfirm(string $answer, int $expected_code, int $expected_requests): void {
    self::envSetMultiple(self::WEBHOOK);
    $this->http->responses = [new HttpResponse(200)];
    $this->promptyInput($answer . self::KEY_ENTER);

    $tester = $this->deploy([], TRUE);

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/Deploys +branch feature\/a/', $tester->getDisplay());
    $this->assertCount($expected_requests, $this->http->requests);
  }

  public static function dataProviderConfirm(): array {
    return [
      'yes' => ['y', 0, 1],
      'no' => ['n', 1, 0],
    ];
  }

  #[DataProvider('dataProviderDryRun')]
  public function testDryRun(array $env, array $expected): void {
    self::envSetMultiple($env + ['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code'] + self::ARTIFACT + self::WEBHOOK + self::LAGOON_WEBHOOK);

    $tester = $this->deploy(['--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());

    foreach ($expected as $text) {
      $this->assertStringContainsString($text, $tester->getDisplay());
    }

    $this->assertFileDoesNotExist('artifact.json');
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderDryRun(): array {
    $types = ['VORTEX_DEPLOY_TYPES' => 'lagoon,webhook,artifact,webhook'];

    return [
      'branch' => [$types, ['branch feature/a', 'prepare-artifact', 'push-artifact', 'call-webhook', 'deploy-lagoon', 'The approval level is "confirm".']],
      'pull request' => [['VORTEX_DEPLOY_PR' => '12'] + $types, ['pull request 12, branch feature/a', 'changes the Lagoon environment "pr-12"']],
      'tag' => [['VORTEX_DEPLOY_MODE' => 'tag'] + $types, ['the current tag', 'Lagoon cannot deploy a tag, so the "lagoon" type is left out.']],
      'skipped' => [['VORTEX_DEPLOY_SKIP' => '1'] + $types, ['Nothing is deployed.', 'The approval level is "none".']],
    ];
  }

  public function testToolIsDownloadedWithChecksum(): void {
    $command = new class() extends DeployCommand {

      /**
       * Gets the checksum of a version.
       */
      public function getChecksum(string $version, string $checksum): ?string {
        $this->gitArtifactVersion = $version;
        $this->gitArtifactChecksum = $checksum;

        return $this->createGitArtifactTool()->checksum;
      }

    };

    $this->assertStringStartsWith('e6ad2dc4', (string) $command->getChecksum('1.11.1', ''));
    $this->assertSame('abc', $command->getChecksum('1.11.1', 'ABC'));
    $this->assertNull($command->getChecksum('1.12.0', ''));
  }

  /**
   * Runs 'deploy'.
   *
   * @param array<string, mixed> $input
   *   The arguments and options.
   * @param bool $has_terminal
   *   Whether a person can answer.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function deploy(array $input = [], bool $has_terminal = FALSE): ApplicationTester {
    $command = new class($this->http, $has_terminal) extends DeployCommand {

      public function __construct(RecordingHttpClient $http, protected bool $hasTerminal) {
        parent::__construct($http);
        $this->setName('deploy');
      }

      protected function hasTerminal(): bool {
        return $this->hasTerminal;
      }

      protected function createAcquiaCli(): InstantAcquiaCli {
        return new InstantAcquiaCli($this->output, $this->createToolDownloader(), AcquiaCli::createTool('2.61.3', '.artifacts/tmp'), 'example-key', 'example-secret');
      }

    };

    return $this->runCommand(['command' => 'deploy'] + $input, $command);
  }

  /**
   * Creates an Acquia project that deploys an artifact.
   *
   * @param list<array<mixed>> $responses
   *   Responses after the ones that list the environments.
   * @param array<string, string> $environments
   *   Branches of the environments, keyed by name.
   */
  protected function createSlots(array $responses, array $environments = self::SLOTS): void {
    $this->createAcquiaProject($environments);
    $prepared = (array) json_decode((string) file_get_contents('bin/acli.json'), TRUE);
    file_put_contents('bin/acli.json', json_encode([...$prepared, ...$responses]));
    self::envSetMultiple(['VORTEX_DEPLOY_ARTIFACT_SRC' => '../code'] + self::ARTIFACT);
  }

  /**
   * Creates a PHP program.
   */
  protected function createProgram(string $path, string $code): void {
    file_put_contents($path, sprintf("#!%s\n<?php\n%s\n", PHP_BINARY, $code));
    chmod($path, 0755);
  }

  /**
   * Reads how Git Artifact was called.
   *
   * @return array{arguments: list<string>, ssh: string, hosts: string|null, env: array<string, string>}
   *   The call.
   */
  protected function readArtifact(): array {
    // @phpstan-ignore return.type
    return json_decode((string) file_get_contents('artifact.json'), TRUE, flags: JSON_THROW_ON_ERROR);
  }

  /**
   * Checks out a commit without a branch.
   */
  protected function detachHead(): void {
    $this->git('-c', 'user.name=a', '-c', 'user.email=a@example.com', 'commit', '--quiet', '--allow-empty', '--message=a');
    $this->git('checkout', '--quiet', '--detach');
  }

  /**
   * Runs Git in the project.
   */
  protected function git(string ...$arguments): string {
    $process = new Process(['git', ...array_values($arguments)]);
    $process->mustRun();

    return trim($process->getOutput());
  }

}
