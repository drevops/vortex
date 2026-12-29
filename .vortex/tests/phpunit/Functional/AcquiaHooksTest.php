<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Functional;

use AlexSkrypnyk\File\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

/**
 * Tests which commands the Acquia hooks run.
 *
 * The scripts run as Acquia runs them, with a stand-in for the CLI that
 * records its calls.
 */
class AcquiaHooksTest extends FunctionalTestCase {

  /**
   * Arguments that Acquia passes to the hooks, keyed by event.
   */
  const ARGUMENTS = [
    'post-code-update' => ['mysite', 'test', 'main', 'main', 'mysite@example.com:mysite.git', 'git'],
    'post-code-deploy' => ['mysite', 'test', 'main', 'tags/1.0', 'mysite@example.com:mysite.git', 'git'],
    'post-db-copy' => ['mysite', 'test', 'mydb', 'prod'],
    'post-files-copy' => ['mysite', 'test', 'prod'],
  ];

  /**
   * The project's directory in the environment.
   */
  protected string $project = '';

  protected function setUp(): void {
    // Only locations are required: the scripts run in a temporary directory.
    // No SUT or Docker stack is involved, so the heavy parent setUp is
    // intentionally not called.
    self::locationsInit(File::cwd() . '/../..');

    $this->project = static::$tmp . '/mysite.test';
    $this->copyHooks(static::locationsRoot() . '/hooks', $this->project . '/hooks');
    File::copy(static::locationsRoot() . '/.env', $this->project . '/.env');

    File::dump($this->project . '/vendor/bin/vortex', <<<'BASH'
#!/usr/bin/env bash
echo "$* [${VORTEX_PROVISION_COPIED_FROM-}]" >>calls.log
[ "$2" = "db2" ] && echo "${VORTEX_DB2_DIR}" >>dirs.log && [ ! -d "${VORTEX_DB2_DIR}" ] && exit 1
[ "$1" = "notify" ] && echo "${VORTEX_NOTIFY_PROJECT} ${VORTEX_NOTIFY_BRANCH} ${VORTEX_NOTIFY_SHA} ${VORTEX_NOTIFY_LABEL} ${VORTEX_NOTIFY_ENVIRONMENT_URL}" >notify.log
case " ${TEST_FAIL-} " in *" $1 "*) exit 1 ;; esac
[ "$1" = "take" ] && echo "${TEST_MARK}"
exit 0
BASH);
    chmod($this->project . '/vendor/bin/vortex', 0755);
  }

  protected function tearDown(): void {
    if ($this->tearDownShouldCleanup()) {
      static::locationsTearDown();
    }
  }

  #[Group('p1')]
  #[DataProvider('dataProviderHooks')]
  public function testHooks(string $event, array $variables, array $expected, int $expected_code = 0): void {
    [$code, $output] = $this->runEvent($event, $variables);

    $this->assertSame($expected_code, $code, $output);
    $calls = file_exists($this->project . '/calls.log') ? file($this->project . '/calls.log', FILE_IGNORE_NEW_LINES) : [];
    $this->assertSame($expected, $calls);
  }

  public static function dataProviderHooks(): \Iterator {
    $purge = 'purge cache --yes []';
    $notify = 'notify --yes []';
    $migration = ['pull db2 --yes --raw []', 'import db2 --yes --sanitized []'];
    $provision = ['provision --keep-db --yes []', $purge, $notify];
    $code = ['check setup []', ...$migration, ...$provision];
    $files2 = 'pull files2 --yes []';
    $database = ['provision --yes [prod]', $purge, $notify];
    $take = 'take copy-note files []';
    $sanitize = 'sanitize files --yes []';
    yield 'code update' => ['post-code-update', [], $code];
    yield 'code deployment' => ['post-code-deploy', [], $code];
    yield 'code deployment with a problem in the setup' => ['post-code-deploy', ['TEST_FAIL' => 'check'], $code];
    yield 'code deployment that fails' => ['post-code-deploy', ['TEST_FAIL' => 'provision'], array_slice($code, 0, 4), 1];
    yield 'migration from a depot' => ['post-code-deploy', ['VORTEX_DB2_PULL_FROM' => 'depot'], [$code[0], 'pull db2 --yes []', 'import db2 --yes []', ...$provision]];
    yield 'migration with files' => ['post-code-deploy', ['VORTEX_FILES2_PULL_FROM' => 'depot'], [$code[0], ...$migration, $files2, ...$provision]];
    yield 'migration with files that are here' => ['post-code-deploy', ['VORTEX_FILES2_PULL_FROM' => 'depot', 'VORTEX_FILES2_DIR' => './hooks'], $code];
    yield 'migration with files turned off' => ['post-code-deploy', ['VORTEX_FILES2_PULL_FROM' => 'depot', 'VORTEX_FILES2_PULL_SKIP' => '1'], $code];
    yield 'migration that is not set' => ['post-code-deploy', ['VORTEX_DB2_PULL_FROM' => ''], [$code[0], ...$provision]];
    yield 'migration that is not pulled' => ['post-code-deploy', ['TEST_FAIL' => 'pull'], array_slice($code, 0, 2), 1];
    yield 'migration that is not loaded' => ['post-code-deploy', ['TEST_FAIL' => 'import'], array_slice($code, 0, 3), 1];
    yield 'code deployment without provisioning' => ['post-code-deploy', ['VORTEX_PROVISION_ACQUIA_SKIP' => '1'], [$purge, $notify]];
    yield 'database' => ['post-db-copy', [], $database];
    yield 'database that is not sanitized' => ['post-db-copy', ['TEST_FAIL' => 'provision'], array_slice($database, 0, 1), 1];
    yield 'database without provisioning' => ['post-db-copy', ['VORTEX_PROVISION_ACQUIA_SKIP' => '1'], [$purge, $notify]];
    yield 'database without purging' => ['post-db-copy', ['VORTEX_PURGE_CACHE_ACQUIA_SKIP' => '1'], [$database[0], $notify]];
    yield 'database without notifications' => ['post-db-copy', ['VORTEX_NOTIFY_ACQUIA_SKIP' => '1'], [$database[0], $purge]];
    yield 'files' => ['post-files-copy', [], [$take, $sanitize]];
    yield 'real files' => ['post-files-copy', ['TEST_MARK' => 'raw'], [$take]];
    yield 'files with a note that cannot be read' => ['post-files-copy', ['TEST_FAIL' => 'take'], [$take, $sanitize]];
    yield 'files that are not sanitized' => ['post-files-copy', ['TEST_FAIL' => 'sanitize'], [$take, $sanitize], 1];
    yield 'files, switched off' => ['post-files-copy', ['VORTEX_PROVISION_ACQUIA_SKIP' => '1'], []];
  }

  #[Group('p1')]
  #[DataProvider('dataProviderMigrationOnProduction')]
  public function testMigrationOnProduction(array $variables, array $expected): void {
    // Production's own settings can name a depot.
    $variables += ['VORTEX_DB2_PULL_FROM' => 'depot', 'VORTEX_FILES2_PULL_FROM' => 'depot'];
    rename($this->project, static::$tmp . '/mysite.prod');
    $this->project = static::$tmp . '/mysite.prod';

    [$code, $output] = $this->runEvent('post-code-deploy', $variables, 'prod');

    $this->assertSame(0, $code, $output);
    $calls = file($this->project . '/calls.log', FILE_IGNORE_NEW_LINES) ?: [];
    $this->assertSame([...$expected, 'provision --keep-db --yes []'], array_slice($calls, 1, count($expected) + 1));
  }

  public static function dataProviderMigrationOnProduction(): \Iterator {
    $database = ['pull db2 --yes --from=origin --raw []', 'import db2 --yes []'];
    $files = 'pull files2 --yes --from=origin --raw []';
    yield 'origins' => [['VORTEX_FILES2_ORIGIN' => 'url'], [...$database, $files]];
    yield 'files without an origin' => [[], $database];
    yield 'database without an origin' => [['VORTEX_DB2_ORIGIN' => '', 'VORTEX_FILES2_ORIGIN' => 'url'], [$files]];
    yield 'no origins' => [['VORTEX_DB2_ORIGIN' => ''], []];
  }

  #[Group('p1')]
  #[DataProvider('dataProviderMigrationCopyIsRemoved')]
  public function testMigrationCopyIsRemoved(string $failed): void {
    $this->runEvent('post-code-deploy', ['TEST_FAIL' => $failed]);

    $dirs = array_unique(file($this->project . '/dirs.log', FILE_IGNORE_NEW_LINES) ?: []);
    $this->assertCount(1, $dirs);
    $this->assertDirectoryDoesNotExist($dirs[0]);
  }

  public static function dataProviderMigrationCopyIsRemoved(): \Iterator {
    yield 'loaded' => [''];
    yield 'not pulled' => ['pull'];
    yield 'not loaded' => ['import'];
  }

  #[Group('p1')]
  #[DataProvider('dataProviderNotification')]
  public function testNotification(string $event, array $variables, string $expected): void {
    [$code, $output] = $this->runEvent($event, $variables);

    $this->assertSame(0, $code, $output);
    $this->assertStringEqualsFile($this->project . '/notify.log', $expected . "\n");
  }

  public static function dataProviderNotification(): \Iterator {
    yield 'code' => ['post-code-deploy', [], 'mysite main tags/1.0 main https://mysitetest.prod.acquia-sites.com'];
    yield 'custom domain' => ['post-code-deploy', ['VORTEX_NOTIFY_ENVIRONMENT_DOMAIN' => 'test.example.com'], 'mysite main tags/1.0 main https://test.example.com'];
    yield 'database' => ['post-db-copy', [], 'mysite test test test https://mysitetest.prod.acquia-sites.com'];
  }

  /**
   * Runs every script of an event, as Acquia does.
   *
   * @param string $event
   *   The event.
   * @param array<string, string> $variables
   *   Variables of the environment, keyed by name.
   * @param string $environment
   *   The name of the environment.
   *
   * @return array{int, string}
   *   The exit code of the last script that ran, and the output.
   */
  protected function runEvent(string $event, array $variables, string $environment = 'test'): array {
    $code = 0;
    $output = '';
    $arguments = array_replace(self::ARGUMENTS[$event], [1 => $environment]);
    $scripts = glob($this->project . '/hooks/common/' . $event . '/*') ?: [];
    $this->assertNotSame([], $scripts);

    foreach ($scripts as $script) {
      $this->assertTrue(is_executable($script));

      $process = new Process([$script, ...$arguments], $this->project, $variables + ['AH_SITE_NAME' => 'mysitetest', 'TEST_MARK' => 'sanitized']);
      $code = $process->run();
      $output .= $process->getOutput() . $process->getErrorOutput();

      if ($code !== 0) {
        break;
      }
    }

    return [$code, $output];
  }

  /**
   * Copies the hooks, and points them to the project's directory.
   *
   * @param string $source
   *   The directory with the hooks.
   * @param string $target
   *   The directory to create.
   */
  protected function copyHooks(string $source, string $target): void {
    mkdir($target, 0755, TRUE);

    foreach (array_diff(scandir($source) ?: [], ['.', '..']) as $name) {
      $from = $source . '/' . $name;
      $to = $target . '/' . $name;

      if (is_link($from)) {
        symlink((string) readlink($from), $to);
      }
      elseif (is_dir($from)) {
        $this->copyHooks($from, $to);
      }
      else {
        file_put_contents($to, str_replace('/var/www/html/', static::$tmp . '/', (string) file_get_contents($from)));
        chmod($to, (int) fileperms($from) & 0777);
      }
    }
  }

}
