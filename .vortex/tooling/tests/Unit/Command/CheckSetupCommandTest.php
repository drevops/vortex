<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\AccessNeed;
use DrevOps\VortexTooling\Command\CheckSetupCommand;
use DrevOps\VortexTooling\Credentials;
use DrevOps\VortexTooling\DataFlow;
use DrevOps\VortexTooling\EnvironmentKind;
use DrevOps\VortexTooling\Tests\Fixtures\BucketHttpClient;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex check setup'.
 */
#[CoversClass(AccessNeed::class)]
#[CoversClass(CheckSetupCommand::class)]
#[CoversClass(Credentials::class)]
#[CoversClass(DataFlow::class)]
#[CoversClass(EnvironmentKind::class)]
#[Group('cli')]
class CheckSetupCommandTest extends CommandTestCase {

  use LocalServerTrait;

  const ENVIRONMENTS = [
    'local' => [],
    'ci' => ['CI' => 'true', 'GITHUB_JOB' => 'test'],
    'nightly' => ['CI' => 'true', 'GITHUB_JOB' => 'build', 'GITHUB_EVENT_NAME' => 'schedule'],
    'deploy' => ['CI' => 'true', 'CIRCLE_JOB' => 'deploy'],
    'lint' => ['CI' => 'true', 'GITHUB_JOB' => 'lint'],
    'lagoon' => ['LAGOON_KUBERNETES' => 'lagoon', 'LAGOON_ENVIRONMENT_TYPE' => 'development', 'LAGOON_GIT_BRANCH' => 'develop'],
    'acquia' => ['AH_SITE_ENVIRONMENT' => 'dev'],
    'production' => ['LAGOON_KUBERNETES' => 'lagoon', 'LAGOON_ENVIRONMENT_TYPE' => 'production'],
  ];

  /**
   * How each environment is named in the output.
   */
  const NAMES = [
    'local' => 'local',
    'ci' => 'ci, job test',
    'nightly' => 'ci, job build',
    'deploy' => 'ci, job deploy',
    'lint' => 'ci, job lint',
    'lagoon' => 'develop',
    'acquia' => 'dev',
    'production' => 'prod',
  ];

  const HOSTING = "VORTEX_HOSTING=lagoon\nVORTEX_HOSTING_LAGOON_PROJECT=mysite\nVORTEX_DEPLOY_TYPES=lagoon\n";

  const DEPOT = "VORTEX_DB_DEPOT=s3\nVORTEX_DB_DEPOT_S3_BUCKET=dumps\nVORTEX_DB_DEPOT_S3_REGION=my-region\n";

  const IMAGE_DEPOT = "VORTEX_DB_DEPOT2=registry\nVORTEX_DB_DEPOT2_REGISTRY_HOST=ghcr.io\nVORTEX_DB_DEPOT2_REGISTRY_REPOSITORY=myorg/mysite\nVORTEX_DB_DEPOT2_REGISTRY_BASE=base\n";

  const FILES_DEPOT = "VORTEX_FILES_DEPOT=s3\nVORTEX_FILES_DEPOT_S3_BUCKET=files\nVORTEX_FILES_DEPOT_S3_REGION=my-region\nVORTEX_FILES_PULL_FROM=depot\n";

  /**
   * The committed '.env' of each data flow.
   */
  const FLOWS = [
    'raw pull' => self::HOSTING . "VORTEX_DB_PULL_FROM=prod\nVORTEX_DB_PULL_SANITIZE=0\n",
    'sanitized pull' => self::HOSTING . "VORTEX_DB_PULL_FROM=prod\n",
    'sanitized push' => self::HOSTING . self::DEPOT . "VORTEX_DB_PULL_FROM=depot\n",
    'sanitized push with an image' => self::HOSTING . self::DEPOT . self::IMAGE_DEPOT . self::FILES_DEPOT . "VORTEX_DB_STORAGE=image\nVORTEX_DB_PULL_FROM=depot2\n",
    'migration' => self::HOSTING . self::DEPOT . "VORTEX_DB_PULL_FROM=depot\nVORTEX_DB2_PULL_FROM=depot\nVORTEX_DB2_DEPOT=s3\nVORTEX_DB2_DEPOT_S3_BUCKET=dumps2\nVORTEX_DB2_DEPOT_S3_REGION=my-region\nVORTEX_DB2_ORIGIN=ftp\nVORTEX_DB2_ORIGIN_FTP_HOST=ftp.example.com\nVORTEX_DB2_ORIGIN_FTP_FILE=old.sql\n",
  ];

