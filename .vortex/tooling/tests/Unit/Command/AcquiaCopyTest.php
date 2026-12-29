<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\VortexTooling\Application;
use DrevOps\VortexTooling\Command\AcquiaCopyTrait;
use DrevOps\VortexTooling\Command\ProvisionCommand;
use DrevOps\VortexTooling\Command\PullFilesCommand;
use DrevOps\VortexTooling\Command\RemoteCommand;
use DrevOps\VortexTooling\Command\RemoveCopyNoteCommand;
use DrevOps\VortexTooling\Command\ServedCopyTrait;
use DrevOps\VortexTooling\Command\TakeCopyNoteCommand;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyNote;
use DrevOps\VortexTooling\HostingCli\AcquiaCli;
use DrevOps\VortexTooling\Tests\Fixtures\HostingCli\InstantAcquiaCli;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests a copy between 2 environments that Acquia itself makes.
 *
 * The stand-in for the SSH client runs the real application in the directory
 * 'remote'. The stand-in for the Acquia CLI records whether the note was there
 * when the copy was requested.
 */
#[CoversClass(CopyNote::class)]
#[CoversClass(ProvisionCommand::class)]
#[CoversClass(PullFilesCommand::class)]
#[CoversClass(RemoteCommand::class)]
#[CoversClass(RemoveCopyNoteCommand::class)]
#[CoversClass(TakeCopyNoteCommand::class)]
#[CoversTrait(AcquiaCopyTrait::class)]
#[CoversTrait(ServedCopyTrait::class)]
#[Group('cli')]
class AcquiaCopyTest extends EnvironmentsTestCase {

  use PromptyTestTrait;

  const COPIES = 'gfs/mysite.test/nobackup/copies';

  const DB_COPY = 'api:environments:database-copy id-test mysite id-prod';

  const FILES_COPY = 'api:environments:file-copy id-test --source=id-prod';

  const STAGE = ['AH_SITE_ENVIRONMENT' => 'test', 'AH_SITE_GROUP' => 'mysite', 'VORTEX_HOSTING' => 'acquia', 'VORTEX_DB_DIR' => './.data'];

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('AH_');
    self::envUnsetPrefix('LAGOON_');
    self::envUnset('DRUPAL_PRIVATE_FILES');
    self::envUnset('WEBROOT');
    self::envSet('COLUMNS', '1000');
    file_put_contents('.env', self::ACQUIA . "VORTEX_HOSTING_ACQUIA_DB_NAME=mysite\n");

    mkdir('remote/vendor/bin', 0755, TRUE);
    mkdir('remote/web/sites/default/includes', 0755, TRUE);
    mkdir('remote/web/sites/default/files', 0755, TRUE);
    copy('web/sites/default/includes/settings.environment.php', 'remote/web/sites/default/includes/settings.environment.php');
    file_put_contents('remote/web/sites/default/files/a.txt', 'a');
    $this->setRemote(self::STAGE);
    $this->createHook('post-db-copy', 'export VORTEX_PROVISION_COPIED_FROM="${4}"');
    $this->createHook('post-files-copy', './vendor/bin/vortex take copy-note files');

    $this->createProgram('remote/vendor/bin/drush', <<<'PHP'
    $answers = ["status" => '{"bootstrap": "Successful"}', "php:eval" => '{"config_setting": "../config/default", "config_dir": "/app/config/default"}'];
    echo $answers[$argv[2] ?? ""] ?? "";
    PHP);

    $this->createProgram('bin/ssh-keygen', 'echo "found\n";');

