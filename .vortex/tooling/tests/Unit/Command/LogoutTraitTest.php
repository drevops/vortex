<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\AdminUserTrait;
use DrevOps\VortexTooling\Command\LogoutTrait;
use DrevOps\VortexTooling\Tests\Fixtures\Command\LogoutCommand;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for blocking user 1.
 */
#[CoversTrait(LogoutTrait::class)]
#[CoversTrait(AdminUserTrait::class)]
#[Group('cli')]
class LogoutTraitTest extends CommandTestCase {

  const FIND = "drush -y sql:query SELECT name FROM `users_field_data` WHERE `uid` = '1';";

  const BLOCK = 'drush -y -- user:block admin';

  #[DataProvider('dataProviderLogOut')]
  public function testLogOut(array $env, array $responses, array $calls, array $expected, int $exit_code = 0): void {
    self::envSetMultiple($env);
    $this->createPrograms(['vendor/bin/drush'], $responses);

    $tester = $this->runCommand(['command' => 'logout'], new LogoutCommand());

    $this->assertSame($exit_code, $tester->getStatusCode());
    $this->assertStringContainsOrNot($tester->getDisplay() . $tester->getErrorOutput(), $expected);
    $this->assertSame($calls, $this->getCalls());
  }

  public static function dataProviderLogOut(): array {
    $blocked = [self::BLOCK => ["Blocked user: admin\n"]];

    return [
      'turned on' => [['VORTEX_LOGOUT_BLOCK_ADMIN' => '1'], [self::FIND => ["admin\n"]] + $blocked, [self::FIND, self::BLOCK], ['* Blocked user: admin']],
      'result of several lines' => [[], [self::FIND => ["admin\nextra_row\n"]] + $blocked, [self::FIND, self::BLOCK], ['* Blocked user: admin']],
      'empty name' => [[], [self::FIND => ["\n"]], [self::FIND], ['! Blocked user']],
      'turned off' => [['VORTEX_LOGOUT_BLOCK_ADMIN' => '0'], [], [], ['! Blocked user']],
      'turned off with the fallback variable' => [['VORTEX_UNBLOCK_ADMIN' => '0'], [], [], ['! Blocked user']],
      'default' => [[], [self::FIND => ["admin\n"]] + $blocked, [self::FIND, self::BLOCK], ['* Blocked user: admin']],
      'failure' => [[], [self::FIND => ["admin\n"], self::BLOCK => ['', 1]], [self::FIND, self::BLOCK], ['* Failed to block admin user.'], 1],
    ];
  }

}
