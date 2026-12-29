<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Functional;

use AlexSkrypnyk\File\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

/**
 * Tests which commands the tasks and the cron jobs in '.lagoon.yml' run.
 *
 * The commands run as Lagoon runs them, with stand-ins for the CLI and Drush
 * that record their calls.
 */
class LagoonTasksTest extends FunctionalTestCase {

  /**
   * Variables of a non-production environment.
   */
  const DEVELOPMENT = ['LAGOON_ENVIRONMENT_TYPE' => 'development', 'LAGOON_GIT_BRANCH' => 'develop', 'VORTEX_DB_PULL_FROM' => 'prod', 'VORTEX_FILES_PULL_FROM' => 'prod'];

  /**
   * Variables of the production environment.
   */
  const PRODUCTION = ['LAGOON_ENVIRONMENT_TYPE' => 'production', 'LAGOON_GIT_BRANCH' => 'main'] + self::DEVELOPMENT;

  /**
   * The project's directory in the container.
   */
  protected string $project = '';

  protected function setUp(): void {
    // Only locations are required: the commands run in a temporary directory.
    // No SUT or Docker stack is involved, so the heavy parent setUp is
    // intentionally not called.
    self::locationsInit(File::cwd() . '/../..');

    $this->project = static::$tmp . '/app';
    File::copy(static::locationsRoot() . '/.env', $this->project . '/.env');
    File::mkdir($this->project . '/web/sites/default/files');

    $this->dumpExecutable('vortex', <<<'BASH'
#!/usr/bin/env bash
case "$1" in
  pull)
    case "$2" in
      db2) echo "$* [ssh=${VORTEX_DB2_ORIGIN_LAGOON_SSH_FILE-unset} dir=${VORTEX_DB2_DIR-unset}]" ;;
      files2) echo "$* [ssh=${VORTEX_FILES2_ORIGIN_LAGOON_SSH_FILE-unset}]" ;;
      *) echo "$* [ssh=${VORTEX_HOSTING_LAGOON_SSH_FILE-unset} dir=${VORTEX_DB_DIR-unset}]" ;;
    esac
    ;;
  import) echo "$* [dir=${VORTEX_DB2_DIR-unset}]" ;;
  provision) echo "$* [override=${VORTEX_PROVISION_OVERRIDE_DB-unset} dir=${VORTEX_DB_DIR-unset}]" ;;
  export) echo "$* [dir=${VORTEX_DB_DIR-unset}]" ;;
  notify) echo "$* [${VORTEX_NOTIFY_EVENT} ${VORTEX_NOTIFY_LABEL}]" ;;
  *) echo "$*" ;;