    // The application in the other directory runs in its own process.
    file_put_contents('storage.php', sprintf('<?php require_once %s; (new ReflectionProperty(%s, "acquiaStorage"))->setValue(NULL, %s);', var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', TRUE), var_export(Copy::class, TRUE), var_export(self::$tmp . '/gfs', TRUE)));

    $this->createProgram('bin/ssh', sprintf(<<<'PHP'
    if ($argv[1] === "-Q") {
      echo "mlkem768x25519-sha256\n";
      exit(0);
    }
    $arguments = explode(" ", explode("/vortex ", $argv[count($argv) - 1])[1]);
    $request = $arguments === ["run", "request"] ? stream_get_contents(STDIN) : "";
    file_put_contents("ssh.log", implode(" ", $arguments) . "\n", FILE_APPEND);
    if (file_exists("ssh.php")) {
      require "ssh.php";
    }
    $process = proc_open([PHP_BINARY, "-d", "auto_prepend_file=" . getcwd() . "/storage.php", %s, ...$arguments], [["pipe", "r"], STDOUT, STDERR], $pipes, "remote", json_decode(file_get_contents("remote.json"), TRUE));
    fwrite($pipes[0], $request);
    fclose($pipes[0]);
    exit(proc_close($process));
    PHP, var_export(dirname(__DIR__, 3) . '/src/vortex', TRUE)));

    $this->createProgram('bin/acli', sprintf(<<<'PHP'
    $arguments = array_slice($argv, 3);
    $is_copy = str_contains($arguments[0], "-copy");
    if (str_contains($arguments[0], "notifications") && file_exists("task-status") && file_get_contents("task-status") === "") {
      fwrite(STDERR, 'The Acquia task "task-1" cannot be read.');
      exit(3);
    }
    if ($is_copy) {
      $notes = glob(%s . "/*.copy-note.json");
      file_put_contents("copy.log", implode(" ", $arguments) . "\n" . ($notes === [] ? "" : file_get_contents($notes[0])), FILE_APPEND);
    }
    if ($is_copy && file_exists("acli-error.php")) {
      require "acli-error.php";
    }
    $names = ["prod" => "tags/1.0", "test" => "main", "ode1" => "feature/a", "ode2" => "feature/a"];
    echo json_encode(match (TRUE) {
      $is_copy => ["_links" => ["notification" => ["href" => "https://cloud.acquia.com/api/notifications/task-1"]]],
      str_contains($arguments[0], "notifications") => ["status" => file_exists("task-status") ? file_get_contents("task-status") : "completed"],
      str_contains($arguments[0], "applications:environment") => array_map(static fn(string $name, string $path): array => ["id" => "id-" . $name, "name" => $name, "vcs" => ["path" => $path], "ssh_url" => "mysite.$name@example.com"], array_keys($names), $names),
      default => [["uuid" => %s, "name" => "My site", "hosting" => ["id" => "prod:mysite"]]],
    });
    PHP, var_export(self::COPIES, TRUE), var_export(self::APPLICATION, TRUE)));
  }

  protected function tearDown(): void {
    $this->promptyTearDown();

    parent::tearDown();
  }

  #[DataProvider('dataProviderCopy')]
  public function testCopy(string $name, array $options, string $expected_command, string $expected_note, string $expected_mark, string $expected_data): void {
    $tester = $this->runRemote($name, 'stage', ['--from' => 'prod', '--yes' => TRUE] + $options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(['run request', 'run request'], $this->getLines('ssh.log'));

    [$command, $note] = $this->getLines('copy.log');
    $this->assertSame($expected_command, $command);
    $this->assertStringEqualsFile(self::COPIES . '/' . $expected_note, $note . "\n");
    $this->assertSame('0600', substr(sprintf('%o', fileperms(self::COPIES . '/' . $expected_note)), -4));
    $this->assertSame([], glob(self::COPIES . '/*.tmp'));

    $data = json_decode($note, TRUE);
    $this->assertIsArray($data);
    $this->assertSame(['mark' => $expected_mark, 'environment' => 'test'], array_slice($data, 0, 2));
    $this->assertEqualsWithDelta(time() + CopyNote::LIFETIME, $data['expires'], 60);

    $output = $tester->getDisplay();
    $this->assertMatchesRegularExpression('/From +prod: the Production environment/', $output);
    $this->assertMatchesRegularExpression('/Data +' . $expected_data . '/', $output);
    $this->assertStringContainsString('[ OK ] start-copy', $output);
    $this->assertStringContainsString('[ OK ] wait-for-copy', $output);
  }

  public static function dataProviderCopy(): array {
    $sanitized = 'real data at first, then sanitized by the hook there';

    return [
      'database' => ['provision', [], self::DB_COPY, 'db.copy-note.json', 'sanitized', $sanitized],
      'real database' => ['provision', ['--raw' => TRUE], self::DB_COPY, 'db.copy-note.json', 'raw', 'real data'],
      'files' => ['pull files', [], self::FILES_COPY, 'files.copy-note.json', 'sanitized', $sanitized],
      'real files' => ['pull files', ['--raw' => TRUE], self::FILES_COPY, 'files.copy-note.json', 'raw', 'real data'],
    ];
  }

  #[RequiresPhpExtension('pcntl')]
  #[DataProvider('dataProviderRequestFails')]
  public function testRequestFails(string $error, string $ssh, array $expected): void {
    file_put_contents('acli-error.php', "<?php\n" . $error);
    file_put_contents('ssh.php', "<?php\n" . $ssh);

    $tester = $this->runRemote('provision', 'stage', ['--from' => 'prod', '--yes' => TRUE]);
    $output = $tester->getErrorOutput() . $tester->getDisplay();

    $this->assertSame(1, $tester->getStatusCode(), $output);
    $this->assertSame(['run request', 'run request', 'remove copy-note db sanitized'], $this->getLines('ssh.log'));
    $this->assertStringNotContainsString('[ OK ] wait-for-copy', $output);
    $this->assertSame($ssh !== '', file_exists(self::COPIES . '/db.copy-note.json'));

    foreach ($expected as $text) {
      $this->assertStringContainsString($text, $output);
    }
  }

  public static function dataProviderRequestFails(): array {
    $refused = 'fwrite(STDERR, "The environment is in production mode."); exit(3);';

    return [
      'refused' => [$refused, '', ['The environment is in production mode.']],
      'no task' => ['echo "{}"; exit(0);', '', ['Acquia did not say which task']],
      'stopped by a signal' => ['posix_kill(posix_getppid(), SIGTERM); sleep(1);', '', ['The command was stopped by signal 15.']],
      'note cannot be removed' => [$refused, 'if ($arguments[0] === "remove") { exit(255); }', ['The environment is in production mode.', 'The note in "test" may still be there.']],
    ];
  }

  #[DataProvider('dataProviderTaskFails')]
  public function testTaskFails(string $status, string $expected, bool $is_note_kept): void {
    file_put_contents('task-status', $status);

    $tester = $this->runRemote('provision', 'stage', ['--from' => 'prod', '--yes' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame($is_note_kept, file_exists(self::COPIES . '/db.copy-note.json'));
  }

  public static function dataProviderTaskFails(): array {
    return [
      'failed' => ['failed', 'The Acquia task "task-1" failed.', FALSE],
      // The copy can still finish.
      'no answer' => ['', 'The Acquia task "task-1" cannot be read.', TRUE],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(string $name, string $where, array $options, array $remote, array $files, string $expected): void {
    $this->setRemote($remote + self::STAGE);

    foreach ($files as $path => $content) {
      file_put_contents($path, $content);
    }

    $tester = $this->runRemote($name, $where, $options + ['--from' => 'prod', '--yes' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput() . $tester->getDisplay()));
    $this->assertSame([], $this->getLines('copy.log'));
    $this->assertSame([], glob(self::COPIES . '/*'));
  }

  public static function dataProviderRefused(): array {
    $prod = ['AH_SITE_ENVIRONMENT' => 'prod'];

    return [
      'files on Production, --yes' => ['pull files', 'prod', ['--from' => 'stage'], $prod, [], 'A person has to approve this by typing "prod" in a terminal, and without --yes.'],
      'database on Production' => ['provision', 'prod', ['--from' => 'stage'], $prod, [], 'Production'],
      'to itself' => ['provision', 'stage', ['--from' => 'test'], [], [], '"test" cannot be copied to itself.'],
      'missing' => ['provision', 'stage', ['--from' => 'pr-9'], [], [], 'No environment matches "pr-9". The hosting has:'],
      'several' => ['provision', 'stage', ['--from' => 'feature/a'], [], [], 'Several environments match "feature/a". Run 1 of these commands instead:'],
      'no database name' => ['provision', 'stage', [], [], ['.env' => self::ACQUIA], 'VORTEX_HOSTING_ACQUIA_DB_NAME is required to copy a database on Acquia'],
      'exclude' => ['pull files', 'stage', ['--exclude' => 'css'], [], [], '--exclude cannot be used between Acquia environments, because Acquia copies every file.'],
      'hook that keeps the database' => ['provision', 'stage', [], [], ['remote/hooks/common/post-db-copy/1.sh' => './vendor/bin/vortex provision'], 'has no "post-db-copy" hook that contains "VORTEX_PROVISION_COPIED_FROM". Nothing was changed. To copy real data, add --raw.'],
      'hook is switched off' => ['provision', 'stage', [], ['VORTEX_PROVISION_ACQUIA_SKIP' => '1'], [], 'VORTEX_PROVISION_ACQUIA_SKIP is 1 in this environment.'],
      'files hook is switched off' => ['pull files', 'stage', [], ['VORTEX_PROVISION_ACQUIA_SKIP' => '1'], [], 'VORTEX_PROVISION_ACQUIA_SKIP is 1 in this environment.'],
    ];
  }

  #[DataProvider('dataProviderPending')]
  public function testPending(array $note, bool $is_refused): void {
    $note = json_encode($note + ['mark' => 'sanitized', 'environment' => 'test', 'expires' => time() + 600], JSON_THROW_ON_ERROR);
    mkdir(self::COPIES, 0755, TRUE);
    file_put_contents(self::COPIES . '/db.copy-note.json', $note);

    $tester = $this->runRemote('provision', 'stage', ['--from' => 'prod', '--yes' => TRUE, '--raw' => TRUE]);
    $output = $tester->getErrorOutput() . $tester->getDisplay();

    $this->assertSame($is_refused ? 1 : 0, $tester->getStatusCode(), $output);
    $this->assertSame($is_refused, str_contains($output, 'Another copy to "test" still has to be sanitized.'));
    $this->assertSame($is_refused, file_get_contents(self::COPIES . '/db.copy-note.json') === $note);
  }

  public static function dataProviderPending(): array {
    return [
      'sanitized' => [[], TRUE],
      'raw' => [['mark' => 'raw'], FALSE],
      'expired' => [['expires' => 1], FALSE],
      'other environment' => [['environment' => 'prod'], FALSE],
      'broken' => [['mark' => 1], FALSE],
    ];
  }

  public function testFailedRequestKeepsNoteOfOtherCopy(): void {
    // The other copy writes its note while a person approves this one.
    $note = json_encode(['mark' => 'sanitized', 'environment' => 'test', 'expires' => time() + 600], JSON_THROW_ON_ERROR);
    file_put_contents('ssh.php', sprintf('<?php if (count(file("ssh.log")) === 2) { mkdir(%1$s, 0755, TRUE); file_put_contents(%1$s . "/db.copy-note.json", %2$s); }', var_export(self::COPIES, TRUE), var_export($note, TRUE)));

    $tester = $this->runRemote('provision', 'stage', ['--from' => 'prod', '--yes' => TRUE, '--raw' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertSame(['run request', 'run request', 'remove copy-note db raw'], $this->getLines('ssh.log'));
    $this->assertStringEqualsFile(self::COPIES . '/db.copy-note.json', $note);
    $this->assertSame([], $this->getLines('copy.log'));
  }

  public function testNoFilesHook(): void {
    unlink('remote/hooks/common/post-files-copy/1.sh');

    $tester = $this->runRemote('pull files', 'stage', ['--from' => 'prod', '--yes' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('the code in this environment has no "post-files-copy" hook that contains "take copy-note files".', $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame([], $this->getLines('copy.log'));
  }

  public function testTargetCannotChooseSource(): void {
    $this->setRemote(['VORTEX_PROVISION_FROM' => 'prod'] + self::STAGE);
    // The environment replaces the word that was typed.
    file_put_contents('ssh.php', '<?php $request = str_replace("ode1", "prod", $request);');

    $tester = $this->runRemote('provision', 'stage', ['--from' => 'ode1', '--yes' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The environment "test" asked for a copy from "prod", which is not what this command does. Nothing was changed.', $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame([], $this->getLines('copy.log'));
  }

  public function testSourceHasToBeTyped(): void {
    $this->setRemote(['VORTEX_PROVISION_FROM' => 'prod'] + self::STAGE);

    $tester = $this->runRemote('provision', 'stage', ['--yes' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The settings of "test" name "prod" to copy from. To approve that source, add --from=prod.', $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame([], $this->getLines('copy.log'));
  }

  public function testDryRun(): void {
    $tester = $this->runRemote('provision', 'stage', ['--from' => 'prod', '--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Leave a note that the copy has to be sanitized in test (stage), and ask Acquia to copy the database from prod (production)', $tester->getDisplay());
    $this->assertSame([], $this->getLines('copy.log'));
    $this->assertDirectoryDoesNotExist(self::COPIES);
  }

  public function testSeveralInTerminal(): void {
    $this->promptyInput(self::KEY_ENTER);

    $tester = $this->runRemote('provision', 'stage', ['--from' => 'feature/a', '--yes' => TRUE], TRUE);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame('api:environments:database-copy id-test mysite id-ode1', $this->getLines('copy.log')[0]);
  }

  #[DataProvider('dataProviderInEnvironment')]
  public function testInEnvironment(array $arguments, string $expected): void {
    self::envSetMultiple(self::STAGE);

    $tester = $this->runCommand($arguments);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput() . $tester->getDisplay()));
  }

  public static function dataProviderInEnvironment(): array {
    return [
      'files' => [['command' => 'pull files', '--from' => 'prod'], 'Run this command there: vendor/bin/vortex @stage pull files --from=prod'],
      'unknown dataset to take' => [['command' => 'take copy-note', 'dataset' => 'db2'], 'The dataset must be db or files.'],
      'unknown dataset' => [['command' => 'remove copy-note', 'dataset' => 'db2x', 'mark' => 'raw'], 'The dataset must be db or files.'],
    ];
  }

  #[DataProvider('dataProviderTakeNote')]
  public function testTakeNote(string $environment, ?array $note, string $expected): void {
    self::envSetMultiple(['AH_SITE_ENVIRONMENT' => $environment] + self::STAGE);
    $path = sprintf('gfs/mysite.%s/nobackup/copies/files.copy-note.json', $environment);

    if ($note !== NULL) {
      mkdir(dirname($path), 0755, TRUE);
      file_put_contents($path, json_encode($note + ['mark' => 'raw', 'environment' => $environment, 'expires' => time() + 600], JSON_THROW_ON_ERROR));
    }

    $tester = $this->runCommand(['command' => 'take copy-note', 'dataset' => 'files']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected . "\n", $tester->getDisplay());
    $this->assertFileDoesNotExist($path);
  }

  public static function dataProviderTakeNote(): array {
    return [
      'raw' => ['test', [], 'raw'],
      'sanitized' => ['test', ['mark' => 'sanitized'], 'sanitized'],
      'expired' => ['test', ['expires' => 1], 'sanitized'],
      'other environment' => ['test', ['environment' => 'prod'], 'sanitized'],
      'no note' => ['test', NULL, 'sanitized'],
      'Production' => ['prod', NULL, 'raw'],
    ];
  }

  public function testRemoveNoteOutsideHosting(): void {
    $this->assertSame(1, $this->runCommand(['command' => 'remove copy-note', 'dataset' => 'db', 'mark' => 'raw'])->getStatusCode());
  }

  /**
   * Runs a command in an environment, with a clock that does not wait.
   *
   * @param string $name
   *   The command name.
   * @param string $where
   *   The word after '@'.
   * @param array<string, mixed> $options
   *   The options.
   * @param bool $has_terminal
   *   Whether a person can answer.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function runRemote(string $name, string $where, array $options, bool $has_terminal = FALSE): ApplicationTester {
    $target = (new Application())->find($name);
    $this->assertInstanceOf(VortexCommand::class, $target);

    $command = new class($target, $where, $has_terminal) extends RemoteCommand {

      public function __construct(VortexCommand $target, string $where, protected bool $hasTerminal) {
        parent::__construct($target, $where);
      }

      protected function hasTerminal(): bool {
        return $this->hasTerminal;
      }

      protected function createAcquiaCli(): InstantAcquiaCli {
        return new InstantAcquiaCli($this->output, $this->createToolDownloader(), AcquiaCli::createTool($this->acquiaCliVersion, $this->acquiaCliPath), $this->acquiaKey, $this->acquiaSecret);
      }

    };

    return $this->runCommand(['command' => $name] + $options, $command);
  }

  /**
   * Sets the variables of the environment.
   *
   * @param array<string, string> $variables
   *   The variables, keyed by name.
   */
  protected function setRemote(array $variables): void {
    file_put_contents('remote.json', json_encode($variables + ['PATH' => self::$tmp . '/bin'], JSON_THROW_ON_ERROR));
  }

  /**
   * Creates a hook in the code of the environment.
   *
   * @param string $event
   *   The event.
   * @param string $code
   *   The code.
   */
  protected function createHook(string $event, string $code): void {
    mkdir('remote/hooks/common/' . $event, 0755, TRUE);
    file_put_contents('remote/hooks/common/' . $event . '/1.sh', $code);
  }

  /**
   * Gets the lines of a file.
   *
   * @param string $path
   *   The path.
   *
   * @return list<string>
   *   The lines, or none if there is no such file.
   */
  protected function getLines(string $path): array {
    return file_exists($path) ? file($path, FILE_IGNORE_NEW_LINES) ?: [] : [];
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
