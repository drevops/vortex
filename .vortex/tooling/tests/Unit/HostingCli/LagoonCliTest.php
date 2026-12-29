<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\HostingCli;

use DrevOps\VortexTooling\HostingCli\HostingCli;
use DrevOps\VortexTooling\HostingCli\HostingCliException;
use DrevOps\VortexTooling\HostingCli\HostingDump;
use DrevOps\VortexTooling\HostingCli\LagoonCli;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Tests\Fixtures\HostingCli\InstantLagoonCli;
use DrevOps\VortexTooling\ToolDownloader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests running the Lagoon CLI.
 */
#[CoversClass(HostingCli::class)]
#[CoversClass(HostingDump::class)]
#[CoversClass(LagoonCli::class)]
#[Group('cli')]
class LagoonCliTest extends HostingCliTestCase {

  public function testRunLogsInOnceInTemporaryConfiguration(): void {
    file_put_contents('home/.lagoon.yml', 'own configuration');
    $this->createFakeCli('bin/lagoon', ['data' => []]);

    $cli = $this->createCli('/keys/id_ed25519');
    $this->assertSame([], $this->getCliCalls(), 'Nothing runs before the first command.');

    $this->assertSame(['data' => []], $cli->run('list', 'environments'));
    $cli->run('whoami');

    $calls = $this->getCliCalls();
    $this->assertCount(3, $calls);

    $file = $calls[0]['directory'] . '/lagoon.yml';
    $this->assertStringStartsWith(realpath('cache') . '/lagoon-config-', $file);
    $this->assertSame("lagoons: {}\n", $calls[0]['configuration']);
    $this->assertSame('700', $calls[0]['mode']);
    $this->assertSame(['--config-file', $file, '--skip-update-check', 'config', 'add', '--force', '--lagoon', 'example', '--graphql', 'https://api.example.com/graphql', '--hostname', 'token.example.com', '--port', '2222'], $calls[0]['arguments']);

    $global = ['--config-file', $file, '--force', '--skip-update-check', '--output-json', '--ssh-key', '/keys/id_ed25519', '--lagoon', 'example', '--project', 'mysite'];
    $this->assertSame([...$global, 'list', 'environments'], $calls[1]['arguments']);
    $this->assertSame([...$global, 'whoami'], $calls[2]['arguments']);

    unset($cli);
    $this->assertConfigurationIsRemoved();
    $this->assertStringEqualsFile('home/.lagoon.yml', 'own configuration');
  }

  public function testRunWithoutKeyFile(): void {
    $this->createFakeCli('bin/lagoon', []);

    $this->createCli()->run('whoami');

    $this->assertNotContains('--ssh-key', $this->getCliCalls()[1]['arguments']);
  }

  public function testKnownHostsAreNotChanged(): void {
    $this->createFakeCli('bin/lagoon', []);

    $this->createCli()->run('whoami');

    $this->assertDirectoryDoesNotExist('home/.ssh');
  }

  public function testFailedLogin(): void {
    file_put_contents('bin/lagoon', "#!/bin/sh\necho 'bad flag' >&2\nexit 1\n");
    chmod('bin/lagoon', 0755);

    try {
      $this->createCli()->run('whoami');
      $this->fail('The login did not fail.');
    }
    catch (HostingCliException $exception) {
      $this->assertStringStartsWith('"lagoon config add --force --lagoon example', $exception->getMessage());
      $this->assertStringEndsWith('failed with exit code 1.' . PHP_EOL . 'bad flag', $exception->getMessage());
    }

    $this->assertSame([], glob('cache/*'));
  }

  public function testConfigurationDirectoryNotWritable(): void {
    $this->createFakeCli('bin/lagoon', []);
    file_put_contents('cache', '');

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Cannot log in with lagoon. The directory "cache" is not writable. Set VORTEX_LAGOONCLI_PATH to a writable directory.');

    $this->createCli()->run('whoami');
  }

  public function testDownload(): void {
    $script = "#!/bin/sh\necho '[]'\n";
    $http = new RecordingHttpClient();
    $http->responses = [new HttpResponse(200, hash('sha256', $script) . '  lagoon-cli-v1.2.3-linux-amd64'), new HttpResponse(200, $script)];

    $this->assertSame([], $this->createCli(http: $http)->run('whoami'));

    $release = 'https://github.com/uselagoon/lagoon-cli/releases/download/v1.2.3';
    $this->assertSame([$release . '/checksums.txt', $release . '/lagoon-cli-v1.2.3-linux-amd64'], array_column($http->requests, 'url'));
    $this->assertSame(['cache/lagoon-v1.2.3'], glob('cache/*'));
  }