esac >>calls.log
case " ${TEST_FAIL-} " in *" $1 "*) exit 1 ;; esac
exit 0
BASH);
    $this->dumpExecutable('drush', "#!/usr/bin/env bash\necho \"\${TEST_TABLES-}\"\n[ \"\${TEST_FAIL-}\" != 'drush' ]\n");
  }

  protected function tearDown(): void {
    if ($this->tearDownShouldCleanup()) {
      static::locationsTearDown();
    }
  }

  #[Group('p1')]
  #[DataProvider('dataProviderTasks')]
  public function testTasks(array $variables, array $files, array $expected, int $expected_code = 0): void {
    foreach ($files as $file) {
      File::dump($this->project . '/web/sites/default/files/' . $file, 'content');
    }

    $code = 0;
    $output = '';

    foreach ($this->getItems(File::read(static::locationsRoot() . '/.lagoon.yml'), 'tasks', 'post-rollout') as $task) {
      $run = $task['run'] ?? NULL;
      if (!is_array($run) || !is_string($run['command'] ?? NULL)) {
        throw new \RuntimeException('A task has no command.');
      }

      $shell = $run['shell'] ?? NULL;
      [$code, $task_output] = $this->runInContainer(is_string($shell) ? $shell : 'sh', $run['command'], $variables);
      $output .= $task_output;

      if ($code !== 0) {
        break;
      }
    }

    $this->assertSame($expected_code, $code, $output);
    $this->assertSame($expected, $this->getCalls(), $output);
  }

  public static function dataProviderTasks(): \Iterator {
    $check = 'check setup';
    $before = 'notify --yes [pre_deployment develop]';
    $after = 'notify --yes [post_deployment develop]';
    $db = 'pull db --yes [ssh= dir=/tmp/data]';
    $files = 'pull files --yes [ssh= dir=unset]';
    $migration = ['pull db2 --raw --yes [ssh= dir=/tmp/data]', 'import db2 --sanitized --yes [dir=/tmp/data]'];
    $sanitized_migration = ['pull db2 --yes [ssh= dir=/tmp/data]', 'import db2 --yes [dir=/tmp/data]'];
    $files2 = 'pull files2 --yes [ssh=]';
    $provision = 'provision --yes [override=unset dir=/tmp/data]';
    $new = [$check, $before, $db, $files, ...$migration, $provision, $after];
    $without_files = [$check, $before, $db, ...$migration, $provision, $after];
    $without_db = [$check, $before, $files, ...$migration, $provision, $after];

    yield 'new environment' => [self::DEVELOPMENT, [], $new];
    yield 'next deployment' => [['TEST_TABLES' => 'users'] + self::DEVELOPMENT, ['logo.png'], [$check, $before, ...$migration, $provision, $after]];
    yield 'with debug' => [['VORTEX_DEBUG' => '1'] + self::DEVELOPMENT, [], ['show variables', ...$new]];
    yield 'pull request' => [
      ['LAGOON_GIT_BRANCH' => 'pr-12', 'LAGOON_PR_NUMBER' => '12'] + self::DEVELOPMENT,
      [],
      [$check, 'notify --yes [pre_deployment PR-12]', $db, $files, ...$migration, $provision, 'notify --yes [post_deployment PR-12]'],
    ];

    yield 'database from an origin' => [['VORTEX_DB_PULL_FROM' => 'origin2'] + self::DEVELOPMENT, ['logo.png'], [$check, $before, 'pull db --raw --yes [ssh= dir=/tmp/data]', ...$migration, $provision, $after]];
    // The committed '.env' of the template names an origin.
    yield 'settings from the file' => [array_diff_key(self::DEVELOPMENT, ['VORTEX_DB_PULL_FROM' => '']), ['logo.png'], [$check, $before, 'pull db --raw --yes [ssh= dir=/tmp/data]', ...$migration, $provision, $after]];
    yield 'environment named like an origin' => [['VORTEX_DB_PULL_FROM' => 'origin-test'] + self::DEVELOPMENT, ['logo.png'], $without_files];
    yield 'set to nothing' => [['VORTEX_DB_PULL_FROM' => '', 'VORTEX_FILES_PULL_FROM' => ''] + self::DEVELOPMENT, [], [$check, $before, ...$migration, $provision, $after]];
    yield 'database in an image' => [['VORTEX_DB_STORAGE' => 'image'] + self::DEVELOPMENT, [], $without_db];

    yield 'migration from a depot' => [['VORTEX_DB2_PULL_FROM' => 'depot'] + self::DEVELOPMENT, ['logo.png'], [$check, $before, $db, ...$sanitized_migration, $provision, $after]];
    yield 'migration with files' => [['VORTEX_FILES2_PULL_FROM' => 'depot'] + self::DEVELOPMENT, ['logo.png'], [$check, $before, $db, ...$migration, $files2, $provision, $after]];
    yield 'migration with files that are here' => [['VORTEX_FILES2_PULL_FROM' => 'depot'] + self::DEVELOPMENT, ['logo.png', 'private/files2/a.png'], $without_files];
    yield 'migration with files turned off' => [['VORTEX_FILES2_PULL_FROM' => 'depot', 'VORTEX_FILES2_PULL_SKIP' => '1'] + self::DEVELOPMENT, ['logo.png'], $without_files];
    yield 'migration in an image' => [['VORTEX_DB2_STORAGE' => 'image', 'VORTEX_FILES2_PULL_FROM' => 'depot'] + self::DEVELOPMENT, ['logo.png'], [$check, $before, $db, $files2, $provision, $after]];
    yield 'migration with its own SSH key' => [
      ['VORTEX_DB2_ORIGIN_LAGOON_SSH_FILE' => '/key', 'VORTEX_FILES2_PULL_FROM' => 'origin', 'VORTEX_FILES2_ORIGIN_LAGOON_SSH_FILE' => '/key2'] + self::DEVELOPMENT,
      ['logo.png'],
      [$check, $before, $db, 'pull db2 --raw --yes [ssh=/key dir=/tmp/data]', $migration[1], 'pull files2 --yes [ssh=/key2]', $provision, $after],
    ];
    yield 'migration that is not set' => [['VORTEX_DB2_PULL_FROM' => ''] + self::DEVELOPMENT, ['logo.png'], [$check, $before, $db, $provision, $after]];
    yield 'migration that is not loaded' => [['TEST_FAIL' => 'import'] + self::DEVELOPMENT, ['logo.png'], [$check, $before, $db, ...$migration], 1];

    yield 'files turned off' => [['VORTEX_FILES_PULL_SKIP' => '1'] + self::DEVELOPMENT, [], $without_files];
    yield 'only files that do not count' => [self::DEVELOPMENT, ['.htaccess', 'css/a.css', 'styles/a/b.png', 'private/.htaccess', 'private/copies/db.prod.raw.20260101-000000.sql', 'private/files2/a.png'], $new];
    yield 'private file' => [self::DEVELOPMENT, ['private/report.pdf'], $without_files];
    yield 'only files excluded by the project' => [['VORTEX_FILES_PULL_EXCLUDE' => 'videos,tmp*'] + self::DEVELOPMENT, ['videos/a.mp4', 'tmp1/a.txt'], $new];
    yield 'files the project does not exclude' => [['VORTEX_FILES_PULL_EXCLUDE' => 'videos'] + self::DEVELOPMENT, ['css/a.css'], $without_files];

    $before = 'notify --yes [pre_deployment main]';
    $after = 'notify --yes [post_deployment main]';
    $backup = 'export db dump --raw --yes [dir=unset]';
    $provision = 'provision --yes [override=0 dir=/tmp/data]';
    $migration = ['pull db2 --from=origin --raw --yes [ssh= dir=/tmp/data]', 'import db2 --yes [dir=/tmp/data]'];
    $production = [$check, $before, $backup, ...$migration, $provision, $after];
    $site = ['TEST_TABLES' => 'users'] + self::PRODUCTION;

    yield 'production' => [$site, [], $production];
    yield 'production by the name of the branch' => [['LAGOON_ENVIRONMENT_TYPE' => 'development'] + $site, [], $production];
    yield 'production that asks to replace the database' => [['VORTEX_PROVISION_OVERRIDE_DB' => '1'] + $site, [], $production];
    yield 'production with a migration depot' => [
      ['VORTEX_DB2_PULL_FROM' => 'depot', 'VORTEX_DB2_STORAGE' => 'image', 'VORTEX_FILES2_PULL_FROM' => 'depot', 'VORTEX_FILES2_ORIGIN' => 'url'] + $site,
      [],
      [$check, $before, $backup, ...$migration, 'pull files2 --from=origin --raw --yes [ssh=]', $provision, $after],
    ];
    yield 'production without a migration origin' => [
      ['VORTEX_DB2_ORIGIN' => '', 'VORTEX_DB2_PULL_FROM' => 'depot2', 'VORTEX_DB2_STORAGE' => 'image', 'VORTEX_FILES2_PULL_FROM' => 'depot'] + $site,
      [],
      [$check, $before, $backup, $provision, $after],
    ];
    yield 'production without a site' => [self::PRODUCTION, [], [$check, $before, ...$migration, $provision, $after]];

    yield 'problem in the setup' => [['TEST_FAIL' => 'check'] + $site, [], $production];
    yield 'backup that fails' => [['TEST_FAIL' => 'export'] + $site, [], [$check, $before, $backup], 1];
    yield 'production database that cannot be read' => [['TEST_FAIL' => 'drush'] + $site, [], [$check, $before], 1];
    yield 'database that cannot be read' => [['TEST_FAIL' => 'drush'] + self::DEVELOPMENT, [], array_slice($new, 0, 2), 1];
    yield 'pull that fails' => [['TEST_FAIL' => 'pull'] + self::DEVELOPMENT, [], array_slice($new, 0, 3), 1];
  }

  #[Group('p1')]
  #[DataProvider('dataProviderNightly')]
  public function testNightly(string $removed_token, array $variables, array $expected, int $expected_code = 0): void {
    // The customizer keeps 1 of the 2 blocks. A marker left in the command
    // starts a shell comment.
    $content = File::read(static::locationsRoot() . '/.lagoon.yml');
    $content = (string) preg_replace('/^ *#;< ' . $removed_token . '\n.*?^ *#;> ' . $removed_token . '\n/ms', '', $content);
    $content = (string) preg_replace('/^ *#;[<>].*\n/m', '', $content);

    $commands = array_column($this->getItems($content, 'environments', 'main', 'cronjobs'), 'command', 'name');
    $command = $commands['export sanitized copies'] ?? NULL;
    $this->assertIsString($command);
    $this->assertStringNotContainsString("\n", $command);

    [$code, $output] = $this->runInContainer('sh', $command, $variables + self::PRODUCTION);

    $this->assertSame($expected_code, $code, $output);
    $this->assertSame($expected, $this->getCalls(), $output);
  }

  public static function dataProviderNightly(): \Iterator {
    $export = 'export db dump --sanitized --yes [dir=unset]';
    $push = 'push db --yes';

    yield 'with a depot' => ['!DUMP_DEPOT', [], [$export, $push, 'push files --sanitized --yes']];
    yield 'without a depot' => ['DUMP_DEPOT', [], [$export, 'export files --sanitized --yes [dir=unset]']];
    yield 'export that fails' => ['DUMP_DEPOT', ['TEST_FAIL' => 'export'], [$export], 1];
    yield 'export that fails with a depot' => ['!DUMP_DEPOT', ['TEST_FAIL' => 'export'], [$export], 1];
    yield 'push that fails' => ['!DUMP_DEPOT', ['TEST_FAIL' => 'push'], [$export, $push], 1];
  }

  /**
   * Gets the items of a list in the configuration.
   *
   * @param string $content
   *   The configuration.
   * @param string ...$path
   *   The keys that lead to the list.
   *
   * @return array<array<mixed>>
   *   The items.
   */
  protected function getItems(string $content, string ...$path): array {
    $value = Yaml::parse($content);

    foreach ($path as $key) {
      $value = is_array($value) ? ($value[$key] ?? NULL) : NULL;
    }

    if (!is_array($value) || $value === []) {
      throw new \RuntimeException(sprintf('The configuration has no %s.', implode('.', $path)));
    }

    return array_filter($value, is_array(...));
  }

  /**
   * Runs a command in the project's directory.
   *
   * @param string $shell
   *   The shell.
   * @param string $command
   *   The command.
   * @param array<string, string> $variables
   *   Variables of the container, keyed by name.
   *
   * @return array{int, string}
   *   The exit code and the output.
   */
  protected function runInContainer(string $shell, string $command, array $variables): array {
    $process = new Process([$shell, '-c', $command], $this->project, $variables);
    $code = $process->run();

    return [$code, $process->getOutput() . $process->getErrorOutput()];
  }

  /**
   * Gets the calls of the stand-ins.
   *
   * @return list<string>
   *   The arguments of each call, with the variables that matter to it.
   */
  protected function getCalls(): array {
    $file = $this->project . '/calls.log';

    return file_exists($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [];
  }

  /**
   * Creates an executable in the project's 'vendor/bin' directory.
   *
   * @param string $name
   *   The file name.
   * @param string $content
   *   The script.
   */
  protected function dumpExecutable(string $name, string $content): void {
    $file = $this->project . '/vendor/bin/' . $name;
    File::dump($file, $content);
    chmod($file, 0755);
  }

}
