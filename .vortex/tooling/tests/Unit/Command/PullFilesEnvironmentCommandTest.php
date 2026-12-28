<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Command\PullFilesCommand;
use DrevOps\VortexTooling\Command\PullFilesEnvironmentCommand;
use DrevOps\VortexTooling\Command\PullFilesPlaceCommand;
use DrevOps\VortexTooling\Command\ReceivesCopyTrait;
use DrevOps\VortexTooling\Command\ServeCopyCommand;
use DrevOps\VortexTooling\Command\ServedCopyTrait;
use DrevOps\VortexTooling\Command\ServeFilesCommand;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Tests\Traits\FilesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex pull files' from an environment.
 *
 * The stand-in for the SSH client runs the real application in the directory
 * 'remote', with the variables in 'remote.json' and nothing else.
 */
#[CoversClass(PullFilesCommand::class)]
#[CoversClass(PullFilesEnvironmentCommand::class)]
#[CoversClass(PullFilesPlaceCommand::class)]
#[CoversClass(ServeCopyCommand::class)]
#[CoversClass(ServeFilesCommand::class)]
#[CoversTrait(ReceivesCopyTrait::class)]
#[CoversTrait(ServedCopyTrait::class)]
#[Group('cli')]
class PullFilesEnvironmentCommandTest extends EnvironmentsTestCase {

  use FilesTrait;
  use PromptyTestTrait;

  const FILES = 'web/sites/default/files';

  const COPIES = self::FILES . '/private/backups';

  const PROD = ['LAGOON_KUBERNETES' => 'lagoon', 'LAGOON_ENVIRONMENT_TYPE' => 'production', 'LAGOON_GIT_BRANCH' => 'main', 'VORTEX_DB_DIR' => './' . self::COPIES];

  const PREVIEW = ['LAGOON_ENVIRONMENT_TYPE' => 'development', 'LAGOON_GIT_BRANCH' => 'pr-123'] + self::PROD;

