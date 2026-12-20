<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use DrevOps\VortexTooling\Tests\Exceptions\QuitSuccessException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the dbui script.
 */
#[Group('utility')]
class DbuiTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('DATABASE2_');
    self::envUnsetMultiple(['VORTEX_DB_INDEX', 'VORTEX_DBUI_CLIENT', 'VORTEX_HOST_SEQUELACE_PATH']);
  }

  /**
   * Test opening the database in a GUI client.
   *
   * @param array<string, string> $env_vars
   *   Environment variables to set.
   * @param bool $sequelace_installed
   *   Whether the Sequel Ace application directory exists.
   * @param array<string, string|null> $port_lookups
   *   Expected 'docker compose port' commands mapped to their output.
   * @param array<int, array{cmd: string, output?: string, result_code?: int}> $passthru
   *   Expected passthru() calls.
   * @param int|null $exit_code
   *   Expected quit() exit code, or NULL when the script ends without quit().
   * @param array<int, string> $expected
   *   Output assertions: '* ' must be present, '! ' must be absent.
   */
  #[DataProvider('dataProviderDbui')]
  public function testDbui(array $env_vars, bool $sequelace_installed, array $port_lookups, array $passthru, ?int $exit_code, array $expected): void {
    $sequelace_path = self::$tmp . '/Sequel Ace.app';

    if ($sequelace_installed && !is_dir($sequelace_path)) {
      mkdir($sequelace_path, 0755, TRUE);
    }

    $this->envSetMultiple($env_vars + ['VORTEX_HOST_SEQUELACE_PATH' => $sequelace_path]);

    $this->mockPortLookups($port_lookups);

    if (!empty($passthru)) {
      $this->mockPassthruMultiple($passthru);
    }

    if ($exit_code !== NULL) {
      $this->mockQuit($exit_code);
    }

    try {
      $output = $this->runScript('src/vortex-dbui');

      if ($exit_code !== NULL) {
        $this->fail(sprintf('Expected the script to quit with exit code %d.', $exit_code));
      }
    }
    catch (QuitSuccessException | QuitErrorException $e) {
      $this->assertSame($exit_code, $e->getCode());
      $output = $e->getOutput();
    }

    $this->assertStringContainsOrNot($output, $expected);
  }

  public static function dataProviderDbui(): array {
    return [
      'sequel ace opens the database when installed' => [
        [],
        TRUE,
        ["docker compose port 'database' 3306 2>/dev/null" => "0.0.0.0:33060\n"],
        [['cmd' => "open 'mysql://drupal:drupal@127.0.0.1:33060/drupal' -a 'Sequel Ace'", 'result_code' => 0]],
        0,
        [
          '* [TASK] Opening the database in Sequel Ace.',
          '* [ OK ] Opened the database in Sequel Ace.',
          '! phpMyAdmin',
        ],
      ],

      'sequel ace opens the indexed database with its credentials' => [
        ['VORTEX_DB_INDEX' => '2', 'DATABASE2_USERNAME' => 'user2', 'DATABASE2_PASSWORD' => 'pass2'],
        TRUE,
        ["docker compose port 'database2' 3306 2>/dev/null" => "0.0.0.0:33061\n"],
        [['cmd' => "open 'mysql://user2:pass2@127.0.0.1:33061/drupal' -a 'Sequel Ace'", 'result_code' => 0]],
        0,
        [
          '* [TASK] Opening the database 2 in Sequel Ace.',
          '* [ OK ] Opened the database 2 in Sequel Ace.',
        ],
      ],

      'sequel ace client opens the database when installed' => [
        ['VORTEX_DBUI_CLIENT' => 'sequelace'],
        TRUE,
        ["docker compose port 'database' 3306 2>/dev/null" => "0.0.0.0:33060\n"],
        [['cmd' => "open 'mysql://drupal:drupal@127.0.0.1:33060/drupal' -a 'Sequel Ace'", 'result_code' => 0]],
        0,
        ['* [ OK ] Opened the database in Sequel Ace.'],
      ],

      'sequel ace reads the port from an IPv6 address' => [
        [],
        TRUE,
        ["docker compose port 'database' 3306 2>/dev/null" => "[::]:33060\n"],
        [['cmd' => "open 'mysql://drupal:drupal@127.0.0.1:33060/drupal' -a 'Sequel Ace'", 'result_code' => 0]],
        0,
        ['* [ OK ] Opened the database in Sequel Ace.'],
      ],

      'sequel ace fails to open' => [
        [],
        TRUE,
        ["docker compose port 'database' 3306 2>/dev/null" => "0.0.0.0:33060\n"],
        [['cmd' => "open 'mysql://drupal:drupal@127.0.0.1:33060/drupal' -a 'Sequel Ace'", 'result_code' => 1]],
        1,
        [
          '* [FAIL] Failed to open the database in Sequel Ace.',
          '! [ OK ]',
        ],
      ],

      'phpmyadmin url is printed when sequel ace is not installed' => [
        [],
        FALSE,
        ["docker compose port 'dbui' 80 2>/dev/null" => "127.0.0.1:8080\n"],
        [],
        NULL,
        [
          '* [INFO] Open the database in phpMyAdmin:',
          '* http://127.0.0.1:8080/index.php?server=1',
          '! Sequel Ace',
        ],
      ],

      'phpmyadmin url points to the indexed database server' => [
        ['VORTEX_DB_INDEX' => '2'],
        FALSE,
        ["docker compose port 'dbui' 80 2>/dev/null" => "127.0.0.1:8080\n"],
        [],
        NULL,
        [
          '* [INFO] Open the database 2 in phpMyAdmin:',
          '* http://127.0.0.1:8080/index.php?server=2',
        ],
      ],

      'phpmyadmin client skips an installed sequel ace' => [
        ['VORTEX_DBUI_CLIENT' => 'phpmyadmin'],
        TRUE,
        ["docker compose port 'dbui' 80 2>/dev/null" => "127.0.0.1:8080\n"],
        [],
        NULL,
        [
          '* [INFO] Open the database in phpMyAdmin:',
          '* http://127.0.0.1:8080/index.php?server=1',
          '! Sequel Ace',
        ],
      ],

      'phpmyadmin client fails when the dbui container is not running' => [
        ['VORTEX_DBUI_CLIENT' => 'phpmyadmin'],
        TRUE,
        ["docker compose port 'dbui' 80 2>/dev/null" => NULL],
        [],
        1,
        [
          '* [FAIL] The dbui container is not running.',
          '! Sequel Ace',
          '! phpMyAdmin:',
        ],
      ],

      'sequel ace client fails when sequel ace is not installed' => [
        ['VORTEX_DBUI_CLIENT' => 'sequelace'],
        FALSE,
        [],
        [],
        1,
        [
          '* [FAIL] Sequel Ace is not installed.',
          '! dbui',
        ],
      ],

      'no client fails when sequel ace is not installed and dbui is not running' => [
        [],
        FALSE,
        ["docker compose port 'dbui' 80 2>/dev/null" => ''],
        [],
        1,
        ['* [FAIL] Sequel Ace is not installed and the dbui container is not running.'],
      ],
    ];
  }

  /**
   * Mock shell_exec() to answer 'docker compose port' lookups in order.
   *
   * The shared shell_exec() mock ignores the command, so this mock also
   * asserts which service and port each lookup targets.
   *
   * @param array<string, string|null> $port_lookups
   *   Expected commands mapped to their output.
   */
  protected function mockPortLookups(array $port_lookups): void {
    $responses = [];
    foreach ($port_lookups as $cmd => $value) {
      $responses[] = ['cmd' => $cmd, 'value' => $value];
    }

    $this->addMockResponses('shell_exec', $responses);

    $this->registerMock('shell_exec', 'DrevOps\\VortexTooling', function (string $command): ?string {
      $response = $this->getNextMockResponse('shell_exec');
      $expected_command = is_string($response['cmd']) ? $response['cmd'] : '';

      if ($expected_command !== $command) {
        throw new \RuntimeException(sprintf('shell_exec() called with unexpected command. Expected "%s", got "%s".', $expected_command, $command));
      }

      return is_string($response['value']) ? $response['value'] : NULL;
    });
  }

}
