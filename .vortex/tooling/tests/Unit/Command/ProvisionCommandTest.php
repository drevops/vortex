<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Command\DatabaseImageTrait;
use DrevOps\VortexTooling\Command\DatabaseSanitizerTrait;
use DrevOps\VortexTooling\Command\DumpLoaderTrait;
use DrevOps\VortexTooling\Command\ProvisionCommand;
use DrevOps\VortexTooling\Command\PullDbCommand;
use DrevOps\VortexTooling\Command\PullDbPlaceCommand;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\LoadedCopy;
use DrevOps\VortexTooling\LogFile;
use DrevOps\VortexTooling\LoggedOutput;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Tests\Traits\FakeCliTrait;
use DrevOps\VortexTooling\Tests\Unit\S3ClientTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests 'vortex provision'.
 *
 * The stand-ins for Drush, the database client and 'sanitizer' keep the "site"
 * in 'site.json'. A command in its 'fail' list fails, and a command in its
 * 'ignore' list succeeds without doing anything.
 */
#[CoversClass(ProvisionCommand::class)]
#[CoversClass(PullDbCommand::class)]
#[CoversClass(PullDbPlaceCommand::class)]
#[CoversClass(VortexCommand::class)]
#[CoversClass(LogFile::class)]
#[CoversClass(LoggedOutput::class)]
#[CoversTrait(DatabaseImageTrait::class)]
#[CoversTrait(DatabaseSanitizerTrait::class)]
#[CoversTrait(DumpLoaderTrait::class)]
#[Group('cli')]
class ProvisionCommandTest extends CommandTestCase {

  use FakeCliTrait;
  use PromptyTestTrait;

  const RAW = 'db.prod.raw.20261225-091500.sql';

  const SANITIZED = 'db.prod.sanitized.20261225-020000.sql';

  const RAW_AS_SANITIZED = 'db.prod.sanitized.20261225-091500.sql';

  const SQL = "CREATE TABLE users (id INT);\n";

  const SANITIZED_SQL = self::SQL . CopyWriter::LAST_LINE . "2026-12-25 02:00:00\n";

  const UUID = 'a1b2c3d4-e5f6-7890-abcd-ef1234567890';

  const SITE = [
    'installed' => TRUE,
    'tables' => ['running'],
    'copy' => NULL,
    'pending' => '',
    'maintenance' => '0',
    'uuid' => 'old',
    'updates' => ['system_update_1'],
    'hooks' => ['ys_base_deploy_1'],
    'config' => ['system.site' => 'a', 'views.view.content' => 'b'],
    'config_after_updates' => NULL,
    'missing_config' => ['views.view.new'],
    'different_config' => '',
    'errors' => '',
    'modules' => ['system'],
    'has_raw_accounts' => TRUE,
    'has_set_accounts' => FALSE,
    'fail' => [],
    'ignore' => [],
    'files' => [
      'environment' => 'local',
      'config_setting' => '../config/default',
      'config_dir' => '/app/config/default',
      'has_config' => TRUE,
      'uuid' => self::UUID,
      'modules' => ['ys_base', 'ys_migrate'],
      'has_shield' => TRUE,
    ],
  ];

  const NO_SITE = ['installed' => FALSE, 'tables' => []];

  const APPLY = ['enable-maintenance', 'set-site-uuid', 'update-db', 'clear-cache-after-update', 'import-config', 'clear-cache-after-config', 'enable-modules', 'run-deploy-hooks'];

  const PRODUCTION = ['AH_SITE_ENVIRONMENT' => 'prod', 'VORTEX_DB_DIR' => './.data'];

  const DEPOT = [
    'VORTEX_DB_DEPOT' => 's3',
    'VORTEX_DB_DEPOT_S3_BUCKET' => 'bucket',
    'VORTEX_DB_DEPOT_S3_REGION' => 'my-region',
    'VORTEX_DB_DEPOT_S3_KEY' => 'my-key',
    'VORTEX_DB_DEPOT_S3_SECRET' => 'SECRET',
  ];

  const DIGEST = 'sha256:1111111111111111111111111111111111111111111111111111111111111111';

  const REGISTRY = [
    'VORTEX_DB_DEPOT' => 'registry',
    'VORTEX_DB_DEPOT_REGISTRY_HOST' => 'docker.io',
    'VORTEX_DB_DEPOT_REGISTRY_REPOSITORY' => 'org/image',
    'VORTEX_DB_DEPOT_REGISTRY_BASE' => 'base',
    'VORTEX_DB_IMAGE' => 'org/image',
  ];

  /**
   * The HTTP client.
   */
  protected RecordingHttpClient $http;