  const NEWEST = 'files.prod.sanitized.20261225-020000';

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // PHP keeps using the global function in code that called it before the
    // mock existed, so a later test could not mock the time of CopyWriter.
    self::defineFunctionMock('DrevOps\\VortexTooling', 'time');
  }

  protected function setUp(): void {
    parent::setUp();

    Environment::reset();

    self::envUnsetPrefix('LAGOON_');
    self::envUnset('DRUPAL_PRIVATE_FILES');
    self::envUnset('WEBROOT');
    self::envSetMultiple(['COLUMNS' => '1000', 'VORTEX_FILES_PULL_FROM' => 'prod']);

    $this->createLagoonProject(['main' => 'production', 'pr-123' => 'development', 'release/1' => 'development', 'hotfix/2' => 'development']);

    mkdir('remote/web/sites/default/includes', 0755, TRUE);
    copy('web/sites/default/includes/settings.environment.php', 'remote/web/sites/default/includes/settings.environment.php');
    $this->setRemote(self::PROD);

    foreach (['a.txt', 'css/a.css', 'private/b.txt', 'private/files2/c.txt', 'private/copies/db.sql', 'private/backups/db.sql'] as $path) {
      $this->createFile('remote/' . self::FILES . '/' . $path, 'real');
    }

    $this->createRemoteCopy('files.prod.sanitized.20261224-020000', 'older');
    $this->createRemoteCopy(self::NEWEST, 'sanitized');
    $this->createRemoteCopy('files.prod.raw.20261226-020000', 'raw');
    $this->createFile(self::FILES . '/only-here.txt', 'mine');

    $this->createProgram('bin/ssh-keygen', 'echo "found\n";');
    $this->createProgram('bin/ssh', sprintf(<<<'PHP'
    if ($argv[1] === "-Q") {
      echo "mlkem768x25519-sha256\n";
      exit(0);
    }
    $command = $argv[count($argv) - 1];
    $arguments = explode(" ", explode("/vortex ", $command)[1]);
    file_put_contents("ssh.log", implode(" ", $arguments) . "\n", FILE_APPEND);
    if (file_exists("ssh.php")) {
      require "ssh.php";
    }
    echo "Welcome to the environment";
    $process = proc_open([PHP_BINARY, %s, ...$arguments], [STDIN, STDOUT, STDERR], $pipes, "remote", json_decode(file_get_contents("remote.json"), TRUE));
    $code = proc_close($process);
    echo "Bye\n";
    exit($code);
    PHP, var_export(dirname(__DIR__, 3) . '/src/vortex', TRUE)));
  }

  protected function tearDown(): void {
    $this->promptyTearDown();
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderSanitized')]
  public function testSanitized(array $remote, array $options, bool $is_new, string $from): void {
    $this->setRemote($remote);
    $this->createExporter();

    $tester = $this->pull($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringEqualsFile(self::FILES . '/a.txt', $is_new ? 'exported' : 'sanitized');
    $this->assertStringEqualsFile(self::FILES . '/private/b.txt', $is_new ? 'exported' : 'sanitized');
    $this->assertStringEqualsFile(self::FILES . '/only-here.txt', 'mine');
    $this->assertFileDoesNotExist(self::FILES . '/private/files2/c.txt');

    $calls = $this->getSshCalls();
    $this->assertSame('serve copy find files', $calls[0]);
    $this->assertCount($is_new ? 4 : 2, $calls);
    $this->assertMatchesRegularExpression(sprintf('/^serve copy send files\.%s\.sanitized\.\d{8}-\d{6}$/', $from), end($calls) ?: '');
    $this->assertSame($is_new, end($calls) !== 'serve copy send ' . self::NEWEST);
  }

  public static function dataProviderSanitized(): array {
    return [
      'newest export of Production' => [self::PROD, [], FALSE, 'prod'],
      'branch of Production' => [self::PROD, ['--from' => 'main'], FALSE, 'prod'],
      'new export of Production' => [self::PROD, ['--new' => TRUE], TRUE, 'prod'],
      'pull request' => [self::PREVIEW, ['--from' => 'pr-123'], TRUE, 'pr-123'],
    ];
  }

  public function testNewExportOfSite(): void {
    $this->createFilesSanitizer();

    $tester = $this->pull(['--new' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(['a.txt' => 'sanitized a.txt', 'only-here.txt' => 'mine', 'private/b.txt' => 'sanitized private/b.txt'], $this->findFiles());
    $this->assertCount(4, glob('remote/' . self::COPIES . '/files.*') ?: [], 'The environment keeps the new export.');
  }

  #[DataProvider('dataProviderRaw')]
  public function testRaw(array $options, array $expected, string $expected_call): void {
    $tester = $this->pull(['--raw' => TRUE] + $options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame($expected, $this->findFiles());
    $this->assertSame(['serve copy find files', $expected_call], $this->getSshCalls());
    $this->assertMatchesRegularExpression('/Copy +the files that are there now/', $this->pull(['--raw' => TRUE, '--dry-run' => TRUE])->getDisplay());
  }

  public static function dataProviderRaw(): array {
    return [
      'usual' => [[], ['a.txt' => 'real', 'only-here.txt' => 'mine', 'private/b.txt' => 'real'], 'serve files -- css js php styles'],
      'other exclude' => [['--exclude' => 'private'], ['a.txt' => 'real', 'css/a.css' => 'real', 'only-here.txt' => 'mine'], 'serve files -- private'],
      // The copies are never sent, whatever is excluded.
      'nothing excluded' => [['--exclude' => ''], ['a.txt' => 'real', 'css/a.css' => 'real', 'only-here.txt' => 'mine', 'private/b.txt' => 'real'], 'serve files --'],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $variables, array $remote, array $options, string $expected, int $expected_calls): void {
    self::envSetMultiple($variables);
    $this->setRemote($remote);

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput() . $tester->getDisplay()));
    $this->assertCount($expected_calls, $this->getSshCalls());
    $this->assertSame(['only-here.txt' => 'mine'], $this->findFiles());
  }

  public static function dataProviderRefused(): array {
    $acquia = ['VORTEX_HOSTING' => 'acquia', 'AH_SITE_ENVIRONMENT' => 'dev', 'VORTEX_DB_DIR' => './.data'];

    return [
      'missing' => [[], self::PROD, ['--from' => 'pr-9'], 'No environment matches "pr-9". The hosting has:', 0],
      'several' => [[], self::PROD, ['--from' => 'stage'], 'Run 1 of these commands instead: vendor/bin/vortex pull files --from=release/1', 0],
      'too old' => [[], self::PROD, ['--max-age-hours' => '0'], 'The newest sanitized copy in main (production) is older than 0 hours: ' . self::NEWEST, 1],
      'other environment' => [[], self::PREVIEW, ['--raw' => TRUE], 'From here, "main" is a production environment, but the environment itself says that it is "pr-123"', 1],
      'between Acquia environments' => [$acquia, self::PROD, [], 'the request for a copy has to come from your own machine. Run this command there: vendor/bin/vortex @dev pull files', 0],
    ];
  }

  #[DataProvider('dataProviderEnvironmentMisbehaves')]
  public function testEnvironmentMisbehaves(string $code, array $options, string $expected): void {
    file_put_contents('ssh.php', "<?php\n" . $code);

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput() . $tester->getDisplay()));
    $this->assertSame(['only-here.txt' => 'mine'], $this->findFiles());
  }

  public static function dataProviderEnvironmentMisbehaves(): array {
    $send = 'if (in_array($arguments[2], ["send", "--"], TRUE)) { %s }';

    return [
      'connection is lost' => [sprintf($send, 'exit(255);'), [], 'The SSH connection to "main"'],
      'raw connection is lost' => [sprintf($send, 'exit(255);'), ['--raw' => TRUE], 'The SSH connection to "main"'],
      'no header' => [sprintf($send, 'echo "text"; exit(0);'), ['--raw' => TRUE], 'The archive is not complete.'],
    ];
  }

  public function testSeveralInTerminal(): void {
    $this->setRemote(['LAGOON_GIT_BRANCH' => 'release/1'] + self::PREVIEW);
    $this->promptyInput(self::KEY_ENTER);

    $tester = $this->pull(['--from' => 'stage', '--raw' => TRUE], TRUE);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('with those from release/1 (stage)', $tester->getDisplay());
    $this->assertStringEqualsFile(self::FILES . '/a.txt', 'real');
  }

  #[DataProvider('dataProviderServeRefused')]
  public function testServeRefused(array $input, string $expected): void {
    self::envSet('VORTEX_DB_DIR', './' . self::COPIES);
    chdir('remote');

    $tester = $this->runCommand($input);
    chdir('..');

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame('', $tester->getDisplay());
  }

  public static function dataProviderServeRefused(): array {
    $only = 'Only a sanitized copy of the database or of the files can be found, exported or sent.';

    return [
      'raw export' => [['command' => 'serve copy', 'action' => 'send', 'name' => 'files.prod.raw.20261226-020000'], $only],
      'archive' => [['command' => 'serve copy', 'action' => 'send', 'name' => self::NEWEST . '.tar.gz'], $only],
      'other files' => [['command' => 'serve copy', 'action' => 'send', 'name' => 'files2.prod.sanitized.20261225-020000'], $only],
      'real files not on hosting' => [['command' => 'serve files'], 'This is not an environment on Lagoon or Acquia.'],
    ];
  }

  /**
   * Runs 'pull files'.
   *
   * @param array<string, mixed> $options
   *   The options.
   * @param bool $has_terminal
   *   Whether a person can answer.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function pull(array $options = [], bool $has_terminal = FALSE): ApplicationTester {
    $command = new class($has_terminal) extends PullFilesCommand {

      public function __construct(protected bool $hasTerminal) {
        parent::__construct();
        $this->setName('pull files');
      }

      protected function hasTerminal(): bool {
        return $this->hasTerminal;
      }

    };

    return $this->runCommand(['command' => 'pull files'] + $options, $command);
  }

  /**
   * Makes the environment answer to an export as 'export files' does.
   */
  protected function createExporter(): void {
    file_put_contents('ssh.php', sprintf(<<<'PHP'
    <?php
    if ($arguments[2] === "export") {
      $dir = %s . "/" . $arguments[3];
      mkdir($dir . "/private", 0755, TRUE);
      file_put_contents($dir . "/a.txt", "exported");
      file_put_contents($dir . "/private/b.txt", "exported");
      touch($dir, date_create_from_format("!Ymd-His", explode(".", $arguments[3])[3], new DateTimeZone("UTC"))->getTimestamp());
      exit(0);
    }
    PHP, var_export('remote/' . self::COPIES, TRUE)));
  }

  /**
   * Creates an export in the environment.
   *
   * @param string $name
   *   The name.
   * @param string $content
   *   The content of its files.
   */
  protected function createRemoteCopy(string $name, string $content): void {
    $dir = 'remote/' . self::COPIES . '/' . $name;
    $this->createFile($dir . '/a.txt', $content);
    $this->createFile($dir . '/private/b.txt', $content);
    touch($dir, (int) Copy::parse($name)?->time->getTimestamp());
  }

  /**
   * Creates a file and its directory.
   *
   * @param string $path
   *   The path.
   * @param string $content
   *   The content.
   */
  protected function createFile(string $path, string $content): void {
    if (!is_dir(dirname($path))) {
      mkdir(dirname($path), 0755, TRUE);
    }

    file_put_contents($path, $content);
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
   * Gets the 'vortex' command of each SSH connection.
   *
   * @return list<string>
   *   The commands, in order.
   */
  protected function getSshCalls(): array {
    return file_exists('ssh.log') ? (file('ssh.log', FILE_IGNORE_NEW_LINES) ?: []) : [];
  }

  /**
   * Reads every file of the site.
   *
   * @return array<string, string>
   *   Contents keyed by path, in the order of the paths.
   */
  protected function findFiles(): array {
    $files = [];

    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::FILES, \FilesystemIterator::SKIP_DOTS)) as $file) {
      if ($file instanceof \SplFileInfo) {
        $files[substr($file->getPathname(), strlen(self::FILES) + 1)] = (string) file_get_contents($file->getPathname());
      }
    }

    ksort($files);

    return $files;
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