  #[DataProvider('dataProviderCreateTool')]
  public function testCreateTool(string $system, string $machine, string $expected): void {
    $this->assertSame($expected, basename(LagoonCli::createTool('v1.2.3', 'cache', $system, $machine)->url));
  }

  public static function dataProviderCreateTool(): array {
    return [
      'Linux on Intel' => ['Linux', 'x86_64', 'lagoon-cli-v1.2.3-linux-amd64'],
      'Linux on ARM' => ['Linux', 'aarch64', 'lagoon-cli-v1.2.3-linux-arm64'],
      'macOS on Intel' => ['Darwin', 'x86_64', 'lagoon-cli-v1.2.3-darwin-amd64'],
      'macOS on ARM' => ['Darwin', 'arm64', 'lagoon-cli-v1.2.3-darwin-arm64'],
    ];
  }

  #[DataProvider('dataProviderNotJson')]
  public function testNotJson(string $output, string $expected): void {
    file_put_contents('bin/lagoon', sprintf("#!/bin/sh\necho '%s'\n", $output));
    chmod('bin/lagoon', 0755);

    $this->expectException(HostingCliException::class);
    $this->expectExceptionMessage('"lagoon whoami" did not return JSON.' . $expected);

    $this->createCli()->run('whoami');
  }

  public static function dataProviderNotJson(): array {
    return [
      'text' => ['Hello', PHP_EOL . 'Hello'],
      'nothing' => ['', ' It printed nothing.'],
    ];
  }

  public function testListEnvironments(): void {
    $this->createFakeCli('bin/lagoon', [
      'data' => [
        ['name' => 'main', 'deploytype' => 'branch', 'environmenttype' => 'production'],
        ['name' => 'pr-1', 'deploytype' => 'pullrequest', 'environmenttype' => 'development'],
        ['name' => 'live', 'deploytype' => 'PROMOTE', 'environmenttype' => 'PRODUCTION'],
      ],
    ]);

    $environments = $this->createCli()->listEnvironments();

    $this->assertSame('list environments', $this->getCommands(2)[1]);
    $this->assertSame(['main', 'pr-1', 'live'], array_column($environments, 'name'));
    $this->assertSame(['main', 'pr-1', 'live'], array_column($environments, 'id'));
    $this->assertSame(['main', '', ''], array_column($environments, 'branch'));
    $this->assertSame('mysite-main@ssh.example.com', $environments[0]->address);
    $this->assertSame(['LAGOON_KUBERNETES' => 'lagoon', 'LAGOON_ENVIRONMENT_TYPE' => 'production', 'LAGOON_GIT_BRANCH' => 'main'], $environments[0]->variables);
    $this->assertSame(['production', 'development', 'production'], array_column(array_column($environments, 'variables'), 'LAGOON_ENVIRONMENT_TYPE'));
  }

  public function testListEnvironmentsOfEmptyProject(): void {
    $this->createFakeCli('bin/lagoon', ['data' => [[]]]);

    $this->assertSame([], $this->createCli()->listEnvironments());
  }

  #[DataProvider('dataProviderListEnvironmentsFails')]
  public function testListEnvironmentsFails(array $response, string $expected): void {
    $this->createFakeCli('bin/lagoon', $response);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected);

