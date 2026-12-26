<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Tests\Unit\Handlers;

use DrevOps\VortexCli\Prompts\Handlers\OffsiteBackups;
use DrevOps\VortexCli\Tests\Support\Key;
use DrevOps\VortexCli\Utils\Config;
use DrevOps\VortexCli\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(OffsiteBackups::class)]
class OffsiteBackupsHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();

    yield 'offsite backups - prompt - default' => [
      [OffsiteBackups::id() => Key::ENTER],
      [OffsiteBackups::id() => OffsiteBackups::NONE] + $expected_defaults,
    ];
    yield 'offsite backups - prompt - S3' => [
      [OffsiteBackups::id() => Key::DOWN . Key::ENTER],
      [OffsiteBackups::id() => OffsiteBackups::S3] + $expected_defaults,
    ];
    yield 'offsite backups - discovery - settings file present' => [
      [],
      [OffsiteBackups::id() => OffsiteBackups::S3] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/web/sites/default/includes/modules/settings.backup_migrate.php');
      },
    ];
    yield 'offsite backups - discovery - settings file absent' => [
      [],
      [OffsiteBackups::id() => OffsiteBackups::NONE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
      },
    ];
    yield 'offsite backups - discovery - not a Vortex project' => [
      [],
      [OffsiteBackups::id() => OffsiteBackups::NONE] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/web/sites/default/includes/modules/settings.backup_migrate.php');
      },
    ];
  }

}
