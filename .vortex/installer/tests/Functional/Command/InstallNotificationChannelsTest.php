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

  #[DataProvider('dataProviderDiffyFollowsVisualRegression')]
  public function testDiffyFollowsVisualRegression(string $install_prompts, string $installed, string $channels, string $prompts, string $expected): void {
    $ref = $this->templateRef();
    $dotenv = static::$sut . '/.env';

    static::envUnsetProjectVars();
    $this->runInstall($install_prompts, $ref);
    $this->assertSame($installed, Env::parseDotenv($dotenv)['VORTEX_NOTIFY_CHANNELS']);

    Env::writeValueDotenv('VORTEX_NOTIFY_CHANNELS', $channels, $dotenv);

    // The installer loads the project's '.env' into the process environment,
    // which takes precedence over the file.
    static::envUnsetProjectVars();
    $this->runInstall($prompts, $ref);

    $this->assertApplicationOutputContains('Finished updating Vortex');
    $this->assertSame($expected, Env::parseDotenv($dotenv)['VORTEX_NOTIFY_CHANNELS']);
  }

  public static function dataProviderDiffyFollowsVisualRegression(): \Iterator {
    yield 'kept while enabled' => ['{"visual_regression":true}', 'diffy,email', 'diffy,github', '{}', 'diffy,github'];
    yield 'only channel' => ['{"visual_regression":true}', 'diffy,email', 'diffy', '{}', 'diffy'];
    yield 'added when enabled' => ['{}', 'email', 'github', '{"visual_regression":true}', 'diffy,github'];
    yield 'removed when disabled' => ['{"visual_regression":true}', 'diffy,email', 'diffy,github', '{"visual_regression":false}', 'github'];
    yield 'removed when the workflow is missing' => ['{}', 'email', 'diffy,github', '{}', 'github'];
    yield 'explicit selection wins' => ['{"visual_regression":true}', 'diffy,email', 'diffy,github', '{"notification_channels":["slack"]}', 'slack'];
    yield 'explicit selection without visual regression' => ['{}', 'email', 'github', '{"notification_channels":["diffy","slack"]}', 'slack'];
  }

}
