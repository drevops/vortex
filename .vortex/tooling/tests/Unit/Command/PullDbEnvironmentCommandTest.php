<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\VortexTooling\Command\EnvironmentsTrait;
use DrevOps\VortexTooling\Command\PullDbCommand;
use DrevOps\VortexTooling\Command\PullDbEnvironmentCommand;
use DrevOps\VortexTooling\Command\PullDbPlaceCommand;
use DrevOps\VortexTooling\Command\ReceivesCopyTrait;
use DrevOps\VortexTooling\Command\ServeCopyCommand;
use DrevOps\VortexTooling\Command\ServedCopyTrait;
use DrevOps\VortexTooling\Command\SshTrait;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Remote\CopyOffer;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex pull db' from an environment.
 *
 * The stand-in for the SSH client runs the real application in the directory
 * 'remote', with the variables in 'remote.json' and nothing else.
 */
#[CoversClass(CopyOffer::class)]
#[CoversClass(PullDbCommand::class)]
#[CoversClass(PullDbEnvironmentCommand::class)]
#[CoversClass(PullDbPlaceCommand::class)]
#[CoversClass(ServeCopyCommand::class)]
#[CoversTrait(EnvironmentsTrait::class)]
#[CoversTrait(ReceivesCopyTrait::class)]
#[CoversTrait(ServedCopyTrait::class)]
#[CoversTrait(SshTrait::class)]
#[Group('cli')]
class PullDbEnvironmentCommandTest extends EnvironmentsTestCase {

  use PromptyTestTrait;

  const PROD = ['LAGOON_KUBERNETES' => 'lagoon', 'LAGOON_ENVIRONMENT_TYPE' => 'production', 'LAGOON_GIT_BRANCH' => 'main', 'VORTEX_DB_DIR' => './.data'];

  const PREVIEW = ['LAGOON_ENVIRONMENT_TYPE' => 'development', 'LAGOON_GIT_BRANCH' => 'pr-123'] + self::PROD;

  const ENVIRONMENTS = ['main' => 'production', 'pr-123' => 'development', 'release/1' => 'development', 'hotfix/2' => 'development'];

  const NEWEST = 'db.prod.sanitized.20261225-020000.sql';

  const SQL = "INSERT INTO a VALUES ('\xff\x00\r\n');\n-- Dump completed on: 2026-12-25\n";

  const EXPORTED = "-- exported now\n-- Dump completed on: 2026-12-25\n";

  const URL = 'https://files.example.com/dump.gz?signature=SECRET';