  /**
   * Every login that an environment can have.
   */
  const KEYS = [
    'hosting' => ['VORTEX_HOSTING_LAGOON_SSH_KEY' => 'SECRET'],
    'dump' => ['VORTEX_DB_DEPOT_S3_KEY' => 'my-key', 'VORTEX_DB_DEPOT_S3_SECRET' => 'SECRET'],
    'image' => ['VORTEX_DB_DEPOT2_REGISTRY_USER' => 'user', 'VORTEX_DB_DEPOT2_REGISTRY_PASS' => 'SECRET'],
    'files' => ['VORTEX_FILES_DEPOT_S3_KEY' => 'my-key', 'VORTEX_FILES_DEPOT_S3_SECRET' => 'SECRET'],
    'dump2' => ['VORTEX_DB2_DEPOT_S3_KEY' => 'my-key', 'VORTEX_DB2_DEPOT_S3_SECRET' => 'SECRET'],
    'origin2' => ['VORTEX_DB2_ORIGIN_FTP_USER' => 'user', 'VORTEX_DB2_ORIGIN_FTP_PASS' => 'SECRET'],
    'deploy' => ['VORTEX_DEPLOY_LAGOON_WEBHOOK_TOKEN' => 'SECRET'],
  ];

  /**
   * The logins that a project with a data flow can have.
   */
  const FLOW_KEYS = [
    'raw pull' => ['hosting', 'deploy'],
    'sanitized pull' => ['hosting', 'deploy'],
    'sanitized push' => ['hosting', 'dump', 'deploy'],
    'sanitized push with an image' => ['hosting', 'dump', 'image', 'files', 'deploy'],
    'migration' => ['hosting', 'dump', 'dump2', 'origin2', 'deploy'],
  ];

  /**
   * What each environment needs: the access table, written by hand.
   *
   * 'write' has the logins of depots that are written to. 'allowed' has the
   * ones that are neither missing nor extra.
   */
  const TABLE = [
    'raw pull' => [
      'local' => ['needs' => ['hosting']],
      'ci' => ['needs' => ['hosting']],
      'nightly' => ['needs' => ['hosting']],
      'deploy' => ['needs' => ['deploy']],
      'lint' => ['needs' => []],
      'lagoon' => ['needs' => ['hosting']],
      'acquia' => ['needs' => []],
      'production' => ['needs' => []],
    ],
    'sanitized pull' => [
      'local' => ['needs' => ['hosting']],
      'ci' => ['needs' => ['hosting']],
      'nightly' => ['needs' => ['hosting']],
      'deploy' => ['needs' => ['deploy']],
      'lint' => ['needs' => []],
      'lagoon' => ['needs' => ['hosting']],
      'acquia' => ['needs' => []],
      'production' => ['needs' => []],
    ],
    'sanitized push' => [
      'local' => ['needs' => ['dump']],
      'ci' => ['needs' => ['dump']],
      'nightly' => ['needs' => ['dump']],
      'deploy' => ['needs' => ['deploy']],
      'lint' => ['needs' => []],
      'lagoon' => ['needs' => ['dump']],
      'acquia' => ['needs' => []],
      'production' => ['needs' => ['dump'], 'write' => ['dump']],
    ],
    'sanitized push with an image' => [
      'local' => ['needs' => ['image', 'files']],
      'ci' => ['needs' => ['dump', 'image'], 'allowed' => ['files']],
      'nightly' => ['needs' => ['dump', 'image'], 'allowed' => ['files']],
      'deploy' => ['needs' => ['deploy']],
      'lint' => ['needs' => []],
      'lagoon' => ['needs' => ['dump', 'files'], 'allowed' => ['image']],
      'acquia' => ['needs' => []],
      'production' => ['needs' => ['dump', 'files'], 'write' => ['dump', 'files']],
    ],
    'migration' => [
      'local' => ['needs' => ['dump', 'dump2']],
      'ci' => ['needs' => ['dump', 'dump2'], 'allowed' => ['origin2']],
      'nightly' => ['needs' => ['dump', 'dump2', 'origin2'], 'write' => ['dump2']],
      'deploy' => ['needs' => ['deploy']],
      'lint' => ['needs' => []],
      'lagoon' => ['needs' => ['dump', 'dump2']],
      'acquia' => ['needs' => ['dump2']],
      'production' => ['needs' => ['dump', 'origin2'], 'write' => ['dump']],
    ],
  ];

  const BUCKETS = ['dump' => 'dumps', 'files' => 'files', 'dump2' => 'dumps2'];

