<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\VortexTooling\Command\PurgeCacheCommand;
use DrevOps\VortexTooling\Tests\Fixtures\Command\InstantPurgeCacheCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests 'vortex purge cache'.
 */
#[CoversClass(PurgeCacheCommand::class)]
#[Group('cli')]
class PurgeCacheCommandTest extends EnvironmentsTestCase {

  use PromptyTestTrait;

  const ENVIRONMENTS = ['dev' => 'develop', 'test' => 'main', 'ode1' => 'develop', 'prod' => 'tags/1.0'];

  const STARTED = ['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/task-1']]];

  protected function tearDown(): void {
    $this->promptyTearDown();

    parent::tearDown();
  }

  #[DataProvider('dataProviderClearsCaches')]
  public function testClearsCaches(array $input, array $env, string $expected_id, string $expected_text): void {
    $this->createProject([['hostname' => 'a.example.com'], ['hostname' => 'b.example.com']], [], self::STARTED, ['status' => 'completed'], self::STARTED, ['status' => 'completed']);
    self::envSetMultiple($env);

    $tester = $this->runCommand(['command' => 'purge cache'] + $input, new InstantPurgeCacheCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString($expected_text, $tester->getDisplay());
    $this->assertSame([
      sprintf('api:environments:domain-list %s --limit=100 --offset=0', $expected_id),
      sprintf('api:environments:domain-list %s --limit=100 --offset=2', $expected_id),
      sprintf('api:environments:clear-caches %s a.example.com', $expected_id),
      'api:notifications:find task-1',
      sprintf('api:environments:clear-caches %s b.example.com', $expected_id),
      'api:notifications:find task-1',
    ], $this->getCommands());
  }

  public static function dataProviderClearsCaches(): array {
    return [
      'role' => [['--environment' => 'stage'], [], 'id-test', 'test: the Stage environment (stage), branch main'],
      'Production' => [['--environment' => 'prod'], [], 'id-prod', 'prod: the Production environment (prod)'],
      'name in a variable' => [[], ['VORTEX_PURGE_CACHE_ENVIRONMENT' => 'ode1'], 'id-ode1', 'ode1: a preview environment'],
      'the environment that it runs in' => [[], ['AH_SITE_ENVIRONMENT' => 'dev'], 'id-dev', 'dev: the Development environment (dev)'],
      'another one than it runs in' => [['--environment' => 'stage'], ['AH_SITE_ENVIRONMENT' => 'dev'], 'id-test', 'test: the Stage environment'],
    ];
  }

  public function testEnvironmentItRunsInIsNotTakenForRole(): void {
    $this->createProject([], []);
    // 'dev' names another environment as a role.
    self::envSetMultiple(['AH_SITE_ENVIRONMENT' => 'dev', 'VORTEX_ENVIRONMENT_DEV' => 'ode1']);

    $tester = $this->runCommand(['command' => 'purge cache'], new InstantPurgeCacheCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('The environment has no domains with caches to clear.', $tester->getDisplay());
    $this->assertSame(['api:environments:domain-list id-dev --limit=100 --offset=0'], $this->getCommands());
  }

  public function testFailedDomainDoesNotStopOthers(): void {
    $this->createProject([['hostname' => 'a.example.com'], ['hostname' => 'b.example.com']], [], self::STARTED, ['status' => 'failed'], self::STARTED, ['status' => 'completed']);

    $tester = $this->runCommand(['command' => 'purge cache', '--environment' => 'stage'], new InstantPurgeCacheCommand());

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The Acquia task "task-1" failed.', $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringContainsString('The caches were not cleared for: a.example.com.', $tester->getErrorOutput());
    $this->assertContains('api:environments:clear-caches id-test b.example.com', $this->getCommands());
  }

  public function testDryRun(): void {
    $this->createProject([['hostname' => 'a.example.com']]);

    $tester = $this->runCommand(['command' => 'purge cache', '--environment' => 'stage', '--dry-run' => TRUE], new InstantPurgeCacheCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('The approval level is "confirm".', $tester->getDisplay());
    $this->assertSame([], $this->getCommands());
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(string $env, array $variables, array $input, string $expected): void {
    $this->createProject([]);
    file_put_contents('.env', $env, FILE_APPEND);
    self::envSetMultiple($variables);

    $tester = $this->runCommand(['command' => 'purge cache'] + $input, new InstantPurgeCacheCommand());

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertSame([], $this->getCommands());
  }

  public static function dataProviderRefused(): array {
    $hosting = 'Only the caches of an Acquia environment can be cleared. Set VORTEX_HOSTING to acquia.';

    return [
      'Lagoon' => ['VORTEX_HOSTING=lagoon', [], ['--environment' => 'stage'], $hosting],
      'no hosting' => ['VORTEX_HOSTING=', [], ['--environment' => 'stage'], $hosting],
      'no environment' => ['', [], [], 'Name the environment with --environment'],
      'unknown environment' => ['', [], ['--environment' => 'missing'], 'No environment matches "missing".'],
      'unknown environment that it runs in' => ['', ['AH_SITE_ENVIRONMENT' => 'ra'], [], 'has no environment "ra".'],
      'several environments' => ['', [], ['--environment' => 'develop'], 'vendor/bin/vortex purge cache --environment=ode1'],
    ];
  }

  #[DataProvider('dataProviderAsksWhichEnvironment')]
  public function testAsksWhichEnvironment(string $keys, int $expected_code, array $expected): void {
    $this->createProject([]);
    $this->promptyInput($keys);

    $tester = $this->runCommand(['command' => 'purge cache', '--environment' => 'develop', '--yes' => TRUE], new InstantPurgeCacheCommand(TRUE));

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected, $this->getCommands());
  }

  public static function dataProviderAsksWhichEnvironment(): array {
    return [
      'second' => [self::KEY_DOWN . self::KEY_ENTER, 0, ['api:environments:domain-list id-ode1 --limit=100 --offset=0']],
      'none' => ['', 1, []],
    ];
  }

  /**
   * Creates a project on Acquia.
   *
   * @param array<mixed> ...$responses
   *   The responses of the CLI after the environments.
   */
  protected function createProject(array ...$responses): void {
    $this->createAcquiaProject(self::ENVIRONMENTS);
    $prepared = json_decode((string) file_get_contents('bin/acli.json'), TRUE, flags: JSON_THROW_ON_ERROR);
    $this->assertIsArray($prepared);
    file_put_contents('bin/acli.json', json_encode([...$prepared, ...$responses], JSON_THROW_ON_ERROR));
  }

  /**
   * Gets the runs of the CLI after the environments were listed.
   *
   * @return list<string>
   *   The commands.
   */
  protected function getCommands(): array {
    $commands = array_map(static fn(array $call): string => implode(' ', array_slice($call['arguments'], 2)), $this->getCliCalls());

    return array_values(array_filter($commands, static fn(string $command): bool => !str_starts_with($command, 'api:applications:')));
  }

}
