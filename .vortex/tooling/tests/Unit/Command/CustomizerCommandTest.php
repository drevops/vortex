<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\VortexTooling\Command\CustomizerCommand;
use DrevOps\VortexTooling\Command\SetupCommand;
use DrevOps\VortexTooling\Command\UpgradeCommand;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\Command\ExampleCommand;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Tests the commands that run the customizer, with a stub in its place.
 *
 * The stub appends its arguments to 'runs.txt' and exits with the code in
 * 'exit-code.txt'.
 */
#[CoversClass(CustomizerCommand::class)]
#[CoversClass(SetupCommand::class)]
#[CoversClass(UpgradeCommand::class)]
#[CoversClass(VortexCommand::class)]
#[Group('cli')]
class CustomizerCommandTest extends CommandTestCase {

  use PromptyTestTrait;

  /**
   * Code of the stub.
   */
  const STUB = <<<'PHP'
<?php
file_put_contents('runs.txt', implode(' ', array_slice($argv, 1)) . "\n", FILE_APPEND);
echo '{"stub": true}';
exit(is_file('exit-code.txt') ? (int) file_get_contents('exit-code.txt') : 0);
PHP;

  /**
   * The HTTP client of the commands.
   */
  protected RecordingHttpClient $http;

  protected function setUp(): void {
    parent::setUp();

    // Long error messages stay on 1 line.
    self::envSet('COLUMNS', '1000');
    $this->http = new RecordingHttpClient();
    $this->writeStub('bin/git', "#!/bin/sh\necho \"git \$*\" >> git.txt\n");
    chmod('bin/git', 0755);
  }

  #[DataProvider('dataProviderArguments')]
  public function testArguments(string $command, array $options, bool $has_terminal, ?string $keys, array $expected): void {
    $this->useLocalStub();

    if ($keys !== NULL) {
      $this->promptyInput($keys);
    }

    $tester = $this->runCommand(['command' => $command] + $options, $this->createCommand($command, $has_terminal));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame($expected, $this->getRuns());
    $this->assertSame([], $this->http->requests);
    $this->assertFileExists('stub.phar', 'A local customizer is kept.');
  }

  public static function dataProviderArguments(): array {
    $prompts = ['--prompts' => '{"name":"Star Wars"}'];

    return [
      'setup without a terminal' => ['setup', [], FALSE, NULL, ['configure --destination=[dir] --no-interaction --yes']],
      'setup with answers, without a terminal' => ['setup', $prompts, FALSE, NULL, ['configure --prompts={"name":"Star Wars"} --destination=[dir] --no-interaction --yes']],
      'setup in a terminal' => ['setup', [], TRUE, NULL, ['terminal configure --destination=[dir]']],
      'setup in a terminal, approved' => ['setup', ['--yes' => TRUE], TRUE, NULL, ['terminal configure --destination=[dir] --yes']],
      'setup with answers in a terminal' => [
        'setup',
        $prompts,
        TRUE,
        'y' . "\n",
        ['configure --prompts={"name":"Star Wars"} --destination=[dir] --no-interaction --dry-run', 'configure --prompts={"name":"Star Wars"} --destination=[dir] --no-interaction --yes'],
      ],
      'setup with answers in a terminal, approved' => ['setup', $prompts + ['--yes' => TRUE], TRUE, NULL, ['configure --prompts={"name":"Star Wars"} --destination=[dir] --no-interaction --yes']],
      'setup, dry run' => ['setup', ['--dry-run' => TRUE], FALSE, NULL, ['configure --destination=[dir] --no-interaction --dry-run']],
      'setup in a terminal, dry run' => ['setup', ['--dry-run' => TRUE], TRUE, NULL, ['terminal configure --destination=[dir] --dry-run']],
      'upgrade' => ['upgrade', [], FALSE, NULL, ['update --destination=[dir] --no-interaction --yes --no-cleanup']],
      'upgrade to a version' => ['upgrade', ['--to' => '2.1.0'], FALSE, NULL, ['update --to=2.1.0 --destination=[dir] --no-interaction --yes --no-cleanup']],
      'upgrade, every option' => [
        'upgrade',
        ['--uri' => '/repo#main', '--config' => '{}', '--allow-unverified-template' => TRUE],
        FALSE,
        NULL,
        ['update --config={} --uri=/repo#main --destination=[dir] --no-interaction --yes --no-cleanup --allow-unverified-template'],
      ],
      'upgrade, dry run' => ['upgrade', ['--dry-run' => TRUE], FALSE, NULL, ['update --destination=[dir] --no-interaction --dry-run --no-cleanup']],
    ];
  }

