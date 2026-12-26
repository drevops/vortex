<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Tests\Functional\Handlers;

use DrevOps\VortexCli\Prompts\Handlers\OffsiteBackups;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(OffsiteBackups::class)]
class OffsiteBackupsHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'offsite_backups_s3' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[OffsiteBackups::id()] = OffsiteBackups::S3),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileExists(static::$sut . '/recipes/backup_migrate/recipe.yml');
          $test->assertFileExists(static::$sut . '/web/sites/default/includes/modules/settings.backup_migrate.php');
          $test->assertFileContainsString(static::$sut . '/web/modules/custom/sw_base/src/Plugin/DeployStep/SetUpOffsiteBackupsDeployStep.php', "id: 'sw_base_offsite_backups'");
          $test->assertFileContainsString(static::$sut . '/composer.json', '"drupal/backup_migrate"');
          $test->assertFileContainsString(static::$sut . '/composer.json', '"drupal/backup_migrate_aws_s3"');
          $test->assertFileContainsString(static::$sut . '/.gitignore', '!recipes/backup_migrate');
          $test->assertFileContainsString(static::$sut . '/tests/phpunit/Drupal/SwitchableSettingsTest.php', 'testBackupMigrate');
          $test->assertFileContainsString(static::$sut . '/tests/phpunit/Drupal/EnvironmentSettingsTest.php', 'backup_migrate');
          $test->assertSutNotContains('OFFSITE_BACKUPS');
      }),
    ];

    yield 'offsite_backups_none' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[OffsiteBackups::id()] = OffsiteBackups::NONE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertDirectoryDoesNotExist(static::$sut . '/recipes/backup_migrate');
          $test->assertFileDoesNotExist(static::$sut . '/web/sites/default/includes/modules/settings.backup_migrate.php');
          $test->assertFileDoesNotExist(static::$sut . '/web/modules/custom/sw_base/src/Plugin/DeployStep/SetUpOffsiteBackupsDeployStep.php');
          $test->assertSutNotContains(['backup_migrate', 'DRUPAL_BACKUP_S3', 'OFFSITE_BACKUPS']);
      }),
    ];
  }

}