  /**
   * The command that ran last.
   */
  protected ProvisionCommand $command;

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // PHP keeps the function that the first call of time() in a class found, so
    // the mock has to exist before CopyWriter runs in any test.
    self::defineFunctionMock('DrevOps\\VortexTooling', 'time');
  }

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('LAGOON_');
    self::envUnsetPrefix('DRUPAL_');
    self::envUnsetMultiple(['CIRCLECI', 'GITHUB_WORKFLOW', 'GITLAB_CI']);
    // Symfony wraps an exception's message at the width of the terminal.
    self::envSet('COLUMNS', '2000');
    Environment::reset();

    $this->http = new RecordingHttpClient();

    mkdir('.data');
    mkdir('vendor/bin', 0755, TRUE);

    $this->createProgram('vendor/bin/drush', <<<'PHP'
    $site = json_decode(file_get_contents("site.json"), TRUE);
    $arguments = array_slice($argv, 2);
    $command = $arguments[0];
    $value = $arguments[1] ?? "";
    file_put_contents("calls.log", json_encode($arguments, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);
    if (in_array($command, $site["fail"]) || in_array($command . " " . $value, $site["fail"])) {
      exit(4);
    }
    if (in_array($command, $site["ignore"]) || in_array($command . " " . $value, $site["ignore"])) {
      exit(0);
    }
    switch ($command) {
      case "status":
        echo json_encode(["bootstrap" => $site["installed"] ? "Successful" : "", "drupal-version" => "11.5.1", "drush-version" => "13.8.1.0"]);
        break;
      case "php:eval":
        echo json_encode(str_contains($value, "config.storage.export") ? $site["config"] : $site["files"]);
        break;
      case "sql:connect":
        echo "mysql --password='SEC RET' --database='site'\n";
        break;
      case "sql:drop":
        $site = ["tables" => [], "copy" => NULL, "pending" => "", "installed" => FALSE] + $site;
        break;
      case "site:install":
        $site = ["tables" => ["installed"], "installed" => TRUE] + $site;
        break;
      case "maint:set":
        $site["maintenance"] = $value;
        break;
      case "maint:get":
        echo $site["maintenance"] . "\n";
        break;
      case "config:set":
        $site["uuid"] = $arguments[3];
        break;
      case "config:get":
        echo $site["uuid"] . "\n";
        break;
      case "updatedb":
        $site["updates"] = [];
        $site["config"] = $site["config_after_updates"] ?? $site["config"];
        break;
      case "updatedb:status":
        echo $site["updates"] === [] ? "" : json_encode($site["updates"]);
        break;
      case "config:import":
        $site["missing_config"] = [];
        break;
      case "config:status":
        echo $value === "--state=Different" ? $site["different_config"] : implode("\n", $site["missing_config"]);
        break;
      case "pm:install":
        $site["modules"][] = $value;
        break;
      case "pm:list":
        echo json_encode(array_fill_keys($site["modules"], []));
        break;
      case "deploy:hook":
        file_put_contents("fresh.log", getenv("VORTEX_PROVISION_OVERRIDE_DB"));
        $site["hooks"] = [];
        break;
      case "deploy:hook-status":
        echo json_encode($site["hooks"]);
        break;
      case "core:requirements":
        echo $site["errors"];
        break;
      case "sql:query":
        if ($value === "SHOW TABLES") {
          echo implode("\n", $site["tables"]) . "\n";
        }
        elseif (str_starts_with($value, "SHOW TABLES LIKE")) {
          echo $site["copy"] === NULL ? "\n" : "vortex_copy\n";
        }
        elseif (str_starts_with($value, "SELECT table_comment")) {
          echo $site["pending"] . "\n";
        }
        elseif (preg_match("/^ALTER TABLE vortex_copy COMMENT = '(.*)'$/", $value, $matches)) {
          $site["pending"] = $matches[1];
        }
        elseif (str_starts_with($value, "SELECT HEX")) {
          echo strtoupper(bin2hex($site["copy"])) . "\n";
        }
        elseif (preg_match("/0x([0-9a-f]+)/", $value, $matches)) {
          $site["copy"] = hex2bin($matches[1]);
          $site["pending"] = "";
        }
        elseif (str_contains($value, "information_schema.routines")) {
          echo file_exists("other-data") ? "1\n" : "0\n";
        }
        elseif (str_starts_with($value, "CREATE PROCEDURE")) {
          touch("other-data");
        }
        elseif (str_starts_with($value, "SELECT COUNT")) {
          echo $site["has_set_accounts"] ? "0\n" : "2\n";
        }
        elseif (str_ends_with($value, "uid = 0")) {
          $site["has_set_accounts"] = TRUE;
        }
        break;
    }
    file_put_contents("site.json", json_encode($site));
    PHP);

    $this->createProgram('bin/mysql', <<<'PHP'
    if ($argv[1] === "--help") {
      echo "  --binary-mode\n";
      exit;
    }
    file_put_contents("client.log", json_encode(array_slice($argv, 1)) . "\n", FILE_APPEND);
    $sql = stream_get_contents(STDIN);
    preg_match_all("/CREATE TABLE (\w+)/", $sql, $matches);
    $site = json_decode(file_get_contents("site.json"), TRUE);
    file_put_contents("site.json", json_encode(["tables" => $matches[1], "installed" => TRUE, "has_raw_accounts" => !str_contains($sql, "by sanitizer")] + $site));
    PHP);

    $this->createProgram('bin/sanitizer', <<<'PHP'
    $site = json_decode(file_get_contents("site.json"), TRUE);
    file_put_contents("calls.log", json_encode(["sanitizer", ...array_slice($argv, 1)]) . "\n", FILE_APPEND);
    if (in_array("sanitizer", $site["fail"])) {
      exit(4);
    }
    if (!in_array("sanitizer", $site["ignore"])) {
      echo "CREATE TABLE users (id INT);\n-- by sanitizer\n-- Dump completed on: 2026-12-26 09:00:00\n";
    }
    PHP);
  }

  protected function tearDown(): void {
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderSteps')]
  public function testSteps(array $shell, array $options, array $site, ?string $copy, array $expected_steps, string $expected_fresh): void {
    self::envSetMultiple($shell);
    $this->createSite($site, $copy);

    $tester = $this->provision($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame($expected_steps, $this->findPassedSteps($tester));
    $this->assertSame($expected_fresh, file_exists('fresh.log') ? file_get_contents('fresh.log') : '');
    $this->assertStringNotContainsString('SEC RET', $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderSteps(): array {
    $override = ['VORTEX_PROVISION_OVERRIDE_DB' => '1'];
    $fallback = ['VORTEX_PROVISION_FALLBACK_TO_PROFILE' => '1'];
    $profile = ['VORTEX_PROVISION_TYPE' => 'profile'];
    $load_only = ['VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '1'];
    $image = ['VORTEX_DB_IMAGE' => 'org/image:latest', 'CI' => 'true'] + self::REGISTRY;
    $stage = ['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data'];
    $lagoon = ['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_ENVIRONMENT_TYPE' => 'development', 'VORTEX_DB_DIR' => './.data', 'VORTEX_DB_IMAGE' => 'org/image:latest'] + self::REGISTRY;

    $kept = [...self::APPLY, 'disable-maintenance'];
    $raw = ['load-db', ...self::APPLY, 'sanitize-db', 'set-accounts', 'disable-maintenance'];
    $sanitized = ['load-db', ...self::APPLY, 'set-accounts', 'disable-maintenance'];
    $unsanitized = ['load-db', ...$kept];
    $image_steps = array_slice($raw, 1);
    $pending = ['copy' => self::RAW, 'pending' => LoadedCopy::PENDING];
    $no_config = ['files' => ['has_config' => FALSE] + self::SITE['files']];

    return [
      'no site, raw copy' => [[], [], self::NO_SITE, self::RAW, $raw, '1'],
      'no site, sanitized copy' => [[], [], self::NO_SITE, self::SANITIZED, $sanitized, '1'],
      'no site, --keep-db has nothing to keep' => [[], ['--keep-db' => TRUE], self::NO_SITE, self::RAW, $raw, '1'],
      'no site, broken Drush status' => [$load_only, [], self::NO_SITE + ['ignore' => ['status --fields=bootstrap,drupal-version,drush-version']], self::SANITIZED, ['load-db'], ''],
      'site is kept' => [[], [], [], self::RAW, $kept, '0'],
      'site is kept without a copy' => [[], [], [], NULL, $kept, '0'],
      'site is replaced' => [$override, [], [], self::RAW, $raw, '1'],
      'site is replaced on hosting' => [$override + $stage, [], [], self::RAW, $raw, '1'],
      '--keep-db' => [$override, ['--keep-db' => TRUE], [], self::RAW, $kept, '0'],
      '--raw' => [$override, ['--raw' => TRUE], [], self::RAW, $unsanitized, '1'],
      'raw as a variable' => [$override + ['VORTEX_PROVISION_SANITIZE' => '0'], [], [], self::RAW, $unsanitized, '1'],
      'raw as a variable, sanitized copy' => [$override + ['VORTEX_PROVISION_SANITIZE' => '0'], [], [], self::SANITIZED, $unsanitized, '1'],
      '--sanitized' => [$override + ['VORTEX_PROVISION_SANITIZE' => '0'], ['--sanitized' => TRUE], [], self::RAW, $raw, '1'],
      'load only' => [$load_only, [], self::NO_SITE, self::SANITIZED, ['load-db'], ''],
      'load only, raw copy' => [$load_only, [], self::NO_SITE, self::RAW, ['load-db', 'sanitize-db', 'set-accounts'], ''],
      'load only, --raw' => [$load_only, ['--raw' => TRUE], self::NO_SITE, self::RAW, ['load-db'], ''],
      'load only, not sanitized yet' => [$load_only, [], $pending, NULL, ['sanitize-db', 'set-accounts'], ''],
      'site is kept, not sanitized yet' => [[], [], $pending, NULL, [...self::APPLY, 'sanitize-db', 'set-accounts', 'disable-maintenance'], '0'],
      'site is kept, not sanitized yet, --raw' => [[], ['--raw' => TRUE], $pending, NULL, $kept, '0'],
      'Production is never sanitized' => [self::PRODUCTION, [], $pending, NULL, $kept, '0'],
      'load only, site is kept' => [$load_only, [], [], self::RAW, [], ''],
      'fallback without a copy' => [$fallback, [], self::NO_SITE, NULL, ['install-profile'], ''],
      'fallback replaces the site' => [$fallback + $override, [], [], NULL, ['install-profile'], ''],
      'fallback with a copy' => [$fallback, [], self::NO_SITE, self::RAW, $raw, '1'],
      'profile without a site' => [$profile, [], self::NO_SITE, self::SANITIZED, ['install-profile', ...$image_steps], '1'],
      'profile keeps the site' => [$profile, [], [], NULL, $kept, '0'],
      'profile replaces the site' => [$profile + $override, [], [], NULL, ['install-profile', ...$image_steps], '1'],
      'image in CI' => [$image, [], [], self::SANITIZED, $image_steps, '1'],
      'image on Lagoon' => [$lagoon, [], [], NULL, $image_steps, '1'],
      'image without a site' => [$image + $fallback, [], self::NO_SITE, NULL, ['install-profile'], ''],
      'image is ignored on Acquia' => [['VORTEX_DB_IMAGE' => 'org/image'] + $stage, [], [], NULL, $kept, '0'],
      'Production is kept' => [self::PRODUCTION, [], [], self::RAW, $kept, '0'],
      'Production without a site' => [self::PRODUCTION, [], self::NO_SITE, self::RAW, $unsanitized, '1'],
      'Production is replaced by its setting' => [self::PRODUCTION + $override, [], [], self::RAW, $unsanitized, '1'],
      'no maintenance mode' => [['VORTEX_PROVISION_USE_MAINTENANCE_MODE' => '0'], [], [], NULL, array_slice(self::APPLY, 1), '0'],
      'no cache clear after the updates' => [['VORTEX_PROVISION_CACHE_REBUILD_AFTER_DB_UPDATE_SKIP' => '1'], [], [], NULL, array_values(array_diff($kept, ['clear-cache-after-update'])), '0'],
      'no configuration' => [[], [], $no_config, NULL, array_values(array_diff($kept, ['set-site-uuid', 'import-config'])), '0'],
      'no configuration to check' => [['VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_PROVISION' => '1'], [], $no_config, NULL, array_values(array_diff($kept, ['set-site-uuid', 'import-config'])), '0'],
      'no system.site' => [[], [], ['files' => ['uuid' => NULL] + self::SITE['files']], NULL, array_values(array_diff($kept, ['set-site-uuid'])), '0'],
      'both checks' => [['VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_PROVISION' => '1', 'VORTEX_PROVISION_VERIFY_STATUS_REPORT' => '1'], [], [], NULL, [...$kept, 'check-config', 'check-status'], '0'],
    ];
  }

  #[DataProvider('dataProviderCopiedByAcquia')]
  public function testCopiedByAcquia(array $shell, ?array $note, array $site, array $expected_steps, string $expected_name, string $expected_fresh): void {
    $environment = $shell['AH_SITE_ENVIRONMENT'] ?? 'test';
    self::envSetMultiple($shell + ['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data', 'VORTEX_PROVISION_COPIED_FROM' => 'prod']);
    // A copy that was pulled earlier must not replace the database.
    $this->createSite($site, self::RAW);
    $path = $this->createNote($environment, $note);

    $tester = $this->provision(['--yes' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame($expected_steps, $this->findPassedSteps($tester));
    $this->assertFileDoesNotExist($path);
    $this->assertStringContainsString('kept, and counts as loaded: Acquia copied it from ', $tester->getDisplay());
    $this->assertSame($expected_fresh, file_exists('fresh.log') ? file_get_contents('fresh.log') : '');

    $site = $this->readSite();
    $this->assertIsString($site['copy']);
    $this->assertMatchesRegularExpression('/^db\.' . $expected_name . '\.\d{8}-\d{6}\.sql$/D', $site['copy']);
    $this->assertSame('', $site['pending']);
  }

  public static function dataProviderCopiedByAcquia(): array {
    $apply = [...self::APPLY, 'sanitize-db', 'set-accounts', 'disable-maintenance'];
    $sanitized = ['remember-copy', ...$apply];
    $raw = ['remember-copy', ...self::APPLY, 'disable-maintenance'];

    return [
      'no note' => [[], NULL, [], $sanitized, 'prod\.sanitized', '1'],
      'sanitized' => [[], ['mark' => 'sanitized'], [], ['remove-note', ...$sanitized], 'prod\.sanitized', '1'],
      'expired' => [[], ['expires' => 1], [], ['remove-note', ...$sanitized], 'prod\.sanitized', '1'],
      'other environment' => [[], ['environment' => 'dev'], [], ['remove-note', ...$sanitized], 'prod\.sanitized', '1'],
      'raw' => [[], [], [], ['remove-note', ...$raw], 'prod\.raw', '1'],
      'raw, from a database that was not sanitized yet' => [[], [], ['copy' => self::RAW, 'pending' => LoadedCopy::PENDING], ['remove-note', ...$raw], 'prod\.raw', '1'],
      'Production' => [['AH_SITE_ENVIRONMENT' => 'prod', 'VORTEX_PROVISION_COPIED_FROM' => 'test'], NULL, [], $raw, 'stage\.raw', '1'],
      'the setting does not keep real data' => [['VORTEX_PROVISION_SANITIZE' => '0'], NULL, [], $sanitized, 'prod\.sanitized', '1'],
      'the setting does not replace the database' => [['VORTEX_PROVISION_OVERRIDE_DB' => '1'], NULL, [], $sanitized, 'prod\.sanitized', '1'],
      'profile' => [['VORTEX_PROVISION_TYPE' => 'profile', 'VORTEX_PROVISION_OVERRIDE_DB' => '1'], NULL, [], $sanitized, 'prod\.sanitized', '1'],
      'site that does not start yet' => [['VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '1'], NULL, ['installed' => FALSE], ['remember-copy', 'sanitize-db', 'set-accounts'], 'prod\.sanitized', ''],
    ];
  }

  #[DataProvider('dataProviderCopiedByAcquiaRefused')]
  public function testCopiedByAcquiaRefused(array $shell, array $options, array $site, string $expected): void {
    self::envSetMultiple($shell + ['VORTEX_DB_DIR' => './.data', 'VORTEX_PROVISION_COPIED_FROM' => 'prod']);
    $this->createSite($site, self::RAW);

    $tester = $this->provision(['--yes' => TRUE] + $options);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame([], $this->readChanges());
  }

  public static function dataProviderCopiedByAcquiaRefused(): array {
    $stage = ['AH_SITE_ENVIRONMENT' => 'test'];

    return [
      'not on Acquia' => [[], [], [], 'VORTEX_PROVISION_COPIED_FROM works only on Acquia.'],
      '--from' => [$stage + self::DEPOT, ['--from' => 'depot'], [], 'VORTEX_PROVISION_COPIED_FROM cannot be used with --from'],
      'empty database' => [$stage, [], self::NO_SITE, 'Acquia copied the database from "prod", but it has no tables. Nothing was changed.'],
    ];
  }

  public function testCopiedByAcquiaDryRunKeepsNote(): void {
    self::envSetMultiple(['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data', 'VORTEX_PROVISION_COPIED_FROM' => 'prod']);
    $this->createSite();
    $path = $this->createNote('test', []);

    $this->assertSame(0, $this->provision(['--dry-run' => TRUE])->getStatusCode());
    $this->assertFileExists($path);
    $this->assertNull($this->readSite()['copy']);
  }

  public function testCopiedByAcquiaIsSanitizedAfterFailure(): void {
    self::envSetMultiple(['AH_SITE_ENVIRONMENT' => 'test', 'VORTEX_DB_DIR' => './.data', 'VORTEX_PROVISION_COPIED_FROM' => 'prod']);
    $this->createSite(['fail' => ['updatedb']]);

    $this->assertSame(1, $this->provision(['--yes' => TRUE])->getStatusCode());
    $this->assertSame(LoadedCopy::PENDING, $this->readSite()['pending']);

    // The next deployment does not know about the copy.
    self::envUnset('VORTEX_PROVISION_COPIED_FROM');
    file_put_contents('site.json', json_encode(['fail' => []] + $this->readSite(), JSON_THROW_ON_ERROR));
    $tester = $this->provision(['--yes' => TRUE, '--keep-db' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertContains('sanitize-db', $this->findPassedSteps($tester));
  }

  public function testCommands(): void {
    self::envSetMultiple([
      'DRUPAL_ADMIN_EMAIL' => "o'admin@example.com",
      'VORTEX_PROVISION_UPDATE_DB_OPTIONS' => '--uri="http://my site" --debug',
      'VORTEX_PROVISION_LOAD_DB_OPTIONS' => "--local-infile=1 --database=other '--init-command=SET x; y'",
    ]);
    $this->createSite(self::NO_SITE, self::RAW);

    $tester = $this->provision();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame([
      ['sql:drop'],
      ['maint:set', '1'],
      ['config:set', 'system.site', 'uuid', self::UUID],
      ['updatedb', '--no-cache-clear', '--uri=http://my site', '--debug'],
      ['cache:rebuild'],
      ['config:import'],
      ['cache:rebuild'],
      ['pm:install', 'deploy_steps'],
      ['pm:install', 'ys_base'],
      ['pm:install', 'ys_migrate'],
      ['deploy:hook'],
      ['sanitizer', 'export', 'db', '--profile=site', '--exclude-tables=vortex_copy', '--structure-tables=cache*'],
      ['sql:drop'],
      ['sql:query', "UPDATE users_field_data SET name = '', mail = '' WHERE uid = 0"],
      ['sql:query', "UPDATE users_field_data SET mail = 'o''admin@example.com' WHERE uid = 1"],
      ['sql:query', "SELECT COUNT(*) FROM users_field_data WHERE (uid = 0 AND (name <> '' OR mail <> '')) OR (uid = 1 AND mail <> 'o''admin@example.com')"],
      ['maint:set', '0'],
    ], $this->readChanges());
    $this->assertSame(self::RAW_AS_SANITIZED, $this->readSite()['copy']);

    // The client uses the last value of an option.
    $this->assertStringEqualsFile('client.log', '["--local-infile=1","--database=other","--init-command=SET x; y","--password=SEC RET","--database=site","--binary-mode","--local-infile=0"]' . "\n" . '["--password=SEC RET","--database=site","--binary-mode","--local-infile=0"]' . "\n");
  }

  #[DataProvider('dataProviderImports')]
  public function testImports(array $shell, array $modules, int $expected): void {
    self::envSetMultiple($shell);
    $this->createSite(['modules' => $modules]);

    $this->assertSame(0, $this->provision()->getStatusCode());
    $this->assertCount($expected, array_keys($this->readChanges(), ['config:import'], TRUE));
  }

  public static function dataProviderImports(): array {
    $repeat = ['VORTEX_PROVISION_CONFIG_IMPORT_REPEAT' => '1'];

    return [
      'once' => [[], ['system'], 1],
      'repeated' => [$repeat, ['system'], 2],
      'config_split' => [[], ['system', 'config_split'], 2],
      'repeated with config_split' => [$repeat, ['system', 'config_split'], 3],
    ];
  }

  #[DataProvider('dataProviderInstall')]
  public function testInstall(array $shell, array $site, array $expected_arguments, array $expected_modules, string $expected_output): void {
    self::envSetMultiple(['DRUPAL_SITE_NAME' => 'My "site"', 'DRUPAL_SITE_EMAIL' => 'site@example.com', 'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '1'] + $shell);
    $this->createSite($site + self::NO_SITE);

    $tester = $this->provision();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringContainsString($expected_output, $tester->getDisplay());

    $changes = $this->readChanges();
    $this->assertSame(['sql:drop'], $changes[0]);
    $this->assertMatchesRegularExpression('/^--account-pass=[0-9a-f]{32}$/', $changes[1][5]);
    $this->assertStringNotContainsString(str_replace('--account-pass=', '', $changes[1][5]), $tester->getDisplay() . $tester->getErrorOutput());
    unset($changes[1][5]);
    $this->assertSame([
      'site:install',
      $shell['DRUPAL_PROFILE'] ?? 'standard',
      '--site-name=My "site"',
      '--site-mail=site@example.com',
      '--account-name=admin',
      'install_configure_form.enable_update_status_module=NULL',
      'install_configure_form.enable_update_status_emails=NULL',
      ...$expected_arguments,
    ], array_values($changes[1]));
    $this->assertSame($expected_modules, array_slice($changes, 2));
  }

  public static function dataProviderInstall(): array {
    $profile = ['VORTEX_PROVISION_TYPE' => 'profile'];
    $fallback = ['VORTEX_PROVISION_FALLBACK_TO_PROFILE' => '1'];
    $files = self::SITE['files'];

    return [
      'profile' => [$profile, [], ['--existing-config'], [], '[ OK ] install-profile'],
      'profile without configuration' => [$profile, ['files' => ['has_config' => FALSE] + $files], [], [], '[ OK ] install-profile'],
      'profile with more' => [
        $profile + ['DRUPAL_PROFILE' => 'minimal', 'DRUPAL_ADMIN_EMAIL' => 'admin@example.com', 'VORTEX_PROVISION_INSTALL_PROFILE_OPTIONS' => '--locale=en'],
        [],
        ['--account-mail=admin@example.com', '--existing-config', '--locale=en'],
        [],
        '[ OK ] install-profile',
      ],
      'profile with a database that cannot be dropped' => [$profile, ['fail' => ['sql:drop']], ['--existing-config'], [], 'Drush command "sql:drop" failed with exit code 4.'],
      'fallback' => [$fallback, [], [], [['pm:install', 'shield']], '[ OK ] install-profile'],
      'fallback without Shield' => [$fallback, ['files' => ['has_shield' => FALSE] + $files], [], [], 'Shield is not available, so the site is not protected.'],
    ];
  }

  #[DataProvider('dataProviderRefused')]
  public function testRefused(array $shell, array $options, array $site, ?string $copy, string $expected): void {
    self::envSetMultiple($shell);
    $this->createSite($site, $copy);
    $before = $this->readSite();

    $tester = $this->provision($options);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame([], $this->readChanges());
    $this->assertSame($before, $this->readSite());
  }

  public static function dataProviderRefused(): array {
    $override = ['VORTEX_PROVISION_OVERRIDE_DB' => '1'];
    $files = self::SITE['files'];

    return [
      'no copy' => [[], [], self::NO_SITE, NULL, 'There is no pulled copy in ./.data. Run "vortex pull db" first, add --from, or set VORTEX_PROVISION_FALLBACK_TO_PROFILE=1'],
      'no copy to replace the site with' => [$override, [], [], NULL, 'There is no pulled copy in ./.data.'],
      '--raw with a sanitized copy' => [$override, ['--raw' => TRUE], [], self::SANITIZED, './.data/' . self::SANITIZED . ' is sanitized, and --raw needs real data. Run "vortex pull db --raw" first'],
      'incomplete copy' => [$override, [], [], self::SANITIZED . ':cut', 'is not complete'],
      'both marks' => [[], ['--raw' => TRUE, '--sanitized' => TRUE], [], NULL, '--sanitized and --raw cannot be used together: each one sets VORTEX_PROVISION_SANITIZE.'],
      'wrong type' => [['VORTEX_PROVISION_TYPE' => 'dump'], [], [], NULL, 'VORTEX_PROVISION_TYPE must be database or profile, but it is "dump".'],
      'age without --from' => [[], ['--max-age-hours' => '24'], [], NULL, '--max-age-hours needs --from.'],
      'options of a step that takes none' => [['VORTEX_PROVISION_SANITIZE_DB_OPTIONS' => '--x'], [], [], NULL, 'VORTEX_PROVISION_SANITIZE_DB_OPTIONS is not used: no step takes it.'],
      'image without a site' => [['CI' => 'true'] + self::REGISTRY, [], self::NO_SITE, self::RAW, 'The database that came with the image org/image has no working site. Nothing was changed.'],
      'image without a depot' => [['VORTEX_DB_IMAGE' => 'org/image'], [], [], NULL, 'VORTEX_DB_IMAGE needs a registry depot. Set VORTEX_DB_DEPOT, or a numbered one, to "registry".'],
      'image of another depot' => [['VORTEX_DB_IMAGE' => 'org/other'] + self::REGISTRY, [], [], NULL, 'VORTEX_DB_IMAGE is "org/other", but VORTEX_DB_DEPOT_REGISTRY_HOST and VORTEX_DB_DEPOT_REGISTRY_REPOSITORY name "docker.io/org/image".'],
      'image without Docker' => [self::REGISTRY, [], [], NULL, 'Database images need Docker, which is not available here.'],
      'image on Production' => [
        ['LAGOON_ENVIRONMENT_TYPE' => 'production', 'VORTEX_DB_DIR' => './.data', 'VORTEX_DB_IMAGE' => 'org/image'],
        [],
        [],
        NULL,
        "VORTEX_DB_IMAGE has a value on Production, so Production's database would come from a depot. Set it to an empty value in the variables of the Production environment. [image-production]",
      ],
      'image without a registry' => [['VORTEX_DB_IMAGE' => 'org/image', 'VORTEX_DB_STORAGE' => 'image', 'CI' => 'true'], [], [], NULL, 'to "registry". [image-no-registry]'],
      'Production that does not start' => [self::PRODUCTION, [], ['installed' => FALSE], self::RAW, "Production's database has tables, but the site does not start. Nothing was changed."],
      'Production that cannot be read' => [self::PRODUCTION, [], ['fail' => ['status', 'sql:query']], self::RAW, 'Drush command "sql:query" failed with exit code 4.'],
      'no configuration directory in the settings' => [[], [], ['files' => ['config_setting' => ''] + $files], NULL, 'Config directory was not found in the Drupal settings.'],
      'missing configuration directory' => [[], [], ['files' => ['config_dir' => ''] + $files], NULL, 'Config directory "../config/default" does not exist.'],
      'no UUID' => [[], [], ['files' => ['uuid' => ''] + $files], NULL, 'Could not read site UUID from /app/config/default/system.site.yml.'],
      'no Drush' => [[], [], ['fail' => ['status', 'php:eval']], NULL, 'Drush command "php:eval" failed with exit code 4.'],
      'Drush without JSON' => [[], [], ['files' => 'text'], NULL, 'Drush command "php:eval" printed no JSON.'],
    ];
  }

  #[DataProvider('dataProviderFailedStep')]
  public function testFailedStep(array $shell, array $site, string $expected_step, string $expected): void {
    self::envSetMultiple(['VORTEX_PROVISION_OVERRIDE_DB' => '1'] + $shell);
    $this->createSite($site, self::RAW);

    $tester = $this->provision();

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString('[FAIL] ' . $expected_step . PHP_EOL, $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringNotContainsString('--account-pass', $tester->getErrorOutput());
  }

  public static function dataProviderFailedStep(): array {
    $profile = ['VORTEX_PROVISION_TYPE' => 'profile'];
    $check_updates = ['VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_UPDATE' => '1'];
    $check_config = ['VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_PROVISION' => '1'];
    $check_status = ['VORTEX_PROVISION_VERIFY_STATUS_REPORT' => '1'];

    return [
      'load' => [[], ['fail' => ['sql:drop']], 'load-db', 'Drush command "sql:drop" failed with exit code 4.'],
      'load with a name of a database' => [['VORTEX_PROVISION_LOAD_DB_OPTIONS' => '--compress other'], [], 'load-db', '"other" is not an option of the database client.'],
      'install' => [$profile, ['fail' => ['site:install']], 'install-profile', 'Drush command "site:install" failed with exit code 4.'],
      'updates' => [[], ['fail' => ['updatedb']], 'update-db', 'Drush command "updatedb" failed with exit code 4.'],
      'updates that change configuration' => [
        $check_updates,
        ['config_after_updates' => ['system.site' => 'c', 'views.view.added' => 'd']],
        'update-db',
        'Configuration was changed by database updates: system.site, views.view.added, views.view.content. Review the update hooks',
      ],
      'sanitizing' => [[], ['fail' => ['sanitizer']], 'sanitize-db', 'sanitizer failed with exit code 4. The database was not changed.'],
      'sanitizing that writes nothing' => [[], ['ignore' => ['sanitizer']], 'sanitize-db', 'is empty. The database was not changed.'],
      'changed configuration' => [
        $check_config,
        ['different_config' => "core.extension\nviews.view.content\n"],
        'check-config',
        'Configuration was changed by post-provision operations: core.extension, views.view.content. Review the changes',
      ],
      'errors in the status report' => [$check_status, ['errors' => "Database updates\nFile system\n"], 'check-status', "The status report has errors: Database updates, File system. Review them with 'drush core:requirements'."],
      'status report that cannot be read' => [$check_status, ['fail' => ['core:requirements']], 'check-status', 'Drush command "core:requirements" failed with exit code 4.'],
    ];
  }

  #[DataProvider('dataProviderContracts')]
  public function testContracts(array $shell, string $ignored, string $expected_step, string $expected): void {
    self::envSetMultiple(['VORTEX_PROVISION_OVERRIDE_DB' => '1'] + $shell);
    $this->createSite(['ignore' => [$ignored]], self::RAW);

    $tester = $this->provision();

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString('[FAIL] ' . $expected_step . PHP_EOL, $tester->getDisplay());
    $this->assertStringContainsString('Expected after the step: ' . $expected, $tester->getErrorOutput());
  }

  public static function dataProviderContracts(): array {
    return [
      'install-profile' => [['VORTEX_PROVISION_TYPE' => 'profile'], 'site:install', 'install-profile', 'the site starts.'],
      'enable-maintenance' => [[], 'maint:set 1', 'enable-maintenance', 'maintenance mode is on.'],
      'set-site-uuid' => [[], 'config:set', 'set-site-uuid', 'the UUID of the site is ' . self::UUID . '.'],
      'update-db' => [[], 'updatedb', 'update-db', 'no database update is left.'],
      'import-config' => [[], 'config:import', 'import-config', 'the site has every configuration item of the code.'],
      'enable-modules' => [[], 'pm:install ys_base', 'enable-modules', 'deploy_steps, ys_base, ys_migrate are enabled.'],
      'run-deploy-hooks' => [[], 'deploy:hook', 'run-deploy-hooks', 'no deploy hook is left.'],
      'set-accounts' => [[], "sql:query UPDATE users_field_data SET name = '', mail = '' WHERE uid = 0", 'set-accounts', 'user 0 has no name and no email address.'],
      'disable-maintenance' => [[], 'maint:set 0', 'disable-maintenance', 'maintenance mode is off.'],
    ];
  }

  #[DataProvider('dataProviderRunAfterFailure')]
  public function testRunAfterFailure(string $failed): void {
    self::envSet('VORTEX_PROVISION_OVERRIDE_DB', '1');
    $this->createSite(['fail' => [$failed]], self::RAW);

    $this->assertSame(1, $this->provision()->getStatusCode());
    $site = $this->readSite();
    $this->assertSame(LoadedCopy::PENDING, $site['pending']);
    $this->assertTrue($site['has_raw_accounts']);

    // The next run keeps the database, and still has to sanitize it.
    $this->createSite(['fail' => [], 'installed' => TRUE] + $site);
    $tester = $this->provision(['--keep-db' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('kept, and sanitized, because an earlier run stopped before that', $tester->getDisplay());
    $this->assertFalse($this->readSite()['has_raw_accounts']);
    $this->assertSame('', $this->readSite()['pending']);
  }

  public static function dataProviderRunAfterFailure(): array {
    return [
      'load' => ['sql:drop'],
      'updates' => ['updatedb'],
      'sanitizing' => ['sanitizer'],
    ];
  }

  public function testEveryStepHasContract(): void {
    self::envSetMultiple(['VORTEX_PROVISION_OVERRIDE_DB' => '1', 'VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_UPDATE' => '1', 'VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_PROVISION' => '1', 'VORTEX_PROVISION_VERIFY_STATUS_REPORT' => '1']);
    $this->createSite([], self::RAW);
    $tester = $this->provision(['--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['load-db', ...self::APPLY, 'sanitize-db', 'set-accounts', 'disable-maintenance', 'check-config', 'check-status'], array_keys($this->command->getSteps()));
    $this->assertSame([], $this->readChanges());

    foreach ($this->command->getSteps() as $step) {
      $this->assertInstanceOf(Contract::class, $step->contract, $step->name);
    }

    $display = (string) preg_replace('/ +/', ' ', $tester->getDisplay());

    foreach (['Data sanitized', 'Database loaded from ./.data/' . self::RAW, 'Site found', 'Configuration /app/config/default', 'Environment local', 'Drupal 11.5.1', 'Drush 13.8.1.0', 'The approval level is "confirm".'] as $expected) {
      $this->assertStringContainsString($expected, $display);
    }
  }

  #[DataProvider('dataProviderSanitizedName')]
  public function testSanitizedName(array $shell, array $site, ?string $copy, string $expected): void {
    self::envSetMultiple($shell);
    $this->createSite($site, $copy);

    $this->assertSame(0, $this->provision()->getStatusCode());

    $site = $this->readSite();
    $this->assertIsString($site['copy']);
    $this->assertMatchesRegularExpression('/^' . $expected . '$/D', $site['copy']);
    $this->assertFalse($site['has_raw_accounts']);
    $this->assertSame([], glob('.data/.sanitize-*'));

    // The next run has nothing to sanitize.
    $this->assertNotContains('sanitize-db', $this->findPassedSteps($this->provision(['--keep-db' => TRUE])));
  }

  public static function dataProviderSanitizedName(): array {
    $override = ['VORTEX_PROVISION_OVERRIDE_DB' => '1'];
    $local = 'db\.local\.sanitized\.\d{8}-\d{6}\.sql';

    return [
      'raw copy' => [$override, [], self::RAW, preg_quote(self::RAW_AS_SANITIZED, '/')],
      'profile' => [$override + ['VORTEX_PROVISION_TYPE' => 'profile'], [], NULL, $local],
      'earlier run' => [[], ['copy' => self::RAW, 'pending' => LoadedCopy::PENDING], NULL, preg_quote(self::RAW_AS_SANITIZED, '/')],
    ];
  }

  #[DataProvider('dataProviderRecordsOtherData')]
  public function testRecordsOtherData(array $shell, bool $expected): void {
    self::envSetMultiple($shell + ['VORTEX_PROVISION_OVERRIDE_DB' => '1']);
    $this->createSite(['tables' => [], 'installed' => FALSE], self::RAW_AS_SANITIZED);

    $tester = $this->provision();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(self::RAW_AS_SANITIZED, $this->readSite()['copy']);
    $this->assertSame($expected, file_exists('other-data'));
  }

  public static function dataProviderRecordsOtherData(): array {
    return [
      'updates and deploy hooks run' => [[], TRUE],
      'only the load runs' => [['VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '1'], FALSE],
    ];
  }

  #[DataProvider('dataProviderScripts')]
  public function testScripts(string $name, string $script, int $expected_code, string $expected): void {
    self::envSetMultiple(['VORTEX_PROVISION_OVERRIDE_DB' => '1', 'VORTEX_PROVISION_VERIFY_STATUS_REPORT' => '1']);
    $this->createSite([], self::RAW);
    mkdir('scripts/vortex/provision', 0755, TRUE);
    file_put_contents('scripts/vortex/provision/' . $name, $script);

    $tester = $this->provision();

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderScripts(): array {
    $broken = 'replaced the step "%s" and broke its contract. Expected after the step: %s';

    return [
      'sanitizes in another way' => ['sanitize-db.sh', './vendor/bin/drush -y sql:query "0x$(printf %s "$VORTEX_STEP_COPY" | php -r \'echo bin2hex(stream_get_contents(STDIN));\')"', 0, '[ OK ] sanitize-db'],
      'does not sanitize' => ['sanitize-db.sh', 'exit 0', 1, sprintf($broken, 'sanitize-db', 'the database has tables, and the table vortex_copy has the name of the sanitized copy.')],
      'gets the dump' => ['load-db.before.sh', 'echo "$VORTEX_STEP_FILE and $VORTEX_STEP_COPY"', 0, './.data/' . self::RAW . ' and ' . self::RAW],
      'does not load' => ['load-db.sh', 'exit 0', 1, sprintf($broken, 'load-db', 'the database has tables, and the table vortex_copy has the name ' . self::RAW)],
      'gets the UUID' => ['set-site-uuid.before.sh', 'echo "uuid: $VORTEX_STEP_UUID"', 0, 'uuid: ' . self::UUID],
      'gets the modules' => ['enable-modules.before.sh', 'echo "modules: $VORTEX_STEP_MODULES"', 0, 'modules: deploy_steps ys_base ys_migrate'],
      'knows that the database is fresh' => ['run-deploy-hooks.after.sh', 'echo "fresh: $VORTEX_PROVISION_OVERRIDE_DB"', 0, 'fresh: 1'],
      'replaces a check' => ['check-status.sh', 'exit 0', 0, '[ OK ] check-status'],
    ];
  }

  #[DataProvider('dataProviderIgnoredStatus')]
  public function testIgnoredStatus(string $ignored, array $expected): void {
    self::envSetMultiple(['VORTEX_PROVISION_VERIFY_STATUS_REPORT' => '1', 'VORTEX_PROVISION_VERIFY_STATUS_REPORT_EXCLUDE' => $ignored]);
    $this->createSite();

    $tester = $this->provision();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $calls = array_map(static fn(string $line): array => (array) json_decode($line, TRUE), file('calls.log', FILE_IGNORE_NEW_LINES) ?: []);
    $calls = array_values(array_filter($calls, static fn(array $call): bool => in_array('core:requirements', $call, TRUE)));
    $this->assertNotSame([], $calls);
    $this->assertSame($expected, array_values(array_filter($calls[0], static fn(mixed $argument): bool => is_string($argument) && str_starts_with($argument, '--ignore'))));
  }

  public static function dataProviderIgnoredStatus(): array {
    return [
      'none' => ['', []],
      'several' => ['cron,update_core', ['--ignore=cron,update_core']],
    ];
  }

  public function testScriptCannotReplaceCheck(): void {
    self::envSet('VORTEX_PROVISION_VERIFY_STATUS_REPORT', '1');
    $this->createSite(['errors' => "File system\n"]);
    mkdir('scripts/vortex/provision', 0755, TRUE);
    file_put_contents('scripts/vortex/provision/check-status.sh', 'exit 0');

    $tester = $this->provision();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('The status report has errors: File system.', $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderFrom')]
  public function testFrom(array $shell, array $options, array $site, array $names, string $expected_name, array $expected_steps): void {
    self::envSetMultiple(self::DEPOT + $shell);
    $this->createSite($site);
    $this->respondWithList(array_values($names));
    $this->http->responses[] = new HttpResponse(200, self::SANITIZED_SQL);

    $tester = $this->provision($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame(['download-copy', 'load-db', ...self::APPLY, ...$expected_steps, 'disable-maintenance'], $this->findPassedSteps($tester));
    $this->assertStringEqualsFile('.data/' . $expected_name, self::SANITIZED_SQL);
    $this->assertSame(in_array('sanitize-db', $expected_steps, TRUE) ? self::RAW_AS_SANITIZED : $expected_name, $this->readSite()['copy']);
    $this->assertStringNotContainsString('SECRET', $tester->getDisplay());
    $this->assertMatchesRegularExpression('/From +depot \(s3\)/', $tester->getDisplay());
  }

  public static function dataProviderFrom(): array {
    $from = ['--from' => 'depot'];
    $names = [self::RAW, self::SANITIZED];

    return [
      'sanitized copy' => [[], $from, [], $names, self::SANITIZED, ['set-accounts']],
      'as a variable' => [['VORTEX_PROVISION_FROM' => 'depot'], [], [], $names, self::SANITIZED, ['set-accounts']],
      'another place than the usual one' => [['VORTEX_DB_PULL_FROM' => 'depot2'], $from, [], $names, self::SANITIZED, ['set-accounts']],
      '--raw' => [[], $from + ['--raw' => TRUE], [], $names, self::RAW, []],
      'raw copy that is sanitized here' => [['VORTEX_DB_PULL_SANITIZE' => '0'], $from, [], $names, self::RAW, ['sanitize-db', 'set-accounts']],
      'young enough' => [[], $from + ['--max-age-hours' => '1000000'], [], $names, self::SANITIZED, ['set-accounts']],
      'instead of the profile' => [['VORTEX_PROVISION_TYPE' => 'profile'], $from, [], $names, self::SANITIZED, ['set-accounts']],
      'instead of the image' => [['VORTEX_DB_IMAGE' => 'org/image'], $from, [], $names, self::SANITIZED, ['set-accounts']],
      'Production without a site' => [self::PRODUCTION, $from, self::NO_SITE, $names, self::SANITIZED, []],
    ];
  }

  public function testNewNeedsFrom(): void {
    $this->createSite();

    $tester = $this->provision(['--new' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('--new needs --from.', $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderFromEnvironment')]
  public function testFromEnvironment(array $options, bool $has_terminal, int $expected_code, string $expected): void {
    self::envSetMultiple(['VORTEX_HOSTING' => 'lagoon', 'VORTEX_HOSTING_LAGOON_PROJECT' => 'mysite', 'VORTEX_HOSTING_LAGOON_SSH_FILE' => '', 'VORTEX_DB_PULL_FROM' => 'depot'] + self::DEPOT);
    mkdir('web/sites/default/includes', 0777, TRUE);
    copy(dirname(__DIR__, 2) . '/Fixtures/settings.environment.php', 'web/sites/default/includes/settings.environment.php');
    $environments = array_map(static fn(string $name): array => ['name' => $name, 'environmenttype' => $name === 'main' ? 'production' : 'development', 'deploytype' => 'branch'], ['main', 'release/1', 'release/2']);
    $dump = ['id' => 7, 'name' => 'Drush sql-dump', 'status' => 'complete', 'created' => gmdate('Y-m-d H:i:s', time() - 60)];
    $this->createFakeCli('bin/lagoon', ['data' => $environments], ['data' => [$dump]], ['taskById' => ['files' => [['download' => 'https://example.com/dump.gz']]]]);
    $this->createProgram('bin/ssh-keygen', 'echo "found\n";');
    $this->http->responses[] = new HttpResponse(200, (string) gzencode(self::SANITIZED_SQL));
    $this->createSite();

    if ($has_terminal) {
      $this->promptyInput(self::KEY_ENTER . 'y' . self::KEY_ENTER);
    }

    $tester = $this->provision($options + ['--raw' => NULL], $has_terminal);
    $this->promptyTearDown();

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame($expected_code === 0 && !isset($options['--dry-run']), is_string($this->readSite()['copy']));
  }

  public static function dataProviderFromEnvironment(): array {
    return [
      'Production' => [['--from' => 'prod', '--yes' => TRUE], FALSE, 0, 'from main (production)'],
      'data flow of the project' => [['--from' => 'prod', '--dry-run' => TRUE], FALSE, 0, 'yes, this pull is not part of the data flow (sanitized push)'],
      'several environments' => [['--from' => 'stage'], FALSE, 1, 'vendor/bin/vortex provision --raw --from=release/1'],
      'several environments in a terminal' => [['--from' => 'stage'], TRUE, 0, 'from release/1 (stage)'],
      'no environment' => [['--from' => 'pr-9'], FALSE, 1, 'No environment matches "pr-9". The hosting has:'],
    ];
  }

  #[DataProvider('dataProviderFromRefused')]
  public function testFromRefused(array $shell, array $options, array $names, string $expected): void {
    self::envSetMultiple(self::DEPOT + $shell);
    $this->createSite();
    $this->respondWithList(array_values($names));

    $tester = $this->provision($options + ['--from' => 'depot']);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertLessThanOrEqual(1, count($this->http->requests), 'Nothing is downloaded.');
    $this->assertSame([], $this->readChanges());
  }

  public static function dataProviderFromRefused(): array {
    return [
      'with --keep-db' => [[], ['--keep-db' => TRUE], [self::SANITIZED], 'The options --from and --keep-db cannot be used together.'],
      'Production with a site' => [self::PRODUCTION, [], [self::SANITIZED], 'Production has a site already, so --from cannot be used there.'],
      'Production with a site and its setting' => [self::PRODUCTION + ['VORTEX_PROVISION_OVERRIDE_DB' => '1'], [], [self::SANITIZED], 'Production has a site already, so --from cannot be used there.'],
      'empty depot' => [[], [], [], 'There is no sanitized copy of the database in depot (s3).'],
      'only raw' => [[], [], [self::RAW], 'There is no sanitized copy of the database in depot (s3), only raw ones.'],
      '--raw, only sanitized' => [[], ['--raw' => TRUE], [self::SANITIZED], 'There is no raw copy of the database in depot (s3), only sanitized ones.'],
      'too old' => [[], ['--max-age-hours' => '0'], [str_replace('2026', '2020', self::SANITIZED)], 'The newest sanitized copy in depot (s3) is older than 0 hours'],
      'unknown place' => [[], ['--from' => 'depot4'], [], '"depot4" is not configured: VORTEX_DB_DEPOT4 is not set.'],
      'new copy from a depot' => [[], ['--new' => TRUE], [], '--new needs an environment, but "depot" is a depot.'],
      'between Acquia environments' => [
        ['VORTEX_HOSTING' => 'acquia', 'AH_SITE_ENVIRONMENT' => 'dev', 'VORTEX_DB_DIR' => './.data'],
        ['--from' => 'prod'],
        [],
        'vendor/bin/vortex @dev provision --from=prod',
      ],
      'wrong age' => [[], ['--max-age-hours' => 'day'], [], 'VORTEX_DB_PULL_MAX_AGE_HOURS must be a whole number, but it is "day" (command line).'],
      'in .env' => [['VORTEX_PROVISION_FROM' => 'depot', '.env' => "VORTEX_PROVISION_FROM=depot\n"], [], [], 'VORTEX_PROVISION_FROM'],
    ];
  }

  #[DataProvider('dataProviderUnclearProduction')]
  public function testUnclearProduction(array $shell, bool $is_warned): void {
    self::envSetMultiple(['LAGOON_GIT_BRANCH' => 'develop', 'LAGOON_ENVIRONMENT_TYPE' => 'development', 'VORTEX_DB_DIR' => './.data'] + $shell);
    $this->createSite();

    $tester = $this->provision(['--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($is_warned, str_contains($tester->getDisplay(), 'Warning (production-unclear)'), $tester->getDisplay());
  }

  public static function dataProviderUnclearProduction(): array {
    return [
      'project names another environment' => [['VORTEX_ENVIRONMENT_PROD' => 'develop'], TRUE],
      'both agree' => [['VORTEX_ENVIRONMENT_PROD' => 'main'], FALSE],
      'skipped' => [['VORTEX_ENVIRONMENT_PROD' => 'develop', 'VORTEX_PROVISION_SKIP' => '1'], FALSE],
      'ignored' => [['VORTEX_ENVIRONMENT_PROD' => 'develop', 'VORTEX_CHECK_IGNORE' => 'production-unclear'], FALSE],
    ];
  }

  public function testPublicCache(): void {
    self::envSetMultiple(self::DEPOT + ['CI' => 'true', 'GITHUB_EVENT_PATH' => 'event.json', 'VORTEX_DB_PULL_SANITIZE' => '0']);
    file_put_contents('event.json', '{"repository": {"private": false}}');
    $this->createSite();
    $this->respondWithList([self::RAW]);

    $tester = $this->provision(['--from' => 'depot']);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString('[cache-public]', $tester->getErrorOutput());
    $this->assertSame([], $this->readChanges());
  }

  #[DataProvider('dataProviderConfirm')]
  public function testConfirm(string $answer, int $expected_code): void {
    self::envSet('VORTEX_PROVISION_OVERRIDE_DB', '1');
    $this->createSite([], self::RAW);

    $this->promptyInput($answer . self::KEY_ENTER);
    $tester = $this->provision([], TRUE);
    $this->promptyTearDown();

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected_code === 0 ? self::RAW_AS_SANITIZED : NULL, $this->readSite()['copy']);
  }

  public static function dataProviderConfirm(): array {
    return [
      'yes' => ['y', 0],
      'no' => ['n', 1],
    ];
  }

  #[DataProvider('dataProviderImage')]
  public function testImage(array $shell, array $options, array $site, array $image, ?int $dump_age, array $expected_steps, string $expected_database, string $expected_fresh): void {
    self::envSetMultiple($shell + self::REGISTRY + ['DRUPAL_ADMIN_EMAIL' => 'admin@example.com']);
    $this->createSite($site, $dump_age === NULL ? NULL : self::SANITIZED);
    file_put_contents('image-site.json', json_encode(['tables' => ['image']] + self::SITE, JSON_THROW_ON_ERROR));

    if ($dump_age !== NULL) {
      touch('.data/' . self::SANITIZED, time() - $dump_age);
    }

    $this->createDockerWithImages(['local' => $image === [] ? [] : ['docker.io/org/image:latest' => $image + ['digest' => self::DIGEST, 'time' => gmdate('Y-m-d\TH:i:s.5\Z', time() - 1000)]]]);

    $tester = $this->provision($options);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput() . $tester->getDisplay());
    $this->assertSame($expected_steps, $this->findPassedSteps($tester));
    $this->assertMatchesRegularExpression('/Database +' . preg_quote($expected_database, '/') . '/', $tester->getDisplay());
    $this->assertStringEqualsFile('fresh.log', $expected_fresh);
    $this->assertSame(match (TRUE) {
      array_intersect(['load-db', 'sanitize-db'], $expected_steps) !== [] => ['users'],
      in_array('recreate-db', $expected_steps, TRUE) => ['image'],
      default => ['running'],
    }, $this->readSite()['tables']);
  }

  public static function dataProviderImage(): array {
    $raw = ['copy' => 'db.prod.raw.20261225-020000'];
    $sanitized = ['copy' => 'db.prod.sanitized.20261225-020000'];
    $sanitize = [...self::APPLY, 'sanitize-db', 'set-accounts', 'disable-maintenance'];
    $set_accounts = [...self::APPLY, 'set-accounts', 'disable-maintenance'];
    $replaced = 'replaced with the one in the image org/image';
    $loaded = 'loaded from ./.data/' . self::SANITIZED;

    return [
      'raw image' => [[], [], [], $raw, NULL, ['recreate-db', ...$sanitize], $replaced, '1'],
      'image without a name' => [[], [], [], ['copy' => NULL], NULL, ['recreate-db', ...$sanitize], $replaced, '1'],
      'sanitized image' => [[], [], [], $sanitized, NULL, ['recreate-db', ...$set_accounts], $replaced, '1'],
      'raw image, --raw' => [[], ['--raw' => TRUE], [], $raw, NULL, ['recreate-db', ...self::APPLY, 'disable-maintenance'], $replaced, '1'],
      'no site' => [[], [], self::NO_SITE, $sanitized, NULL, ['recreate-db', ...$set_accounts], $replaced, '1'],
      '--keep-db' => [[], ['--keep-db' => TRUE], [], $sanitized, NULL, [...self::APPLY, 'disable-maintenance'], 'kept', '0'],
      '--keep-db has nothing to keep' => [[], ['--keep-db' => TRUE], self::NO_SITE, $sanitized, NULL, ['recreate-db', ...$set_accounts], $replaced, '1'],
      'dump pulled last' => [[], [], [], $sanitized, 500, ['load-db', ...$set_accounts], $loaded, '1'],
      'image pulled last' => [[], [], [], $sanitized, 2000, ['recreate-db', ...$set_accounts], $replaced, '1'],
      'both pulled in the same second' => [[], [], [], $sanitized, 1000, ['recreate-db', ...$set_accounts], $replaced, '1'],
      'dump without an image' => [[], [], [], [], 2000, ['load-db', ...$set_accounts], $loaded, '1'],
      'image that was never tagged' => [[], [], [], ['time' => '0001-01-01T00:00:00Z'] + $sanitized, 2000, ['load-db', ...$set_accounts], $loaded, '1'],
      'dump pulled last, --keep-db' => [[], ['--keep-db' => TRUE], [], $sanitized, 500, [...self::APPLY, 'disable-maintenance'], 'kept', '0'],
      'in CI' => [['CI' => 'true'], [], [], $sanitized, 500, $sanitize, 'kept, and counts as loaded: it came with the image org/image', '1'],
    ];
  }

  #[DataProvider('dataProviderImageThatIsNotSanitizedYet')]
  public function testImageThatIsNotSanitizedYet(array $image_site, string $expected): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createSite();
    file_put_contents('image-site.json', json_encode($image_site + self::SITE, JSON_THROW_ON_ERROR));
    $this->createDockerWithImages(['local' => ['docker.io/org/image:latest' => ['digest' => self::DIGEST, 'copy' => 'db.prod.raw.20261225-020000']]]);

    $tester = $this->provision();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getDisplay());
    $this->assertSame(LoadedCopy::PENDING, $this->readSite()['pending']);
    $this->assertSame('db.prod.raw.20261225-020000', $this->readSite()['copy']);

    // The next run keeps the database, and still has to sanitize it.
    file_put_contents('site.json', json_encode(['fail' => [], 'installed' => TRUE] + $this->readSite(), JSON_THROW_ON_ERROR));
    $tester = $this->provision(['--keep-db' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertContains('sanitize-db', $this->findPassedSteps($tester));
    $this->assertSame('', $this->readSite()['pending']);
  }

  public static function dataProviderImageThatIsNotSanitizedYet(): array {
    return [
      'updates fail' => [['fail' => ['updatedb']], '[FAIL] update-db'],
      'site does not start' => [['installed' => FALSE], '[FAIL] recreate-db'],
    ];
  }

  public function testImageThatCannotBeBuilt(): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createSite();
    $this->createDockerWithImages(['fail' => ['compose build'], 'local' => ['docker.io/org/image:latest' => ['digest' => self::DIGEST, 'copy' => 'db.prod.raw.20261225-020000']]]);
    $site = $this->readSite();

    $tester = $this->provision();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('[FAIL] recreate-db', $tester->getDisplay());
    $this->assertSame($site, $this->readSite(), 'The old database does not get the name of the image.');
  }

  #[DataProvider('dataProviderImageRefused')]
  public function testImageRefused(array $options, array $image, string $expected): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createSite();
    $this->createDockerWithImages(['local' => $image]);

    $tester = $this->provision($options);

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame([], $this->readChanges());
  }

  public static function dataProviderImageRefused(): array {
    $sanitized = ['docker.io/org/image:latest' => ['digest' => self::DIGEST, 'copy' => 'db.prod.sanitized.20261225-020000']];

    return [
      'nothing pulled' => [[], [], 'There is no image org/image here, and no pulled copy in ./.data. Run "vortex pull db" first, or add --from.'],
      '--raw with a sanitized image' => [['--raw' => TRUE], $sanitized, 'The image org/image is sanitized, and --raw needs real data. Run "vortex pull db --raw" first'],
    ];
  }

  public function testImageFromDepot(): void {
    self::envSetMultiple(self::REGISTRY);
    $this->createSite([], self::SANITIZED);
    file_put_contents('image-site.json', json_encode(self::SITE, JSON_THROW_ON_ERROR));
    $this->createDockerWithImages(['remote' => ['docker.io/org/image:latest' => ['digest' => self::DIGEST, 'copy' => 'db.prod.sanitized.20261225-020000']]]);

    $tester = $this->provision(['--from' => 'depot']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['pull-image', 'recreate-db', ...self::APPLY, 'set-accounts', 'disable-maintenance'], $this->findPassedSteps($tester));
    $this->assertMatchesRegularExpression('/From +depot \(registry\)/', $tester->getDisplay());
  }

  #[DataProvider('dataProviderImageFromOrigin')]
  public function testImageFromOrigin(array $shell, array $options, array $expected_steps): void {
    self::envSetMultiple($shell + ['VORTEX_DB_ORIGIN' => 'registry', 'VORTEX_DB_ORIGIN_REGISTRY_HOST' => 'ghcr.io', 'VORTEX_DB_ORIGIN_REGISTRY_REPOSITORY' => 'client/site'] + self::REGISTRY);
    $this->createSite([], self::SANITIZED);
    file_put_contents('image-site.json', json_encode(self::SITE, JSON_THROW_ON_ERROR));
    $this->createDockerWithImages(['remote' => ['ghcr.io/client/site:latest' => ['digest' => self::DIGEST, 'copy' => 'db.prod.sanitized.20261225-020000']]]);

    $tester = $this->provision($options + ['--from' => 'origin']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['pull-image', 'recreate-db', ...self::APPLY, ...$expected_steps, 'disable-maintenance'], $this->findPassedSteps($tester));
  }

  public static function dataProviderImageFromOrigin(): array {
    return [
      'raw image that is sanitized here, whatever its label says' => [['VORTEX_DB_PULL_SANITIZE' => '0'], [], ['sanitize-db', 'set-accounts']],
      '--raw' => [[], ['--raw' => TRUE], []],
    ];
  }

  public function testSanitizedImageFromOriginIsDump(): void {
    self::envSetMultiple(['VORTEX_DB_ORIGIN' => 'registry', 'VORTEX_DB_ORIGIN_REGISTRY_HOST' => 'ghcr.io', 'VORTEX_DB_ORIGIN_REGISTRY_REPOSITORY' => 'client/site'] + self::REGISTRY);
    $this->createSite([], 'db.origin.sanitized.20261225-020000.sql');
    $this->createDockerWithImages(['remote' => ['ghcr.io/client/site:latest' => ['digest' => self::DIGEST]]]);

    $tester = $this->provision(['--from' => 'origin']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['use-copy', 'load-db', ...self::APPLY, 'set-accounts', 'disable-maintenance'], $this->findPassedSteps($tester));
  }

  #[DataProvider('dataProviderDumpFromOrigin')]
  public function testDumpFromOrigin(array $shell, array $options, array $expected_steps): void {
    self::envSetMultiple($shell + ['VORTEX_DB_ORIGIN' => 'url', 'VORTEX_DB_ORIGIN_URL_ADDRESS' => 'https://example.com/dump.sql']);
    $this->createSite();
    $this->http->responses = [new HttpResponse(200, time: new \DateTimeImmutable('2026-12-25T02:00:00Z')), new HttpResponse(200, self::SQL)];

    $tester = $this->provision($options + ['--from' => 'origin']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['download-copy', 'load-db', ...self::APPLY, ...$expected_steps, 'disable-maintenance'], $this->findPassedSteps($tester));
    $this->assertFileExists('.data/db.origin.raw.20261225-020000.sql');
  }

  public static function dataProviderDumpFromOrigin(): array {
    return [
      'raw copy that is sanitized here' => [['VORTEX_DB_PULL_SANITIZE' => '0'], [], ['sanitize-db', 'set-accounts']],
      '--raw' => [[], ['--raw' => TRUE], []],
    ];
  }

  public function testSkip(): void {
    self::envSet('VORTEX_PROVISION_SKIP', '1');
    $this->createSite();
    mkdir('scripts/vortex/provision', 0755, TRUE);
    file_put_contents('scripts/vortex/provision/before.sh', 'echo "my script"');

    foreach ([[], ['--dry-run' => TRUE]] as $options) {
      $tester = $this->provision($options);

      $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
      $this->assertStringContainsString('Skipped, because VORTEX_PROVISION_SKIP is 1.', $tester->getDisplay());
      $this->assertStringNotContainsString('my script', $tester->getDisplay());
      $this->assertFileDoesNotExist('calls.log');
    }
  }

  public function testShowSteps(): void {
    self::envSet('VORTEX_PROVISION_LOG', '1');
    $this->createSite();
    $tester = $this->runCommand(['command' => 'show steps', 'name' => ['provision']]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString("import-config: Import the configuration\n  changes the database\n  must be true after it: the site has every configuration item of the code", $tester->getDisplay());
    $this->assertDirectoryDoesNotExist('.logs');
  }

  public function testLog(): void {
    self::envSetMultiple(['VORTEX_PROVISION_LOG' => '1', 'VORTEX_NOTIFY_LOG_DIR' => 'logs/']);
    $this->createSite();

    $tester = $this->provision();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringEqualsFile('logs/provision.log', $tester->getDisplay());
    $this->assertStringContainsString('[ OK ] update-db', $tester->getDisplay());
    $this->assertSame(0600, fileperms('logs/provision.log') & 0777);
    $this->assertSame(0700, fileperms('logs') & 0777);
  }

  #[DataProvider('dataProviderLogOfFailure')]
  public function testLogOfFailure(array $options, array $site, string $expected): void {
    self::envSet('VORTEX_PROVISION_LOG', '1');
    $this->createSite($site);

    $tester = $this->provision($options);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringContainsString('[FAIL] ' . $expected, (string) file_get_contents('.logs/provision.log'));
  }

  public static function dataProviderLogOfFailure(): array {
    return [
      'problem' => [['--max-age-hours' => '24'], [], '--max-age-hours needs --from.'],
      'before the steps' => [[], ['fail' => ['php:eval']], 'Drush command "php:eval" failed with exit code 4.'],
      'step' => [[], ['fail' => ['updatedb']], 'Drush command "updatedb" failed with exit code 4.'],
    ];
  }

  #[DataProvider('dataProviderNoLog')]
  public function testNoLog(string $is_logged, array $options): void {
    self::envSet('VORTEX_PROVISION_LOG', $is_logged);
    $this->createSite();

    $this->assertSame(0, $this->provision($options)->getStatusCode());
    $this->assertDirectoryDoesNotExist('.logs');
  }

  public static function dataProviderNoLog(): array {
    return [
      'turned off' => ['0', []],
      'dry run' => ['1', ['--dry-run' => TRUE]],
    ];
  }

  #[DataProvider('dataProviderLogThatCannotBeWritten')]
  public function testLogThatCannotBeWritten(string $dir, string $expected): void {
    self::envSetMultiple(['VORTEX_PROVISION_LOG' => '1', 'VORTEX_NOTIFY_LOG_DIR' => $dir]);
    $this->createSite();
    touch('file');
    mkdir('target');
    symlink('target', 'link');
    // A directory cannot be replaced as a file can.
    mkdir('taken/provision.log', 0755, TRUE);

    $tester = $this->provision();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('The provision log is not written: ' . $expected, $tester->getDisplay());
    $this->assertStringContainsString('[ OK ] update-db', $tester->getDisplay());
    $this->assertFileDoesNotExist('target/provision.log');
  }

  public static function dataProviderLogThatCannotBeWritten(): array {
    return [
      'file in the way' => ['file/logs', 'file/logs is not a directory owned by the current user.'],
      'symlink' => ['link', 'link is not a directory owned by the current user.'],
      'directory with the name of the log' => ['taken', 'taken/provision.log cannot be created.'],
    ];
  }

  public function testLogReplacesPlantedSymlink(): void {
    self::envSet('VORTEX_PROVISION_LOG', '1');
    $this->createSite();
    mkdir('.logs', 0777);
    file_put_contents('victim.txt', 'original');
    symlink('../victim.txt', '.logs/provision.log');

    $this->assertSame(0, $this->provision()->getStatusCode());
    $this->assertStringEqualsFile('victim.txt', 'original');
    $this->assertFalse(is_link('.logs/provision.log'));
    $this->assertStringContainsString('[ OK ] update-db', (string) file_get_contents('.logs/provision.log'));
  }

  public function testHelp(): void {
    $help = $this->runCommand(['command' => 'help', 'command_name' => 'provision'])->getDisplay();

    foreach (['--from', '--keep-db', '--raw', 'Same as VORTEX_PROVISION_SANITIZE=0', 'VORTEX_PROVISION_FROM', 'VORTEX_PROVISION_<step>_OPTIONS'] as $expected) {
      $this->assertStringContainsString($expected, $help);
    }
  }

  /**
   * Runs 'provision'.
   *
   * @param array<string, mixed> $options
   *   The options.
   * @param bool $has_terminal
   *   Whether a person can answer.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function provision(array $options = [], bool $has_terminal = FALSE): ApplicationTester {
    $this->command = new class($this->http, $has_terminal) extends ProvisionCommand {

      public function __construct(RecordingHttpClient $http, protected bool $hasTerminal) {
        parent::__construct($http);
        $this->setName('provision');
      }

      protected function hasTerminal(): bool {
        return $this->hasTerminal;
      }

      protected function waitForDatabase(): void {
      }

    };

    return $this->runCommand(['command' => 'provision'] + $options, $this->command);
  }

  /**
   * Creates the stand-in for the site, and a pulled copy.
   *
   * @param array<string, mixed> $site
   *   Values that differ from the usual site.
   * @param string|null $copy
   *   The name of the copy, with ':cut' at the end for an incomplete one.
   */
  protected function createSite(array $site = [], ?string $copy = NULL): void {
    file_put_contents('site.json', json_encode($site + self::SITE, JSON_THROW_ON_ERROR));
    $env = getenv('.env');

    if (is_string($env)) {
      file_put_contents('.env', $env);
    }

    if ($copy !== NULL) {
      file_put_contents('.data/' . str_replace(':cut', '', $copy), str_ends_with($copy, ':cut') ? self::SQL : self::SANITIZED_SQL);
    }
  }

  /**
   * Creates the note about a copy that Acquia made.
   *
   * @param string $environment
   *   The environment that has the note.
   * @param array<string, mixed>|null $values
   *   Values that differ from a valid note about real data, or NULL for none.
   *
   * @return string
   *   The path of the note.
   */
  protected function createNote(string $environment, ?array $values): string {
    $dir = sprintf('gfs/mysite.%s/nobackup/copies', $environment);
    $path = $dir . '/db.copy-note.json';

    if ($values !== NULL) {
      mkdir($dir, 0755, TRUE);
      file_put_contents($path, json_encode($values + ['mark' => 'raw', 'environment' => $environment, 'expires' => time() + 600], JSON_THROW_ON_ERROR));
    }

    return $path;
  }

  /**
   * Prepares the list of the bucket.
   *
   * @param list<string> $names
   *   The names in the depot.
   */
  protected function respondWithList(array $names): void {
    $this->http->responses[] = new HttpResponse(200, S3ClientTest::createList($names));
  }

  /**
   * Finds the steps that passed.
   *
   * @param \Symfony\Component\Console\Tester\ApplicationTester $tester
   *   The tester with the result.
   *
   * @return list<string>
   *   The names, in order.
   */
  protected function findPassedSteps(ApplicationTester $tester): array {
    preg_match_all('/^\[ OK \] ([\w-]+)$/m', $tester->getDisplay(), $matches);

    return $matches[1];
  }

  /**
   * Reads the Drush commands that change the site or look at the accounts.
   *
   * @return list<list<string>>
   *   The arguments of each command.
   */
  protected function readChanges(): array {
    $calls = array_map(static fn(string $line): array => array_values(array_filter((array) json_decode($line, TRUE), is_string(...))), file_exists('calls.log') ? file('calls.log', FILE_IGNORE_NEW_LINES) ?: [] : []);
    $reads = ['status', 'php:eval', 'sql:connect', 'maint:get', 'config:get', 'config:status', 'updatedb:status', 'deploy:hook-status', 'pm:list', 'core:requirements'];

    return array_values(array_filter($calls, static fn(array $call): bool => !in_array($call[0], $reads, TRUE) && ($call[0] !== 'sql:query' || str_contains($call[1], 'users_field_data'))));
  }

  /**
   * Reads the stand-in for the site.
   *
   * @return array<mixed>
   *   The values.
   */
  protected function readSite(): array {
    return (array) json_decode((string) file_get_contents('site.json'), TRUE, flags: JSON_THROW_ON_ERROR);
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
