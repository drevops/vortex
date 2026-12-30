<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Command;

use DrevOps\VortexInstaller\Command\InstallCommand;
use DrevOps\VortexInstaller\Prompts\Handlers\NotificationChannels;
use DrevOps\VortexInstaller\Tests\Functional\FunctionalTestCase;
use DrevOps\VortexInstaller\Tests\Traits\InstallTrait;
use DrevOps\VortexInstaller\Utils\Env;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Functional tests for the notification channels of an updated project.
 */
#[CoversClass(InstallCommand::class)]
#[CoversClass(NotificationChannels::class)]
class InstallNotificationChannelsTest extends FunctionalTestCase {

  use InstallTrait;

  #[DataProvider('dataProviderUpdateKeepsUnofferedChannels')]
  public function testUpdateKeepsUnofferedChannels(string $channels, string $prompts, string $expected): void {
    $ref = $this->templateRef();
    $dotenv = static::$sut . '/.env';

    static::envUnsetProjectVars();
    $this->runInstall('{}', $ref);
    $this->assertSame('email', Env::parseDotenv($dotenv)['VORTEX_NOTIFY_CHANNELS']);

    Env::writeValueDotenv('VORTEX_NOTIFY_CHANNELS', $channels, $dotenv);

    // The installer loads the project's '.env' into the process environment,
    // which takes precedence over the file.
    static::envUnsetProjectVars();
    $this->runInstall($prompts, $ref);

    $this->assertApplicationOutputContains('Finished updating Vortex');
    $this->assertSame($expected, Env::parseDotenv($dotenv)['VORTEX_NOTIFY_CHANNELS']);
  }

  public static function dataProviderUpdateKeepsUnofferedChannels(): \Iterator {
    yield 'diffy with an offered channel' => ['diffy,github', '{}', 'diffy,github'];
    yield 'diffy only' => ['diffy', '{}', 'diffy'];
    yield 'channel added by the project' => ['email,custom', '{}', 'custom,email'];
    yield 'changed selection' => ['diffy,github', '{"notification_channels":["slack"]}', 'diffy,slack'];
  }

}
