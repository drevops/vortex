<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\HostingCli;

use DrevOps\VortexTooling\HostingCli\AcquiaCli;
use DrevOps\VortexTooling\HostingCli\HostingCli;
use DrevOps\VortexTooling\HostingCli\HostingCliException;
use DrevOps\VortexTooling\HostingCli\HostingDump;
use DrevOps\VortexTooling\Tests\Fixtures\HostingCli\InstantAcquiaCli;
use DrevOps\VortexTooling\ToolDownloader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests running the Acquia CLI.
 */
#[CoversClass(AcquiaCli::class)]
#[CoversClass(HostingCli::class)]
#[CoversClass(HostingDump::class)]
#[Group('cli')]
class AcquiaCliTest extends HostingCliTestCase {

  const TASK = '2343b683-b194-4217-982a-6a95c72ad9a8';

  const APPLICATIONS = [['uuid' => 'uuid-1', 'name' => 'Other'], ['uuid' => 'uuid-2', 'name' => 'My Site', 'hosting' => ['id' => 'prod:mysite']]];

  const STARTED = ['message' => 'Started.', '_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/' . self::TASK]]];

  public function testRunUsesTemporaryConfiguration(): void {
    self::envSet('ACLI_HOME', self::$tmp . '/home/.acquia');
    self::envSet('XDG_CACHE_HOME', self::$tmp . '/home/.cache');
    self::envSet('ACLI_KEY', 'own key');
    self::envSet('ACLI_ACCESS_TOKEN', 'own token');
    self::envSet('ACLI_CLOUD_API_BASE_URI', 'https://example.com');
    $this->createFakeCli('bin/acli', ['name' => 'example']);

    $cli = $this->createCli();
    $this->assertSame(['name' => 'example'], $cli->run('api:applications:find', 'abc'));
    $cli->run('api:accounts:find');

    $calls = $this->getCliCalls();
    $directory = $calls[0]['directory'];
    $this->assertSame([['--no-interaction', '--no-ansi', 'api:applications:find', 'abc'], ['--no-interaction', '--no-ansi', 'api:accounts:find']], array_column($calls, 'arguments'));
    $this->assertStringStartsWith(realpath('cache') . '/acli-config-', $directory);
    $this->assertSame([$directory, $directory], array_column($calls, 'directory'), 'The login is kept between commands.');
    $this->assertSame('700', $calls[0]['mode']);
    $this->assertEquals([
      'ACLI_HOME' => $directory,
      'ACLI_KEY' => 'example-key',
      'ACLI_NO_TELEMETRY' => 'true',
      'ACLI_SECRET' => 'example-secret',
      'XDG_CACHE_HOME' => $directory . '/cache',
    ], $calls[0]['environment']);

    unset($cli);
    $this->assertConfigurationIsRemoved();
    $this->assertSame([], array_diff(scandir('home') ?: [], ['.', '..']));
  }

  #[DataProvider('dataProviderFindApplication')]
  public function testFindApplication(string $name): void {
    $this->createFakeCli('bin/acli', self::APPLICATIONS);

    $this->assertSame('uuid-2', $this->createCli()->findApplication($name));
  }

  public static function dataProviderFindApplication(): array {
    return [
      'name' => ['My Site'],
      'name in another case' => ['my site'],
      'UUID' => ['uuid-2'],
      'hosting ID' => ['prod:mysite'],
      'hosting ID without its realm' => ['mysite'],
    ];
  }

  public function testFindApplicationPrefersId(): void {
    $this->createFakeCli('bin/acli', [['uuid' => 'uuid-1', 'name' => 'prod:mysite'], ...self::APPLICATIONS]);

    $this->assertSame('uuid-2', $this->createCli()->findApplication('prod:mysite'));
  }

  public function testSeveralApplications(): void {
    $this->createFakeCli('bin/acli', [['uuid' => 'uuid-3', 'name' => 'mysite'], ...self::APPLICATIONS]);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Several Acquia applications match "mysite": mysite (uuid-3), My Site (prod:mysite). Set VORTEX_HOSTING_ACQUIA_APP_NAME to the ID in brackets.');

    $this->createCli()->findApplication('mysite');
  }

  #[DataProvider('dataProviderApplicationNotFound')]
  public function testApplicationNotFound(array $applications, string $expected): void {
    $this->createFakeCli('bin/acli', $applications);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Acquia has no application "missing" that this login can reach. It can reach: ' . $expected);

    $this->createCli()->findApplication('missing');
  }

  public static function dataProviderApplicationNotFound(): array {
    return [
      'others' => [self::APPLICATIONS, 'Other (uuid-1), My Site (prod:mysite).'],
      'none' => [[], 'none.'],
    ];
  }

  public function testListEnvironments(): void {
    $this->createFakeCli('bin/acli', [['id' => '1-a', 'name' => 'dev', 'vcs' => ['path' => 'develop']], ['id' => '2-a', 'name' => 'ode1']]);

    $environments = $this->createCli()->listEnvironments('uuid-2');

    $this->assertSame(['--no-interaction', '--no-ansi', 'api:applications:environment-list', 'uuid-2'], $this->getCliCalls()[0]['arguments']);
    $this->assertSame(['1-a', '2-a'], array_column($environments, 'id'));
    $this->assertSame(['develop', ''], array_column($environments, 'branch'));
    $this->assertSame([['AH_SITE_ENVIRONMENT' => 'dev'], ['AH_SITE_ENVIRONMENT' => 'ode1']], array_column($environments, 'variables'));
  }

  #[DataProvider('dataProviderControlCharacters')]
  public function testControlCharacters(string $name, string $branch): void {
    $this->createFakeCli('bin/acli', [['id' => '1-a', 'name' => $name, 'vcs' => ['path' => $branch]]]);

    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage('The hosting gave an environment with control characters in its name or branch.');

    $this->createCli()->listEnvironments('uuid-2');
  }

  public static function dataProviderControlCharacters(): array {
    return [
      'escape sequence in a name' => ["dev\033[2K", 'develop'],
      'new line in a branch' => ['dev', "develop\nprod"],
    ];
  }

  public function testListEnvironmentsWithoutName(): void {
    $this->createFakeCli('bin/acli', [['id' => '1-a']]);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Acquia did not give the ID and the name of every environment of the application "uuid-2".');

    $this->createCli()->listEnvironments('uuid-2');
  }

  public function testFailureHidesLogin(): void {
    $this->createFakeCli('bin/acli', 'Rejected example-key and example-secret at https://user:pass@example.com');

    $this->expectException(HostingCliException::class);
    $this->expectExceptionMessage('"acli api:accounts:find [redacted]" failed with exit code 3.' . PHP_EOL . 'Rejected [redacted] and [redacted] at https://[redacted]@example.com');

    $this->createCli()->run('api:accounts:find', 'example-secret');
  }

  public function testLongFailureIsCut(): void {
    $this->createFakeCli('bin/acli', str_repeat('a', 5000));

    try {
      $this->createCli()->run('list');
      $this->fail('The command did not fail.');
    }
    catch (HostingCliException $exception) {
      $this->assertStringEndsWith('aaa...', $exception->getMessage());
      $this->assertLessThan(HostingCli::ERROR_LENGTH + 100, strlen($exception->getMessage()));
    }
  }

  public function testCreateTool(): void {
    $tool = AcquiaCli::createTool('2.61.3', 'cache');
    $this->assertSame('https://github.com/acquia/cli/releases/download/2.61.3/acli.phar', $tool->url);
    $this->assertSame(AcquiaCli::CHECKSUMS['2.61.3'], $tool->checksum);

    $tool = AcquiaCli::createTool('9.9.9', 'cache');
    $this->assertSame('https://api.github.com/repos/acquia/cli/releases/tags/9.9.9', $tool->checksumsUrl);
    $this->assertNull($tool->checksum);
  }

  #[DataProvider('dataProviderList')]
  public function testList(array $response, array $expected): void {
    $this->createFakeCli('bin/acli', $response);

    $this->assertSame($expected, $this->createCli()->list('api:applications:list'));
  }

  public static function dataProviderList(): array {
    return [
      'items' => [[['id' => 1], ['id' => 2]], [['id' => 1], ['id' => 2]]],
      'wrapped items' => [['total' => 1, '_embedded' => ['items' => [['id' => 1]]]], [['id' => 1]]],
      'wrapped, no items' => [['total' => 0, '_embedded' => []], []],
      'invalid items' => [['_embedded' => ['items' => 'none']], []],
      'no items' => [[], []],
    ];
  }

  public function testStartTask(): void {
    $this->createFakeCli('bin/acli', self::STARTED);

    $this->assertSame(self::TASK, $this->createCli()->startTask('api:environments:database-copy', 'target', 'mysite', 'source'));
    $this->assertSame(['api:environments:database-copy target mysite source'], $this->getCommands(4));
  }

  public function testStartCopy(): void {
    $this->createFakeCli('bin/acli', self::STARTED);

    $cli = $this->createCli();
    $this->assertSame(self::TASK, $cli->startDatabaseCopy('target', 'source', 'mysite'));
    $this->assertSame(self::TASK, $cli->startFilesCopy('target', 'source'));
    $this->assertSame('api:environments:database-copy target mysite source', $this->getCommands(4)[0]);
    $this->assertSame('api:environments:file-copy target --source=source', $this->getCommands(3)[1]);
  }

  #[DataProvider('dataProviderStartTaskFails')]
  public function testStartTaskFails(array $response): void {
    $this->createFakeCli('bin/acli', $response);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Acquia did not say which task "acli api:environments:file-copy target" started.');

    $this->createCli()->startTask('api:environments:file-copy', 'target');
  }

  public static function dataProviderStartTaskFails(): array {
    return [
      'no links' => [['message' => 'Done.']],
      'no notification' => [['_links' => ['self' => ['href' => 'https://example.com']]]],
      'no URL' => [['_links' => ['notification' => []]]],
      'other URL' => [['_links' => ['notification' => ['href' => 'https://example.com/notifications/']]]],
      'invalid URL' => [['_links' => ['notification' => ['href' => 1]]]],
    ];
  }

  public function testTaskSucceeds(): void {
    $this->createFakeCli('bin/acli', ['status' => 'in-progress'], 'timeout', ['status' => 'completed']);

    $cli = $this->createCli();
    $cli->waitForTask(self::TASK, AcquiaCli::DATABASE_COPY_LIMIT);

    $this->assertSame([10, 10, 10], $cli->waits);
    $this->assertSame('api:notifications:find ' . self::TASK, $this->getCommands(2)[0]);
  }

  public function testTaskFails(): void {
    $this->createFakeCli('bin/acli', ['status' => 'in-progress'], ['status' => 'failed']);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('The Acquia task "%s" failed.', self::TASK));

    $this->createCli()->waitForTask(self::TASK, AcquiaCli::FILES_COPY_LIMIT);
  }

  public function testTaskTakesTooLong(): void {
    $this->createFakeCli('bin/acli', ['status' => 'in-progress']);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('The Acquia task "%s" did not finish in 20 seconds.', self::TASK));

    $this->createCli()->waitForTask(self::TASK, 20);
  }

  public function testLimits(): void {
    $this->assertSame([10, 100, 50, 50], array_map(static fn(int $limit): int => intdiv($limit, 60), [AcquiaCli::BACKUP_LIMIT, AcquiaCli::DATABASE_COPY_LIMIT, AcquiaCli::FILES_COPY_LIMIT, AcquiaCli::CLEAR_CACHES_LIMIT]));
  }

  public function testSwitchCode(): void {
    $this->createFakeCli('bin/acli', self::STARTED, ['status' => 'in-progress'], ['status' => 'completed']);

    $cli = $this->createCli();
    $cli->switchCode('env-id', 'release/1.2');

    $this->assertSame([10, 10], $cli->waits);
    $this->assertSame('api:environments:code-switch env-id release/1.2', $this->getCommands(3)[0]);
  }

  public function testListDomains(): void {
    $this->createFakeCli(
      'bin/acli',
      [['hostname' => 'a.example.com', 'flags' => ['wildcard' => FALSE]], ['hostname' => '*.example.com', 'flags' => ['wildcard' => TRUE]]],
      ['_embedded' => ['items' => [['hostname' => 'b_1.example.com'], ['hostname' => 'a.example.com']]]],
      [],
    );

    $this->assertSame(['a.example.com', 'b_1.example.com'], $this->createCli()->listDomains('env-id'));
    $this->assertSame(array_map(static fn(int $offset): string => 'api:environments:domain-list env-id --limit=100 --offset=' . $offset, [0, 2, 4]), $this->getCommands(4));
  }

  public function testListDomainsStopsAtRepeatedPage(): void {
    $this->createFakeCli('bin/acli', [['hostname' => 'a.example.com']]);

    $this->assertSame(['a.example.com'], $this->createCli()->listDomains('env-id'));
    $this->assertCount(2, $this->getCliCalls());
  }

  public function testListDomainsStopsAtLimit(): void {
    $pages = array_map(static fn(int $page): array => [['hostname' => sprintf('d%d.example.com', $page)]], range(0, AcquiaCli::DOMAIN_PAGES_LIMIT));
    $this->createFakeCli('bin/acli', ...$pages);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Acquia gave more than 100 pages of domains for the environment "env-id".');

    $this->createCli()->listDomains('env-id');
  }

  #[DataProvider('dataProviderListDomainsFails')]
  public function testListDomainsFails(array $domain): void {
    $this->createFakeCli('bin/acli', [$domain]);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Acquia gave a domain without a valid name for the environment "env-id".');

    $this->createCli()->listDomains('env-id');
  }

  public static function dataProviderListDomainsFails(): array {
    return [
      'no name' => [['id' => 1]],
      'option' => [['hostname' => '--help']],
      'control character' => [['hostname' => "a.example.com\033[2K"]],
      'list' => [['hostname' => 'a.example.com,b.example.com']],
    ];
  }

  public function testClearCaches(): void {
    $this->createFakeCli('bin/acli', self::STARTED, ['status' => 'in-progress'], ['status' => 'completed']);

    $cli = $this->createCli();
    $cli->clearCaches('env-id', 'a.example.com');

    $this->assertSame([10, 10], $cli->waits);
    $this->assertSame('api:environments:clear-caches env-id a.example.com', $this->getCommands(3)[0]);
  }

  public function testCreateBackup(): void {
    $existing = [['id' => 1, 'completed_at' => '2026-12-01T00:00:00+00:00'], ['completed_at' => '2026-12-01T00:00:00+00:00']];
    $this->createFakeCli(
      'bin/acli',
      [['id' => 3, 'completed_at' => NULL], ...$existing],
      self::STARTED,
      [['id' => 2, 'completed_at' => NULL], ['id' => 3, 'completed_at' => NULL], ...$existing],
      ['status' => 'in-progress'],
      [['id' => 3, 'completed_at' => '2026-12-27T00:00:00+00:00'], ...$existing],
      ['status' => 'completed'],
      [['id' => 2, 'completed_at' => '2026-12-27T00:00:00+00:00'], ...$existing],
    );

    $cli = $this->createCli();

    $this->assertSame('2', $cli->createBackup('env-id', 'mysite'));
    $this->assertSame([10, 10, 10], $cli->waits);
    $this->assertSame('api:environments:database-backup-list env-id mysite', $this->getCommands(3)[0]);
    $this->assertSame('api:environments:database-backup-create env-id mysite', $this->getCommands(3)[1]);
  }

  public function testCreateBackupFails(): void {
    $this->createFakeCli('bin/acli', [], self::STARTED, [], ['status' => 'failed']);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('The Acquia task "%s" failed.', self::TASK));

    $this->createCli()->createBackup('env-id', 'mysite');
  }

  public function testCreateBackupTakesTooLong(): void {
    $existing = [['id' => 1, 'completed_at' => '2026-12-01T00:00:00+00:00']];
    $this->createFakeCli('bin/acli', $existing, self::STARTED, $existing, ['status' => 'in-progress'], $existing, ['status' => 'in-progress']);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('The backup of the database "mysite" did not finish in 20 seconds.');

    $this->createCli()->createBackup('env-id', 'mysite', 20);
  }

  #[DataProvider('dataProviderFindNewestBackup')]
  public function testFindNewestBackup(array $backups, ?string $expected): void {
    $this->createFakeCli('bin/acli', $backups);

    $this->assertSame($expected, $this->createCli()->findNewestBackup('env-id', 'mysite')?->id);
    $this->assertSame('api:environments:database-backup-list env-id mysite', $this->getCommands(3)[0]);
  }

  public static function dataProviderFindNewestBackup(): array {
    $old = ['id' => 1, 'completed_at' => '2026-12-01T00:00:00+00:00'];
    $new = ['id' => 2, 'completed_at' => '2026-12-02T00:00:00+00:00'];

    return [
      'newest first' => [[$new, $old], '2'],
      'newest last' => [[$old, $new], '2'],
      'time zones' => [[$new, ['id' => 3, 'completed_at' => '2026-12-02T01:00:00+02:00']], '2'],
      'not complete' => [[['id' => 3, 'completed_at' => NULL], $old], '1'],
      'no ID' => [[['completed_at' => '2026-12-03T00:00:00+00:00'], $old], '1'],
      'not a time' => [[['id' => 3, 'completed_at' => 'tomorrow'], ['id' => 4, 'completed_at' => '2026-99-99'], $old], '1'],
      'none' => [[], NULL],
    ];
  }

  #[DataProvider('dataProviderBackupUrl')]
  public function testBackupUrl(array $response, ?string $expected): void {
    $this->createFakeCli('bin/acli', $response);

    if ($expected === NULL) {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessage('Acquia gave no URL for the backup "2".');
    }

    $this->assertSame($expected, $this->createCli()->getBackupUrl('env-id', 'mysite', '2'));
    $this->assertSame('api:environments:database-backup-download env-id mysite 2', $this->getCommands(4)[0]);
  }

  public static function dataProviderBackupUrl(): array {
    return [
      'URL' => [['url' => 'https://example.com/a'], 'https://example.com/a'],
      'link' => [['_links' => ['download' => ['href' => 'https://example.com/b']]], 'https://example.com/b'],
      'neither' => [['message' => 'Done.'], NULL],
      'invalid URL' => [['url' => ['a']], NULL],
    ];
  }

  /**
   * Creates the CLI with a clock that does not wait.
   */
  protected function createCli(): InstantAcquiaCli {
    return new InstantAcquiaCli($this->output, new ToolDownloader($this->output), AcquiaCli::createTool('2.61.3', 'cache'), 'example-key', 'example-secret');
  }

}
