<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\VortexTooling\Application;
use DrevOps\VortexTooling\Command\DrushCommand;
use DrevOps\VortexTooling\Command\ExecCommand;
use DrevOps\VortexTooling\Command\RemoteCommand;
use DrevOps\VortexTooling\Command\RunRequestCommand;
use DrevOps\VortexTooling\Command\SshTrait;
use DrevOps\VortexTooling\Command\VortexCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests running a command in another environment.
 *
 * The stand-in for the SSH client runs the real application in the directory
 * 'remote', with the variables in 'remote.json' and nothing else.
 */
#[CoversClass(Application::class)]
#[CoversClass(DrushCommand::class)]
#[CoversClass(ExecCommand::class)]
#[CoversClass(RemoteCommand::class)]
#[CoversClass(RunRequestCommand::class)]
#[CoversClass(VortexCommand::class)]
#[CoversTrait(SshTrait::class)]
#[Group('cli')]
class RemoteCommandTest extends EnvironmentsTestCase {

  use PromptyTestTrait;

  const RAW = 'db.prod.raw.20261225-091500.sql';

  const PROD = ['LAGOON_KUBERNETES' => 'lagoon', 'LAGOON_ENVIRONMENT_TYPE' => 'production', 'LAGOON_GIT_BRANCH' => 'main', 'VORTEX_DB_DIR' => './.data', 'VORTEX_TEST_WHERE' => 'there'];

  const DEV = ['LAGOON_ENVIRONMENT_TYPE' => 'development', 'LAGOON_GIT_BRANCH' => 'develop'] + self::PROD;

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('LAGOON_');
    self::envSet('COLUMNS', '1000');

    $this->createLagoonProject(['main' => 'production', 'develop' => 'development', 'release/1' => 'development', 'hotfix/2' => 'development']);

    mkdir('remote/.data', 0755, TRUE);
    mkdir('remote/vendor/bin', 0755, TRUE);
    mkdir('remote/web/sites/default/includes', 0755, TRUE);
    mkdir('remote/scripts/vortex/import-db', 0755, TRUE);
    copy('web/sites/default/includes/settings.environment.php', 'remote/web/sites/default/includes/settings.environment.php');
    file_put_contents('remote/.data/' . self::RAW, "CREATE TABLE users (id INT);\n");
    file_put_contents('remote/scripts/vortex/import-db/load-db.sh', 'echo "$VORTEX_STEP_FILE" > loaded.txt');
    $this->setRemote(self::PROD);

    $this->createProgram('remote/vendor/bin/drush', <<<'PHP'
    $arguments = array_slice($argv, 2);
    $answers = file_exists("answers.json") ? json_decode(file_get_contents("answers.json"), TRUE) : [];
    if (isset($answers[$arguments[0]])) {
      echo $answers[$arguments[0]];
    }
    elseif (str_starts_with($arguments[1] ?? "", "SELECT HEX")) {
      echo strtoupper(bin2hex("db.prod.raw.20261225-091500.sql")) . "\n";
    }
    elseif ($arguments[0] === "sql:dump") {
      echo "INSERT INTO users VALUES (1);\n";
    }
    else {
      echo "Drush " . json_encode($arguments) . "\n";
    }
    exit($arguments[0] === "broken" ? 5 : 0);
    PHP);

    $this->createProgram('bin/ssh-keygen', 'echo file_exists("unknown-host.txt") && file_get_contents("unknown-host.txt") === $argv[2] ? "" : "found\n";');