    $this->createCli()->listEnvironments();
  }

  public static function dataProviderListEnvironmentsFails(): array {
    $incomplete = 'Lagoon did not give the name and the type of every environment of the project "mysite".';

    return [
      'no data' => [['result' => 'success'], 'Lagoon did not list the environments of the project "mysite".'],
      'no type' => [['data' => [['name' => 'main']]], $incomplete],
      'no name' => [['data' => [['environmenttype' => 'production']]], $incomplete],
      'text' => [['data' => ['main']], $incomplete],
    ];
  }

  #[DataProvider('dataProviderDeployBranch')]
  public function testDeployBranch(string $branch, string $expected): void {
    $this->createFakeCli('bin/lagoon', ['data' => [['name' => 'main', 'deploytype' => 'branch', 'environmenttype' => 'production'], ['name' => 'pr-1', 'deploytype' => 'pullrequest', 'environmenttype' => 'development']]], ['result' => 'success']);

    $this->createCli()->deployBranch($branch);

    $this->assertSame($expected, $this->getCommands(4)[2]);
  }

  public static function dataProviderDeployBranch(): array {
    return [
      'deployed' => ['main', 'deploy latest --environment main'],
      'new' => ['feature/a', 'deploy branch --branch feature/a'],
      'named like a pull request' => ['pr-1', 'deploy branch --branch pr-1'],
    ];
  }

  public function testDeployPullRequest(): void {
    $this->createFakeCli('bin/lagoon', ['result' => 'success']);

    $this->createCli()->deployPullRequest(1, 'main', 'feature/a', 'abc');

    $this->assertSame('deploy pullrequest --number 1 --base-branch-name main --base-branch-ref origin/main --head-branch-name feature/a --head-branch-ref abc --title pr-1', $this->getCommands(14)[1]);
  }

  public function testStartTask(): void {
    $this->createFakeCli('bin/lagoon', ['result' => 'success', 'data' => ['id' => 42]]);

    $this->assertSame('42', $this->createCli()->startTask('drush-sqldump', 'main'));
    $this->assertSame('run drush-sqldump --environment main', $this->getCommands(4)[1]);
  }

  #[DataProvider('dataProviderStartTaskFails')]
  public function testStartTaskFails(array $response): void {
    $this->createFakeCli('bin/lagoon', $response);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Lagoon did not start the task "drush-sqldump" in the environment "main".');

    $this->createCli()->startTask('drush-sqldump', 'main');
  }

  public static function dataProviderStartTaskFails(): array {
    return [
      'no data' => [['result' => 'success']],
      'no ID' => [['data' => []]],
      'empty ID' => [['data' => ['id' => '']]],
      'invalid ID' => [['data' => ['id' => []]]],
    ];
  }

  public function testTaskSucceeds(): void {
    $this->createFakeCli('bin/lagoon', self::taskStatus('new'), self::taskStatus('running'), ['data' => []], self::taskStatus('complete'));

    $cli = $this->createCli();
    $cli->waitForTask('42');

    $this->assertSame([10, 10, 10, 10], $cli->waits);
    $this->assertSame('get task-by-id --id 42', $this->getCommands(4)[4]);
    $this->assertSame('....' . PHP_EOL, $this->output->fetch());
  }

  #[DataProvider('dataProviderTaskFails')]
  public function testTaskFails(string $status): void {
    $this->createFakeCli('bin/lagoon', self::taskStatus('running'), self::taskStatus($status));
    $cli = $this->createCli();

    try {
      $cli->waitForTask('42');
      $this->fail('The task did not fail.');
    }
    catch (\RuntimeException $exception) {
      $this->assertSame(sprintf('The Lagoon task "42" has the status "%s".', $status), $exception->getMessage());
    }

    $this->assertCount(2, $cli->waits, 'The wait ends at once.');
  }

  public static function dataProviderTaskFails(): array {
    return [
      'failed' => ['failed'],
      'cancelled' => ['cancelled'],
      'error' => ['error'],
    ];
  }

  #[DataProvider('dataProviderTaskTakesTooLong')]
  public function testTaskTakesTooLong(int $limit, int $interval, array $expected): void {
    $this->createFakeCli('bin/lagoon', self::taskStatus('running'));
    $cli = $this->createCli();

    try {
      $cli->waitForTask('42', $limit, $interval);
      $this->fail('The wait did not end.');
    }
    catch (\RuntimeException $exception) {
      $this->assertSame(sprintf('The Lagoon task "42" did not finish in %d seconds.', $limit), $exception->getMessage());
    }

    $this->assertSame($expected, $cli->waits);
  }

  public static function dataProviderTaskTakesTooLong(): array {
    return [
      'whole intervals' => [30, 10, [10, 10, 10]],
      'last interval is cut' => [25, 10, [10, 10, 5]],
      'no time' => [0, 10, [1]],
      'no interval' => [2, 0, [1, 1]],
    ];
  }

  public function testDefaultLimit(): void {
    $this->assertSame(100 * 60, LagoonCli::DUMP_LIMIT);
  }

  public function testFailedChecksAreRepeated(): void {
    $failures = array_fill(0, HostingCli::MAX_FAILED_CHECKS - 1, 'connection refused');
    $this->createFakeCli('bin/lagoon', ...[...$failures, self::taskStatus('running'), ...$failures, self::taskStatus('complete')]);

    $cli = $this->createCli();
    $cli->waitForTask('42');

    $this->assertCount(12, $cli->waits);
  }

  public function testRepeatedFailedChecksEndWait(): void {
    $this->createFakeCli('bin/lagoon', 'connection refused');
    $cli = $this->createCli();

    try {
      $cli->waitForTask('42');
      $this->fail('The wait did not end.');
    }
    catch (HostingCliException $exception) {
      $this->assertSame('"lagoon get task-by-id --id 42" failed with exit code 3.' . PHP_EOL . 'connection refused', $exception->getMessage());
    }

    $this->assertCount(HostingCli::MAX_FAILED_CHECKS, $cli->waits);
  }

  public function testRunTakesTooLong(): void {
    file_put_contents('bin/lagoon', "#!/bin/sh\ncase \"\$*\" in *whoami*) exec /bin/sleep 30 ;; esac\n");
    chmod('bin/lagoon', 0755);

    $cli = new class($this->output, new ToolDownloader($this->output), LagoonCli::createTool('v1.2.3', 'cache'), 'mysite', 'example', '', '', '', '') extends LagoonCli {

      const TIMEOUT = 1;

    };

    $this->expectException(HostingCliException::class);
    $this->expectExceptionMessage('"lagoon whoami" did not finish in 1 seconds.');

    $cli->run('whoami');
  }

  #[DataProvider('dataProviderFindDump')]
  public function testFindDump(array $response, ?string $expected): void {
    $this->createFakeCli('bin/lagoon', $response);

    $this->assertSame($expected, $this->createCli()->findDump('main', 3600)?->id);
    $this->assertSame('list tasks --environment main', $this->getCommands(4)[1]);
  }

  public static function dataProviderFindDump(): array {
    $task = static fn(int|array $id, int $age, string $status = 'complete', string $name = 'Drush sql-dump'): array => ['id' => $id, 'name' => $name, 'status' => $status, 'created' => gmdate('Y-m-d H:i:s', time() - $age)];

    return [
      'newest first' => [['data' => [$task(2, 60), $task(1, 600)]], '2'],
      'newest last' => [['data' => [$task(1, 600), $task(2, 60)]], '2'],
      'other tasks' => [['data' => [$task(3, 10, name: 'Drush archive-dump'), $task(4, 10, 'failed'), $task([], 10), 'text', $task(1, 600)]], '1'],
      'no time' => [['data' => [['created' => NULL] + $task(1, 60)]], NULL],
      'too old' => [['data' => [$task(1, 3700)]], NULL],
      'no tasks' => [['data' => [[]]], NULL],
      'no data' => [['result' => 'success'], NULL],
    ];
  }

  #[DataProvider('dataProviderDumpUrl')]
  public function testDumpUrl(array $response, ?string $expected): void {
    $this->createFakeCli('bin/lagoon', $response);
    $this->assertSame($expected !== NULL, $this->createCli()->hasDumpFile('42'));

    if ($expected === NULL) {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessage('The Lagoon task "42" has no file to download.');
    }

    $this->assertSame($expected, $this->createCli()->getDumpUrl('42'));
    $this->assertSame('raw --raw query{taskById(id:42){files{download}}}', $this->getCommands(3)[1]);
  }

  public static function dataProviderDumpUrl(): array {
    $task = ['taskById' => ['files' => [['download' => 'https://example.com/a']]]];

    return [
      'response' => [$task, 'https://example.com/a'],
      'wrapped response' => [['data' => $task], 'https://example.com/a'],
      'no files' => [['taskById' => ['files' => []]], NULL],
      'no task' => [['taskById' => NULL], NULL],
      'invalid URL' => [['taskById' => ['files' => [['download' => 1]]]], NULL],
    ];
  }

  public function testFailureHidesSignedUrl(): void {
    $this->createFakeCli('bin/lagoon', 'warning {"download":"https:\/\/example.com\/a.gz?X-Signature=SECRET\u0026X-Date=1"} end');

    $this->expectException(HostingCliException::class);
    $this->expectExceptionMessage('warning {"download":"https:\/\/example.com\/a.gz?[redacted]"} end');

    $this->createCli()->getDumpUrl('42');
  }

  public function testDumpUrlNeedsNumber(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('"1){id}" is not the ID of a Lagoon task.');

    $this->createCli()->getDumpUrl('1){id}');
  }

  /**
   * Creates the response with the status of a task.
   */
  protected static function taskStatus(string $status): array {
    return ['data' => [['id' => '42', 'status' => $status]]];
  }

  /**
   * Creates the CLI with a clock that does not wait.
   */
  protected function createCli(string $key_file = '', RecordingHttpClient $http = new RecordingHttpClient()): InstantLagoonCli {
    return new InstantLagoonCli($this->output, new ToolDownloader($this->output, $http), LagoonCli::createTool('v1.2.3', 'cache', 'Linux', 'x86_64'), 'mysite', 'example', 'https://api.example.com/graphql', 'token.example.com', '2222', 'ssh.example.com', $key_file);
  }

}
