<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Traits;

use DrevOps\VortexInstaller\Command\InstallCommand;
use DrevOps\VortexInstaller\Utils\Config;
use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;
use DrevOps\VortexInstaller\Utils\Git;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Runs the installer against the system under test more than once.
 */
trait InstallTrait {

  /**
   * Get the reference the template is installed from.
   */
  protected function templateRef(): string {
    return (new Git(File::dir(static::$root)))->getLastShortCommitId();
  }

  /**
   * Run a non-interactive install into the system under test.
   */
  protected function runInstall(string $prompts, string $ref): void {
    $executable_finder = $this->createStub(ExecutableFinder::class);
    $executable_finder->method('find')->willReturnCallback(fn(string $command): string => '/usr/bin/' . $command);

    $install_command = new InstallCommand();
    $install_command->setExecutableFinder($executable_finder);

    static::applicationInitFromCommand($install_command);

    Env::put(Config::IS_DEMO_DB_FETCH_SKIP, '1');

    $this->applicationRun([
      '--' . InstallCommand::OPTION_NO_INTERACTION => TRUE,
      '--' . InstallCommand::OPTION_URI => sprintf('%s#%s', File::dir(static::$root), $ref),
      '--' . InstallCommand::OPTION_DESTINATION => static::$sut,
      '--' . InstallCommand::OPTION_PROMPTS => $prompts,
    ]);
  }

}