  #[DataProvider('dataProviderQueries')]
  public function testQueries(string $command, array $options, string $expected): void {
    $this->useLocalStub();
    $this->writeStub('scripts/vortex/' . $command . '/before.php', '<?php echo "script";');

    $tester = $this->runCommand(['command' => $command] + $options, $this->createCommand($command, TRUE));

    $this->assertSame('{"stub": true}', $tester->getDisplay(), 'The output is only the data.');
    $this->assertSame([$expected], $this->getRuns());
  }

  public static function dataProviderQueries(): array {
    return [
      'schema' => ['setup', ['--schema' => TRUE], 'configure --schema'],
      'validate' => ['setup', ['--validate' => TRUE, '--prompts' => '{}'], 'configure --prompts={} --validate'],
      'agent help' => ['upgrade', ['--agent-help' => TRUE], 'update --agent-help --no-cleanup'],
    ];
  }

  public function testWarningIsNotInTheData(): void {
    $this->http->responses = [new HttpResponse(200, self::STUB), new HttpResponse(404)];

    $tester = $this->runCommand(['command' => 'setup', '--schema' => TRUE, '--allow-unverified-customizer' => TRUE], $this->createCommand('setup'));

    $this->assertSame('{"stub": true}', $tester->getDisplay());
    $this->assertStringContainsString('It runs because the check is turned off.', $tester->getErrorOutput());
  }

  public function testQuestionsNeedTerminalOutput(): void {
    $this->useLocalStub();

    $tester = $this->runCommand(['command' => 'setup'], $this->createCommand('setup', TRUE, FALSE));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The questions cannot be shown, because the output is not a terminal.', $tester->getErrorOutput());
    $this->assertSame([], $this->getRuns());
  }

  public function testDeclined(): void {
    $this->useLocalStub();
    $this->promptyInput('n' . "\n");

    $tester = $this->runCommand(['command' => 'setup', '--prompts' => '{}'], $this->createCommand('setup', TRUE));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Cancelled. Nothing was changed.', $tester->getErrorOutput());
    $this->assertSame(['configure --prompts={} --destination=[dir] --no-interaction --dry-run'], $this->getRuns());
  }

  public function testScriptsWaitForApproval(): void {
    $this->useLocalStub();
    $this->writeStub('scripts/vortex/setup/before.php', '<?php touch("before.txt");');
    $this->promptyInput('n' . "\n");

    $tester = $this->runCommand(['command' => 'setup'], $this->createCommand('setup', TRUE));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertFileDoesNotExist('before.txt');
    $this->assertSame([], $this->getRuns());
  }

  #[DataProvider('dataProviderFailures')]
  public function testFailures(int $exit_code, string $expected): void {
    $this->useLocalStub();
    file_put_contents('exit-code.txt', (string) $exit_code);

    $tester = $this->runCommand(['command' => 'upgrade'], $this->createCommand('upgrade'));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
  }

  public static function dataProviderFailures(): array {
    return [
      'cancelled' => [10, 'Cancelled. Nothing was changed.'],
      'failed' => [3, 'The customizer failed with exit code 3.'],
    ];
  }