  /**
   * The HTTP client.
   */
  protected BucketHttpClient $http;

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetMultiple(['GITHUB_JOB', 'GITHUB_EVENT_NAME', 'CIRCLE_JOB']);
    self::envSet('HOME', self::$tmp . '/home');
    $this->http = new BucketHttpClient();
  }

  #[DataProvider('dataProviderComplete')]
  public function testComplete(string $flow, string $environment, array $cell): void {
    $this->useCell($flow, $environment, $cell['needs']);
    $this->refuseWriting($cell);

    $tester = $this->check();
    $display = $tester->getDisplay();

    $this->assertSame(0, $tester->getStatusCode(), $display . $tester->getErrorOutput());
    $this->assertStringContainsString('Environment: ' . self::NAMES[$environment] . PHP_EOL, $display);
    $this->assertStringContainsString('Data flow: ' . ($flow === 'migration' ? 'sanitized push' : $flow) . PHP_EOL, $display);
    $this->assertStringNotContainsString('  ! ', $display);
    $this->assertStringNotContainsString('Warnings', $display);
    $this->assertStringNotContainsString('SECRET', $display);
    $this->assertSame([], $this->http->objects, 'The test files are removed.');

    $uploads = array_filter($this->http->requests, static fn(array $request): bool => $request['method'] === 'PUT');
    $this->assertSame($uploads === [], !str_contains($display, 'changes only a test file'), $display);
  }

  public static function dataProviderComplete(): array {
    return self::createCells();
  }

  /**
   * Tests that every missing variable of a cell is an error.
   *
   * @param string $flow
   *   The data flow.
   * @param string $environment
   *   The environment.
   * @param array<string, list<string>> $cell
   *   The cell of the table.
   */
  #[DataProvider('dataProviderMissing')]
  public function testMissing(string $flow, string $environment, array $cell): void {
    foreach ($cell['needs'] as $missing) {
      foreach (array_keys(self::KEYS[$missing]) as $variable) {
        $this->useCell($flow, $environment, $cell['needs']);
        $this->refuseWriting($cell);
        self::envUnset($variable);

        $tester = $this->check();

        $this->assertSame(1, $tester->getStatusCode(), $variable);
        $this->assertMatchesRegularExpression(sprintf('/^  ✗ .*%s is required, .* Set it for %s\.$/m', $variable, preg_quote(self::NAMES[$environment], '/')), $tester->getDisplay());
        $this->assertStringContainsString('Errors: 1.', $tester->getErrorOutput());
      }
    }

    foreach ($cell['allowed'] ?? [] as $allowed) {
      $this->useCell($flow, $environment, [...$cell['needs'], $allowed]);
      $this->refuseWriting($cell);

      $this->assertStringNotContainsString('  ! ', $this->check()->getDisplay(), $allowed);
    }

    $this->addToAssertionCount(1);
  }

  public static function dataProviderMissing(): array {
    return self::createCells();
  }

  /**
   * Tests that every login outside a cell is a warning.
   *
   * @param string $flow
   *   The data flow.
   * @param string $environment
   *   The environment.
   * @param array<string, list<string>> $cell
   *   The cell of the table.
   */
  #[DataProvider('dataProviderExtra')]
  public function testExtra(string $flow, string $environment, array $cell): void {
    foreach (array_diff(self::FLOW_KEYS[$flow], $cell['needs'], $cell['allowed'] ?? []) as $extra) {
      $this->useCell($flow, $environment, [...$cell['needs'], $extra]);
      $this->refuseWriting($cell);

      $tester = $this->check();
      $sign = $environment === 'local' ? '- .*only a maintainer needs it here\. It comes from' : '! .*not needed here\. Remove';
      $names = implode(', ', array_keys(self::KEYS[$extra])) . (str_starts_with($sign, '!') ? ' \[access-too-wide\]' : '');

      $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
      $this->assertMatchesRegularExpression(sprintf('/^  %s %s$/m', $sign, $names), $tester->getDisplay());
    }

    // A key that can write is extra where the environment only reads.
    foreach (array_diff(array_intersect(array_keys(self::BUCKETS), $cell['needs']), $cell['write'] ?? []) as $extra) {
      $this->useCell($flow, $environment, $cell['needs']);

      $tester = $this->check();
      $is_allowed = $environment === 'ci' && $extra === 'dump2';

      $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
      $this->assertSame($is_allowed ? 0 : 1, preg_match(sprintf('/^  ! write .*Use a key that can only read in %s \[key-too-wide\]$/m', implode(', ', array_keys(self::KEYS[$extra]))), $tester->getDisplay()), $tester->getDisplay());
      $this->assertSame([], $this->http->objects, 'The test files are removed.');
    }

    $this->addToAssertionCount(1);
  }

  public static function dataProviderExtra(): array {
    return self::createCells();
  }

  /**
   * Creates a case for every cell of the table.
   *
   * @return array<string, array{string, string, array<string, list<string>>}>
   *   The data flow, the environment and the cell.
   */
  protected static function createCells(): array {
    $cells = [];

    foreach (self::TABLE as $flow => $row) {
      foreach ($row as $environment => $cell) {
        $cells[$flow . ', ' . $environment] = [$flow, $environment, $cell];
      }
    }

    return $cells;
  }

  public function testTableIsComplete(): void {
    foreach (EnvironmentKind::cases() as $kind) {
      $this->assertSame(['pull', 'push', 'image', 'migration'], array_keys(DataFlow::TABLE[$kind->value]));
    }

    $kinds = array_map(EnvironmentKind::detect(...), array_values(self::ENVIRONMENTS));
    $this->assertSame(EnvironmentKind::cases(), $kinds);
  }

  #[DataProvider('dataProviderJobs')]
  public function testJobs(array $variables, EnvironmentKind $expected): void {
    $this->assertSame($expected, EnvironmentKind::detect(['CI' => 'true'] + $variables));
  }

  public static function dataProviderJobs(): array {
    return [
      'no name' => [[], EnvironmentKind::CiData],
      "job of the project's own" => [['GITHUB_JOB' => 'visual-regression'], EnvironmentKind::CiData],
      'test' => [['CIRCLE_JOB' => 'test'], EnvironmentKind::CiData],
      'build in the daytime' => [['GITHUB_JOB' => 'build', 'GITHUB_EVENT_NAME' => 'push'], EnvironmentKind::CiData],
      'build at night' => [['GITHUB_JOB' => 'build', 'GITHUB_EVENT_NAME' => 'schedule'], EnvironmentKind::CiNightly],
      'refresh' => [['CIRCLE_JOB' => 'refresh-database'], EnvironmentKind::CiNightly],
      'deployment of a tag' => [['CIRCLE_JOB' => 'deploy-tags'], EnvironmentKind::CiDeploy],
      'cleanup' => [['GITHUB_JOB' => 'cleanup'], EnvironmentKind::CiOther],
    ];
  }

  #[DataProvider('dataProviderDepotFailures')]
  public function testDepotFailures(string $environment, array $refused, int $expected_code, string $expected): void {
    $this->useCell('sanitized push', $environment, ['dump']);
    $this->http->refused = $refused;

    $tester = $this->check();

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertMatchesRegularExpression($expected, $tester->getDisplay());
  }

  public static function dataProviderDepotFailures(): array {
    return [
      'key that cannot read' => ['ci', ['GET' => 'AccessDenied', 'PUT' => 'AccessDenied'], 1, '/✗ read depot \(s3\): Unable to list the bucket dumps: .*AccessDenied/'],
      'key that cannot write' => ['production', ['PUT' => 'AccessDenied'], 1, '/✗ write depot \(s3\): Unable to upload vortex-check-setup-\w+\.txt .*AccessDenied/'],
      'key that cannot remove' => ['production', ['DELETE' => 'AccessDenied'], 1, '/✗ write depot \(s3\): The test file vortex-check-setup-\w+\.txt is still in the depot, so remove it by hand\./'],
      'key that writes and cannot remove, where nothing writes' => ['ci', ['DELETE' => 'AccessDenied'], 0, '/! write depot \(s3\): not needed here\. .* is still in the depot, so remove it by hand\./'],
    ];
  }

  public function testTestFileIsRemovedWhenLaterCheckFails(): void {
    $this->useCell('sanitized push with an image', 'production', ['dump']);

    $tester = $this->check();
    $methods = array_column($this->http->requests, 'method');

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('VORTEX_FILES_DEPOT_S3_KEY is required', $tester->getDisplay());
    $this->assertSame(['GET', 'PUT', 'DELETE'], $methods);
    $this->assertSame($this->http->requests[1]['url'], $this->http->requests[2]['url']);
    $this->assertSame([], $this->http->objects);
  }

  public function testUnconfirmedUploadIsRemoved(): void {
    $this->useCell('sanitized push', 'production', ['dump']);
    $this->http->refused = ['PUT' => 'InternalError'];

    $this->assertSame(1, $this->check()->getStatusCode());
    $this->assertSame(['GET', 'PUT', 'DELETE'], array_column($this->http->requests, 'method'));
  }

  public function testDryRun(): void {
    $this->useCell('sanitized push', 'production', ['dump']);

    $tester = $this->check(['--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('changes only a test file, which it removes: depot (s3)', $tester->getDisplay());
    $this->assertSame([], $this->http->requests);
  }

  #[DataProvider('dataProviderSettings')]
  public function testSettings(string $env, array $variables, int $expected_code, string $expected): void {
    file_put_contents('.env', $env);
    self::envSetMultiple($variables);

    $tester = $this->check();

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getDisplay());
  }

  public static function dataProviderSettings(): array {
    $acquia = "VORTEX_HOSTING=acquia\nVORTEX_HOSTING_ACQUIA_APP_NAME=mysite\nVORTEX_DB_PULL_FROM=prod\n";
    $key = ['VORTEX_HOSTING_ACQUIA_KEY' => 'my-key', 'VORTEX_HOSTING_ACQUIA_SECRET' => 'SECRET'];
    $lagoon = self::FLOWS['raw pull'];
    $deploy = self::ENVIRONMENTS['deploy'];
    $files = $lagoon . "VORTEX_FILES_PULL_FROM=origin\nVORTEX_FILES_ORIGIN=url\nVORTEX_FILES_ORIGIN_URL_ADDRESS=\n";
    $no_url = 'VORTEX_FILES_ORIGIN_URL_ADDRESS is required, but it is empty in .env.';
    $origin = "VORTEX_DB_PULL_FROM=origin\nVORTEX_DB_ORIGIN=lagoon\nVORTEX_DB_ORIGIN_LAGOON_PROJECT=other\nVORTEX_DB_ORIGIN_LAGOON_ENVIRONMENT=main\n";

    return [
      'no data flow' => ['', [], 1, '✗ VORTEX_DB_PULL_FROM is required to work out the data flow'],
      'profile' => ['VORTEX_PROVISION_TYPE=profile', [], 0, '✓ nothing has to be reached from here'],
      'profile, deployment' => ["VORTEX_PROVISION_TYPE=profile\nVORTEX_DEPLOY_TYPES=webhook", $deploy, 1, '✗ deploy: VORTEX_DEPLOY_WEBHOOK_URL is required, but it is not set. Set it for ci, job deploy.'],
      'place that is not configured' => ['VORTEX_DB_PULL_FROM=depot', [], 1, '✗ VORTEX_DB_PULL_FROM is wrong. "depot" is not configured: VORTEX_DB_DEPOT is not set.'],
      'setting that is not a key' => ["VORTEX_DB_PULL_FROM=depot\nVORTEX_DB_DEPOT=s3\nVORTEX_DB_DEPOT_S3_REGION=my-region", self::KEYS['dump'], 1, '✗ VORTEX_DB_DEPOT_S3_BUCKET is required, but it is not set.'],
      'setting that .env cannot have' => ["VORTEX_YES=1\nVORTEX_PROVISION_TYPE=profile", [], 1, '✗ VORTEX_YES is not allowed in .env'],
      'unknown hosting' => ["VORTEX_HOSTING=other\nVORTEX_PROVISION_TYPE=profile", [], 1, '✗ VORTEX_HOSTING must be lagoon or acquia.'],
      'no hosting' => ['VORTEX_DB_PULL_FROM=prod', [], 1, '✗ read prod: VORTEX_HOSTING must be lagoon or acquia to read an environment.'],
      'value of a person does not change the data flow' => [$lagoon, ['VORTEX_DB_PULL_SANITIZE' => '1', 'VORTEX_DB_PULL_FROM' => 'stage'] + self::KEYS['hosting'], 0, 'Data flow: raw pull'],

      'Lagoon: SSH agent' => [$lagoon, ['VORTEX_HOSTING_LAGOON_SSH_FILE' => ''], 0, '✓ read prod (lagoon): the login is set, and was not tested'],
      'Lagoon: key file' => [$lagoon, ['VORTEX_HOSTING_LAGOON_SSH_FILE' => '.env'], 0, '✓ read prod (lagoon)'],
      'Lagoon: fingerprint' => [$lagoon, ['VORTEX_HOSTING_LAGOON_SSH_FINGERPRINT' => 'SHA256:a'], 0, '✓ read prod (lagoon)'],
      'Lagoon: missing key file' => [$lagoon, ['VORTEX_HOSTING_LAGOON_SSH_FILE' => 'missing'], 1, 'VORTEX_HOSTING_LAGOON_SSH_FILE names a file that does not exist (shell).'],

      'Acquia: raw copies do not need SSH' => [$acquia . 'VORTEX_DB_PULL_SANITIZE=0', $key, 0, '✓ read prod (acquia)'],
      'Acquia: sanitized copies need SSH' => [$acquia, $key, 1, '✗ read prod (acquia): VORTEX_HOSTING_ACQUIA_SSH_KEY is required'],
      'Acquia: files need SSH' => [$acquia . "VORTEX_DB_PULL_SANITIZE=0\nVORTEX_FILES_PULL_FROM=prod", $key, 1, 'VORTEX_HOSTING_ACQUIA_SSH_KEY is required'],
      'Acquia: no key' => [$acquia, ['VORTEX_HOSTING_ACQUIA_KEY' => ''] + $key, 1, 'VORTEX_HOSTING_ACQUIA_KEY is required, but it is empty in shell.'],
      'Acquia: key in CI that only reads a depot' => [self::FLOWS['sanitized push'], self::ENVIRONMENTS['lint'] + $key, 0, '! read prod (acquia): not needed here. Remove VORTEX_HOSTING_ACQUIA_KEY, VORTEX_HOSTING_ACQUIA_SECRET'],

      'files without a URL: a machine' => [$files, self::KEYS['hosting'], 1, '✗ ' . $no_url],
      'files without a URL: job that uses data' => [$files, self::ENVIRONMENTS['ci'] + self::KEYS['hosting'], 0, '! ' . $no_url . ' It is not used here.'],
      'files without a URL: nightly' => [$files, self::ENVIRONMENTS['nightly'] + self::KEYS['hosting'], 0, '! ' . $no_url . ' It is not used here.'],
      'files without a URL: lint' => [$files, self::ENVIRONMENTS['lint'], 0, '! ' . $no_url . ' It is not used here.'],
      'database without a URL: job that uses data' => ["VORTEX_DB_PULL_FROM=origin\nVORTEX_DB_ORIGIN=url", self::ENVIRONMENTS['ci'], 1, '✗ VORTEX_DB_ORIGIN_URL_ADDRESS is required'],
      'database without a URL: deployment' => ["VORTEX_DB_PULL_FROM=origin\nVORTEX_DB_ORIGIN=url\nVORTEX_DEPLOY_TYPES=none", $deploy, 0, '! VORTEX_DB_ORIGIN_URL_ADDRESS is required'],

      'origin: login' => [$origin, ['VORTEX_DB_ORIGIN_LAGOON_SSH_KEY' => 'SECRET'], 0, '✓ read origin (lagoon): the login is set, and was not tested'],
      'origin: no login' => [$origin, [], 1, '✗ read origin (lagoon): VORTEX_DB_ORIGIN_LAGOON_SSH_KEY is required'],
      'origin: login that is not needed' => [$origin, self::ENVIRONMENTS['lint'] + ['VORTEX_DB_ORIGIN_LAGOON_SSH_KEY' => 'SECRET'], 0, '! read origin (lagoon): not needed here. Remove VORTEX_DB_ORIGIN_LAGOON_SSH_KEY'],

      'deployment: artifact, source' => ["VORTEX_PROVISION_TYPE=profile\nVORTEX_DEPLOY_TYPES=artifact", $deploy, 1, 'VORTEX_DEPLOY_ARTIFACT_SRC is required'],
      'deployment: artifact, remote' => ["VORTEX_PROVISION_TYPE=profile\nVORTEX_DEPLOY_TYPES=artifact", $deploy, 1, 'VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE is required'],
      'deployment: artifact, committer' => ["VORTEX_PROVISION_TYPE=profile\nVORTEX_DEPLOY_TYPES=artifact", $deploy, 1, 'VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL is required'],
      'deployment: no type' => ['VORTEX_PROVISION_TYPE=profile', $deploy, 1, 'VORTEX_DEPLOY_TYPES is required'],
      'deployment: nothing' => ["VORTEX_PROVISION_TYPE=profile\nVORTEX_DEPLOY_TYPES=none", $deploy, 0, '✓ deploy'],
      'deployment: Lagoon CLI works, and its key reads data' => [$lagoon, $deploy + self::KEYS['hosting'], 0, '! read prod (lagoon): not needed here. Remove VORTEX_HOSTING_LAGOON_SSH_KEY'],

      'FTP: wrong TLS' => ["VORTEX_DB_PULL_FROM=depot\nVORTEX_DB_DEPOT=ftp\nVORTEX_DB_DEPOT_FTP_HOST=localhost\nVORTEX_DB_DEPOT_FTP_TLS=yes", ['VORTEX_DB_DEPOT_FTP_USER' => 'user', 'VORTEX_DB_DEPOT_FTP_PASS' => 'pass'], 1, '✗ read depot (ftp): VORTEX_DB_DEPOT_FTP_TLS must be 0 or 1'],
    ];
  }

  #[DataProvider('dataProviderRules')]
  public function testRules(string $env, array $variables, int $expected_code, string $expected): void {
    file_put_contents('.env', $env);
    file_put_contents('event.json', '{"repository": {"private": false}}');
    self::envSetMultiple($variables);

    $tester = $this->check();

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getDisplay());

    if ($expected_code !== 0) {
      return;
    }

    $rule = trim($expected);
    self::envSet('VORTEX_CHECK_IGNORE', $rule);

    $this->assertStringNotContainsString($rule, $this->check()->getDisplay(), 'The project ignores the warning.');
  }

  public static function dataProviderRules(): array {
    $push = self::FLOWS['sanitized push'];
    $ci = self::ENVIRONMENTS['ci'];
    $production = self::ENVIRONMENTS['production'] + ['LAGOON_GIT_BRANCH' => 'main'] + self::KEYS['dump'];

    return [
      'depot-raw' => [$push . 'VORTEX_DB_PUSH_SANITIZE=0', self::KEYS['dump'], 0, '  depot-raw '],
      'presets-mixed' => [$push . 'VORTEX_FILES_PULL_FROM=prod', self::KEYS['dump'] + self::KEYS['hosting'], 0, '  presets-mixed '],
      'pull-production' => [self::HOSTING . self::DEPOT . 'VORTEX_DB_PULL_FROM=prod', self::KEYS['hosting'], 0, '  pull-production '],
      'production-unclear' => [$push . 'VORTEX_ENVIRONMENT_PROD=live', $production, 0, '  production-unclear '],
      'image-production' => [$push . 'VORTEX_DB_IMAGE=org/image', $production, 1, '✗ VORTEX_DB_IMAGE has a value on Production'],
      'image-no-registry' => [$push . 'VORTEX_DB_STORAGE=image', self::KEYS['dump'], 1, 'to "registry". [image-no-registry]'],
      'cache-public' => [self::FLOWS['raw pull'], $ci + self::KEYS['hosting'] + ['GITHUB_EVENT_PATH' => 'event.json'], 1, '✗ The cache of CI would hold real data'],
      'cache-public, at night' => [self::FLOWS['raw pull'], self::ENVIRONMENTS['nightly'] + self::KEYS['hosting'] + ['GITHUB_EVENT_PATH' => 'event.json'], 1, '✗ The cache of CI would hold real data'],
      'env-dangerous' => [$push . 'VORTEX_YES=1', self::KEYS['dump'], 1, '✗ VORTEX_YES is not allowed in .env'],
      'error that is ignored' => [$push . 'VORTEX_CHECK_IGNORE=env-dangerous', self::KEYS['dump'], 1, '✗ VORTEX_CHECK_IGNORE cannot have "env-dangerous"'],
    ];
  }

  #[DataProvider('dataProviderPublicCacheWithoutData')]
  public function testPublicCacheWithoutData(array $variables): void {
    file_put_contents('.env', self::FLOWS['raw pull']);
    file_put_contents('event.json', '{"repository": {"private": false}}');
    self::envSetMultiple($variables + ['GITHUB_EVENT_PATH' => 'event.json']);

    $tester = $this->check();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringNotContainsString('cache-public', $tester->getDisplay());
  }

  public static function dataProviderPublicCacheWithoutData(): array {
    return [
      'deployment' => [self::ENVIRONMENTS['deploy'] + self::KEYS['hosting']],
      'lint' => [self::ENVIRONMENTS['lint']],
    ];
  }

  #[DataProvider('dataProviderStaleCopy')]
  public function testStaleCopy(array $variables, int $age, bool $is_stale): void {
    $this->useCell('sanitized push', 'ci', ['dump']);
    $this->http->readOnly = ['dumps'];
    self::envSetMultiple($variables);
    $this->http->objects = ['https://dumps.s3.my-region.amazonaws.com/db.prod.sanitized.' . gmdate('Ymd-His', time() - $age) . '.sql' => 'data'];

    $tester = $this->check();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertSame($is_stale, str_contains($tester->getDisplay(), 'copy-stale'), $tester->getDisplay());
    $this->assertSame($is_stale, str_contains($tester->getDisplay(), 'The newest copy in depot (s3) is 5 days old.'));
  }

  public static function dataProviderStaleCopy(): array {
    return [
      'old' => [[], 5 * 86400 + 60, TRUE],
      'new' => [[], 86400, FALSE],
      'old, ignored' => [['VORTEX_CHECK_IGNORE' => 'copy-stale'], 5 * 86400 + 60, FALSE],
    ];
  }

  #[DataProvider('dataProviderIgnoredAccess')]
  public function testIgnoredAccess(string $rule, array $keys, array $read_only, array $expected_methods): void {
    $this->useCell('sanitized push', 'ci', array_values(array_filter($keys, is_string(...))));
    $this->http->readOnly = array_values(array_filter($read_only, is_string(...)));
    $this->assertStringContainsString('[' . $rule . ']', $this->check()->getDisplay());

    self::envSet('VORTEX_CHECK_IGNORE', $rule);
    $this->http->requests = [];
    $tester = $this->check();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringNotContainsString('  ! ', $tester->getDisplay());
    $this->assertSame($expected_methods, array_column($this->http->requests, 'method'));
  }

  public static function dataProviderIgnoredAccess(): array {
    return [
      'key-too-wide writes no test file' => ['key-too-wide', ['dump'], [], ['GET']],
      'access-too-wide' => ['access-too-wide', ['dump', 'hosting'], ['dumps'], ['GET', 'PUT', 'DELETE']],
    ];
  }

  public function testKeyInHomeDirectory(): void {
    file_put_contents('.env', self::FLOWS['raw pull']);
    mkdir('home/.ssh', 0700, TRUE);
    touch('home/.ssh/id_ed25519');

    $this->assertSame(0, $this->check()->getStatusCode());
  }

  public function testSecondDumpDepotIsAllowed(): void {
    $this->useCell('sanitized push', 'production', ['dump']);
    file_put_contents('.env', "VORTEX_DB_DEPOT2=s3\nVORTEX_DB_DEPOT2_S3_BUCKET=second\nVORTEX_DB_DEPOT2_S3_REGION=my-region\n", FILE_APPEND);

    $this->assertSame(0, $this->check()->getStatusCode(), 'A second depot can be left without keys.');

    self::envSetMultiple(['VORTEX_DB_DEPOT2_S3_KEY' => 'my-key', 'VORTEX_DB_DEPOT2_S3_SECRET' => 'SECRET']);
    $display = $this->check()->getDisplay();

    $this->assertStringContainsString('✓ write depot2 (s3)', $display);
    $this->assertStringNotContainsString('  ! ', $display);
  }

  public function testFtp(): void {
    mkdir('ftp');
    $port = (string) self::findFreePort();
    $server = self::startFtpServer('127.0.0.1:' . $port, self::$tmp . '/ftp');
    file_put_contents('.env', "VORTEX_DB_PULL_FROM=depot\nVORTEX_DB_DEPOT=ftp\nVORTEX_DB_DEPOT_FTP_HOST=127.0.0.1\nVORTEX_DB_DEPOT_FTP_PORT={$port}\nVORTEX_DB_DEPOT_FTP_TLS=0\n");
    self::envSetMultiple(self::ENVIRONMENTS['production'] + ['VORTEX_DB_DEPOT_FTP_USER' => 'user', 'VORTEX_DB_DEPOT_FTP_PASS' => 'pass']);

    try {
      $tester = $this->check();

      $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
      $this->assertStringContainsString('✓ write depot (ftp)', $tester->getDisplay());
      $this->assertStringContainsString('STOR ', $server->getOutput());
      $this->assertSame(['.', '..'], scandir('ftp'), 'The test file is removed.');
    }
    finally {
      $server->stop(0);
    }
  }

  /**
   * Sets up an environment of a project.
   *
   * @param string $flow
   *   The data flow.
   * @param string $environment
   *   The environment.
   * @param list<string> $keys
   *   The logins that it has.
   */
  protected function useCell(string $flow, string $environment, array $keys): void {
    $this->http = new BucketHttpClient();
    file_put_contents('.env', self::FLOWS[$flow]);

    foreach (self::KEYS as $variables) {
      self::envUnsetMultiple(array_keys($variables));
    }

    self::envSetMultiple(self::ENVIRONMENTS[$environment]);

    foreach ($keys as $key) {
      self::envSetMultiple(self::KEYS[$key]);
    }
  }

  /**
   * Makes the keys read-only for the depots that a cell does not write to.
   *
   * @param array<string, list<string>> $cell
   *   The cell of the table.
   */
  protected function refuseWriting(array $cell): void {
    $written = array_intersect_key(self::BUCKETS, array_flip($cell['write'] ?? []));
    $this->http->readOnly = array_values(array_diff(self::BUCKETS, $written));
  }

  /**
   * Runs the command.
   *
   * @param array<string, mixed> $options
   *   The options.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function check(array $options = []): ApplicationTester {
    return $this->runCommand(['command' => 'check setup'] + $options, new CheckSetupCommand($this->http));
  }

}
