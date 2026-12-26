<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\OpenDbuiCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the 'open dbui' command.
 */
#[CoversClass(OpenDbuiCommand::class)]
#[Group('cli')]
class OpenDbuiCommandTest extends CommandTestCase {

  const DATABASE_PORT = 'docker compose port database 3306';

  const DBUI_PORT = 'docker compose port dbui 80';

  const OPEN = 'open mysql://drupal:drupal@127.0.0.1:33060/drupal -a ./Sequel Ace.app';

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('DATABASE_');
    self::envUnsetPrefix('DATABASE2_');
  }

  #[DataProvider('dataProviderOpen')]
  public function testOpen(array $input, array $env, bool $has_sequel_ace, array $responses, array $calls, array $expected, int $exit_code = 0): void {
    if ($has_sequel_ace) {
      mkdir('Sequel Ace.app');
    }

    self::envSetMultiple($env + ['VORTEX_HOST_SEQUELACE_PATH' => './Sequel Ace.app']);
    $this->createPrograms(['docker', 'open'], $responses);

    $tester = $this->runCommand(['command' => 'open dbui'] + $input);

    $output = $tester->getDisplay() . $tester->getErrorOutput();
    $this->assertSame($exit_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsOrNot($output, $expected);
    $this->assertSame($calls, $this->getCalls());
  }

  public static function dataProviderOpen(): array {
    $url = 'http://127.0.0.1:8080/index.php?server=';

    return [
      'sequel ace is installed' => [
        [],
        [],
        TRUE,
        [self::DATABASE_PORT => ["0.0.0.0:33060\n"]],
        [self::DATABASE_PORT, self::OPEN],
        ['* Opened the database in Sequel Ace.', '! phpMyAdmin'],
      ],
      'second database with its credentials' => [
        ['database' => 'db2'],
        ['DATABASE2_USERNAME' => 'user2', 'DATABASE2_PASSWORD' => 'pass2'],
        TRUE,
        ['docker compose port database2 3306' => ["0.0.0.0:33061\n"]],
        ['docker compose port database2 3306', 'open mysql://user2:pass2@127.0.0.1:33061/drupal -a ./Sequel Ace.app'],
        ['* Opened the database 2 in Sequel Ace.'],
      ],
      'credentials are encoded for the URL' => [
        [],
        ['DATABASE_USERNAME' => 'me', 'DATABASE_PASSWORD' => 'a@b:c/d'],
        TRUE,
        [self::DATABASE_PORT => ["0.0.0.0:33060\n"]],
        [self::DATABASE_PORT, 'open mysql://me:a%40b%3Ac%2Fd@127.0.0.1:33060/drupal -a ./Sequel Ace.app'],
        ['* Opened the database in Sequel Ace.'],
      ],
      'sequel ace is chosen' => [
        [],
        ['VORTEX_DBUI_CLIENT' => 'sequelace'],
        TRUE,
        [self::DATABASE_PORT => ["0.0.0.0:33060\n"]],
        [self::DATABASE_PORT, self::OPEN],
        ['* Opened the database in Sequel Ace.'],
      ],
      'port of an IPv6 address' => [
        [],
        [],
        TRUE,
        [self::DATABASE_PORT => ["[::]:33060\n"]],
        [self::DATABASE_PORT, self::OPEN],
        ['* Opened the database in Sequel Ace.'],
      ],
      'sequel ace fails to open' => [
        [],
        [],
        TRUE,
        [self::DATABASE_PORT => ["0.0.0.0:33060\n"], self::OPEN => ['', 1]],
        [self::DATABASE_PORT, self::OPEN],
        ['* Failed to open the database in Sequel Ace.', '! [ OK ]'],
        1,
      ],
      'database container is not running' => [
        [],
        [],
        TRUE,
        [self::DATABASE_PORT => ['', 1]],
        [self::DATABASE_PORT],
        ['* The database container is not running.', '! [ OK ]'],
        1,
      ],
      'sequel ace is not installed' => [
        [],
        [],
        FALSE,
        [self::DBUI_PORT => ["127.0.0.1:8080\n"]],
        [self::DBUI_PORT],
        ['* Open the database in phpMyAdmin:', '* ' . $url . '1', '! Sequel Ace'],
      ],
      'phpmyadmin with the second database' => [
        ['database' => 'db2'],
        [],
        FALSE,
        [self::DBUI_PORT => ["127.0.0.1:8080\n"]],
        [self::DBUI_PORT],
        ['* Open the database 2 in phpMyAdmin:', '* ' . $url . '2'],
      ],
      'phpmyadmin is chosen' => [
        ['--client' => 'phpmyadmin'],
        [],
        TRUE,
        [self::DBUI_PORT => ["127.0.0.1:8080\n"]],
        [self::DBUI_PORT],
        ['* Open the database in phpMyAdmin:', '* ' . $url . '1', '! Sequel Ace'],
      ],
      'phpmyadmin is chosen and is not running' => [
        [],
        ['VORTEX_DBUI_CLIENT' => 'phpmyadmin'],
        TRUE,
        [self::DBUI_PORT => ['', 1]],
        [self::DBUI_PORT],
        ['* The dbui container is not running.', '! Sequel Ace', '! phpMyAdmin:'],
        1,
      ],
      'sequel ace is chosen and is not installed' => [
        [],
        ['VORTEX_DBUI_CLIENT' => 'sequelace'],
        FALSE,
        [],
        [],
        ['* Sequel Ace is not installed.', '! dbui container', '! phpMyAdmin'],
        1,
      ],
      'no client is available' => [
        [],
        [],
        FALSE,
        [],
        [self::DBUI_PORT],
        ['* Sequel Ace is not installed and the dbui container is not running.'],
        1,
      ],
      'unknown client' => [
        [],
        ['VORTEX_DBUI_CLIENT' => 'adminer'],
        FALSE,
        [],
        [],
        ['* [FAIL] VORTEX_DBUI_CLIENT must be sequelace or phpmyadmin, but it is "adminer".'],
        1,
      ],
      'unknown database' => [
        ['database' => 'db3'],
        [],
        FALSE,
        [],
        [],
        ['* [FAIL] Unknown database "db3". Use db or db2.'],
        1,
      ],
    ];
  }

}