  /**
   * The HTTP client.
   */
  protected RecordingHttpClient $http;

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // PHP keeps using the global function in code that called it before the
    // mock existed, so a later test could not mock the time of CopyWriter.
    self::defineFunctionMock('DrevOps\\VortexTooling', 'time');
  }

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('LAGOON_');
    self::envUnsetPrefix('AH_');
    self::envSet('COLUMNS', '1000');
    self::envSet('VORTEX_DB_PULL_FROM', 'prod');
    $this->http = new RecordingHttpClient();

    $this->createLagoonProject(self::ENVIRONMENTS);

    mkdir('remote/.data', 0755, TRUE);
    mkdir('remote/vendor/bin', 0755, TRUE);
    mkdir('remote/web/sites/default/includes', 0755, TRUE);
    mkdir('remote/scripts/vortex/export-db', 0755, TRUE);
    copy('web/sites/default/includes/settings.environment.php', 'remote/web/sites/default/includes/settings.environment.php');
    file_put_contents('remote/scripts/vortex/export-db/export-db.php', sprintf('<?php file_put_contents((string) getenv("VORTEX_STEP_FILE"), %s);', var_export(self::EXPORTED, TRUE)));
    $this->setRemote(self::PROD);

    $this->createRemoteCopy('db.prod.sanitized.20261224-020000.sql', 'older');
    $this->createRemoteCopy(self::NEWEST, self::SQL);
    $this->createRemoteCopy('db.prod.raw.20261226-020000.sql', 'raw');
    // A pulled copy does not have the date in its name.
    file_put_contents('remote/.data/db.stage.sanitized.20261226-020000.sql', 'pulled');

    $this->createProgram('remote/vendor/bin/drush', 'echo "users\n";');
    $this->createProgram('bin/ssh-keygen', 'echo file_exists("unknown-host.txt") ? "" : "found\n";');
    $this->createProgram('bin/ssh', sprintf(<<<'PHP'
    if ($argv[1] === "-Q") {
      echo "curve25519-sha256\nmlkem768x25519-sha256\n";
      exit(0);
    }
    $command = $argv[count($argv) - 1];
    file_put_contents("ssh.log", $argv[count($argv) - 2] . " " . $command . "\n", FILE_APPEND);
    $arguments = explode(" ", explode("/vortex ", $command)[1]);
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

    parent::tearDown();
  }

  #[DataProvider('dataProviderSanitized')]
  public function testSanitized(array $remote, array $options, bool $is_new, string $from): void {
    $this->setRemote($remote);

    $tester = $this->pull($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $name = $this->findOnlyFile();
    $this->assertStringEqualsFile('.data/' . $name, $is_new ? self::EXPORTED : self::SQL);
    $this->assertMatchesRegularExpression(sprintf('/^db\.%s\.sanitized\./', $from), $name);
    $this->assertSame($is_new, $name !== self::NEWEST);
    $this->assertSame($name, (string) Copy::findPulledLast('.data', Dataset::Db));
    $this->assertStringContainsString('Copy: ./.data/' . $name, $tester->getDisplay());

    // The environment is also asked after the export, to check the contract.
    $actions = $is_new ? ['find', 'export ' . $name, 'find ' . $name, 'send ' . $name] : ['find', 'send ' . $name];
    $address = sprintf('mysite-%s@ssh.lagoon.amazeeio.cloud', $remote['LAGOON_GIT_BRANCH']);
    $this->assertSame(array_map(static fn(string $action): string => $address . ' cd /app && ./vendor/bin/vortex serve copy ' . $action, $actions), $this->getSshCalls());
  }

  public static function dataProviderSanitized(): array {
    return [
      'newest copy of Production' => [self::PROD, [], FALSE, 'prod'],
      'as an option' => [self::PROD, ['--from' => 'prod'], FALSE, 'prod'],
      'branch of Production' => [self::PROD, ['--from' => 'main'], FALSE, 'prod'],
      'new copy of Production' => [self::PROD, ['--new' => TRUE], TRUE, 'prod'],
      'no copies in Production' => [['VORTEX_DB_DIR' => './empty'] + self::PROD, [], TRUE, 'prod'],
      'pull request' => [self::PREVIEW, ['--from' => 'pr-123'], TRUE, 'pr-123'],
    ];
  }

  public function testCopyThatIsAlreadyHere(): void {
    mkdir('.data');
    file_put_contents('.data/' . self::NEWEST, self::SQL);

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('Use ' . self::NEWEST . ', which is already here', $tester->getDisplay());
    $this->assertCount(1, $this->getSshCalls());
  }

  public function testAcquia(): void {
    $this->createAcquia();
    $this->setRemote(['AH_SITE_ENVIRONMENT' => 'prod', 'VORTEX_DB_DIR' => './.data']);

    $tester = $this->pull();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile('.data/' . self::NEWEST, self::SQL);
    $this->assertSame('mysite.prod@mysite.ssh.prod.acquia-sites.com cd /var/www/html/mysite.prod && ./vendor/bin/vortex serve copy find', $this->getSshCalls()[0]);
  }

  #[DataProvider('dataProviderRawOnLagoon')]
  public function testRawOnLagoon(array $options, array $responses, array $http, ?string $expected_name, array $expected_commands): void {
    $this->createRawProject(...$responses);
    $this->http->responses = array_values(array_filter($http, static fn(mixed $response): bool => $response instanceof HttpResponse));

    $tester = $this->pull($options + ['--raw' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $name = $this->findOnlyFile();
    $this->assertMatchesRegularExpression('/^db\.' . (isset($options['--from']) ? 'pr-123' : 'prod') . '\.raw\./', $name);
    $this->assertSame($expected_name ?? $name, $name);
    $this->assertStringEqualsFile('.data/' . $name, self::SQL);
    $this->assertSame(0600, fileperms('.data/' . $name) & 0777);
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame([], $this->getSshCalls());
    $this->assertSame($expected_commands, array_slice($this->getLagoonCommands(), 1));
  }

  public static function dataProviderRawOnLagoon(): array {
    $time = time() - 3600;
    $list = ['data' => [['id' => 7, 'name' => 'Drush sql-dump', 'status' => 'complete', 'created' => gmdate('Y-m-d H:i:s', $time)]]];
    $name = sprintf('db.prod.raw.%s.sql', gmdate('Ymd-His', $time));
    $file = new HttpResponse(200, (string) gzencode(self::SQL));
    $start = ['data' => ['id' => 42]];
    $done = ['data' => [['id' => 42, 'status' => 'complete']]];
    $url = static fn(string $url = self::URL): array => ['taskById' => ['files' => $url === '' ? [] : [['download' => $url]]]];
    $get_url = static fn(int $id): string => sprintf('raw --raw query{taskById(id:%d){files{download}}}', $id);
    $find = static fn(string $environment): string => 'list tasks --environment ' . $environment;
    $create = static fn(string $environment): array => ['run drush-sqldump --environment ' . $environment, 'get task-by-id --id 42', $get_url(42)];

    return [
      'dump that Lagoon has' => [[], [$list, $url()], [$file], $name, [$find('main'), $get_url(7), $get_url(7)]],
      'new dump' => [['--new' => TRUE], [$start, $done, $url()], [$file], NULL, $create('main')],
      'no dump yet' => [['--from' => 'pr-123'], [['data' => []], $start, $done, $url()], [$file], NULL, [$find('pr-123'), ...$create('pr-123')]],
      'dump without its file' => [[], [$list, $url(''), $start, $done, $url()], [$file], NULL, [$find('main'), $get_url(7), ...$create('main')]],
      'dump that cannot be downloaded' => [[], [$list, $url(), $url(), $start, $done, $url()], [new HttpResponse(403, 'Expired'), $file], $name, [$find('main'), $get_url(7), $get_url(7), ...$create('main')]],
    ];
  }

  #[DataProvider('dataProviderRawOnAcquia')]
  public function testRawOnAcquia(array $options, array $responses): void {
    $this->createAcquia("VORTEX_HOSTING_ACQUIA_DB_NAME=mysite\nVORTEX_HOSTING_ACQUIA_BACKUP_WAIT_INTERVAL=1\n", ...$responses);
    $this->http->responses = [new HttpResponse(200, (string) gzencode(self::SQL))];

    $tester = $this->pull($options + ['--raw' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $name = $this->findOnlyFile();
    $this->assertStringEqualsFile('.data/' . $name, self::SQL);
    $this->assertSame($options === [], $name === 'db.prod.raw.20261225-010203.sql');
    $this->assertSame(self::URL, $this->http->requests[0]['url']);
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay());
  }

  public static function dataProviderRawOnAcquia(): array {
    $backup = ['id' => 1, 'completed_at' => '2026-12-25T01:02:03+00:00'];
    $started = ['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/2343b683-b194-4217-982a-6a95c72ad9a8']]];

    return [
      'backup that Acquia has' => [[], [[$backup], ['url' => self::URL]]],
      'new backup' => [['--new' => TRUE], [[$backup], $started, [['id' => 2, 'completed_at' => '2026-12-26T01:02:03+00:00'], $backup], ['url' => self::URL]]],
    ];
  }

  #[DataProvider('dataProviderRawFails')]
  public function testRawFails(HttpResponse $response, string $expected): void {
    $this->createRawProject(['data' => ['id' => 42]], ['data' => [['id' => 42, 'status' => 'complete']]], ['taskById' => ['files' => [['download' => self::URL]]]]);
    $this->http->responses = [$response];

    $tester = $this->pull(['--raw' => TRUE, '--new' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringNotContainsString('SECRET', $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame([], $this->findFiles());
  }

  public static function dataProviderRawFails(): array {
    return [
      'refused' => [new HttpResponse(403, 'Expired'), 'The download of the dump failed: HTTP status 403'],
      'cut' => [new HttpResponse(200, substr((string) gzencode(self::SQL), 0, -5)), 'The gzip data is not complete.'],
      'not gzip' => [new HttpResponse(200, 'text'), 'The data is not valid gzip data.'],
    ];
  }

  public function testRawTakesTooLongOnLagoon(): void {
    self::envSet('VORTEX_HOSTING_LAGOON_STATUS_RETRIES', '2');
    $this->createRawProject(['data' => ['id' => 42]], ...array_fill(0, 4, ['data' => [['id' => 42, 'status' => 'running']]]));

    $tester = $this->pull(['--raw' => TRUE, '--new' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The Lagoon task "42" did not finish in 2 seconds.', $tester->getErrorOutput());
    $this->assertSame([], $this->findFiles());
  }

  public function testRawTakesTooLongOnAcquia(): void {
    $backups = [['id' => 1, 'completed_at' => '2026-12-25T01:02:03+00:00']];
    $started = ['_links' => ['notification' => ['href' => 'https://cloud.acquia.com/api/notifications/2343b683-b194-4217-982a-6a95c72ad9a8']]];
    $running = ['status' => 'in-progress'];
    $this->createAcquia("VORTEX_HOSTING_ACQUIA_DB_NAME=mysite\nVORTEX_HOSTING_ACQUIA_BACKUP_WAIT_INTERVAL=1\nVORTEX_HOSTING_ACQUIA_BACKUP_MAX_WAIT=2\n", $backups, $started, $backups, $running, $backups, $running, $backups, $running);

    $tester = $this->pull(['--raw' => TRUE, '--new' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The backup of the database "mysite" did not finish in 2 seconds.', $tester->getErrorOutput());
    $this->assertSame([], $this->findFiles());
  }

  #[DataProvider('dataProviderBreakGlass')]
  public function testBreakGlass(array $variables, array $options, bool $expected): void {
    self::envSetMultiple($variables);
    $this->createRawProject(['data' => []]);

    $tester = $this->pull($options + ['--from' => 'prod', '--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected, str_contains($tester->getDisplay(), 'Break glass'), $tester->getDisplay());
    $this->assertSame($expected, str_contains($tester->getDisplay(), 'from main (production), break glass'));
    $this->assertDirectoryDoesNotExist('.data');
  }

  public static function dataProviderBreakGlass(): array {
    $depot = ['VORTEX_DB_PULL_FROM' => 'depot', 'VORTEX_DB_DEPOT' => 's3', 'VORTEX_DB_DEPOT_S3_BUCKET' => 'bucket', 'VORTEX_DB_DEPOT_S3_REGION' => 'my-region'];
    $raw = ['VORTEX_DB_PULL_SANITIZE' => '0'];

    return [
      'usual' => [[], [], FALSE],
      'usual, by its branch' => [['VORTEX_DB_PULL_FROM' => 'main'], [], FALSE],
      'raw' => [[], ['--raw' => TRUE], TRUE],
      'raw in a raw flow' => [$raw, ['--raw' => TRUE], FALSE],
      'raw by the setting' => [$raw, [], FALSE],
      'sanitized in a raw flow' => [$raw, ['--sanitized' => TRUE], FALSE],
      'sanitized with a depot' => [$depot, [], TRUE],
      'raw with a depot' => [$depot, ['--raw' => TRUE], TRUE],
      'raw with a raw depot' => [$depot + $raw, ['--raw' => TRUE], TRUE],
      'no data flow' => [['VORTEX_DB_PULL_FROM' => ''], [], FALSE],
    ];
  }

  public function testRawInPublicCi(): void {
    file_put_contents('event.json', '{"repository": {"private": false}}');
    self::envSetMultiple(['CI' => 'true', 'GITHUB_EVENT_PATH' => 'event.json']);
    $this->createRawProject(['data' => []]);

    $tester = $this->pull(['--raw' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString('[cache-public]', $tester->getErrorOutput());
    $this->assertSame([], $this->findFiles());
  }

  public function testDryRun(): void {
    $tester = $this->pull(['--new' => TRUE, '--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());

    foreach (['/From +main: the Production environment/', '/Copy +db\.prod\.sanitized\.\S+, which is made now/', '/Export db\.prod\.sanitized\.\S+ in main \(production\)/', '/Download db\.prod\.sanitized\.\S+ from main \(production\)/'] as $expected) {
      $this->assertMatchesRegularExpression($expected, $tester->getDisplay());
    }

    $this->assertCount(1, $this->getSshCalls());
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $variables, array $remote, array $options, string $expected, int $expected_calls): void {
    self::envSetMultiple($variables);
    $this->setRemote($remote);

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertStringNotContainsString('[TASK]', $tester->getDisplay());
    $this->assertCount($expected_calls, $this->getSshCalls());
    $this->assertSame([], $this->findFiles());
  }

  public static function dataProviderRefused(): array {
    $acquia = ['VORTEX_HOSTING' => 'acquia', 'AH_SITE_ENVIRONMENT' => 'dev', 'VORTEX_DB_DIR' => './.data'];

    return [
      'missing' => [[], self::PROD, ['--from' => 'pr-9'], 'No environment matches "pr-9". The hosting has:', 0],
      'several' => [[], self::PROD, ['--from' => 'stage', '--new' => NULL], 'Run 1 of these commands instead: vendor/bin/vortex pull db --new --from=release/1 release/1: the Stage environment', 0],
      'no hosting' => [['VORTEX_HOSTING' => ''], self::PROD, [], 'VORTEX_HOSTING is required to find an environment', 0],
      'too old' => [[], self::PROD, ['--max-age-hours' => '0'], 'The newest sanitized copy in main (production) is older than 0 hours: ' . self::NEWEST, 1],
      'negative age' => [[], self::PROD, ['--max-age-hours' => '-1'], 'VORTEX_DB_PULL_MAX_AGE_HOURS must be 0 or more', 0],
      'other environment' => [[], self::PREVIEW, [], 'From here, "main" is a production environment, but the environment itself says that it is "pr-123" and of the type', 1],
      'not on hosting' => [[], ['VORTEX_DB_DIR' => './.data'], [], 'The environment "main" did not say which copies it has: exit code 1. The deployed code needs a version of Vortex that can send copies.', 1],
      'between Acquia environments' => [$acquia, self::PROD, [], 'Run this command instead: vendor/bin/vortex provision --from=prod', 0],
      'raw between Acquia environments' => [$acquia, self::PROD, ['--raw' => TRUE], 'vendor/bin/vortex provision --from=prod --raw', 0],
      'raw without the database name' => [['VORTEX_HOSTING' => 'acquia'], self::PROD, ['--raw' => TRUE], 'VORTEX_HOSTING_ACQUIA_DB_NAME is required to pull real data from Acquia, but it has no value.', 0],
    ];
  }

  public function testSeveralInTerminal(): void {
    $this->setRemote(['LAGOON_GIT_BRANCH' => 'release/1'] + self::PREVIEW);
    $this->promptyInput(self::KEY_ENTER);

    $tester = $this->pull(['--from' => 'stage'], TRUE);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('from release/1 (stage)', $tester->getDisplay());
    $this->assertStringEqualsFile('.data/' . $this->findOnlyFile(), self::EXPORTED);
  }

  #[DataProvider('dataProviderUnknownHostBeforeLagoonCli')]
  public function testUnknownHostBeforeLagoonCli(array $options): void {
    file_put_contents('unknown-host.txt', '');

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('is not in ~/.ssh/known_hosts.', $tester->getErrorOutput());
    $this->assertSame([], $this->getCliCalls());
  }

  public static function dataProviderUnknownHostBeforeLagoonCli(): array {
    return [
      'sanitized' => [[]],
      'raw' => [['--raw' => TRUE]],
    ];
  }

  public function testControlCharactersOfEnvironment(): void {
    file_put_contents('ssh.php', '<?php fwrite(STDERR, "First\e[2J\nSecond\n"); if ($arguments[2] === "export") { echo "Third\e[2J\n"; }');

    $tester = $this->pull(['--new' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString("First [2J\nSecond\n", $tester->getDisplay());
    $this->assertStringContainsString("Third [2J\n", $tester->getDisplay());
    $this->assertStringNotContainsString("\e", $tester->getDisplay());
  }

  #[DataProvider('dataProviderEnvironmentMisbehaves')]
  public function testEnvironmentMisbehaves(string $code, array $options, string $expected): void {
    file_put_contents('ssh.php', "<?php\n" . $code);

    $tester = $this->pull($options);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput() . $tester->getDisplay()));
    $this->assertSame([], $this->findFiles());
  }

  public static function dataProviderEnvironmentMisbehaves(): array {
    $on = static fn(string $action, string $code): string => sprintf('if ($arguments[2] === "%s") { %s }', $action, $code);
    $offer = static fn(string $name): string => sprintf('echo %s; exit(0);', var_export((new CopyOffer('main', 'production', $name, ''))->encode() . "\n", TRUE));
    $header = sprintf('echo %s; ', var_export(CopyOffer::createHeader(self::NEWEST), TRUE));

    return [
      'no connection' => [$on('find', 'exit(255);'), [], 'The SSH connection to "main" (mysite-main@ssh.lagoon.amazeeio.cloud) failed.'],
      'raw copy is offered' => [$on('find', $offer('db.prod.raw.20261225-020000.sql')), [], 'The environment "main" did not name a sanitized copy of the database.'],
      'path is offered' => [$on('find', $offer('../db.prod.sanitized.20261225-020000.sql')), [], 'did not name a sanitized copy'],
      'copy of another place is offered' => [$on('find', $offer('db.origin.sanitized.20261225-020000.sql')), [], 'its name has to begin with "db.prod."'],
      'copy from the future is offered' => [$on('find', $offer('db.prod.sanitized.20990101-000000.sql')), [], 'its time cannot be in the future'],
      'export fails' => [$on('export', 'exit(3);'), ['--new' => TRUE], 'The command failed in "main" with exit code 3.'],
      'export makes only a newer copy' => [$on('export', '$name = "db.prod.sanitized.20990101-000000.sql"; file_put_contents("remote/.data/" . $name, "a"); touch("remote/.data/" . $name, gmmktime(0, 0, 0, 1, 1, 2099)); exit(0);'), ['--new' => TRUE], 'Expected after the step: "main" has the sanitized export'],
      'export makes nothing' => [$on('export', 'exit(0);'), ['--new' => TRUE], 'Expected after the step: "main" has the sanitized export'],
      'connection is lost' => [$on('send', 'exit(255);'), [], 'The SSH connection to "main"'],
      'no header' => [$on('send', 'echo "text"; exit(0);'), [], 'The gzip data is not complete.'],
      'no header in much data' => [$on('send', 'echo str_repeat("text\n", 300000); exit(0);'), [], 'The environment sent something else than a copy.'],
      'cut data' => [$on('send', $header . 'echo substr(gzencode("data"), 0, -5); exit(0);'), [], 'The gzip data is not complete.'],
      'dump without its last line' => [$on('send', $header . 'echo gzencode("CREATE"); exit(0);'), [], 'is not complete'],
    ];
  }

  #[DataProvider('dataProviderServeRefused')]
  public function testServeRefused(string $action, string $name, string $expected): void {
    self::envSet('VORTEX_DB_DIR', './.data');
    chdir('remote');

    $tester = $this->runCommand(['command' => 'serve copy', 'action' => $action, 'name' => $name]);
    chdir('..');

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
    $this->assertSame('', $tester->getDisplay());
  }

  public static function dataProviderServeRefused(): array {
    $only = 'Only a sanitized copy of the database or of the files can be found, exported or sent.';

    return [
      'raw copy' => ['send', 'db.prod.raw.20261226-020000.sql', $only],
      'raw copy to find' => ['find', 'db.prod.raw.20261226-020000.sql', $only],
      'raw export' => ['export', 'db.prod.raw.20261226-020000.sql', $only],
      'other file' => ['send', '.env', $only],
      'path' => ['send', '../' . self::NEWEST, $only],
      'archive' => ['send', 'db.prod.sanitized.20261225-020000.tar.gz', $only],
      'other database' => ['send', 'db2.prod.sanitized.20261225-020000.sql', $only],
      'no name' => ['send', '', $only],
      'pulled copy' => ['send', 'db.prod.sanitized.20261223-020000.sql', 'does not exist'],
      'unknown action' => ['remove', self::NEWEST, 'The action must be find, export or send.'],
      'not on hosting' => ['find', '', 'This is not an environment on Lagoon or Acquia.'],
    ];
  }

  public function testServeRefusesPulledCopy(): void {
    self::envSet('VORTEX_DB_DIR', './.data');
    mkdir('.data');
    file_put_contents('.data/' . self::NEWEST, self::SQL);

    $tester = $this->runCommand(['command' => 'serve copy', 'action' => 'send', 'name' => self::NEWEST]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('was not exported in this environment.', $tester->getErrorOutput());
  }

  public function testServeIsHidden(): void {
    $this->assertStringNotContainsString('serve copy', $this->runCommand(['command' => 'list'])->getDisplay());
  }

  /**
   * Runs 'pull db'.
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
    $command = new class($this->http, $has_terminal) extends PullDbCommand {

      public function __construct(RecordingHttpClient $http, protected bool $hasTerminal) {
        parent::__construct($http);
        $this->setName('pull db');
      }

      protected function hasTerminal(): bool {
        return $this->hasTerminal;
      }

    };

    return $this->runCommand(['command' => 'pull db'] + $options, $command);
  }

  /**
   * Creates a project on Lagoon whose CLI also answers about dumps.
   *
   * @param array<mixed> ...$responses
   *   The responses after the list of the environments.
   */
  protected function createRawProject(array ...$responses): void {
    $this->createLagoonProject(self::ENVIRONMENTS, "VORTEX_HOSTING_LAGOON_STATUS_INTERVAL=1\n");
    $environments = json_decode((string) file_get_contents('bin/lagoon.json'), TRUE, flags: JSON_THROW_ON_ERROR);
    $this->assertIsArray($environments);
    file_put_contents('bin/lagoon.json', json_encode([...$environments, ...$responses], JSON_THROW_ON_ERROR));
  }

  /**
   * Creates a project on Acquia.
   *
   * @param string $env
   *   More lines of '.env'.
   * @param array<mixed> ...$responses
   *   The responses after the list of the environments.
   */
  protected function createAcquia(string $env = '', array ...$responses): void {
    file_put_contents('.env', self::ACQUIA . $env);
    $this->createFakeCli('bin/acli', [['uuid' => self::APPLICATION, 'name' => 'My site', 'hosting' => ['id' => 'prod:mysite']]], [
      ['id' => 'id-prod', 'name' => 'prod', 'vcs' => ['path' => 'tags/1.0'], 'ssh_url' => 'mysite.prod@mysite.ssh.prod.acquia-sites.com'],
    ], ...$responses);
  }

  /**
   * Creates a copy that the environment exported.
   *
   * @param string $name
   *   The name.
   * @param string $data
   *   The data.
   */
  protected function createRemoteCopy(string $name, string $data): void {
    file_put_contents('remote/.data/' . $name, $data);
    touch('remote/.data/' . $name, (int) Copy::parse($name)?->time->getTimestamp());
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
   * Gets the address and the command of each SSH connection.
   *
   * @return list<string>
   *   The connections, in order.
   */
  protected function getSshCalls(): array {
    return file_exists('ssh.log') ? (file('ssh.log', FILE_IGNORE_NEW_LINES) ?: []) : [];
  }

  /**
   * Gets the commands of the Lagoon CLI, without the login.
   *
   * @return list<string>
   *   The commands, in order.
   */
  protected function getLagoonCommands(): array {
    $commands = array_map(static function (array $call): string {
      $arguments = $call['arguments'];
      $position = array_search('--project', $arguments, TRUE);

      return $position === FALSE ? '' : implode(' ', array_slice($arguments, $position + 2));
    }, $this->getCliCalls());

    return array_values(array_filter($commands));
  }

  /**
   * Lists every file in the directory with the copies, hidden ones included.
   *
   * @return list<string>
   *   The names.
   */
  protected function findFiles(): array {
    return is_dir('.data') ? array_values(array_diff(scandir('.data') ?: [], ['.', '..'])) : [];
  }

  /**
   * Finds the only file in the directory with the copies.
   *
   * @return string
   *   The name.
   */
  protected function findOnlyFile(): string {
    $files = $this->findFiles();
    $this->assertCount(1, $files);

    return $files[0];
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