  public function testMissingLocalCustomizer(): void {
    self::envSet('VORTEX_CUSTOMIZER_PATH', 'missing.phar');

    $tester = $this->runCommand(['command' => 'setup'], $this->createCommand('setup'));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The customizer missing.phar does not exist. Check VORTEX_CUSTOMIZER_PATH.', $tester->getErrorOutput());
  }

  /**
   * Tests the download and its check.
   *
   * @param list<\DrevOps\VortexTooling\HttpResponse> $responses
   *   The responses, in the order of the requests.
   * @param array<string, bool> $options
   *   The options of the command.
   * @param string $env
   *   The content of '.env'.
   * @param bool $is_run
   *   Whether the customizer runs.
   * @param string $expected
   *   Text in the output.
   */
  #[DataProvider('dataProviderDownload')]
  public function testDownload(array $responses, array $options, string $env, bool $is_run, string $expected): void {
    $this->http->responses = $responses;
    file_put_contents('.env', $env);

    $tester = $this->runCommand(['command' => 'setup'] + $options, $this->createCommand('setup'));

    $this->assertSame($is_run ? 0 : 1, $tester->getStatusCode(), $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertCount($is_run ? 1 : 0, $this->getRuns());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame([], glob('vendor/*'), 'The downloaded files are removed.');
  }

  public static function dataProviderDownload(): array {
    $customizer = new HttpResponse(200, self::STUB);
    $hash = hash('sha256', self::STUB);
    $valid = new HttpResponse(200, str_repeat('0', 64) . "  other.phar\n" . $hash . "  customizer.phar\n");
    $different = new HttpResponse(200, str_repeat('0', 64) . "  customizer.phar\n");
    $allow = ['--allow-unverified-customizer' => TRUE];

    return [
      'verified' => [[$customizer, $valid], [], '', TRUE, '[ OK ] customize'],
      'verified, dry run' => [[$customizer, $valid], ['--dry-run' => TRUE], '', TRUE, 'Dry run: nothing was changed.'],
      'verified, binary mode and uppercase' => [[$customizer, new HttpResponse(200, strtoupper($hash) . ' *customizer.phar')], [], '', TRUE, '[ OK ] customize'],
      'customizer is missing' => [[new HttpResponse(404)], [], '', FALSE, 'The customizer could not be downloaded from https://www.vortextemplate.com/v2/install: 404.'],
      'credentials in the URL' => [[new HttpResponse(404)], [], 'VORTEX_CUSTOMIZER_URL=https://me:pass@example.com/a', FALSE, 'downloaded from https://[redacted]@example.com/a: 404.'],
      'different checksum' => [[$customizer, $different], [], '', FALSE, 'The customizer is not the published one'],
      'no checksums' => [[$customizer, new HttpResponse(404)], [], '', FALSE, 'SHA256SUMS gave no checksums: 404. It was removed and did not run.'],
      'no checksum of the customizer' => [[$customizer, new HttpResponse(200, $hash . '  my-customizer.phar')], [], '', FALSE, 'SHA256SUMS has no checksum of customizer.phar.'],
      'different checksum, allowed' => [[$customizer, $different], $allow, '', TRUE, 'It runs because the check is turned off.'],
      'no checksums, allowed' => [[$customizer, new HttpResponse(404)], $allow, '', TRUE, 'It runs because the check is turned off.'],
      'allowed in the committed .env only' => [[$customizer, $different], [], 'VORTEX_CUSTOMIZER_ALLOW_UNVERIFIED=1', FALSE, 'The customizer is not the published one'],
    ];
  }

  public function testDownloadIsReused(): void {
    $this->http->responses = [new HttpResponse(200, self::STUB), new HttpResponse(200, hash('sha256', self::STUB) . '  customizer.phar')];
    $this->promptyInput('y' . "\n");

    $tester = $this->runCommand(['command' => 'setup', '--prompts' => '{}'], $this->createCommand('setup', TRUE));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertCount(2, $this->getRuns());
    $this->assertCount(2, $this->http->requests);
    $this->assertSame([], glob('vendor/*'));
  }

  public function testDirectoryCannotBeCreated(): void {
    touch('vendor');

    $tester = $this->runCommand(['command' => 'setup'], $this->createCommand('setup'));

    $this->assertStringContainsString('/vendor cannot be created.', $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
  }

  #[DataProvider('dataProviderAfterSetup')]
  public function testAfterSetup(array $options, ?string $keys, string $env, string $failing, int $expected_code, array $expected_runs, string $expected_output): void {
    $this->useLocalStub();
    file_put_contents('.env', $env);
    file_put_contents('.ahoy.yml', "commands:\n  fresh:\n    cmd: true\n");

    foreach (['vendor/bin/vortex' => 'vortex', 'bin/ahoy' => 'ahoy'] as $path => $name) {
      $this->writeStub($path, sprintf("#!/bin/sh\necho \"%s \$*\" >> runs.txt\n[ \"%s \$*\" != \"%s\" ]\n", $name, $name, $failing));
      chmod($path, 0755);
    }

    if ($keys !== NULL) {
      $this->promptyInput($keys);
    }

    $tester = $this->runCommand(['command' => 'setup'] + $options, $this->createCommand('setup', $keys !== NULL), new ExampleCommand('check setup'), new ExampleCommand('pull db'));

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected_runs, array_slice($this->getRuns(), 1));
    $this->assertStringContainsString($expected_output, $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderAfterSetup(): array {
    $later = 'To start the site later, run "vortex pull db" and "ahoy fresh".';
    $check = 'vortex check setup';
    $all = [$check, 'vortex pull db', 'ahoy fresh'];

    return [
      'without a terminal' => [[], NULL, '', '', 0, [$check], $later],
      '--fresh' => [['--fresh' => TRUE], NULL, '', '', 0, $all, '[ OK ] start-site'],
      '--fresh, site from a profile' => [['--fresh' => TRUE], NULL, 'VORTEX_PROVISION_TYPE=profile', '', 0, [$check, 'ahoy fresh'], '[ OK ] start-site'],
      'a person says yes' => [[], 'y' . "\n", '', '', 0, $all, '[ OK ] start-site'],
      'a person says no' => [[], 'n' . "\n", '', '', 0, [$check], $later],
      'something is left to set up' => [[], NULL, '', $check, 0, [$check], 'Some of the setup is left to do.'],
      'database cannot be pulled' => [['--fresh' => TRUE], NULL, '', 'vortex pull db', 1, [$check, 'vortex pull db'], '"./vendor/bin/vortex pull db" failed with exit code 1.'],
    ];
  }

  /**
   * Tests that only a new project that Composer installed gets an update.
   *
   * @param list<string> $files
   *   The files that exist before the setup.
   * @param array<string, string> $env
   *   The environment variables.
   * @param string|null $expected
   *   The arguments of Composer, or NULL if it does not run.
   */
  #[DataProvider('dataProviderUpdateDependencies')]
  public function testUpdateDependencies(array $files, array $env, ?string $expected): void {
    $this->useLocalStub();
    $this->writeStub('composer-stub.php', '<?php file_put_contents("runs.txt", "binary " . implode(" ", array_slice($argv, 1)) . "\n", FILE_APPEND);');
    $this->writeStub('bin/composer', "#!/bin/sh\necho \"path \$*\" >> runs.txt\n");
    chmod('bin/composer', 0755);

    foreach ($files as $file) {
      $this->writeStub($file, '');
    }

    foreach ($env + ['COMPOSER_BINARY' => '', 'COMPOSER_DEV_MODE' => ''] as $name => $value) {
      self::envSet($name, $value);
    }

    $tester = $this->runCommand(['command' => 'setup'], $this->createCommand('setup'));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame($expected === NULL ? [] : [$expected], array_slice($this->getRuns(), 1));
  }

  public static function dataProviderUpdateDependencies(): array {
    $template = 'README.dist.md';
    $installed = 'vendor/composer/installed.json';

    return [
      'new project' => [[$template, $installed], [], 'path update --no-interaction --no-progress'],
      'new project, from a Composer script' => [[$template, $installed], ['COMPOSER_BINARY' => 'composer-stub.php', 'COMPOSER_DEV_MODE' => '1'], 'binary update --no-interaction --no-progress'],
      'new project without development packages' => [[$template, $installed], ['COMPOSER_DEV_MODE' => '0'], 'path update --no-interaction --no-progress --no-dev'],
      'new project without packages' => [[$template], [], NULL],
      'existing project' => [[$installed], [], NULL],
    ];
  }

  public function testUpdateDependenciesFails(): void {
    $this->useLocalStub();
    $this->writeStub('README.dist.md', '');
    $this->writeStub('vendor/composer/installed.json', '');
    $this->writeStub('composer-stub.php', '<?php exit(2);');
    self::envSet('COMPOSER_BINARY', 'composer-stub.php');

    $tester = $this->runCommand(['command' => 'setup'], $this->createCommand('setup'));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('composer-stub.php update --no-interaction --no-progress" failed with exit code 2.', $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderCreateRepository')]
  public function testCreateRepository(array $options, bool $has_repository, bool $is_created): void {
    $this->useLocalStub();

    if ($has_repository) {
      mkdir('.git');
    }

    $tester = $this->runCommand(['command' => 'setup'] + $options, $this->createCommand('setup'));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame($is_created ? "git -c advice.defaultBranchName=false init\n" : NULL, is_file('git.txt') ? file_get_contents('git.txt') : NULL);
  }

  public static function dataProviderCreateRepository(): array {
    return [
      'no repository' => [[], FALSE, TRUE],
      'repository exists' => [[], TRUE, FALSE],
      'dry run' => [['--dry-run' => TRUE], FALSE, FALSE],
    ];
  }

  public function testFreshIsRefusedBeforeAnyChange(): void {
    $this->useLocalStub();

    $tester = $this->runCommand(['command' => 'setup', '--fresh' => TRUE], $this->createCommand('setup'));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('--fresh needs the command', $tester->getErrorOutput());
    $this->assertSame([], $this->getRuns());
  }

  /**
   * Creates a command that records what it runs in the terminal.
   */
  protected function createCommand(string $name, bool $has_terminal = FALSE, bool $has_terminal_output = TRUE): CustomizerCommand {
    if ($name === 'setup') {
      return new #[AsCommand('setup', 'Set up')] class($this->http, $has_terminal, $has_terminal_output) extends SetupCommand {

        use StubTerminalTrait;

      };
    }

    return new #[AsCommand('upgrade', 'Upgrade')] class($this->http, $has_terminal, $has_terminal_output) extends UpgradeCommand {

      use StubTerminalTrait;

    };
  }

  /**
   * Makes the commands run the stub without a download.
   */
  protected function useLocalStub(): void {
    $this->writeStub('stub.phar', self::STUB);
    self::envSet('VORTEX_CUSTOMIZER_PATH', 'stub.phar');
  }

  /**
   * Writes a file of the project.
   */
  protected function writeStub(string $path, string $content): void {
    if (!is_dir(dirname($path))) {
      mkdir(dirname($path), 0777, TRUE);
    }

    file_put_contents($path, $content);
  }

  /**
   * Gets what ran, with the project directory replaced.
   *
   * @return list<string>
   *   The command lines.
   */
  protected function getRuns(): array {
    $runs = is_file('runs.txt') ? (array) file('runs.txt', FILE_IGNORE_NEW_LINES) : [];

    return array_values(str_replace((string) getcwd(), '[dir]', array_filter($runs, is_string(...))));
  }

}
