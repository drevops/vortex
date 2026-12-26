<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Application;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Base class for tests that run commands in a project directory.
 */
abstract class CommandTestCase extends UnitTestCase {

  /**
   * Working directory to return to after a test.
   */
  protected string $originalDir;

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('VORTEX_');

    $this->originalDir = (string) getcwd();
    chdir(self::$tmp);
  }

  protected function tearDown(): void {
    chdir($this->originalDir);

    parent::tearDown();
  }

  /**
   * Runs a command of the application.
   *
   * @param array<string, mixed> $input
   *   The input, with the command name under 'command'.
   * @param \Symfony\Component\Console\Command\Command ...$commands
   *   Commands to add to the application.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function runCommand(array $input, Command ...$commands): ApplicationTester {
    $application = new Application();
    $application->setAutoExit(FALSE);
    $application->addCommands($commands);

    $tester = new ApplicationTester($application);
    $tester->run($input, ['capture_stderr_separately' => TRUE]);

    return $tester;
  }

}
