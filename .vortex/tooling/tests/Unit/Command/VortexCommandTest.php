<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Settings;
use DrevOps\VortexTooling\StartupCheck;
use DrevOps\VortexTooling\Step;
use DrevOps\VortexTooling\Tests\Fixtures\Command\ExampleCommand;
use DrevOps\VortexTooling\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the stages, the settings and the steps of a command.
 */
#[CoversClass(VortexCommand::class)]
#[CoversClass(Settings::class)]
#[CoversClass(StartupCheck::class)]
#[CoversClass(Step::class)]
#[CoversClass(Variables::class)]
#[Group('cli')]
class VortexCommandTest extends CommandTestCase {

  const PRINTED = ['place' => 'here', 'region' => 'default-region', 'override' => FALSE, 'retries' => 3, 'maxAge' => 24, 'tables' => ['cache', 'sessions']];

  #[DataProvider('dataProviderValueOrder')]
  public function testValueOrder(string $env, string $env_local, array $shell, array $options, string $expected): void {
    file_put_contents('.env', "VORTEX_EXAMPLE_PLACE=here\n" . $env);
    file_put_contents('.env.local', $env_local);
    self::envSetMultiple($shell);

    $tester = $this->runCommand(['command' => 'example'] + $options, new ExampleCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString(sprintf('"region":"%s"', $expected), $tester->getDisplay());
  }

  public static function dataProviderValueOrder(): array {
    $name = 'VORTEX_EXAMPLE_REGION';

    return [
      'shipped default' => ['', '', [], [], 'default-region'],
      '.env over the default' => [$name . '=env', '', [], [], 'env'],
      '.env.local over .env' => [$name . '=env', $name . '=local', [], [], 'local'],
      'shell over .env.local' => [$name . '=env', $name . '=local', [$name => 'shell'], [], 'shell'],
      'command line over the shell' => [$name . '=env', $name . '=local', [$name => 'shell'], ['--region' => 'option'], 'option'],
      'empty in .env is a value' => [$name . '=', '', [], [], ''],
      'empty in .env.local hides .env' => [$name . '=env', $name . '=', [], [], ''],
      'empty in the shell hides the files' => [$name . '=env', $name . '=local', [$name => ''], [], ''],
      'empty on the command line hides everything' => [$name . '=env', $name . '=local', [$name => 'shell'], ['--region' => ''], ''],
    ];
  }

  #[DataProvider('dataProviderValueTypes')]
  public function testValueTypes(string $env, array $options, array $expected): void {
    file_put_contents('.env', "VORTEX_EXAMPLE_PLACE=here\n" . $env);

    $tester = $this->runCommand(['command' => 'example'] + $options, new ExampleCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString((string) json_encode(array_merge(self::PRINTED, $expected)), $tester->getDisplay());
  }

  public static function dataProviderValueTypes(): array {
    return [
      'defaults' => ['', [], []],
      'bool on' => ['VORTEX_EXAMPLE_OVERRIDE=1', [], ['override' => TRUE]],
      'bool off' => ['VORTEX_EXAMPLE_OVERRIDE=0', [], ['override' => FALSE]],
      'bool empty is off' => ['VORTEX_EXAMPLE_OVERRIDE=', [], ['override' => FALSE]],
      'flag turns on' => ['VORTEX_EXAMPLE_OVERRIDE=0', ['--replace' => TRUE], ['override' => TRUE]],
      'flag turns off' => ['VORTEX_EXAMPLE_OVERRIDE=1', ['--keep' => TRUE], ['override' => FALSE]],
      'int' => ['VORTEX_EXAMPLE_RETRIES=7', [], ['retries' => 7]],
      'int from an option' => ['', ['--retries' => '0'], ['retries' => 0]],
      'nullable int' => ['VORTEX_EXAMPLE_MAX_AGE=48', [], ['maxAge' => 48]],
      'nullable int empty turns the setting off' => ['VORTEX_EXAMPLE_MAX_AGE=', [], ['maxAge' => NULL]],
      'list' => ['VORTEX_EXAMPLE_TABLES="one, two,,three"', [], ['tables' => ['one', 'two', 'three']]],
      'list empty has no items' => ['VORTEX_EXAMPLE_TABLES=', [], ['tables' => []]],
    ];
  }

  #[DataProvider('dataProviderProblems')]
  public function testProblems(string $env, array $options, array $expected): void {
    file_put_contents('.env', $env);

    $tester = $this->runCommand(['command' => 'example'] + $options, new ExampleCommand());

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertSame('', $tester->getDisplay(), 'No step runs.');

    $lines = array_filter(explode(PHP_EOL, $tester->getErrorOutput()));
    $this->assertSame($expected, array_values($lines));
  }

  public static function dataProviderProblems(): array {
    $place = 'VORTEX_EXAMPLE_PLACE=here' . PHP_EOL;
    $elsewhere = ' Set it in the shell, .env.local, CI or hosting instead.';
    $sanitize = ' is not allowed in .env: any value but 1 leaves real data everywhere.' . $elsewhere;

    return [
      'required and unset' => ['', [], ['[FAIL] VORTEX_EXAMPLE_PLACE is required, but it is not set. Where to go.']],
      'required and empty' => ['VORTEX_EXAMPLE_PLACE=', [], ['[FAIL] VORTEX_EXAMPLE_PLACE is required, but it is empty in .env. Where to go.']],
      'required and empty on the command line' => [$place, ['--place' => ''], ['[FAIL] VORTEX_EXAMPLE_PLACE is required, but it is empty in command line. Where to go.']],
      'bool' => [$place . 'VORTEX_EXAMPLE_OVERRIDE=yes', [], ['[FAIL] VORTEX_EXAMPLE_OVERRIDE must be 0 or 1, but it is "yes" (.env).']],
      'int' => [$place . 'VORTEX_EXAMPLE_RETRIES=', [], ['[FAIL] VORTEX_EXAMPLE_RETRIES must be a whole number, but it is "" (.env).']],
      'nullable int' => [$place . 'VORTEX_EXAMPLE_MAX_AGE=1.5', [], ['[FAIL] VORTEX_EXAMPLE_MAX_AGE must be a whole number, but it is "1.5" (.env).']],
      'int out of range' => [$place . 'VORTEX_EXAMPLE_RETRIES=9223372036854775808', [], ['[FAIL] VORTEX_EXAMPLE_RETRIES must be a whole number, but it is "9223372036854775808" (.env).']],
      'URL credentials stay hidden' => [$place . 'VORTEX_EXAMPLE_RETRIES=https://u:p@host', [], ['[FAIL] VORTEX_EXAMPLE_RETRIES must be a whole number, but it is "https://[redacted]@host" (.env).']],
      'secret stays hidden' => [$place . 'VORTEX_EXAMPLE_PIN=abc', [], ['[FAIL] VORTEX_EXAMPLE_PIN must be a whole number, but it is "[redacted]" (.env).']],
      'opposite flags' => [$place, ['--keep' => TRUE, '--replace' => TRUE], ['[FAIL] --keep and --replace cannot be used together: each one sets VORTEX_EXAMPLE_OVERRIDE.']],
      'VORTEX_YES' => [$place . 'VORTEX_YES=1', [], ['[FAIL] VORTEX_YES is not allowed in .env: it approves every command.' . $elsewhere]],
      'VORTEX_YES exported' => [$place . 'export VORTEX_YES=1', [], ['[FAIL] VORTEX_YES is not allowed in .env: it approves every command.' . $elsewhere]],
      'VORTEX_PROVISION_FROM' => [$place . 'VORTEX_PROVISION_FROM=prod', [], ['[FAIL] VORTEX_PROVISION_FROM is not allowed in .env: it replaces the database on every deployment.' . $elsewhere]],
      'VORTEX_PROVISION_SANITIZE' => [$place . 'VORTEX_PROVISION_SANITIZE=0', [], ['[FAIL] VORTEX_PROVISION_SANITIZE' . $sanitize]],
      'VORTEX_PROVISION_SANITIZE empty' => [$place . 'VORTEX_PROVISION_SANITIZE=', [], ['[FAIL] VORTEX_PROVISION_SANITIZE' . $sanitize]],
      'VORTEX_DB_EXPORT_SANITIZE' => [$place . 'VORTEX_DB_EXPORT_SANITIZE=0', [], ['[FAIL] VORTEX_DB_EXPORT_SANITIZE' . $sanitize]],
      'VORTEX_DB2_EXPORT_SANITIZE' => [$place . 'VORTEX_DB2_EXPORT_SANITIZE=0', [], ['[FAIL] VORTEX_DB2_EXPORT_SANITIZE' . $sanitize]],
      'VORTEX_FILES_EXPORT_SANITIZE' => [$place . 'VORTEX_FILES_EXPORT_SANITIZE=0', [], ['[FAIL] VORTEX_FILES_EXPORT_SANITIZE' . $sanitize]],
      'VORTEX_FILES2_EXPORT_SANITIZE' => [$place . 'VORTEX_FILES2_EXPORT_SANITIZE=0', [], ['[FAIL] VORTEX_FILES2_EXPORT_SANITIZE' . $sanitize]],
      'all at once' => [
        "VORTEX_YES=1\nVORTEX_EXAMPLE_RETRIES=many\nVORTEX_PROVISION_SANITIZE=0",
        [],
        [
          '[FAIL] VORTEX_YES is not allowed in .env: it approves every command.' . $elsewhere,
          '[FAIL] VORTEX_PROVISION_SANITIZE' . $sanitize,
          '[FAIL] VORTEX_EXAMPLE_PLACE is required, but it is not set. Where to go.',
          '[FAIL] VORTEX_EXAMPLE_RETRIES must be a whole number, but it is "many" (.env).',
        ],
      ],
    ];
  }

  #[DataProvider('dataProviderRefusedSettingsAllowed')]
  public function testRefusedSettingsAllowed(string $env, string $env_local, array $shell): void {
    file_put_contents('.env', "VORTEX_EXAMPLE_PLACE=here\n" . $env);
    file_put_contents('.env.local', $env_local);
    self::envSetMultiple($shell);

    $tester = $this->runCommand(['command' => 'example'], new ExampleCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
  }

  public static function dataProviderRefusedSettingsAllowed(): array {
    $dangerous = ['VORTEX_YES' => '1', 'VORTEX_PROVISION_FROM' => 'prod', 'VORTEX_DB_EXPORT_SANITIZE' => '0', 'VORTEX_PROVISION_SANITIZE' => '0'];

    return [
      'in .env.local' => ['', implode("\n", array_map(static fn(string $name, string $value): string => $name . '=' . $value, array_keys($dangerous), $dangerous)), []],
      'in the shell' => ['', '', $dangerous],
      'sanitizing on in .env' => ["VORTEX_DB_EXPORT_SANITIZE=1\nVORTEX_PROVISION_SANITIZE=1", '', []],
      'pull and push in .env' => ["VORTEX_DB_PULL_SANITIZE=0\nVORTEX_DB_PUSH_SANITIZE=0", '', []],
      'commented out in .env' => ["# VORTEX_YES=1\n#VORTEX_PROVISION_FROM=prod", '', []],
    ];
  }

  public function testRefusedSettingIsFoundInFileWhenShellDiffers(): void {
    file_put_contents('.env', "VORTEX_EXAMPLE_PLACE=here\nVORTEX_PROVISION_SANITIZE=0");
    self::envSet('VORTEX_PROVISION_SANITIZE', '1');

    $tester = $this->runCommand(['command' => 'example'], new ExampleCommand());

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('VORTEX_PROVISION_SANITIZE is not allowed in .env', $tester->getErrorOutput());
  }

  public function testRunsStartFromDefaults(): void {
    file_put_contents('.env', 'VORTEX_EXAMPLE_PLACE=here');
    $command = new ExampleCommand();

    $first = $this->runCommand(['command' => 'example', '--retries' => '5'], $command);
    $second = $this->runCommand(['command' => 'example'], $command);

    $this->assertStringContainsString('"retries":5', $first->getDisplay());
    $this->assertStringContainsString('"retries":3', $second->getDisplay());
  }

  #[DataProvider('dataProviderCommandsWithoutStartup')]
  public function testCommandsWithoutStartup(string $name): void {
    file_put_contents('.env', "VORTEX_YES=1\nVORTEX_EXAMPLE_RETRIES=many\nVORTEX_EXAMPLE_REGION=filled");

    $tester = $this->runCommand(['command' => $name], new ExampleCommand($name));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString((string) json_encode(array_merge(self::PRINTED, ['place' => NULL, 'region' => 'filled'])), $tester->getDisplay());
  }

  public static function dataProviderCommandsWithoutStartup(): array {
    return [
      'setup' => ['setup'],
      'check setup' => ['check setup'],
      'check local' => ['check local'],
    ];
  }

  #[DataProvider('dataProviderBuiltInCommandsWithoutStartup')]
  public function testBuiltInCommandsWithoutStartup(array $input): void {
    file_put_contents('.env', 'VORTEX_YES=1');

    $tester = $this->runCommand($input, new ExampleCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
  }

  public static function dataProviderBuiltInCommandsWithoutStartup(): array {
    return [
      'help' => [['command' => 'help', 'command_name' => 'example']],
      'help option' => [['command' => 'example', '--help' => TRUE]],
      'list' => [['command' => 'list']],
      'version' => [['--version' => TRUE]],
    ];
  }

  public function testUnreadableFile(): void {
    file_put_contents('.env', 'VORTEX_YES=1');
    chmod('.env', 0000);

    if (is_readable('.env')) {
      $this->markTestSkipped('The current user can read a file without read permissions.');
    }

    $tester = $this->runCommand(['command' => 'example'], new ExampleCommand());

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('.env exists but cannot be read.', $tester->getErrorOutput());
  }

  public function testHelp(): void {
    $tester = $this->runCommand(['command' => 'example', '--help' => TRUE], new ExampleCommand());
    $output = $tester->getDisplay();

    $this->assertMatchesRegularExpression('/--place=PLACE\s+Where to go/', $output);
    $this->assertMatchesRegularExpression('/--keep\s+Same as VORTEX_EXAMPLE_OVERRIDE=0/', $output);
    $this->assertMatchesRegularExpression('/--replace\s+Same as VORTEX_EXAMPLE_OVERRIDE=1/', $output);
    $this->assertMatchesRegularExpression('/VORTEX_EXAMPLE_PLACE\s+Where to go\. Required/', $output);
    $this->assertMatchesRegularExpression('/VORTEX_EXAMPLE_REGION\s+Region of the place\. Default: default-region/', $output);
    $this->assertMatchesRegularExpression('/VORTEX_EXAMPLE_OVERRIDE\s+Replace what is there\. Default: 0/', $output);
    $this->assertMatchesRegularExpression('/VORTEX_EXAMPLE_TABLES\s+Tables to leave out\. Default: cache,sessions/', $output);
    $this->assertMatchesRegularExpression('/VORTEX_EXAMPLE_PIN\s+Number to unlock the place\. Secret/', $output);
    $this->assertStringNotContainsString('1234', $output);
  }

  public function testStepsRunInOrderAfterPreview(): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $command = new ExampleCommand(stepsCallback: function (): void {
      // @phpstan-ignore-next-line
      $this->step('look', 'Look around', fn() => $this->output->writeln('looked'));
      // @phpstan-ignore-next-line
      $this->step('replace', 'Replace it', fn() => $this->output->writeln('replaced'), changes: 'the database');
    });

    $tester = $this->runCommand(['command' => 'example'], $command);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/^\s*look\s+Look around\s+replace\s+Replace it\s+changes the database\s+\[TASK\] Look around\s+looked\s+\[ OK \] look\s+\[TASK\] Replace it\s+replaced\s+\[ OK \] replace\s*$/', $tester->getDisplay());
  }

  public function testFailedStepStopsCommand(): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $command = new ExampleCommand(stepsCallback: function (): void {
      // @phpstan-ignore-next-line
      $this->step('break', 'Break it', fn(): never => throw new \RuntimeException('It broke.'));
      // @phpstan-ignore-next-line
      $this->step('after', 'Go on', fn() => $this->output->writeln('went on'));
    });

    $tester = $this->runCommand(['command' => 'example'], $command);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] break', $tester->getDisplay());
    $this->assertStringContainsString('It broke.', $tester->getErrorOutput());
    $this->assertStringNotContainsString('went on', $tester->getDisplay());
  }

  public function testDuplicateStep(): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $command = new ExampleCommand(stepsCallback: function (): void {
      // @phpstan-ignore-next-line
      $this->step('same', 'First', fn(): null => NULL);
      // @phpstan-ignore-next-line
      $this->step('same', 'Second', fn(): null => NULL);
    });

    $tester = $this->runCommand(['command' => 'example'], $command);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The step "same" is already defined.', $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderDrush')]
  public function testDrush(int $exit_code, string $expected_output, string $expected_error): void {
    mkdir('vendor/bin', 0755, TRUE);
    file_put_contents('vendor/bin/drush', sprintf("#!/bin/sh\necho \"args:\"\nprintf '<%%s>' \"\$@\"\necho\necho \"site: \$DRUPAL_EXAMPLE\"\nexit %d\n", $exit_code));
    chmod('vendor/bin/drush', 0755);
    file_put_contents('.env', "VORTEX_EXAMPLE_PLACE=here\nDRUPAL_EXAMPLE=from-file");

    $command = new ExampleCommand(stepsCallback: function (): void {
      // @phpstan-ignore-next-line
      $this->step('update', 'Update', function (): void {
        // @phpstan-ignore-next-line
        $returned = $this->drush('updatedb', '--uri=a b');
        // @phpstan-ignore-next-line
        $this->output->writeln('returned: ' . strlen($returned));
      });
    });

    $tester = $this->runCommand(['command' => 'example'], $command);

    $this->assertSame($exit_code === 0 ? 0 : 1, $tester->getStatusCode());
    $this->assertStringContainsString("args:\n<-y><updatedb><--uri=a b>\nsite: from-file\n" . $expected_output, $tester->getDisplay());
    $this->assertStringContainsString($expected_error, $tester->getErrorOutput());
    $this->assertStringNotContainsString('--uri', $tester->getErrorOutput());
  }

  public static function dataProviderDrush(): array {
    return [
      'passes' => [0, 'returned: 48', ''],
      'fails' => [3, '[FAIL] update', 'Drush command "updatedb" failed with exit code 3.'],
    ];
  }

}
