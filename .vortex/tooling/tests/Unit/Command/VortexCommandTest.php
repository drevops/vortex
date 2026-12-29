<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Level;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Override;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Setting;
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

  use PromptyTestTrait;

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
    $elsewhere = ' Set it in the shell, .env.local, CI or hosting instead. [env-dangerous]';
    $sanitize = ' is not allowed in .env: any value but 1 leaves real data everywhere.' . $elsewhere;

    return [
      'required and unset' => ['', [], ['[FAIL] VORTEX_EXAMPLE_PLACE is required, but it is not set. Where to go.']],
      'required and empty' => ['VORTEX_EXAMPLE_PLACE=', [], ['[FAIL] VORTEX_EXAMPLE_PLACE is required, but it is empty in .env. Where to go.']],
      'required and empty on the command line' => [$place, ['--place' => ''], ['[FAIL] VORTEX_EXAMPLE_PLACE is required, but it is empty in command line. Where to go.']],
      'bool' => [$place . 'VORTEX_EXAMPLE_OVERRIDE=yes', [], ['[FAIL] VORTEX_EXAMPLE_OVERRIDE must be 0 or 1, but it is "yes" (.env).']],
      'int' => [$place . 'VORTEX_EXAMPLE_RETRIES=', [], ['[FAIL] VORTEX_EXAMPLE_RETRIES must be a whole number, but it is "" (.env).']],
      'negative delay' => [$place . 'VORTEX_CORRECTION_DELAY=-1', [], ['[FAIL] VORTEX_CORRECTION_DELAY must be 0 or more, but it is "-1".']],
      'nullable int' => [$place . 'VORTEX_EXAMPLE_MAX_AGE=1.5', [], ['[FAIL] VORTEX_EXAMPLE_MAX_AGE must be a whole number, but it is "1.5" (.env).']],
      'int out of range' => [$place . 'VORTEX_EXAMPLE_RETRIES=9223372036854775808', [], ['[FAIL] VORTEX_EXAMPLE_RETRIES must be a whole number, but it is "9223372036854775808" (.env).']],
      'URL credentials stay hidden' => [$place . 'VORTEX_EXAMPLE_RETRIES=https://u:p@host', [], ['[FAIL] VORTEX_EXAMPLE_RETRIES must be a whole number, but it is "https://[redacted]@host" (.env).']],
      'secret stays hidden' => [$place . 'VORTEX_EXAMPLE_PIN=abc', [], ['[FAIL] VORTEX_EXAMPLE_PIN must be a whole number, but it is "[redacted]" (.env).']],
      'opposite flags' => [$place, ['--keep' => TRUE, '--replace' => TRUE], ['[FAIL] --keep and --replace cannot be used together: each one sets VORTEX_EXAMPLE_OVERRIDE.']],
      'VORTEX_YES' => [$place . 'VORTEX_YES=1', [], ['[FAIL] VORTEX_YES is not allowed in .env: it approves every command.' . $elsewhere]],
      'VORTEX_YES exported' => [$place . 'export VORTEX_YES=1', [], ['[FAIL] VORTEX_YES is not allowed in .env: it approves every command.' . $elsewhere]],
      'VORTEX_PROVISION_COPIED_FROM' => [$place . 'VORTEX_PROVISION_COPIED_FROM=prod', [], ['[FAIL] VORTEX_PROVISION_COPIED_FROM is not allowed in .env: it makes every deployment treat the database as a new copy.' . $elsewhere]],
      'VORTEX_PROVISION_FROM' => [$place . 'VORTEX_PROVISION_FROM=prod', [], ['[FAIL] VORTEX_PROVISION_FROM is not allowed in .env: it replaces the database on every deployment.' . $elsewhere]],
      'VORTEX_PROVISION_SANITIZE' => [$place . 'VORTEX_PROVISION_SANITIZE=0', [], ['[FAIL] VORTEX_PROVISION_SANITIZE' . $sanitize]],
      'VORTEX_PROVISION_SANITIZE empty' => [$place . 'VORTEX_PROVISION_SANITIZE=', [], ['[FAIL] VORTEX_PROVISION_SANITIZE' . $sanitize]],
      'VORTEX_DB_EXPORT_SANITIZE' => [$place . 'VORTEX_DB_EXPORT_SANITIZE=0', [], ['[FAIL] VORTEX_DB_EXPORT_SANITIZE' . $sanitize]],
      'VORTEX_DB2_EXPORT_SANITIZE' => [$place . 'VORTEX_DB2_EXPORT_SANITIZE=0', [], ['[FAIL] VORTEX_DB2_EXPORT_SANITIZE' . $sanitize]],
      'VORTEX_FILES_EXPORT_SANITIZE' => [$place . 'VORTEX_FILES_EXPORT_SANITIZE=0', [], ['[FAIL] VORTEX_FILES_EXPORT_SANITIZE' . $sanitize]],
      'VORTEX_FILES2_EXPORT_SANITIZE' => [$place . 'VORTEX_FILES2_EXPORT_SANITIZE=0', [], ['[FAIL] VORTEX_FILES2_EXPORT_SANITIZE' . $sanitize]],
      'VORTEX_CHECK_IGNORE with an error' => [$place . 'VORTEX_CHECK_IGNORE=copy-stale,cache-public', [], ['[FAIL] VORTEX_CHECK_IGNORE cannot have "cache-public", because it is an error and not a warning. Fix the setting that it is about.']],
      'VORTEX_FILES_PUSH_SANITIZE' => [$place . 'VORTEX_FILES_PUSH_SANITIZE=0', [], ['[FAIL] VORTEX_FILES_PUSH_SANITIZE' . $sanitize]],
      'VORTEX_FILES2_PUSH_SANITIZE empty' => [$place . 'VORTEX_FILES2_PUSH_SANITIZE=', [], ['[FAIL] VORTEX_FILES2_PUSH_SANITIZE' . $sanitize]],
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
    $this->assertMatchesRegularExpression('/-y, --yes\s+Same as VORTEX_YES=1/', $output);
    $this->assertMatchesRegularExpression('/--correction-delay=CORRECTION-DELAY\s+Seconds to wait/', $output);
    $this->assertMatchesRegularExpression('/--dry-run\s+Show what would run/', $output);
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
    }, facts: new Facts(Operation::Write), hasTerminal: FALSE);

    $tester = $this->runCommand(['command' => 'example'], $command);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/^\s*Command\s+vortex example\s+Runs on\s+local\s+look\s+Look around\s+replace\s+Replace it\s+changes the database\s+\[TASK\] Look around\s+looked\s+\[ OK \] look\s+\[TASK\] Replace it\s+replaced\s+\[ OK \] replace\s*$/', $tester->getDisplay());
  }

  #[DataProvider('dataProviderLevels')]
  public function testLevels(Level $level, bool $has_terminal, array $options, ?string $keys, bool $is_run, string $expected): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $facts = match ($level) {
      Level::None => new Facts(Operation::Export, hasData: TRUE),
      Level::Timeout => new Facts(Operation::Pull, Location::Hosting, place: PlaceType::ImageDepot, copy: Mark::Sanitized, hasDumpDepot: TRUE),
      Level::Confirm => new Facts(Operation::Import, mark: Mark::Raw, copy: Mark::Raw),
      Level::Strict => new Facts(Operation::Import, Location::Production, mark: Mark::Raw, copy: Mark::Raw, isCopyNamed: TRUE, hasData: TRUE, environment: 'live'),
    };

    $name = $level === Level::None ? 'export db' : 'example';
    $command = new ExampleCommand($name, $this->createChange(), $facts, $has_terminal, corrected: 'vortex example --from=depot');

    if ($keys !== NULL) {
      $this->promptyInput($keys);
    }

    $tester = $this->runCommand(['command' => $name] + $options, $command);
    $this->promptyTearDown();

    $this->assertSame($is_run ? 0 : 1, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($is_run, str_contains($tester->getDisplay(), 'changed it'));
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame($keys !== NULL, str_contains($tester->getDisplay(), 'ontinue'), 'A question is drawn only when a person has to answer.');
  }

  public static function dataProviderLevels(): array {
    $now = ['--correction-delay' => '0'];
    $yes = ['--yes' => TRUE];
    $refused = 'A person has to approve this by typing "live" in a terminal, and without --yes.';

    return [
      'none, terminal' => [Level::None, TRUE, [], NULL, TRUE, 'changes the site'],
      'none, no terminal' => [Level::None, FALSE, [], NULL, TRUE, 'changes the site'],
      'none, --yes' => [Level::None, TRUE, $yes, NULL, TRUE, 'changes the site'],
      'timeout, terminal' => [Level::Timeout, TRUE, $now, NULL, TRUE, '  vortex example --from=depot'],
      'timeout, no terminal' => [Level::Timeout, FALSE, $now, NULL, TRUE, 'this will use a dump instead'],
      'timeout, --yes' => [Level::Timeout, TRUE, $now + $yes, NULL, TRUE, '  vortex example --from=depot'],
      'timeout, --yes still waits' => [Level::Timeout, TRUE, ['--correction-delay' => '1'] + $yes, NULL, TRUE, 'Running in 1 second. Press Ctrl+C to stop.'],
      'confirm, terminal, yes' => [Level::Confirm, TRUE, [], 'y' . self::KEY_ENTER, TRUE, 'real data'],
      'confirm, terminal, no' => [Level::Confirm, TRUE, [], 'n' . self::KEY_ENTER, FALSE, 'Cancelled. Nothing was changed.'],
      'confirm, terminal, only enter' => [Level::Confirm, TRUE, [], self::KEY_ENTER, FALSE, 'Cancelled. Nothing was changed.'],
      'confirm, terminal, Ctrl+C' => [Level::Confirm, TRUE, [], self::KEY_CTRL_C, FALSE, 'Cancelled. Nothing was changed.'],
      'confirm, no terminal' => [Level::Confirm, FALSE, [], NULL, TRUE, 'real data'],
      'confirm, --yes' => [Level::Confirm, TRUE, $yes, NULL, TRUE, 'real data'],
      'confirm, -y' => [Level::Confirm, TRUE, ['-y' => TRUE], NULL, TRUE, 'real data'],
      'strict, terminal, name' => [Level::Strict, TRUE, [], 'live' . self::KEY_ENTER, TRUE, "REPLACES PRODUCTION'S DATABASE"],
      'strict, terminal, role in place of the name' => [Level::Strict, TRUE, [], 'prod' . self::KEY_ENTER . self::KEY_CTRL_C, FALSE, 'Cancelled. Nothing was changed.'],
      'strict, terminal, Ctrl+C on the name' => [Level::Strict, TRUE, [], 'live' . self::KEY_CTRL_C, FALSE, 'Cancelled. Nothing was changed.'],
      'strict, no terminal' => [Level::Strict, FALSE, [], NULL, FALSE, $refused],
      'strict, --yes' => [Level::Strict, TRUE, $yes, NULL, FALSE, $refused],
      'strict, --yes and no terminal' => [Level::Strict, FALSE, $yes, NULL, FALSE, $refused],
    ];
  }

  #[DataProvider('dataProviderApprovalFromVariable')]
  public function testApprovalFromVariable(string $name, string $file, array $options, bool $is_asked, bool $is_exported = FALSE): void {
    file_put_contents('.env', 'VORTEX_EXAMPLE_PLACE=here');
    file_put_contents($file, "\nVORTEX_YES=1", FILE_APPEND);

    if ($is_exported) {
      self::envSet('VORTEX_YES', '1');
    }

    $this->promptyInput(self::KEY_ENTER);
    $tester = $this->runCommand(['command' => $name] + $options, new ExampleCommand($name, $this->createChange(), new Facts(Operation::Write), TRUE));
    $this->promptyTearDown();

    $this->assertSame($is_asked ? 1 : 0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(!$is_asked, str_contains($tester->getDisplay(), 'changed it'));
  }

  public static function dataProviderApprovalFromVariable(): array {
    return [
      '.env.local' => ['example', '.env.local', [], FALSE],
      // This command runs with the problem, but nothing is approved by it.
      '.env of a command without startup checks' => ['setup', '.env', [], TRUE],
      '.env, exported by a container' => ['setup', '.env', [], TRUE, TRUE],
      '.env and --yes' => ['setup', '.env', ['--yes' => TRUE], FALSE],
    ];
  }

  #[DataProvider('dataProviderDryRun')]
  public function testDryRun(Facts $facts, int $expected_code, string $expected): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $tester = $this->runCommand(['command' => 'example', '--dry-run' => TRUE], new ExampleCommand('example', $this->createChange(), $facts, TRUE, corrected: 'vortex example --from=depot'));

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertStringNotContainsString('changed it', $tester->getDisplay());
    $this->assertStringNotContainsString('[TASK]', $tester->getDisplay());

    if ($expected_code === 0) {
      $this->assertMatchesRegularExpression('/change\s+Change it\s+changes the site/', $tester->getDisplay());
      $this->assertStringContainsString('Dry run: nothing was changed.', $tester->getDisplay());
    }
  }

  public static function dataProviderDryRun(): array {
    return [
      'corrected' => [new Facts(Operation::Pull, Location::Hosting, place: PlaceType::ImageDepot, copy: Mark::Sanitized, hasDumpDepot: TRUE), 0, '  vortex example --from=depot'],
      'confirm' => [new Facts(Operation::Write), 0, 'The approval level is "confirm".'],
      'strict' => [new Facts(Operation::Pull, Location::Production, dataset: Dataset::Files, place: PlaceType::Environment, isPlaceNamed: TRUE, hasData: TRUE), 0, "REPLACES PRODUCTION'S FILES"],
      'override on Production' => [new Facts(Operation::Provision, Location::Production, copy: Mark::Raw, hasData: TRUE, override: Override::On), 0, "REPLACES PRODUCTION'S DATABASE"],
      'question' => [new Facts(Operation::Provision, remote: Reach::Missing), 1, 'That environment does not exist yet.'],
      'refused' => [new Facts(Operation::Import), 1, 'There is no copy to use.'],
    ];
  }

  public function testDryRunOfReadingCommand(): void {
    $tester = $this->runCommand(['command' => 'show variables', '--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/^\s*Command\s+vortex show variables\s+Runs on\s+local\s+print-variables\s+Print the variables\s+Dry run: nothing was changed\. The approval level is "none"\.\s*$/', $tester->getDisplay());
  }

  public function testRefusedCommandListsNoSteps(): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $tester = $this->runCommand(['command' => 'example', '--yes' => TRUE], new ExampleCommand('example', $this->createChange(), new Facts(Operation::Import), TRUE));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertSame('', $tester->getDisplay());
    $this->assertSame('[FAIL] There is no copy to use.', trim($tester->getErrorOutput()));
  }

  #[DataProvider('dataProviderQuestions')]
  public function testQuestions(bool $has_terminal, ?\Closure $answer, bool $is_run, string $expected): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $facts = new Facts(Operation::Import, remote: Reach::Ambiguous, copy: Mark::Sanitized);
    $tester = $this->runCommand(['command' => 'example', '--yes' => TRUE], new ExampleCommand('example', $this->createChange(), $facts, $has_terminal, $answer));

    $this->assertSame($is_run ? 0 : 1, $tester->getStatusCode());
    $this->assertSame($is_run, str_contains($tester->getDisplay(), 'changed it'));
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderQuestions(): array {
    $answer = static fn(Decision $decision, Facts $facts): Facts => new Facts($facts->operation, remote: Reach::Available, copy: $facts->copy, environment: 'answered');

    return [
      'answered' => [TRUE, $answer, TRUE, 'answered'],
      'answer is refused' => [TRUE, static fn(): Facts => new Facts(Operation::Import), FALSE, 'There is no copy to use.'],
      'cancelled' => [TRUE, static fn(): null => NULL, FALSE, 'Several environments match that name.'],
      'no terminal, and --yes is no answer' => [FALSE, $answer, FALSE, 'Several environments match that name.'],
      'command that cannot ask' => [TRUE, NULL, FALSE, 'Several environments match that name.'],
    ];
  }

  public function testCommandThatCannotBeCorrected(): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $facts = new Facts(Operation::Pull, Location::Hosting, place: PlaceType::ImageDepot, copy: Mark::Sanitized, hasDumpDepot: TRUE);
    $tester = $this->runCommand(['command' => 'example'], new ExampleCommand('example', $this->createChange(), $facts));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The command "example" cannot be corrected.', $tester->getErrorOutput());
    $this->assertStringNotContainsString('changed it', $tester->getDisplay());
  }

  #[DataProvider('dataProviderChangeWithoutApproval')]
  public function testChangeWithoutApproval(string $name, bool $is_allowed): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $tester = $this->runCommand(['command' => $name], new ExampleCommand($name, $this->createChange()));

    $this->assertSame($is_allowed ? 0 : 1, $tester->getStatusCode());
    $this->assertSame($is_allowed, str_contains($tester->getDisplay(), 'changed it'));
    $this->assertStringContainsString($is_allowed ? '' : sprintf('The command "%s" changes something without an approval.', $name), $tester->getErrorOutput());
  }

  public static function dataProviderChangeWithoutApproval(): array {
    $allowed = ['pull db', 'pull db2', 'pull files', 'pull files2', 'export db', 'export db2', 'export files', 'export files2', 'drush', 'exec'];
    $not_allowed = ['example', 'push db', 'import db', 'provision', 'sanitize db', 'deploy', 'setup', 'upgrade'];

    $cases = [];

    foreach ($allowed as $name) {
      $cases[$name] = [$name, TRUE];
    }

    foreach ($not_allowed as $name) {
      $cases[$name] = [$name, FALSE];
    }

    return $cases;
  }

  public function testNoInteractionIsNoTerminal(): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $facts = new Facts(Operation::Import, Location::Production, mark: Mark::Raw, copy: Mark::Sanitized, isCopyNamed: TRUE, hasData: TRUE, environment: 'live');
    $tester = $this->runCommand(['command' => 'example', '--no-interaction' => TRUE], new ExampleCommand('example', $this->createChange(), $facts));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('A person has to approve this', $tester->getErrorOutput());
  }

  /**
   * Creates a callback that lists 1 step that changes something.
   *
   * @return \Closure
   *   The callback, to be bound to a command.
   */
  protected function createChange(): \Closure {
    return function (): void {
      // @phpstan-ignore-next-line
      $this->step('change', 'Change it', fn() => $this->output->writeln('changed it'), changes: 'the site');
    };
  }

  public function testFailedStepStopsCommand(): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $command = new ExampleCommand(stepsCallback: function (): void {
      // @phpstan-ignore-next-line
      $this->step('break', 'Break it', fn(): never => throw new \RuntimeException('It broke.'));
      // @phpstan-ignore-next-line
      $this->step('continue', 'Go on', fn() => $this->output->writeln('went on'));
    });

    $tester = $this->runCommand(['command' => 'example'], $command);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] break', $tester->getDisplay());
    $this->assertStringContainsString('It broke.', $tester->getErrorOutput());
    $this->assertStringNotContainsString('went on', $tester->getDisplay());
  }

  public function testIndependentStepDoesNotStopCommand(): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $command = new ExampleCommand(stepsCallback: function (): void {
      // @phpstan-ignore-next-line
      $this->step('break', 'Break it', fn(): never => throw new \RuntimeException('It <info>broke</info>.'), independent: TRUE);
      // @phpstan-ignore-next-line
      $this->step('continue', 'Go on', fn() => $this->output->writeln('went on'));
    });

    $tester = $this->runCommand(['command' => 'example'], $command);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] break', $tester->getDisplay());
    $this->assertStringContainsString('[ OK ] continue', $tester->getDisplay());
    $this->assertStringContainsString('It <info>broke</info>.', $tester->getErrorOutput());
    $this->assertStringContainsString('Failed: break.', $tester->getErrorOutput());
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

  #[DataProvider('dataProviderRefusedStepNames')]
  public function testRefusedStepNames(string $name): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $command = new ExampleCommand(stepsCallback: function () use ($name): void {
      // @phpstan-ignore-next-line
      $this->step($name, 'Refused', fn(): null => NULL);
    });

    $tester = $this->runCommand(['command' => 'example'], $command);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString(sprintf('"%s" cannot be the name of a step.', $name), $tester->getErrorOutput());
  }

  public static function dataProviderRefusedStepNames(): array {
    return [
      'before the command' => ['before'],
      'after the command' => ['after'],
      'before a step' => ['import.before'],
      'path' => ['../import'],
      'uppercase' => ['Import'],
      'empty' => [''],
    ];
  }

  #[DataProvider('dataProviderDrush')]
  public function testDrush(int $exit_code, string $expected_output, string $expected_error): void {
    $this->createDrush($exit_code);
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
    $this->assertStringContainsString("args:\n<-y><updatedb><--uri=a b>\nsite: from-file\ndatabase: \n" . $expected_output, $tester->getDisplay());
    $this->assertStringContainsString($expected_error, $tester->getErrorOutput());
    $this->assertStringNotContainsString('--uri', $tester->getErrorOutput());
  }

  public static function dataProviderDrush(): array {
    return [
      'passes' => [0, 'returned: 59', ''],
      'fails' => [3, '[FAIL] update', 'Drush command "updatedb" failed with exit code 3.'],
    ];
  }

  #[DataProvider('dataProviderDrushOnHost')]
  public function testDrushOnHost(int $exit_code): void {
    $this->createDrush($exit_code);
    file_put_contents('.env', "VORTEX_EXAMPLE_PLACE=here\nDRUPAL_EXAMPLE=from-file\nDATABASE_HOST=from-file");
    self::envSet('DRUPAL_EXAMPLE', 'from-host');
    self::envSet('DATABASE_HOST', 'localhost');

    $steps = function (): void {
      // @phpstan-ignore-next-line
      $this->step('update', 'Update', fn() => $this->drush('updatedb', '--uri=a b'), changes: 'the database');
    };

    $this->createDocker(['DRUPAL_EXAMPLE' => 'from-container', 'DATABASE_HOST' => 'database']);
    $this->promptyInput('y' . self::KEY_ENTER);
    $host = $this->runCommand(['command' => 'example'], new ExampleCommand('example', $steps, new Facts(Operation::Write), TRUE));
    $this->promptyTearDown();

    $this->assertSame($exit_code === 0 ? 0 : 1, $host->getStatusCode(), $host->getErrorOutput());
    $this->assertStringContainsString("args:\n<-y><updatedb><--uri=a b>\nsite: from-host\ndatabase: database\n", $host->getDisplay());
    $this->assertCount(1, $this->getDockerCalls());

    // Inside the container there is no Docker, and the shell has its values.
    unlink('bin/docker');
    self::envSet('DATABASE_HOST', 'database');
    $this->promptyInput('y' . self::KEY_ENTER);
    $container = $this->runCommand(['command' => 'example'], new ExampleCommand('example', $steps, new Facts(Operation::Write), TRUE));
    $this->promptyTearDown();

    $this->assertSame($host->getStatusCode(), $container->getStatusCode());
    $this->assertSame($host->getDisplay(), $container->getDisplay());
    $this->assertSame($host->getErrorOutput(), $container->getErrorOutput());
    $this->assertCount(1, $this->getDockerCalls(), 'Nothing enters the container from inside it.');
  }

  public static function dataProviderDrushOnHost(): array {
    return [
      'passes' => [0],
      'fails' => [3],
    ];
  }

  public function testApprovalOnHostIsAskedOnce(): void {
    $this->createDrush();
    $this->createDocker();
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $command = new ExampleCommand('example', function (): void {
      // @phpstan-ignore-next-line
      $this->step('first', 'First', fn() => $this->drush('updatedb'), changes: 'the database');
      // @phpstan-ignore-next-line
      $this->step('second', 'Second', fn() => $this->drush('cache:rebuild'), changes: 'the caches');
    }, new Facts(Operation::Write), TRUE);

    // A second question would have no answer left, and stop the command.
    $this->promptyInput('y' . self::KEY_ENTER);
    $tester = $this->runCommand(['command' => 'example'], $command);
    $this->promptyTearDown();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(1, substr_count($tester->getDisplay(), 'Runs on'));
    $this->assertCount(2, $this->getDockerCalls());

    foreach ($this->getDockerCalls() as $call) {
      $this->assertContains('./vendor/bin/drush', $call);
      $this->assertNotContains('vendor/bin/vortex', $call);
    }
  }

  #[DataProvider('dataProviderRunOnHost')]
  public function testRunOnHost(string $name, array $options, array $shell, Facts $facts, string $expected): void {
    self::envSetMultiple(['VORTEX_EXAMPLE_PLACE' => 'here'] + $shell);

    $tester = $this->runCommand(['command' => $name] + $options, new ExampleCommand($name, $this->createChange(), $facts));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertSame('', $tester->getDisplay());
    $this->assertSame('[FAIL] ' . $expected, trim($tester->getErrorOutput()));
  }

  public static function dataProviderRunOnHost(): array {
    $image = new Facts(Operation::Pull, place: PlaceType::ImageDepot, copy: Mark::Sanitized);
    $origin = new Facts(Operation::Pull, place: PlaceType::Origin);
    $message = "Database images need Docker, which is not available here. To run it on the host:\n\n  vendor/bin/vortex ";
    $sanitize = 'Sanitizing a database from an origin needs Docker. Use --raw to get the real data.';

    return [
      'image' => ['pull db', [], [], $image, $message . 'pull db'],
      'image with options' => ['pull db', ['--region' => 'a b', '--yes' => NULL], [], $image, $message . "pull db --region='a b' --yes"],
      'option with the name of the command' => ['pull db', ['--region' => 'pull db'], [], $image, $message . "pull db --region='pull db'"],
      'credentials stay hidden' => ['pull db', ['--region' => 'https://u:p@host'], [], $image, $message . "pull db --region='https://[redacted]@host'"],
      'secret stays hidden' => ['pull db', ['--pin' => '5678', '--yes' => NULL], [], $image, $message . 'pull db --pin=[redacted] --yes'],
      'quoted secret stays hidden' => ['pull db', ['--pin' => ' 5678'], [], $image, $message . 'pull db --pin=[redacted]'],
      'sanitizing' => ['pull db', [], [], $origin, $sanitize . " To run it on the host:\n\n  vendor/bin/vortex pull db"],
      'sanitizing on hosting, which has no host' => ['pull db', [], ['AH_SITE_ENVIRONMENT' => 'dev'], $origin, $sanitize],
    ];
  }

  public function testRunOnHostHidesSecretsOfParts(): void {
    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');

    $command = new class('pull db', $this->createChange(), new Facts(Operation::Pull, place: PlaceType::ImageDepot, copy: Mark::Sanitized)) extends ExampleCommand {

      public function getAllSettings(): array {
        $part = new class() {

          #[Setting('VORTEX_EXAMPLE_PART_KEY', 'Key of the part', option: 'part-key', secret: TRUE)]
          protected string $key = '';

        };

        return [...parent::getAllSettings(), new Settings($part)];
      }

    };

    $tester = $this->runCommand(['command' => 'pull db', '--part-key' => '5678'], $command);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('vendor/bin/vortex pull db --part-key=[redacted]', $tester->getErrorOutput());
    $this->assertStringNotContainsString('5678', $tester->getErrorOutput());
  }

  /**
   * Creates a Drush that prints its arguments and environment.
   *
   * @param int $exit_code
   *   The exit code.
   */
  protected function createDrush(int $exit_code = 0): void {
    mkdir('vendor/bin', 0755, TRUE);
    file_put_contents('vendor/bin/drush', sprintf("#!/bin/sh\necho \"args:\"\nprintf '<%%s>' \"\$@\"\necho\necho \"site: \$DRUPAL_EXAMPLE\"\necho \"database: \$DATABASE_HOST\"\nexit %d\n", $exit_code));
    chmod('vendor/bin/drush', 0755);
  }

}