    $this->createProgram('bin/ssh', sprintf(<<<'PHP'
    if ($argv[1] === "-Q") {
      echo "curve25519-sha256\nmlkem768x25519-sha256\n";
      exit(0);
    }
    $calls = file_exists("ssh.log") ? count(file("ssh.log")) : 0;
    $request = stream_get_contents(STDIN);
    file_put_contents("ssh.log", json_encode(["arguments" => array_slice($argv, 1), "request" => json_decode($request, TRUE)]) . "\n", FILE_APPEND);
    if (file_exists("ssh-error.txt")) {
      fwrite(STDERR, file_get_contents("ssh-error.txt"));
      exit(255);
    }
    if ($calls === 1 && file_exists("between.php")) {
      require "between.php";
    }
    echo "Welcome to the environment\n";
    $process = proc_open([PHP_BINARY, %s, "run", "request"], [["pipe", "r"], STDOUT, STDERR], $pipes, "remote", json_decode(file_get_contents("remote.json"), TRUE));
    fwrite($pipes[0], $request);
    exit(proc_close($process));
    PHP, var_export(dirname(__DIR__, 3) . '/src/vortex', TRUE)));
  }

  protected function tearDown(): void {
    $this->promptyTearDown();

    parent::tearDown();
  }

  public function testRead(): void {
    self::envSet('VORTEX_TEST_WHERE', 'here');

    $tester = $this->runRemote('show variables', 'prod');

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/VORTEX_TEST_WHERE +shell +there/', $tester->getDisplay());
    $this->assertStringNotContainsString('vortex-report', $tester->getDisplay());

    [$ask, $run] = $this->getSshCalls();
    $this->assertSame(['-p', '32222', 'mysite-main@ssh.lagoon.amazeeio.cloud', 'cd /app && ./vendor/bin/vortex run request'], array_slice($ask['arguments'], -4));
    $this->assertContains('KexAlgorithms=mlkem768x25519-sha256', $ask['arguments']);
    $this->assertNull($ask['request']['approved']);
    $this->assertSame(['command' => 'vendor/bin/vortex @prod show variables', 'copy' => '', 'environment' => 'main (production)', 'level' => 'none'], $run['request']['approved']);
  }

  public function testAcquia(): void {
    file_put_contents('.env', self::ACQUIA);
    $this->createFakeCli('bin/acli', [['uuid' => self::APPLICATION, 'name' => 'My site', 'hosting' => ['id' => 'prod:mysite']]], [
      ['id' => 'id-prod', 'name' => 'prod', 'vcs' => ['path' => 'tags/1.0'], 'ssh_url' => 'mysite.prod@mysite.ssh.prod.acquia-sites.com'],
    ]);
    $this->setRemote(['AH_SITE_ENVIRONMENT' => 'prod']);

    $tester = $this->runRemote('show variables', 'prod');

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['mysite.prod@mysite.ssh.prod.acquia-sites.com', 'cd /var/www/html/mysite.prod && ./vendor/bin/vortex run request'], array_slice($this->getSshCalls()[0]['arguments'], -2));
    $this->assertNotContains('-p', $this->getSshCalls()[0]['arguments']);
  }

  #[DataProvider('dataProviderExecute')]
  public function testExecute(array $arguments, int $expected_code, array $expected): void {
    $_SERVER['argv'] = ['vortex', '--no-ansi', ...$arguments];
    $this->setRemote(self::DEV);

    $application = new Application();
    $application->setAutoExit(FALSE);
    $output = new BufferedOutput();

    $code = $application->run(output: $output);
    $text = $output->fetch();

    $this->assertSame($expected_code, $code, $text);

    foreach ($expected as $line) {
      $this->assertStringContainsString($line, $text);
    }
  }

  public static function dataProviderExecute(): array {
    return [
      'Drush' => [['-y', '@dev', 'drush', 'status', '--fields=a b', "it's; exit 9"], 0, ['Drush ["status","--fields=a b","it\'s; exit 9"]', '[ OK ] run-drush']],
      'Drush, with its own separator' => [['@dev', 'drush', '--', 'status', '-v'], 0, ['Drush ["status","-v"]']],
      'failed Drush' => [['@dev', 'drush', 'broken'], 1, ['Drush command "broken" failed with exit code 5.', 'The command failed in "develop" with exit code 1.']],
      'program' => [['@dev', 'exec', 'php', '-r', 'echo getenv("VORTEX_TEST_WHERE") . PHP_EOL;'], 0, ["there\n", '[ OK ] run-program']],
      'program with several lines' => [['-y', '@dev', 'exec', 'php', '-r', "echo 'a';\necho 'b' . PHP_EOL;"], 0, ["ab\n", '[ OK ] run-program']],
      'help' => [['@dev', 'show', 'variables', '--help'], 0, ['show variables [options]']],
      'failed program' => [['@dev', 'exec', 'php', '-r', 'exit(3);'], 1, ['The program "php" failed with exit code 3.']],
      'dry run' => [['--dry-run', '@dev', 'drush', 'status'], 0, ['Runs on develop: the Development environment (dev), branch develop', 'The approval level is "confirm".']],
      'not a command of the project' => [['@dev', 'list'], 1, ['"list" cannot run in another environment.']],
      'no command' => [['@dev'], 1, ['"list" cannot run in another environment.']],
      'command that writes the project' => [['@dev', 'check', 'local'], 1, ['This command cannot run at another environment.']],
      'no name' => [['@', 'show', 'variables'], 1, ['The command "@" does not exist.']],
    ];
  }

  public function testCheckSetup(): void {
    self::envSet('VORTEX_DB_DEPOT_S3_KEY', 'SECRET');
    $this->setRemote(['VORTEX_DB_PULL_FROM' => 'depot', 'VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT_S3_BUCKET' => 'dumps', 'VORTEX_DB_DEPOT_S3_REGION' => 'ap-southeast-2', 'VORTEX_DB_DEPOT_S3_SECRET' => 'SECRET'] + self::DEV);

    $tester = $this->runRemote('check setup', 'dev');
    $output = $tester->getDisplay() . $tester->getErrorOutput();

    $this->assertSame(1, $tester->getStatusCode(), $output);
    $this->assertStringContainsString('Environment: develop', $output);
    $this->assertStringContainsString('✗ read depot (s3): VORTEX_DB_DEPOT_S3_KEY is required, but it is not set.', $output);
  }

  public function testWarningOfEnvironment(): void {
    $this->createProvisionedSite();
    $this->setRemote(['VORTEX_ENVIRONMENT_PROD' => 'live'] + self::PROD);

    $tester = $this->runRemote('provision', 'prod', ['--keep-db' => NULL, '--dry-run' => NULL]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(1, substr_count($tester->getDisplay(), 'Warning (production-unclear)'), $tester->getDisplay());
  }

  public function testEnvironmentIsForOneRun(): void {
    $_SERVER['argv'] = ['vortex', '@dev', 'show', 'variables'];
    $this->setRemote(self::DEV);

    $application = new Application();
    $application->setAutoExit(FALSE);

    $this->assertSame(0, $application->run(output: new BufferedOutput()));
    $this->assertSame(0, $application->run(new ArrayInput(['command' => 'show variables']), new BufferedOutput()));
    $this->assertCount(2, $this->getSshCalls());
  }

  public function testCommandWithControlCharacters(): void {
    $this->setRemote(self::DEV);

    $tester = $this->runRemote('drush', 'dev', ['arguments' => ["a\e[2Jb"], '--dry-run' => NULL], TRUE);

    $this->assertStringContainsString("drush 'a [2Jb'", $tester->getDisplay());
  }

  #[DataProvider('dataProviderExport')]
  public function testExport(array $arguments): void {
    $this->setRemote(self::DEV);
    // A new copy gets another name in the second connection.
    file_put_contents('between.php', '<?php sleep(1);');

    $tester = $this->runRemote('export db', 'dev', $arguments + ['--yes' => NULL, '--correction-delay' => '0']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertMatchesRegularExpression('#To restore it: vendor/bin/vortex @dev import db dump \S+\.sql#', $tester->getDisplay());
  }

  public static function dataProviderExport(): array {
    return [
      'new name' => [['--raw' => NULL]],
      'named file' => [['form' => 'dump', 'target' => './before.sql', '--raw' => NULL]],
    ];
  }

  public function testExportCorrected(): void {
    $this->setRemote(['VORTEX_DB_STORAGE' => 'image'] + self::DEV);

    $tester = $this->runRemote('export db', 'dev', ['--dry-run' => NULL]);

    $this->assertStringContainsString('vendor/bin/vortex @dev export db', $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertStringNotContainsString('vendor/bin/vortex export db', $tester->getDisplay() . $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderProvision')]
  public function testProvision(array $arguments, string $between, int $expected_code, string $expected): void {
    $this->createProvisionedSite();
    file_put_contents('between.php', "<?php\n" . $between);

    $tester = $this->runRemote('provision', 'dev', $arguments + ['--yes' => NULL]);
    $output = $tester->getErrorOutput() . $tester->getDisplay();

    $this->assertSame($expected_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsString($expected, $output);
    $this->assertMatchesRegularExpression('/Database +kept +\n/', $output);
    $this->assertSame($expected_code === 0, str_contains($output, '[ OK ] run-deploy-hooks'));
    $this->assertFileExists('remote/.logs/provision.log');
  }

  public static function dataProviderProvision(): array {
    $replace = 'file_put_contents("remote.json", json_encode(["VORTEX_PROVISION_OVERRIDE_DB" => "1"] + json_decode(file_get_contents("remote.json"), TRUE)));';
    $no_log = 'if (file_exists("remote/.logs/provision.log")) { exit(9); }';

    return [
      'kept database' => [['--keep-db' => NULL], '', 0, 'vendor/bin/vortex @dev provision --keep-db'],
      'log, only of the approved run' => [['--keep-db' => NULL], $no_log, 0, '[ OK ] update-db'],
      'database that would be replaced now' => [[], $replace, 1, sprintf('copy: approved "kept", but it is "loaded from ./.data/%s" now', self::RAW)],
    ];
  }

  #[DataProvider('dataProviderPushOfOtherData')]
  public function testPushOfOtherData(string $between, string $expected): void {
    $depots = PushDbCommandTest::S3 + PushDbCommandTest::S3_SECOND;
    $this->setRemote($depots + self::DEV);
    file_put_contents('remote/.data/db.origin.raw.20261225-091500.sql', PushDbCommandTest::DUMP);
    file_put_contents('between.php', "<?php\n" . $between);

    $tester = $this->runRemote('push db', 'dev', ['--raw' => NULL, '--yes' => NULL]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString(sprintf('approved "./.data/db.origin.raw.20261225-091500.sql to depot (s3), depot2 (s3)", but it is "%s" now', $expected), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertCount(2, $this->getSshCalls());
  }

  public static function dataProviderPushOfOtherData(): array {
    return [
      'newer copy' => [
        'copy("remote/.data/db.origin.raw.20261225-091500.sql", "remote/.data/db.origin.raw.20261226-091500.sql");',
        './.data/db.origin.raw.20261226-091500.sql to depot (s3), depot2 (s3)',
      ],
      'other depots' => [
        'file_put_contents("remote.json", json_encode(["VORTEX_DB_DEPOT2_S3_KEY" => ""] + json_decode(file_get_contents("remote.json"), TRUE)));',
        './.data/db.origin.raw.20261225-091500.sql to depot (s3)',
      ],
    ];
  }

  #[DataProvider('dataProviderHiddenArguments')]
  public function testHiddenArguments(string $where, bool $has_terminal, bool $has_terminal_output, string $expected, bool $is_hidden): void {
    $this->setRemote(self::DEV);

    $tester = $this->runRemote('drush', $where, ['arguments' => ['user:password', 'admin', 'example-password'], '--dry-run' => NULL], $has_terminal, $has_terminal_output);
    $output = $tester->getDisplay() . $tester->getErrorOutput();

    $this->assertStringContainsString($expected, $output);
    $this->assertSame($is_hidden, !str_contains($output, 'example-password'));
  }

  public static function dataProviderHiddenArguments(): array {
    return [
      'log' => ['dev', FALSE, FALSE, "vendor/bin/vortex @dev drush 'user:password' [arguments hidden]", TRUE],
      'log, several environments' => ['stage', FALSE, FALSE, "vendor/bin/vortex @release/1 drush 'user:password' [arguments hidden]", TRUE],
      'redirected output' => ['dev', TRUE, FALSE, "vendor/bin/vortex @dev drush 'user:password' [arguments hidden]", TRUE],
      'terminal' => ['dev', TRUE, TRUE, 'example-password', FALSE],
    ];
  }

  public function testErrorOutputBeforeApproval(): void {
    file_put_contents('ssh-error.txt', "First\e[2J\nSecond\r\n");

    $tester = $this->runRemote('show variables', 'prod');

    $this->assertStringContainsString("First [2J\nSecond \n", $tester->getDisplay());
  }

  public function testScriptsOfWholeCommand(): void {
    file_put_contents('remote/scripts/vortex/import-db/before.sh', 'true');

    $tester = $this->runRemote('import db', 'prod', ['form' => self::RAW, '--dry-run' => NULL]);

    $this->assertMatchesRegularExpression('#Scripts +before it scripts/vortex/import-db/before\.sh#', $tester->getDisplay());
  }

  public function testExecuteNeedsAnswer(): void {
    $this->setRemote(self::DEV);
    $this->promptyInput('n' . self::KEY_ENTER);

    $tester = $this->runRemote('drush', 'dev', ['arguments' => ['cr']], TRUE);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Cancelled. Nothing was changed.', $tester->getErrorOutput());
    $this->assertCount(1, $this->getSshCalls());
  }

  #[DataProvider('dataProviderStrictRefused')]
  public function testStrictRefused(array $options, bool $has_terminal, string $variable): void {
    // The environment's own approval does not count either.
    $this->setRemote(['VORTEX_YES' => '1'] + self::PROD);
    self::envSet('VORTEX_YES', $variable);

    $tester = $this->runRemote('import db', 'prod', ['form' => self::RAW] + $options, $has_terminal);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('A person has to approve this by typing "prod" in a terminal, and without --yes.', $tester->getErrorOutput());
    $this->assertMatchesRegularExpression("/Runs on +main: the Production environment.*\n.*Copy +\.\/\.data\/" . preg_quote(self::RAW, '/') . "/", $tester->getDisplay());
    $this->assertStringContainsString("REPLACES PRODUCTION'S DATABASE", $tester->getDisplay());
    $this->assertCount(1, $this->getSshCalls());
    $this->assertFileDoesNotExist('remote/loaded.txt');
  }

  public static function dataProviderStrictRefused(): array {
    return [
      'with --yes' => [['--yes' => NULL], TRUE, ''],
      'with VORTEX_YES' => [[], TRUE, '1'],
      'without a terminal' => [[], FALSE, ''],
    ];
  }

  public function testStrictTyped(): void {
    $this->promptyInput('prod' . self::KEY_ENTER);

    $tester = $this->runRemote('import db', 'prod', ['form' => self::RAW], TRUE);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringContainsString('replaced by scripts/vortex/import-db/load-db.sh', $tester->getDisplay());
    $this->assertSame('./.data/' . self::RAW . "\n", file_get_contents('remote/loaded.txt'));
    $this->assertSame('strict', $this->getSshCalls()[1]['request']['approved']['level'] ?? '');
  }

  #[DataProvider('dataProviderChanged')]
  public function testChanged(array $remote, array $arguments, string $between, string $expected): void {
    $this->setRemote($remote);
    file_put_contents('between.php', "<?php\n" . $between);

    $tester = $this->runRemote('import db', $remote['LAGOON_GIT_BRANCH'], $arguments + ['--yes' => NULL]);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertCount(2, $this->getSshCalls());
    $this->assertFileDoesNotExist('remote/loaded.txt');
  }

  public static function dataProviderChanged(): array {
    $set = static fn(array $variables): string => sprintf('file_put_contents("remote.json", %s);', var_export(json_encode($variables + self::DEV), TRUE));

    return [
      'copy' => [self::DEV, ['form' => 'client.sql'], $set(['VORTEX_DB_DIR' => './other']), 'copy: approved "./.data/client.sql", but it is "./other/client.sql" now'],
      'environment' => [self::DEV, ['form' => 'client.sql'], $set(['LAGOON_GIT_BRANCH' => 'feature/a']), 'environment: approved "develop (development)", but it is "feature/a (preview)" now'],
      'level' => [self::DEV, ['form' => 'client.sql'], $set(['LAGOON_ENVIRONMENT_TYPE' => 'production']), 'level: approved "confirm", but it is "strict" now'],
      'copy that is gone' => [self::DEV, ['form' => 'client.sql'], 'unlink("remote/.data/client.sql");', './.data/client.sql does not exist.'],
    ];
  }

  #[DataProvider('dataProviderStops')]
  public function testStops(string $where, array $remote, string $command, array $arguments, string $expected): void {
    $this->setRemote($remote);

    $tester = $this->runRemote($command, $where, $arguments);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertStringNotContainsString('[TASK]', $tester->getDisplay());
  }

  public static function dataProviderStops(): array {
    return [
      'other role' => ['dev', ['LAGOON_ENVIRONMENT_TYPE' => 'production'] + self::DEV, 'show variables', [], 'From here, "develop" is a development environment, but the environment itself says that it is "develop" and of the type production. Nothing was changed.'],
      'own name for Production there' => ['dev', ['VORTEX_ENVIRONMENT_PROD' => 'develop'] + self::DEV, 'show variables', [], 'of the type production'],
      'other environment' => ['dev', ['LAGOON_GIT_BRANCH' => 'main'] + self::DEV, 'show variables', [], 'the environment itself says that it is "main"'],
      'refused there' => ['dev', self::DEV, 'import db', ['form' => 'missing.sql'], 'The environment "develop" refused the command: ./.data/missing.sql does not exist.'],
      'not on hosting' => ['dev', [], 'show variables', [], 'The environment "develop" did not say what the command would do: exit code 1.'],
      'no environment' => ['feature/b', self::DEV, 'show variables', [], 'No environment matches "feature/b". The hosting has:'],
      'several environments' => ['stage', self::DEV, 'import db', ['form' => 'a.sql'], "Run 1 of these commands instead: vendor/bin/vortex @release/1 import db 'a.sql' release/1: the Stage environment"],
    ];
  }

  public function testSeveralInTerminal(): void {
    $this->setRemote(['LAGOON_GIT_BRANCH' => 'hotfix/2'] + self::DEV);
    $this->promptyInput(self::KEY_DOWN . self::KEY_ENTER);

    $tester = $this->runRemote('show variables', 'stage', [], TRUE);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame('mysite-hotfix-2@ssh.lagoon.amazeeio.cloud', $this->getSshCalls()[0]['arguments'][array_key_last($this->getSshCalls()[0]['arguments']) - 1]);
  }

  #[DataProvider('dataProviderConnectionFailed')]
  public function testConnectionFailed(string $error, string $expected): void {
    file_put_contents('ssh-error.txt', $error);

    $tester = $this->runRemote('show variables', 'prod');

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($error, $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
  }

  public static function dataProviderConnectionFailed(): array {
    $failed = 'The SSH connection to "main" (mysite-main@ssh.lagoon.amazeeio.cloud) failed.';

    return [
      'no access' => ['Permission denied (publickey).', $failed],
      'classical server' => ['Unable to negotiate: no matching key exchange method found.', $failed . ' The server has no post-quantum key exchange. Set VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE=1 to accept a classical one.'],
    ];
  }

  #[DataProvider('dataProviderNotAtEnvironment')]
  public function testNotAtEnvironment(string $name): void {
    $tester = $this->runRemote($name, 'dev', ['--yes' => NULL]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('This command cannot run at another environment.', $tester->getErrorOutput());
    $this->assertCount(0, $this->getSshCalls());
  }

  public static function dataProviderNotAtEnvironment(): array {
    return [
      'local stack' => ['check local'],
      'CI check' => ['check worktree'],
      'sanitizer check' => ['check sanitizer'],
      'database client' => ['open dbui'],
      'names its own environment' => ['deploy'],
      'deletes the code' => ['reset'],
      'reads an event of CI' => ['remove environment'],
      'changes the code' => ['setup'],
      'prints the database password' => ['show info'],
    ];
  }

  public function testLogin(): void {
    $this->setRemote(self::DEV);

    $tester = $this->runRemote('login', 'dev');

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Drush ["user:login"]', $tester->getDisplay());
  }

  #[DataProvider('dataProviderUnknownHostBeforeLagoonCli')]
  public function testUnknownHostBeforeLagoonCli(string $host): void {
    file_put_contents('unknown-host.txt', $host);
    // The CLI would save the key of the host.
    $this->createProgram('bin/lagoon', 'touch("lagoon-ran.txt");');

    $tester = $this->runRemote('show variables', 'prod');

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString(sprintf('The SSH host key of %s is not in ~/.ssh/known_hosts.', $host), $tester->getErrorOutput());
    $this->assertFileDoesNotExist('lagoon-ran.txt');
    $this->assertCount(0, $this->getSshCalls());
  }

  public static function dataProviderUnknownHostBeforeLagoonCli(): array {
    return [
      'environments' => ['[ssh.lagoon.amazeeio.cloud]:32222'],
      'login' => ['token.amazeeio.cloud'],
    ];
  }

  public function testRequestIsRequired(): void {
    $tester = new CommandTester((new Application())->find('run request'));
    $tester->setInputs(['']);

    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage('The standard input has no request.');

    $tester->execute([]);
  }

  /**
   * Runs a command in an environment.
   *
   * @param string $name
   *   The command name.
   * @param string $where
   *   The word after '@'.
   * @param array<string, mixed> $arguments
   *   The arguments and options.
   * @param bool $has_terminal
   *   Whether a person can answer.
   * @param bool $has_terminal_output
   *   Whether the output goes to a terminal.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function runRemote(string $name, string $where, array $arguments = [], bool $has_terminal = FALSE, bool $has_terminal_output = TRUE): ApplicationTester {
    $target = (new Application())->find($name);
    $this->assertInstanceOf(VortexCommand::class, $target);

    $command = new class($target, $where, $has_terminal, $has_terminal_output) extends RemoteCommand {

      public function __construct(VortexCommand $target, string $where, protected bool $hasTerminal, protected bool $hasTerminalOutput) {
        parent::__construct($target, $where);
      }

      protected function hasTerminal(): bool {
        return $this->hasTerminal;
      }

      protected function hasTerminalOutput(): bool {
        return $this->hasTerminalOutput;
      }

    };

    return $this->runCommand(['command' => $name] + $arguments, $command);
  }

  /**
   * Creates a site in the environment that can be provisioned.
   */
  protected function createProvisionedSite(): void {
    $this->setRemote(['VORTEX_PROVISION_USE_MAINTENANCE_MODE' => '0', 'VORTEX_PROVISION_LOG' => '1'] + self::DEV);

    file_put_contents('remote/answers.json', json_encode([
      'status' => '{"bootstrap": "Successful"}',
      'php:eval' => '{"config_setting": "../config/default", "config_dir": "/app/config/default"}',
      'updatedb:status' => '',
      'pm:list' => '{"deploy_steps": {}}',
      'deploy:hook-status' => '[]',
      'sql:query' => '',
    ], JSON_THROW_ON_ERROR));
  }

  /**
   * Sets the variables of the environment.
   *
   * @param array<string, string> $variables
   *   The variables, keyed by name.
   */
  protected function setRemote(array $variables): void {
    foreach (['.data', 'other'] as $dir) {
      if (!is_dir('remote/' . $dir)) {
        mkdir('remote/' . $dir);
      }

      file_put_contents('remote/' . $dir . '/client.sql', "CREATE TABLE users (id INT);\n");
    }

    file_put_contents('remote.json', json_encode($variables + ['PATH' => self::$tmp . '/bin'], JSON_THROW_ON_ERROR));
  }

  /**
   * Gets the calls of the SSH client.
   *
   * @return list<array{arguments: list<string>, request: array{approved: array<string, string>|null}}>
   *   The calls, in order.
   */
  protected function getSshCalls(): array {
    $lines = file_exists('ssh.log') ? file('ssh.log', FILE_IGNORE_NEW_LINES) : [];

    // @phpstan-ignore return.type
    return array_map(static fn(string $line): mixed => json_decode($line, TRUE, flags: JSON_THROW_ON_ERROR), $lines ?: []);
  }

  /**
   * Creates a PHP program.
   *
   * @param string $path
   *   The path.
   * @param string $code
   *   The code.
   */
  protected function createProgram(string $path, string $code): void {
    file_put_contents($path, sprintf("#!%s\n<?php\n%s\n", PHP_BINARY, $code));
    chmod($path, 0755);
  }

}
