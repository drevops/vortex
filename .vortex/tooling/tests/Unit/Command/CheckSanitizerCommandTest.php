<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\CheckSanitizerCommand;
use DrevOps\VortexTooling\Tests\Traits\SiteDatabaseTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the 'check sanitizer' command.
 */
#[CoversClass(CheckSanitizerCommand::class)]
#[Group('cli')]
class CheckSanitizerCommandTest extends CommandTestCase {

  use SiteDatabaseTrait;

  protected function setUp(): void {
    parent::setUp();

    $this->createDatabase();
  }

  #[DataProvider('dataProviderCheck')]
  public function testCheck(string $output, int $exit_code, int $expected_code, string $expected): void {
    $this->createSanitizer($output, $exit_code);

    $tester = $this->runCommand(['command' => 'check sanitizer']);

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString($output, $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame(['sanitizer check db --profile=site'], $this->readCalls());
  }

  public static function dataProviderCheck(): array {
    return [
      'valid rules' => ['The rules are valid.', 0, 0, '[ OK ] check-rules'],
      'missing column' => ['There is no column "gone".', 2, 1, 'The check of the rules in sanitizer.yml failed with exit code 2.'],
    ];
  }

  public function testOnHost(): void {
    $this->createDocker(['PATH' => self::$tmp . '/bin']);

    $tester = $this->runCommand(['command' => 'check sanitizer']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertContains(['compose', 'cp', '-L', self::$tmp . '/bin/sanitizer', 'cli:/usr/local/bin/vortex-sanitizer'], $this->getDockerCalls());
    $this->assertSame(['sanitizer check db --profile=site'], $this->readCalls());
  }

}
