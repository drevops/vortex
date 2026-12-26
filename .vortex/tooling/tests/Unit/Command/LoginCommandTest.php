<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\AdminUserTrait;
use DrevOps\VortexTooling\Command\LoginCommand;
use DrevOps\VortexTooling\Command\LoginTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the 'login' command.
 */
#[CoversClass(LoginCommand::class)]
#[CoversTrait(LoginTrait::class)]
#[CoversTrait(AdminUserTrait::class)]
#[Group('cli')]
class LoginCommandTest extends CommandTestCase {

  const MODULES = 'drush -y pm:list --status=enabled';

  const RESET_PASSWORD = 'drush -y sql:query UPDATE `user__field_password_expiration` SET `field_password_expiration_value` = 0 WHERE `bundle` = "user" AND `entity_id` = 1;';

  const FIND = "drush -y sql:query SELECT name FROM `users_field_data` WHERE `uid` = '1';";

  const UNBLOCK = 'drush -y -- user:unblock admin';

  const LOGIN = 'drush -y user:login';

  const URL = 'http://example.com/user/reset/1/abc123/login';

  #[DataProvider('dataProviderLogin')]
  public function testLogin(array $env, array $responses, array $calls, int $exit_code = 0): void {
    self::envSetMultiple($env);
    $this->createPrograms(['vendor/bin/drush'], $responses + [self::MODULES => ["admin_toolbar\nviews\n"], self::FIND => ["admin\n"], self::LOGIN => [self::URL . "\n"]]);

    $tester = $this->runCommand(['command' => 'login']);

    $this->assertSame($exit_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($calls, $this->getCalls());
    $this->assertStringContainsOrNot($tester->getDisplay(), [($exit_code === 0 ? '* ' : '! ') . self::URL]);
  }

  public static function dataProviderLogin(): array {
    return [
      'user 1 is unblocked' => [
        ['VORTEX_LOGIN_UNBLOCK_ADMIN' => '1'],
        [],
        [self::MODULES, self::FIND, self::UNBLOCK, self::LOGIN],
      ],
      'password policy' => [
        [],
        [self::MODULES => ["admin_toolbar\npassword_policy\nviews\n"]],
        [self::MODULES, self::RESET_PASSWORD, self::FIND, self::UNBLOCK, self::LOGIN],
      ],
      'name of several lines' => [
        [],
        [self::FIND => ["admin\nextra_row\n"]],
        [self::MODULES, self::FIND, self::UNBLOCK, self::LOGIN],
      ],
      'empty name' => [
        [],
        [self::FIND => ["\n"]],
        [self::MODULES, self::FIND, self::LOGIN],
      ],
      'user 1 cannot be unblocked' => [
        [],
        [self::UNBLOCK => ['', 1]],
        [self::MODULES, self::FIND, self::UNBLOCK, self::LOGIN],
      ],
      'turned off' => [['VORTEX_LOGIN_UNBLOCK_ADMIN' => '0'], [], [self::LOGIN]],
      'turned off with the fallback variable' => [['VORTEX_UNBLOCK_ADMIN' => '0'], [], [self::LOGIN]],
      'failure' => [['VORTEX_LOGIN_UNBLOCK_ADMIN' => '0'], [self::LOGIN => ['', 1]], [self::LOGIN], 1],
      'default' => [[], [], [self::MODULES, self::FIND, self::UNBLOCK, self::LOGIN]],
    ];
  }

}
