<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Traits\Subtests;

use AlexSkrypnyk\File\File;
use Symfony\Component\Process\Process;

/**
 * Steps and assertions for testing Ahoy-based workflows.
 */
trait SubtestAhoyTrait {

  protected function subtestAhoyBuild(string $webroot = 'web', array $env = [], bool $build_theme = TRUE): void {
    $this->logStepStart();

    $this->logSubstep('Assert lock files presence/absence before build');
    $composerlock_present = file_exists('composer.lock');
    $this->logNote('`composer.lock` file exists before build: ' . ($composerlock_present ? 'Yes' : 'No'));
    $this->assertFileExists('package-lock.json', 'npm lock file should exist before build');
    if ($build_theme) {
      $this->assertThemeFilesPresent($webroot);
    }
    else {
      $this->assertThemeFilesAbsent($webroot);
    }

    $db_file_present = !empty(glob('.data/db.*.*.*.sql'));
    $this->logNote('Database file exists before build: ' . ($db_file_present ? 'Yes' : 'No'));

    $this->logSubstep('Starting the project from scratch');
    // The development modules deploy step installs its modules in 1 call that
    // prints nothing until it finishes.
    $this->cmd('ahoy fresh', inp: ['y'], txt: '`ahoy fresh` should build stack images and stack should start successfully', ito: 600);
    $this->syncToHost();

    $this->logSubstep('Assert lock files presence/absence after build');
    $this->assertFileExists('composer.lock', 'Composer lock file should exist after build');
    $this->assertFileExists('package-lock.json', 'npm lock file should exist after build');
    if ($build_theme) {
      $this->assertThemeFilesPresent($webroot);
    }
    else {
      $this->assertThemeFilesAbsent($webroot);
    }

    $this->logSubstep('Assert common files are present after build');
    $this->assertCommonFilesPresent($webroot);

    if ($build_theme) {
      $this->logSubstep('Assert only minified compiled CSS exists');
      $this->assertFileExists($webroot . '/themes/custom/star_wars/build/css/star_wars.min.css', 'Minified CSS file should exist');
      $this->assertFileNotContainsString($webroot . '/themes/custom/star_wars/build/css/star_wars.min.css', 'background: #7e57e2', 'CSS should not contain development colors');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/css/star_wars.css', 'Non-minified CSS should not exist');

      $this->logSubstep('Assert only minified compiled JS exists');
      $this->assertFileExists($webroot . '/themes/custom/star_wars/build/js/star_wars.min.js', 'Minified JS file should exist');
      $this->assertFileContainsString($webroot . '/themes/custom/star_wars/build/js/star_wars.min.js', '!function(', 'JS should contain expected minified content');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/js/star_wars.js', 'Non-minified JS should not exist');
    }
    else {
      $this->logSubstep('Assert no compiled CSS or JS exists when theme build is skipped');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/css/star_wars.min.css', 'Minified CSS file should not exist when theme build is skipped');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/css/star_wars.css', 'Non-minified CSS should not exist when theme build is skipped');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/js/star_wars.min.js', 'Minified JS file should not exist when theme build is skipped');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/js/star_wars.js', 'Non-minified JS should not exist when theme build is skipped');
    }

    $this->logStepFinish();
  }

  protected function subtestAhoyContainerLogs(): void {
    $this->logStepStart();

    $this->cmd('ahoy logs', ['* cli', '! Containers are not running.'], '`ahoy logs` can be executed');

    $this->logStepFinish();
  }

  protected function subtestAhoyDotEnv(): void {
    $this->logStepStart();

    $this->assertFileNotContainsString('.env', 'MY_CUSTOM_VAR', '.env does not contain test values');
    $this->assertFileNotContainsString('.env', 'my_custom_var_value', '.env does not contain test values');
    $this->cmdFail('ahoy cli "printenv | grep -q MY_CUSTOM_VAR"', txt: 'Custom variable does not exist inside of container.');
    $this->cmdFail('ahoy cli \'echo $MY_CUSTOM_VAR | grep -q my_custom_var_value\'', '! my_custom_var_value', txt: 'Custom variable does not exist and has no value inside of container.');
    // Add variable to the .env file and apply the change to container.
    $this->fileAddVar('.env', 'MY_CUSTOM_VAR', 'my_custom_var_value');
    $this->cmd('ahoy up cli');
    $this->syncToContainer('.env');

    $this->assertFileContainsString('.env', 'MY_CUSTOM_VAR', '.env contains test values');
    $this->assertFileContainsString('.env', 'my_custom_var_value', '.env contains test values');
    $this->cmd('ahoy cli "printenv | grep MY_CUSTOM_VAR"', 'my_custom_var_value', 'Custom variable set in .env exists inside of container.');
    $this->cmd('ahoy cli \'echo $MY_CUSTOM_VAR | grep my_custom_var_value\'', 'my_custom_var_value', 'Custom variable set in .env exists and has a value inside of container.');

    $this->fileRestore('.env');
    $this->cmd('ahoy up cli');
    $this->syncToContainer('.env');

    $this->logStepFinish();
  }

  protected function subtestVortexPullFiles(): void {
    $this->logStepStart();

    File::dump(static::$tmp . '/pull_files_src/pull-files-test/document.txt', 'Pulled public file');
    File::mkdir(static::$tmp . '/pull_files_origin');
    (new \PharData(static::$tmp . '/pull_files_origin/files.tar'))->buildFromDirectory(static::$tmp . '/pull_files_src');

    $port = (string) $this->findFreePort();
    $server = new Process([PHP_BINARY, static::$root . '/.vortex/tooling/tests/Fixtures/ftp-server.php', '127.0.0.1:' . $port, static::$tmp . '/pull_files_origin']);
    $server->start();
    $server->waitUntil(static fn(string $type, string $output): bool => str_contains($output, 'started'));

    try {
      $this->cmd('./vendor/bin/vortex pull files --raw --yes', '* [ OK ] pull-files', 'Pull public files', env: [
        'SHELL_VERBOSITY' => FALSE,
        'VORTEX_FILES_ORIGIN' => 'ftp',
        'VORTEX_FILES_ORIGIN_FTP_HOST' => '127.0.0.1',
        'VORTEX_FILES_ORIGIN_FTP_PORT' => $port,
        'VORTEX_FILES_ORIGIN_FTP_USER' => 'user',
        'VORTEX_FILES_ORIGIN_FTP_PASS' => 'pass',
        'VORTEX_FILES_ORIGIN_FTP_FILE' => 'files.tar',
        'VORTEX_FILES_ORIGIN_FTP_TLS' => '0',
        // A pull of real data is refused in CI when the repository is public.
        'CIRCLE_REPOSITORY_URL' => FALSE,
        'GITHUB_EVENT_PATH' => FALSE,
        'GITHUB_REPOSITORY' => FALSE,
      ]);
    }
    finally {
      $server->stop();
    }

    $this->assertFileContainsString('web/sites/default/files/pull-files-test/document.txt', 'Pulled public file', 'Pulled public file should be in the public files directory');

    File::rmdir('web/sites/default/files/pull-files-test');

    $this->logStepFinish();
  }

  /**
   * Find a port that nothing listens on.
   */
  protected function findFreePort(): int {
    $socket = stream_socket_server('tcp://127.0.0.1:0');

    if ($socket === FALSE) {
      throw new \RuntimeException('No free port.');
    }

    $name = (string) stream_socket_get_name($socket, FALSE);
    fclose($socket);

    return (int) substr($name, (int) strrpos($name, ':') + 1);
  }

  protected function subtestAhoyCli(): void {
    $this->logStepStart();

    $this->cmd(
      'ahoy cli "echo Test from inside of the container"',
      [
        '! Containers are not running.',
        '* Test from inside of the container',
      ],
      '`ahoy cli` can execute commands inside the container'
    );

    putenv('DRUPAL_UNFILTERED_VAR=drupalvar');
    putenv('OTHER_FILTERED_VAR=othervar');
    $this->cmd(
      'ahoy cli "echo $DRUPAL_UNFILTERED_VAR"',
      ['* drupalvar', '! othervar'],
      env: [
        'DRUPAL_UNFILTERED_VAR' => 'drupalvar',
        'OTHER_FILTERED_VAR' => 'othervar',
      ],
      txt: '`ahoy cli` passes only allowed environment variables into the container'
    );

    // A host 'ENVIRONMENT_TYPE' is forwarded via the 'ENVIRONMENT_' prefix.
    $this->cmd(
      'ahoy cli \'echo $ENVIRONMENT_TYPE | grep envtypevar\'',
      'envtypevar',
      env: ['ENVIRONMENT_TYPE' => 'envtypevar'],
      txt: '`ahoy cli` forwards a host ENVIRONMENT_TYPE into the container'
    );

    // Prefixes are matched at the start of the name, so a host variable that
    // merely contains one is not forwarded.
    $this->cmdFail(
      "ahoy cli 'printenv MY_DRUPAL_SECRET'",
      '! unforwardedvar',
      env: ['MY_DRUPAL_SECRET' => 'unforwardedvar'],
      txt: '`ahoy cli` does not forward a host variable that contains an allowed prefix mid-name'
    );

    // 'LOCALDEV_URL' is matched in full: the exact name is forwarded, a name
    // ending with it is not.
    $this->cmdFail(
      "ahoy cli 'printenv MY_LOCALDEV_URL'",
      '! unforwardedvar',
      env: ['MY_LOCALDEV_URL' => 'unforwardedvar'],
      txt: '`ahoy cli` does not forward a host variable that ends with an allowed name'
    );

    $this->cmd(
      "ahoy cli 'printenv LOCALDEV_URL'",
      'anchoredlocaldevurl',
      env: ['LOCALDEV_URL' => 'anchoredlocaldevurl'],
      txt: '`ahoy cli` forwards an exact host LOCALDEV_URL into the container'
    );

    // 'TERM' is matched in full, so terminal variables built around it are not
    // forwarded, while 'TERM' itself still is.
    $this->cmdFail(
      "ahoy cli 'printenv ITERM_PROFILE'",
      '! unforwardedvar',
      env: ['ITERM_PROFILE' => 'unforwardedvar'],
      txt: '`ahoy cli` does not forward a host variable that contains TERM'
    );

    $this->cmd(
      "ahoy cli 'printenv TERM'",
      'anchoredtermvar',
      env: ['TERM' => 'anchoredtermvar'],
      txt: '`ahoy cli` forwards a host TERM into the container'
    );

    $this->logStepFinish();
  }

  protected function subtestAhoyComposer(): void {
    $this->logStepStart();

    $this->cmd(
      'ahoy composer about',
      [
        'Composer - Dependency Manager for PHP - version 2.',
        'Composer is a dependency manager tracking local dependencies of your projects and libraries.',
      ],
      '`ahoy composer` can execute composer commands inside the container'
    );

    $this->logStepFinish();
  }

  protected function subtestAhoyDrush(): void {
    $this->logStepStart();

    $this->cmd('ahoy drush st', '! Containers are not running.', '`ahoy drush` can execute drush commands inside the container');

    $this->logStepFinish();
  }

  protected function subtestAhoyInfo(string $webroot = 'web', string $db_image = ''): void {
    $this->logStepStart();

    $this->cmd(
      'ahoy info',
      [
        '* Project name                : star_wars',
        '* Docker Compose project name : star_wars',
        '* Site local URL              : http://star_wars.docker.amazee.io',
        '* Path to web root            : /app/' . $webroot,
        '* DB host                     : database',
        '* DB username                 : drupal',
        '* DB password                 : drupal',
        '* DB port                     : 3306',
        '* DB port on host             :',
        '* Solr URL on host            :',
        '! phpMyAdmin URL on host',
        '! Storybook library URL',
        '* Selenium VNC URL on host    :',
        '* Mailhog URL                 : http://mailhog.docker.amazee.io/',
        "* Xdebug                      : Disabled ('ahoy debug' to enable)",
        ($db_image !== '' && $db_image !== '0' ? '*' : '!') . ' DB-in-image                 : ' . $db_image,
        '! Containers are not running.',
      ],
      '`ahoy info` shows correct project information'
    );

    $this->logStepFinish();
  }

  protected function subtestAhoyLogin(): void {
    $this->logStepStart();

    $this->cmd('ahoy login', ['* http', '! Containers are not running.'], '`ahoy login` can be executed');

    $this->logStepFinish();
  }

  protected function subtestAhoyDoctor(): void {
    $this->logStepStart();

    $this->cmd('ahoy doctor --info', [
      'System information report',
      'OPERATING SYSTEM',
      'DOCKER',
      'DOCKER COMPOSE',
      'PYGMY',
      'AHOY',
    ], env: ['SHELL_VERBOSITY' => FALSE]);

    $this->cmd('ahoy doctor --tools=0', [
      '* [ OK ] check-containers',
      '* [ OK ] All required checks have passed.',
      '! check-tools',
      '! check-ssh',
    ], env: ['SHELL_VERBOSITY' => FALSE, 'VORTEX_CHECK_LOCAL_MINIMAL' => '1']);

    $this->logStepFinish();
  }

  protected function subtestVortexProvisionConfig(): void {
    $this->logStepStart();

    $this->logSubstep('Run initial provision');

    $this->cmd(
      './vendor/bin/vortex provision --yes',
      [
        '* [ OK ] load-db',
        '* [ OK ] update-db',
        '* [ OK ] run-deploy-hooks',
        '* [ OK ] sanitize-db',
      ],
      'Initial provision should complete successfully',
      env: ['VORTEX_PROVISION_OVERRIDE_DB' => '1', 'SHELL_VERBOSITY' => FALSE],
    );

    $this->logSubstep('Run follow-up provision with exported config files matching DB');

    $this->assertFilesWildcardDoNotExist('config/default/*.yml');
    $this->cmd('ahoy drush cex -y', '* ../config/default', 'Export configuration should complete successfully');
    $this->syncToHost('config');
    $this->assertFilesWildcardExists('config/default/*.yml');

    $this->logSubstep('Assert development modules are excluded from the exported configuration');
    $this->cmd('ahoy drush pm:list --status=enabled --type=module --format=json', ['* "devel":', '* "generated_content":', '* "sdc_devel":', '* "testmode":'], 'Development modules should be enabled after provisioning');
    $this->assertFileNotContainsString('config/default/core.extension.yml', 'devel', 'Excluded module "devel" should not appear in the exported extension list');
    $this->assertFileNotContainsString('config/default/core.extension.yml', 'generated_content', 'Excluded module "generated_content" should not appear in the exported extension list');
    $this->assertFileNotContainsString('config/default/core.extension.yml', 'sdc_devel', 'Excluded module "sdc_devel" should not appear in the exported extension list');
    $this->assertFileNotContainsString('config/default/core.extension.yml', 'testmode', 'Excluded module "testmode" should not appear in the exported extension list');

    $this->logSubstep('Assert provisioned modules are captured in the exported configuration');
    $this->assertFileContainsString('config/default/core.extension.yml', 'config_split', 'Module "config_split" should appear in the exported extension list');
    $this->assertFileContainsString('config/default/core.extension.yml', 'environment_indicator', 'Module "environment_indicator" should appear in the exported extension list');
    $this->assertFileContainsString('config/default/core.extension.yml', 'pathauto', 'Module "pathauto" should appear in the exported extension list');
    $this->assertFileContainsString('config/default/core.extension.yml', 'redirect', 'Module "redirect" should appear in the exported extension list');
    $this->assertFileContainsString('config/default/core.extension.yml', 'search_api', 'Module "search_api" should appear in the exported extension list');
    $this->assertFileContainsString('config/default/core.extension.yml', 'shield', 'Module "shield" should appear in the exported extension list');
    $this->assertFileContainsString('config/default/core.extension.yml', 'stage_file_proxy', 'Module "stage_file_proxy" should appear in the exported extension list');
    $this->assertFileContainsString('config/default/core.extension.yml', 'sw_base', 'Module "sw_base" should appear in the exported extension list');
    $this->assertFileContainsString('config/default/core.extension.yml', 'sw_demo', 'Module "sw_demo" should appear in the exported extension list');
    $this->assertFileContainsString('config/default/core.extension.yml', 'sw_search', 'Module "sw_search" should appear in the exported extension list');

    $this->seedCacheTableRow();
    $this->rememberLoadedCopy();

    $this->cmd('./vendor/bin/vortex export db --raw --yes mydb.sql', '* [ OK ] export-db', 'Export database should complete successfully', env: ['SHELL_VERBOSITY' => FALSE]);
    $this->assertFileExists('.data/mydb.sql', 'Database dump file should exist after export');

    $this->assertDumpExcludesCacheTableData('.data/mydb.sql');
    $this->assertFileNotContainsString('.data/mydb.sql', 'vortex_copy', 'The name of the loaded copy should not be present in the dump');

    // A provision loads the copy that was pulled last. Only the exported
    // database matches the exported configuration.
    $this->removeDatabaseCopies();
    File::copy('.data/mydb.sql', '.data/db.prod.raw.20250101-000000.sql');

    $this->cmd(
      './vendor/bin/vortex provision --yes',
      [
        '* [ OK ] load-db',
        '* [ OK ] import-config',
        '! Import the listed configuration changes',
        '* There are no changes to import',
      ],
      'Follow-up provision with matching config should complete successfully',
      env: ['SHELL_VERBOSITY' => FALSE],
    );

    $this->cmd('ahoy drush config:status', '! Different', 'Config files should match the DB');

    $this->logSubstep('Run provision with the post-provision configuration check enabled');

    $this->cmd(
      './vendor/bin/vortex provision --yes',
      '* [ OK ] check-config',
      'Provision should report that post-provision operations left configuration unchanged',
      env: ['VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_PROVISION' => '1', 'SHELL_VERBOSITY' => FALSE],
    );

    $this->logSubstep('Run provision with exported config files different to DB');

    $this->logNote('Make a change to the configuration.');
    $this->fileBackup('config/default/system.site.yml');
    File::replaceContentInFile('config/default/system.site.yml', "slogan: ''", "slogan: 'Vortex'");
    $this->syncToContainer('config');

    $this->cmd('ahoy drush config:status', 'Different', 'Config files should differ from the DB');

    $this->cmd(
      './vendor/bin/vortex provision --yes',
      [
        '* [ OK ] import-config',
        '* Import the listed configuration changes',
      ],
      'Provision with updated config should complete successfully',
      env: ['SHELL_VERBOSITY' => FALSE],
    );
    $this->fileRestore('config/default/system.site.yml');

    $this->logSubstep('Test that provision works without DB');
    $this->cmd('ahoy drush sql:drop -y', txt: 'Database should be dropped successfully');

    $this->cmd(
      './vendor/bin/vortex provision --yes',
      [
        '* [ OK ] load-db',
        '* [ OK ] import-config',
      ],
      'Provision without DB should complete successfully',
      env: ['SHELL_VERBOSITY' => FALSE],
    );

    $this->logStepFinish();
  }

  protected function seedCacheTableRow(): void {
    $this->logSubstep('Seed a cache table row before the export');

    // Drupal creates its cache tables lazily and which bins reach the database
    // depends on the configured backends, so the row proving that the export
    // drops cache data is written into a table this suite owns.
    $seed_file = '.data/probe-cache-seed.sql';
    File::dump($seed_file, "CREATE TABLE IF NOT EXISTS cache_vortex_probe (cid VARCHAR(255) NOT NULL PRIMARY KEY, data LONGBLOB);\nINSERT INTO cache_vortex_probe (cid, data) VALUES ('SEEDED_CACHE_ROW_MARKER', 'probe');\n");
    $this->syncToContainer($seed_file);
    $this->cmd('ahoy drush sql:query --file=../' . $seed_file, txt: 'Seed row should be written into a cache table');

    $probe_file = '.data/probe-cache-rows.sql';
    File::dump($probe_file, "SELECT cid FROM cache_vortex_probe;\n");
    $this->syncToContainer($probe_file);
    $this->cmd('ahoy drush sql:query --file=../' . $probe_file, '* SEEDED_CACHE_ROW_MARKER', 'Seeded cache row should be stored in the database');
  }

  protected function rememberLoadedCopy(): void {
    $this->logSubstep('Remember the name of the loaded copy before the export');

    $probe_file = '.data/probe-loaded-copy.php';
    File::dump($probe_file, <<<'PROBE'
<?php

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\LoadedCopy;
use Symfony\Component\Process\Process;

require_once '/app/vendor/autoload.php';

$loaded = new LoadedCopy(fn(string ...$arguments): string => (new Process(['./vendor/bin/drush', '-y', ...$arguments], '/app'))->mustRun()->getOutput());

print 'before: ' . var_export($loaded->recall(), TRUE) . PHP_EOL;
$loaded->remember("client's \"dump\" \\ é.sql");
print 'other name: ' . $loaded->recall() . PHP_EOL;
$loaded->remember('db.prod.raw.20260101-000000.sql');
$loaded->markSanitized(new Copy(Dataset::Db, 'local', TRUE, new DateTimeImmutable()));
print 'sanitized: ' . $loaded->recall() . PHP_EOL;

PROBE);
    $this->syncToContainer($probe_file);
    $this->cmd('docker compose exec -T cli php ' . $probe_file, [
      "* before: 'db.origin.sanitized.",
      "* other name: client's \"dump\" \\ é.sql",
      '* sanitized: db.prod.sanitized.20260101-000000.sql',
    ], 'Database should remember the name of its copy');
  }

  protected function assertDumpExcludesCacheTableData(string $file): void {
    $this->logSubstep('Assert cache tables are exported without their data');

    $this->assertFileContainsString($file, 'CREATE TABLE `cache_vortex_probe`', 'Cache table structure should be present in the dump');
    $this->assertFileNotContainsString($file, 'INSERT INTO `cache', 'No cache table should carry rows into the dump');
    $this->assertFileNotContainsString($file, 'SEEDED_CACHE_ROW_MARKER', 'The seeded cache row should not appear in the dump');

    $this->assertFileContainsString($file, 'CREATE TABLE `users_field_data`', 'Non-cache table structure should be present in the dump');
    $this->assertFileContainsString($file, 'INSERT INTO `users_field_data`', 'Non-cache table rows should be present in the dump');
    $this->assertFileContainsString($file, 'CREATE TABLE `config`', 'Configuration table structure should be present in the dump');
    $this->assertFileContainsString($file, 'INSERT INTO `config`', 'Configuration table rows should be present in the dump');
  }

  protected function subtestVortexExportDb(string $filename = ''): void {
    $this->logStepStart();

    $this->removePathHostAndContainer('.data');
    $this->assertDirectoryDoesNotExist('.data', 'Data directory should not exist before the export');

    $this->cmd(
      './vendor/bin/vortex export db',
      '* [ OK ] export-db',
      'Export database dump ' . ($filename === '' ? 'to a new file' : sprintf("to file '%s'", $filename)),
      arg: array_filter(['dump', $filename]),
      env: ['SHELL_VERBOSITY' => FALSE],
    );

    $this->assertFilesWildcardExists($filename === '' ? '.data/db.*.sanitized.*.sql' : '.data/' . $filename);

    $this->logStepFinish();
  }

  protected function subtestVortexExportDbImage(string $image): void {
    $this->logStepStart();

    $this->cmd('./vendor/bin/vortex export db image ' . $image . ' --raw --yes', '* [ OK ] export-image', sprintf("Export the database to the image '%s'", $image), env: ['SHELL_VERBOSITY' => FALSE], tio: 600, ito: 600);
    $this->cmd('docker image ls --filter label=vortex.copy ' . $image, '* ' . explode(':', $image)[0], 'Exported image should have the label of a copy');
    $this->cmd('docker image rm ' . $image, txt: 'Remove the exported image');

    $this->logStepFinish();
  }

  protected function subtestVortexImportDb(string $filename): void {
    $this->logStepStart();

    $this->cmdFail(
      './vendor/bin/vortex import db dump missing.sql',
      '* missing.sql does not exist.',
      txt: 'Import of a missing dump is refused',
      env: ['SHELL_VERBOSITY' => FALSE],
    );

    $this->cmd(
      './vendor/bin/vortex import db --yes dump ' . $filename,
      [
        '* so the dump cannot run shell commands or read files.',
        '* [ OK ] load-db',
        '* [ OK ] remember-copy',
        '! update-db',
        '! run-deploy-hooks',
      ],
      txt: sprintf("Import database dump from '%s'", $filename),
      env: ['SHELL_VERBOSITY' => FALSE],
    );

    $this->logSubstep('Sanitize the loaded database');
    $this->assertDatabaseIsSanitized(FALSE);
    $this->cmd(
      'docker compose exec -T cli vendor/bin/vortex sanitize db',
      [
        '* [ OK ] sanitize-db',
        '* [ OK ] set-accounts',
        '! [ OK ] load-db',
      ],
      txt: 'Sanitize the database with the application'
    );
    $this->assertDatabaseIsSanitized(TRUE);

    $this->logSubstep('Load a raw copy and sanitize it');
    $this->syncToContainer('.data/' . $filename);
    $this->cmd(
      'docker compose exec -T cli vendor/bin/vortex import db dump ' . $filename . ' --sanitized',
      [
        '* [ OK ] load-db',
        '* [ OK ] sanitize-db',
        '* [ OK ] set-accounts',
      ],
      txt: 'Import and sanitize database dump with the application'
    );
    $this->assertDatabaseIsSanitized(TRUE);

    $this->logStepFinish();
  }

  /**
   * Recreate a database container, so it starts with the data of its image.
   */
  protected function reloadDatabaseContainer(string $service): void {
    $this->cmd('docker compose rm --force --stop --volumes ' . $service, txt: 'Remove the container of ' . $service);
    $this->cmd('docker compose up --detach --build ' . $service, txt: 'Start the container of ' . $service);
    $this->cmd(sprintf('docker compose exec -T cli wait-for %s:3306', $service), txt: sprintf('Wait for %s to accept connections', $service), tio: 60);
  }

  protected function subtestVortexProvision(string $filename): void {
    $this->logStepStart();

    $copy = '.data/db.prod.raw.20250101-000000.sql';
    File::copy('.data/' . $filename, $copy);

    $this->logSubstep('Replace the database and apply the code');
    $this->cmd(
      './vendor/bin/vortex provision --yes',
      [
        '* [ OK ] load-db',
        '* [ OK ] update-db',
        '* [ OK ] enable-modules',
        '* [ OK ] run-deploy-hooks',
        '* [ OK ] sanitize-db',
        '* [ OK ] set-accounts',
        '* [ OK ] disable-maintenance',
        '* Finished in',
      ],
      txt: 'Provision from a pulled copy with the application',
      env: ['VORTEX_PROVISION_OVERRIDE_DB' => '1', 'SHELL_VERBOSITY' => FALSE],
    );
    $this->cmd('ahoy drush status --field=bootstrap', '* Successful', txt: 'Site works after the provision');
    $this->assertDatabaseIsSanitized(TRUE);

    $this->logSubstep('Keep the database and apply the code');
    $this->cmd(
      './vendor/bin/vortex provision --yes --keep-db',
      [
        '! load-db',
        '! sanitize-db',
        '* [ OK ] run-deploy-hooks',
        '* [ OK ] disable-maintenance',
      ],
      txt: 'Provision with the application and keep the database',
      env: ['VORTEX_PROVISION_OVERRIDE_DB' => '1', 'SHELL_VERBOSITY' => FALSE],
    );

    File::remove($copy);

    $this->logStepFinish();
  }

  protected function subtestVortexProvisionFallbackToProfile(): void {
    $this->logStepStart();

    $this->logSubstep('Export configuration from the provisioned site');
    $this->cmd('ahoy drush cex -y', '* ../config/default', 'Export configuration should complete successfully');
    $this->syncToHost('config');
    $this->assertFilesWildcardExists('config/default/*.yml');

    $this->logSubstep('Remove the copies of the database');
    $this->removeDatabaseCopies();

    $this->logSubstep('Drop the database to simulate a fresh environment');
    $this->cmd('ahoy drush sql:drop -y', txt: 'Database should be dropped successfully');

    $this->cmd('ahoy flush-redis', txt: 'Redis cache flushed so the kernel rebuilds its container');

    $this->logSubstep('Provision without fallback should fail');
    $this->fileAddVar('.env', 'VORTEX_PROVISION_FALLBACK_TO_PROFILE', 0);
    $this->syncToContainer(['.env']);
    $this->cmdFail(
      './vendor/bin/vortex provision --yes',
      '* There is no pulled copy in ./.data.',
      'Provision without fallback should fail when no database dump is available',
      env: ['SHELL_VERBOSITY' => FALSE],
    );

    $this->logSubstep('Provision with fallback should succeed');
    $this->fileAddVar('.env', 'VORTEX_PROVISION_FALLBACK_TO_PROFILE', 1);
    $this->syncToContainer(['.env']);
    $this->cmd(
      './vendor/bin/vortex provision --yes',
      [
        '* [ OK ] install-profile',
        '! load-db',
        '! import-config',
        '! run-deploy-hooks',
      ],
      'Provision with fallback should complete successfully',
      env: ['SHELL_VERBOSITY' => FALSE],
      tio: 15 * 60,
    );

    $this->logSubstep('Assert that Shield module is enabled');
    $this->cmd('ahoy drush pm:list --status=enabled --type=module --format=list', '* shield', 'Shield module should be enabled after fallback provision');

    $this->logSubstep('Assert that homepage does not contain database dump content');
    $this->assertWebpageNotContains('/', 'This demo page is sourced from the Vortex database dump file', 'Homepage should not show database dump content after fallback provision');

    $this->logSubstep('Assert that homepage is accessible');
    $this->assertWebpageContains('/', '<html', 'Homepage should be a valid HTML page');

    $this->logStepFinish();
  }

  protected function assertDatabaseIsSanitized(bool $is_sanitized): void {
    $this->cmd(
      'docker compose exec -T cli vendor/bin/drush sql:query "SELECT name FROM vortex_copy"',
      ($is_sanitized ? '*' : '!') . ' .sanitized.',
      txt: 'Database remembers whether it is sanitized'
    );
  }

  protected function subtestAhoyLint(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->cmd('ahoy lint', tio: 120, ito: 90, txt: '`ahoy lint` runs successfully');

    $this->logStepFinish();
  }

  protected function subtestAhoyLintBe(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Assert that BE lint failure works');
    $test_file = $webroot . '/modules/custom/sw_base/sw_base.deploy.php';
    $this->fileAppend($test_file, '$a=1;');
    $this->syncToContainer($test_file);

    $this->cmdFail('ahoy lint-be', tio: 120, ito: 90, txt: '`ahoy lint-be` fails as expected on code with linting issues');

    $this->logSubstep('Assert that BE lint tool disabling works');
    // Replace with some valid XML element to avoid XML parsing errors.
    $config_file = 'phpcs.xml';
    $this->fileBackup($config_file);
    File::replaceContentInFile($config_file, '<file>' . $webroot . '/modules/custom</file>', '<exclude-pattern>somefile</exclude-pattern>');
    $this->syncToContainer($config_file);

    $this->cmd('ahoy lint-be', tio: 120, ito: 90, txt: '`ahoy lint-be` runs successfully after disabling the custom module folder in phpcs.xml');

    $this->fileRestore($test_file);
    $this->syncToContainer($test_file);
    $this->fileRestore($config_file);
    $this->syncToContainer($config_file);

    $this->logStepFinish();
  }

  protected function subtestAhoyLintBeDebugCalls(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Assert that debug calls in custom code fail BE lint as errors');
    $module_file = $webroot . '/modules/custom/sw_base/sw_base.deploy.php';
    $theme_file = $webroot . '/themes/custom/star_wars/src/Hook/StarWarsHooks.php';
    $this->fileAppend($module_file, "\nvar_dump(1);\nprint_r(1);\ndump(1);\ndpm(1);\nkint(1);\n");
    $this->fileAppend($theme_file, "\nvar_dump(1);\n");
    $this->syncToContainer([$module_file, $theme_file]);

    // 'dpm()' and 'kint()' come from the Drupal standard's own list, so they
    // prove the ruleset extends that list instead of replacing it.
    $this->cmdFail('ahoy lint-be', [
      '* sw_base.deploy.php',
      '* StarWarsHooks.php',
      '* The use of function var_dump() is forbidden',
      '* The use of function print_r() is forbidden',
      '* The use of function dump() is forbidden',
      '* The use of function dpm() is forbidden',
      '* The use of function kint() is forbidden',
      '* Drupal.Functions.DiscouragedFunctions.Found',
      '! is discouraged',
      '! Drupal.Functions.DiscouragedFunctions.Discouraged',
    ], tio: 120, ito: 90, txt: '`ahoy lint-be` fails with errors on debug calls in a custom module and a custom theme');

    $this->fileRestore($module_file);
    $this->fileRestore($theme_file);
    $this->syncToContainer([$module_file, $theme_file]);

    $this->logSubstep('Assert that debug calls in contrib and core code are not linted');
    $contrib_dir = $webroot . '/modules/contrib/sw_debug_canary';
    $contrib_file = $contrib_dir . '/sw_debug_canary.module';
    $core_file = $webroot . '/core/sw_debug_canary.php';
    File::dump($contrib_file, "<?php\n\nvar_dump(1);\n");
    File::dump($core_file, "<?php\n\nvar_dump(1);\n");
    $this->syncToContainer([$contrib_file, $core_file]);

    $this->cmd('ahoy cli vendor/bin/phpcs', '! The use of function var_dump() is forbidden', tio: 120, ito: 90, txt: '`phpcs` passes with debug calls in contrib and core code');

    $this->removePathHostAndContainer($contrib_dir);
    $this->removePathHostAndContainer($core_file);

    $this->logStepFinish();
  }

  protected function subtestAhoyLintBeRector(string $webroot = 'web'): void {
    $this->logStepStart();

    // Rector reports success when its rule sets load nothing, so a passing
    // `ahoy lint-be` is not evidence that the Drupal rules ran. Seed a
    // deprecation that only those rules rewrite: the run has to fail, and the
    // failure has to name the rule that caught it, because an unrelated rule
    // firing on this file would otherwise mask a set that stopped loading.
    $this->logSubstep('Assert that the Drupal Rector rule sets are loaded');
    $test_file = $webroot . '/modules/custom/sw_base/src/RectorCanary.php';
    $canary = <<<'PHP'
      <?php

      declare(strict_types=1);

      namespace Drupal\sw_base;

      /**
       * Holds a deprecated call for the Rector rule set assertion.
       */
      class RectorCanary {

        /**
         * Returns the maximum severity of the passed requirements.
         */
        public function severity(): int {
          return drupal_requirements_severity([]);
        }

      }

      PHP;
    File::dump($test_file, $canary);
    $this->syncToContainer($test_file);

    $this->cmdFail('ahoy cli vendor/bin/rector --dry-run --clear-cache', ['* FunctionToStaticRector'], tio: 300, ito: 180, txt: '`rector` fails and names the rule that rewrote a deprecated Drupal call');

    $this->removePathHostAndContainer($test_file);

    $this->logStepFinish();
  }

  protected function subtestAhoyUpdateLintBaseline(string $webroot = 'web'): void {
    $this->logStepStart();

    $baseline_file = 'phpstan-baseline.neon';
    $config_file = 'phpstan.neon';
    $include_commented = "# includes:\n#   - phpstan-baseline.neon";
    $include = "includes:\n  - phpstan-baseline.neon";
    $fixed_file = $webroot . '/modules/custom/sw_base/src/BaselineCanaryFixed.php';
    $kept_file = $webroot . '/modules/custom/sw_base/src/BaselineCanaryKept.php';
    $new_file = $webroot . '/modules/custom/sw_base/src/BaselineCanaryNew.php';
    // Raw format prints 1 error per line, so a long class name is never
    // wrapped across lines of the table output.
    $phpstan = 'ahoy cli vendor/bin/phpstan --error-format=raw';

    $this->logSubstep('Assert that existing violations fail the analysis');
    File::dump($fixed_file, $this->baselineCanary('BaselineCanaryFixed'));
    File::dump($kept_file, $this->baselineCanary('BaselineCanaryKept'));
    $this->syncToContainer([$fixed_file, $kept_file]);
    $this->cmdFail($phpstan, ['* BaselineCanaryFixed::number()', '* BaselineCanaryKept::number()'], tio: 300, ito: 180, txt: '`phpstan` fails on violations in existing code');

    $this->logSubstep('Assert that a baseline is not loaded while its include is commented out');
    $this->cmd('ahoy update-lint-baseline', ['* Baseline generated'], tio: 300, ito: 180, txt: '`ahoy update-lint-baseline` records the existing violations');
    $this->syncToHost($baseline_file);
    $this->assertFileContainsString($baseline_file, 'BaselineCanaryFixed.php', 'Baseline should record the violation that gets fixed later');
    $this->assertFileContainsString($baseline_file, 'BaselineCanaryKept.php', 'Baseline should record the violation that stays');
    $this->cmdFail($phpstan, ['* BaselineCanaryKept::number()'], tio: 300, ito: 180, txt: '`phpstan` ignores the baseline while the shipped include is commented out');

    $this->logSubstep('Assert that the baseline makes the analysis pass');
    $this->assertFileContainsString($config_file, $include_commented, 'phpstan.neon should ship the baseline include commented out');
    $this->fileBackup($config_file);
    File::replaceContentInFile($config_file, $include_commented, $include);
    $this->syncToContainer($config_file);
    $this->cmd($phpstan, tio: 300, ito: 180, txt: '`phpstan` passes with the existing violations in the baseline');

    $this->logSubstep('Assert that a new violation still fails the analysis');
    File::dump($new_file, $this->baselineCanary('BaselineCanaryNew'));
    $this->syncToContainer($new_file);
    $this->cmdFail($phpstan, ['* BaselineCanaryNew::number()', '! BaselineCanaryKept::number()'], tio: 300, ito: 180, txt: '`phpstan` fails on a violation that the baseline does not record');
    $this->removePathHostAndContainer($new_file);

    // The kept violation proves that regeneration reads every current error
    // instead of applying the baseline it replaces.
    $this->logSubstep('Assert that a fixed violation must be removed from the baseline');
    $this->removePathHostAndContainer($fixed_file);
    $this->cmdFail($phpstan, ['* was not matched in reported errors'], tio: 300, ito: 180, txt: '`phpstan` fails on a baseline entry for a fixed violation');
    $this->cmd('ahoy update-lint-baseline', tio: 300, ito: 180, txt: '`ahoy update-lint-baseline` regenerates the baseline without the fixed violation');
    $this->syncToHost($baseline_file);
    $this->assertFileNotContainsString($baseline_file, 'BaselineCanaryFixed.php', 'Regenerated baseline should not record the fixed violation');
    $this->assertFileContainsString($baseline_file, 'BaselineCanaryKept.php', 'Regenerated baseline should still record the remaining violation');
    $this->cmd($phpstan, tio: 300, ito: 180, txt: '`phpstan` passes with the regenerated baseline');

    $this->removePathHostAndContainer($kept_file);
    $this->removePathHostAndContainer($baseline_file);
    $this->fileRestore($config_file);
    $this->syncToContainer($config_file);

    $this->logStepFinish();
  }

  /**
   * Build a class whose method returns a value of the wrong type.
   */
  protected function baselineCanary(string $class): string {
    return <<<PHP
      <?php

      declare(strict_types=1);

      namespace Drupal\\sw_base;

      /**
       * Holds a type error for the PHPStan baseline assertion.
       */
      class {$class} {

        /**
         * Returns a number.
         */
        public function number(): int {
          return 'one';
        }

      }

      PHP;
  }

  protected function subtestAhoyLintFe(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Assert that FE lint failure works for npm lint');
    $test_file = $webroot . '/themes/custom/star_wars/scss/components/_test.scss';
    File::dump($test_file, '.abc{margin: 0px;}');
    $this->syncToContainer($test_file);

    $this->cmdFail('ahoy lint-fe', tio: 120, ito: 90, txt: '`ahoy lint-fe` fails as expected for NPM linters on code with linting issues');

    $this->removePathHostAndContainer($test_file);

    $this->logSubstep('Assert that FE lint failure works for Twig CS Fixer');
    $test_file1 = $webroot . '/modules/custom/sw_base/templates/block/test1.twig';
    $test_file2 = $webroot . '/themes/custom/star_wars/templates/block/test2.twig';
    File::dump($test_file1, "{{ set a='a' }}");
    File::dump($test_file2, "{{ set b='b' }}");
    $this->syncToContainer([$test_file1, $test_file2]);

    $this->cmdFail('ahoy lint-fe', tio: 120, ito: 90, txt: '`ahoy lint-fe` should fail for Twig CS Fixer as expected on code with linting issues');

    $this->removePathHostAndContainer($test_file1);
    $this->removePathHostAndContainer($test_file2);

    $this->logStepFinish();
  }

  protected function subtestAhoyLintFeDebugCalls(string $webroot = 'web'): void {
    $this->logStepStart();

    $canary = "console.log('canary');\ndebugger;\n";

    // The module and theme linters run in sequence and the first failure stops
    // the run, so each location is asserted on its own.
    $this->logSubstep('Assert that debug calls in custom module JS fail FE lint');
    $module_file = $webroot . '/modules/custom/sw_base/js/sw_base_debug_canary.js';
    File::dump($module_file, $canary);
    $this->syncToContainer($module_file);

    $this->cmdFail('ahoy lint-fe', ['* sw_base_debug_canary.js', '* no-console', '* no-debugger'], tio: 120, ito: 90, txt: '`ahoy lint-fe` fails on `console.log()` and `debugger` in custom module JS');

    $this->removePathHostAndContainer($module_file);

    $this->logSubstep('Assert that debug calls in custom theme JS fail FE lint');
    $theme_file = $webroot . '/themes/custom/star_wars/js/star_wars_debug_canary.js';
    File::dump($theme_file, $canary);
    $this->syncToContainer($theme_file);

    $this->cmdFail('ahoy lint-fe', ['* star_wars_debug_canary.js', '* no-console', '* no-debugger'], tio: 120, ito: 90, txt: '`ahoy lint-fe` fails on `console.log()` and `debugger` in custom theme JS');

    $this->removePathHostAndContainer($theme_file);

    $this->logStepFinish();
  }

  protected function subtestAhoyLintSdc(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Assert that SDC validation succeeds on valid components');
    $this->cmd('ahoy lint-sdc', tio: 120, ito: 90, txt: '`ahoy lint-sdc` runs successfully on valid components');

    $this->logSubstep('Assert that SDC validation failure works');
    $component = $webroot . '/themes/custom/star_wars/components/button/button.twig';
    $this->fileAppend($component, "\n{{ broken");
    $this->syncToContainer($component);

    $this->cmdFail('ahoy lint-sdc', tio: 120, ito: 90, txt: '`ahoy lint-sdc` fails as expected on a component with a Twig error');

    $this->fileRestore($component);
    $this->syncToContainer($component);

    $this->logStepFinish();
  }

  protected function subtestAhoyLintTests(): void {
    $this->logStepStart();

    $this->logSubstep('Assert that Test lint works for Gherkin Lint');
    $this->cmd('ahoy lint-tests', txt: '`ahoy lint-tests` runs successfully');

    $this->logSubstep('Assert that Test lint failure works for Gherkin Lint');
    $test_file = 'tests/behat/features/test.feature';
    File::dump($test_file, 'Feature:');
    $this->syncToContainer($test_file);

    $this->cmdFail('ahoy lint-tests', txt: '`ahoy lint-tests` should fail as expected on code with linting issues');

    $this->removePathHostAndContainer($test_file);

    $this->logStepFinish();
  }

  protected function subtestAhoyTest(): void {
    $this->logStepStart();

    $this->removePathHostAndContainer('.logs');

    $this->cmd('ahoy test', tio: 300, ito: 240, txt: 'All tests passed');

    $this->syncToHost('.logs');
    $this->assertFileExists('.logs/test_results/phpunit/phpunit.xml', 'PHPUnit test results XML file should exist');

    $this->removePathHostAndContainer('.logs');

    $this->logStepFinish();
  }

  protected function subtestAhoyTestUnit(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->runAhoyTestPhpunit('unit', $webroot . '/modules/custom/sw_base/tests/src/Unit/ExampleTest.php');

    $this->logStepFinish();
  }

  protected function subtestAhoyTestUnitSettingsLocalSkip(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Create settings.local.php to verify DRUPAL_SETTINGS_LOCAL_SKIP works');
    $this->createDevelopmentSettings($webroot);
    $this->syncToContainer($webroot . '/sites/default/settings.local.php');
    $this->syncToContainer($webroot . '/sites/default/services.local.yml');

    $this->logSubstep('Run unit tests with settings.local.php present');
    $this->cmd('ahoy test-unit --no-coverage --group=drupal_settings', 'OK (', txt: 'Settings unit tests pass with settings.local.php present');

    $this->logSubstep('Clean up settings.local.php');
    $this->removeDevelopmentSettings($webroot);
    $this->removePathHostAndContainer($webroot . '/sites/default/settings.local.php');
    $this->removePathHostAndContainer($webroot . '/sites/default/services.local.yml');

    $this->logStepFinish();
  }

  protected function subtestAhoyTestKernel(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->runAhoyTestPhpunit('kernel', $webroot . '/modules/custom/sw_base/tests/src/Kernel/ExampleTest.php');

    $this->logStepFinish();
  }

  protected function subtestAhoyTestFunctional(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->runAhoyTestPhpunit('functional', $webroot . '/modules/custom/sw_base/tests/src/Functional/ExampleTest.php');

    $this->logStepFinish();
  }

  protected function subtestAhoyTestFunctionalJavascript(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->removePathHostAndContainer('.logs');

    $file = $webroot . '/modules/custom/sw_base/tests/src/FunctionalJavascript/ExampleTest.php';
    $this->assertFileExists($file);

    $this->logSubstep('Run all FunctionalJavascript tests');
    $this->cmd('ahoy test-functional-javascript --no-coverage', 'OK (', txt: 'All FunctionalJavascript tests passed', tio: 300, ito: 240);
    $this->syncToHost('.logs');
    $this->assertFileExists('.logs/test_results/phpunit/phpunit.xml');
    $this->syncToHost($webroot . '/sites/simpletest/browser_output');
    $this->assertDirectoryExists($webroot . '/sites/simpletest/browser_output');
    $this->assertFilesWildcardExists($webroot . '/sites/simpletest/browser_output/*html');
    $this->assertFilesWildcardExists($webroot . '/sites/simpletest/browser_output/*png');

    $this->removePathHostAndContainer('.logs');

    $this->logSubstep('Assert that Drupal FunctionalJavascript test failure works');
    $this->fileBackup($file);
    File::replaceContentInFile($file, 'assertEquals', 'assertNotEquals');
    $this->syncToContainer($file);

    $this->cmdFail('ahoy test-functional-javascript', tio: 300, ito: 240);
    $this->syncToHost('.logs');
    $this->assertFileExists('.logs/test_results/phpunit/phpunit.xml');

    $this->fileRestore($file);
    $this->syncToContainer($file);
    $this->removePathHostAndContainer('.logs');

    $this->logStepFinish();
  }

  protected function runAhoyTestPhpunit(string $type, string $file): void {
    $this->removePathHostAndContainer('.logs');

    $this->assertFileExists($file);

    $this->logSubstep('Run all ' . ucfirst($type) . ' tests');
    $this->cmd('ahoy test-' . $type . ' --no-coverage', 'OK (');
    $this->syncToHost('.logs');
    $this->assertFileExists('.logs/test_results/phpunit/phpunit.xml');

    $this->removePathHostAndContainer('.logs');

    $this->logSubstep('Assert that Drupal ' . $type . ' test failure works');
    $this->fileBackup($file);
    File::replaceContentInFile($file, 'assertEquals', 'assertNotEquals');
    $this->syncToContainer($file);

    $this->cmdFail('ahoy test-' . $type);
    $this->syncToHost('.logs');
    $this->assertFileExists('.logs/test_results/phpunit/phpunit.xml');

    $this->fileRestore($file);
    $this->syncToContainer($file);
    $this->removePathHostAndContainer('.logs');
  }

  protected function subtestAhoyTestJs(string $webroot = 'web'): void {
    $this->logStepStart();

    $file = $webroot . '/modules/custom/sw_demo/js/tests/sw_demo.test.js';
    $this->assertFileExists($file);

    $this->logSubstep('Run all Jest tests');
    $this->cmd('ahoy test-js', 'Tests:');

    $this->logSubstep('Assert Jest coverage files are present');
    $this->syncToHost('.logs');
    $this->assertDirectoryExists('.logs/coverage/jest');
    $this->assertFileExists('.logs/coverage/jest/cobertura.xml');
    $this->assertDirectoryExists('.logs/coverage/jest/lcov-report');
    $this->assertFileContainsString('.logs/coverage/jest/cobertura.xml', 'line-rate="1"');
    $this->assertFileContainsString('.logs/coverage/jest/cobertura.xml', 'branch-rate="1"');

    $this->logSubstep('Run Jest tests matching a path pattern');
    $this->cmd('ahoy test-js -- --testPathPattern=sw_demo', 'Tests:');

    $this->logSubstep('Run a specific Jest test by name');
    $this->cmd('ahoy test-js -- -t "should have the expected storage key"', 'Tests:');

    $this->logSubstep('Assert Jest passes when there are no tests');
    $this->fileBackup($file);
    $this->removePathHostAndContainer($file);
    $this->cmd('ahoy test-js', 'No tests found, exiting with code 0');
    $this->fileRestore($file);
    $this->syncToContainer($file);

    $this->logSubstep('Assert that Jest test failure works');
    $this->fileBackup($file);
    File::replaceContentInFile($file, 'toBe(true)', 'toBe(false)');
    $this->syncToContainer($file);
    $this->cmdFail('ahoy test-js');

    $this->fileRestore($file);
    $this->syncToContainer($file);

    $this->logStepFinish();
  }

  protected function subtestAhoyTestBdd(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Run all BDD tests');

    $this->cmd('ahoy test-bdd', tio: 240, ito: 90);
    $this->syncToHost('.logs');
    $this->assertDirectoryExists('.logs/screenshots');
    $this->assertFileExists('.logs/screenshots/behat-test-screenshot.html');
    $this->assertFileContainsString('.logs/screenshots/behat-test-screenshot.html', 'Current URL: http://webserver:8080/');
    $this->assertFileContainsString('.logs/screenshots/behat-test-screenshot.html', 'Feature: Behat configuration');
    $this->assertFileContainsString('.logs/screenshots/behat-test-screenshot.html', 'Step: I save screenshot with name');
    $this->assertFileContainsString('.logs/screenshots/behat-test-screenshot.html', 'Datetime:');
    $this->assertDirectoryExists('.logs/test_results');
    $this->assertFileExists('.logs/test_results/behat/default.xml');

    $this->removePathHostAndContainer('.logs');

    $this->logSubstep('Run tagged BDD tests');

    $this->cmd('ahoy test-bdd -- --tags=smoke');
    $this->syncToHost('.logs');
    $this->assertDirectoryExists('.logs/test_results');
    $this->assertFileExists('.logs/test_results/behat/default.xml');
    $this->assertDirectoryExists('.logs/screenshots');
    $this->assertFilesWildcardExists('.logs/screenshots/*html');
    $this->assertFilesWildcardExists('.logs/screenshots/*png');

    $this->removePathHostAndContainer('.logs');

    $this->logSubstep('Assert that Behat tests failure works');

    $test_file = 'tests/behat/features/homepage.feature';

    $this->fileAppend($test_file, "\nAnd the path should be \"some-non-existing-page\"");
    $this->syncToContainer($test_file);

    $this->cmdFail('ahoy test-bdd');
    $this->syncToHost('.logs');
    $this->assertDirectoryExists('.logs/test_results');
    $this->assertFileExists('.logs/test_results/behat/default.xml');
    $this->assertDirectoryExists('.logs/screenshots');

    $this->fileRestore($test_file);
    $this->syncToContainer($test_file);
    $this->removePathHostAndContainer('.logs');

    $this->logStepFinish();
  }

  protected function subtestAhoyTestBddFast(string $webroot = 'web', ?string $tags = NULL): void {
    $this->logStepStart();

    $this->substepWarmCaches();

    $this->logSubstep('Run all BDD tests');
    $this->cmd('ahoy test-bdd', arg: $tags !== NULL ? ['--', '--tags=' . $tags] : [], txt: '`ahoy test-bdd` runs successfully');
    $this->syncToHost('.logs');
    $this->assertDirectoryContainsString('.logs/screenshots', 'html', message: 'Screenshots directory should not be empty after BDD tests');
    $this->assertFileExists('.logs/test_results/behat/default.xml', 'Behat test results XML file should exist');

    $this->removePathHostAndContainer('.logs');

    $this->logStepFinish();
  }

  protected function subtestAhoyInstallFrontend(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Remove existing node_modules');

    $this->removePathHostAndContainer('node_modules');
    $this->assertDirectoryDoesNotExist('node_modules', 'Root node_modules should not exist before `ahoy install-frontend`');
    $this->removePathHostAndContainer($webroot . '/themes/custom/star_wars/node_modules');
    $this->assertDirectoryDoesNotExist($webroot . '/themes/custom/star_wars/node_modules', 'Theme node_modules should not exist before `ahoy install-frontend`');

    $this->logSubstep('Run `ahoy install-frontend` to install all frontend dependencies');

    $this->cmd('ahoy install-frontend');
    $this->syncToHost('node_modules');
    $this->assertDirectoryExists('node_modules', 'Root node_modules should exist after `ahoy install-frontend`');
    $this->syncToHost($webroot . '/themes/custom/star_wars/node_modules');
    $this->assertDirectoryExists($webroot . '/themes/custom/star_wars/node_modules', 'Theme node_modules should exist after `ahoy install-frontend`');

    $this->logStepFinish();
  }

  protected function subtestAhoyCompileFrontend(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Build FE assets for production');

    $test_color1 = '#7e57e2';
    $test_color2 = '#91ea5e';
    $variables_file = $webroot . '/themes/custom/star_wars/scss/_variables.scss';
    $minified_file = $webroot . '/themes/custom/star_wars/build/css/star_wars.min.css';
    $this->fileBackup($minified_file);

    $this->assertFileNotContainsString($minified_file, $test_color1, 'Minified CSS file should not contain test color before build');
    $this->fileAppend($variables_file, "\$color-tester: {$test_color1};\n\$color-primary: \$color-tester;\n");
    $this->syncToContainer($variables_file);

    $this->cmd('ahoy compile-frontend');
    $this->syncToHost($minified_file);
    $this->assertFileContainsString($minified_file, 'background:' . $test_color1, 'Assets compiled for production are minified (no spaces between properties and their values)');

    $this->fileRestore($variables_file);

    $this->logSubstep('Build FE assets for development');

    $this->assertFileNotContainsString($minified_file, $test_color2, 'Minified CSS file should not contain second test color before development build');

    $this->fileAppend($variables_file, "\$color-please: {$test_color2};\n\$color-primary: \$color-please;\n");
    $this->syncToContainer($variables_file);

    $this->cmd('ahoy compile-frontend-dev');
    $this->syncToHost($minified_file);
    $this->assertFileContainsString($minified_file, 'background: ' . $test_color2, 'Assets compiled for development are not minified (contains spaces between properties and their values)');

    $this->fileRestore($variables_file);
    $this->fileRestore($minified_file);

    $this->logStepFinish();
  }

  protected function subtestAhoyStorybook(string $webroot = 'web'): void {
    $this->logStepStart();

    $stories_file = $webroot . '/themes/custom/star_wars/components/button/button.stories.twig';
    $added_story = "  {% story rebuilt with {name: 'Rebuilt', args: {label: 'Rebuilt'}} %}\n    {{ include('star_wars:button', {label: label}, with_context: false) }}\n  {% endstory %}\n\n{% endstories %}";

    $this->logSubstep('Assert that the build published the Storybook application');
    $this->assertStorybookServed($webroot);
    $this->assertWebpageNotContains('/storybook/index.json', '"components-button--rebuilt"', 'Story index should not list a story that does not exist yet');

    $this->logSubstep('Assert that project information lists the Storybook addresses');
    $this->cmd('ahoy info', ['* Storybook library URL       : http://star_wars.docker.amazee.io/storybook', '* Storybook dev server URL    : http://localhost:'], '`ahoy info` should show the Storybook library and development server addresses');

    $this->logSubstep('Start the development server and the story watcher in the container');
    $this->cmd('ahoy run-storybook --smoke-test', ['* Watching', '* Smoke tests passed'], '`ahoy run-storybook` should start the story watcher and the development server in the container', ito: 300);

    $this->logSubstep('Add a story and rebuild the Storybook application');
    $this->fileBackup($stories_file);
    File::replaceContentInFile($stories_file, '{% endstories %}', $added_story);
    $this->syncToContainer($stories_file);
    $this->cmd('ahoy compile-storybook', ['* [ OK ] generate-stories', '* [ OK ] build-library', '* Storybook library: http://star_wars.docker.amazee.io/storybook'], '`ahoy compile-storybook` should compile the added story and rebuild the Storybook application in place', ito: 300);
    $this->assertWebpageContains('/storybook/index.json', '"components-button--rebuilt"', 'Rebuilt story index should list the added story');
    $this->assertStorybookServed($webroot);

    $this->logSubstep('Remove the story and re-provision over the published application');
    $this->fileRestore($stories_file);
    $this->syncToContainer($stories_file);
    $this->cmd('./vendor/bin/vortex provision --yes', ['* [ OK ] generate-stories', '* [ OK ] build-library'], 'Provision should recompile the stories and rebuild the Storybook application', env: ['SHELL_VERBOSITY' => FALSE], ito: 300);
    $this->assertWebpageNotContains('/storybook/index.json', '"components-button--rebuilt"', 'Re-provisioned story index should not list the removed story');
    $this->assertStorybookServed($webroot);

    $this->logStepFinish();
  }

  protected function assertStorybookServed(string $webroot = 'web'): void {
    $this->cmd('docker compose exec -T cli curl -s -o /dev/null -D - http://webserver:8080/storybook', ['* 301 Moved Permanently', '* Location: /storybook/'], 'Storybook path without a trailing slash should redirect with a relative location');

    $this->assertWebpageContains('/storybook/', 'storybook-root', 'Storybook application should be served at /storybook/');
    $this->assertWebpageContains('/storybook/iframe.html', 'storybook-root', 'Storybook preview frame should be served');

    $index = $this->fetchWebpageContent('/storybook/index.json');
    foreach (['default', 'link', 'secondary'] as $story) {
      $this->assertStringContainsString(sprintf('"components-button--%s"', $story), $index, sprintf('Story index should list the "%s" button story', $story));
    }

    $story_id = $this->fetchStorybookStoryId($webroot . '/themes/custom/star_wars/components/button/button.stories.json', 'Default');
    $rendered = $this->fetchWebpageContent('/storybook/stories/render/' . $story_id . '?label=Rendered%20by%20Drupal');
    $this->assertStringContainsString('class="button"', $rendered, 'Drupal should render the button component for the story');
    $this->assertStringContainsString('Rendered by Drupal', $rendered, 'Drupal should render the story with the arguments from the request');

    $render_url = escapeshellarg('http://webserver:8080/storybook/stories/render/' . $story_id);
    $this->cmd('docker compose exec -T cli curl -s -o /dev/null -D - -H ' . escapeshellarg('Origin: http://localhost:6006') . ' ' . $render_url, '* Access-Control-Allow-Origin: http://localhost:6006', 'Story renders should be shared with the development server origin');
    $this->cmd('docker compose exec -T cli curl -s -o /dev/null -D - -H ' . escapeshellarg('Origin: http://example.com') . ' ' . $render_url, '! Access-Control-Allow-Origin', 'Story renders should not be shared with other origins');
    $this->cmd('docker compose exec -T cli curl -s -o /dev/null -D - http://webserver:8080/storybook/index.json', '* Cache-Control: no-cache', 'Storybook entry files should be revalidated so a rebuilt library is picked up');
  }

  protected function fetchStorybookStoryId(string $stories_file, string $story_name): string {
    $this->cmd('docker compose exec -T cli cat ' . escapeshellarg($stories_file), txt: 'Read the compiled stories');
    $compiled = json_decode($this->processGet()->getOutput(), TRUE);
    $this->assertIsArray($compiled, sprintf('Compiled stories in %s should be valid JSON', $stories_file));
    $stories = $compiled['stories'] ?? NULL;
    $this->assertIsArray($stories, sprintf('Compiled stories in %s should list stories', $stories_file));

    foreach ($stories as $story) {
      if (!is_array($story) || ($story['name'] ?? NULL) !== $story_name) {
        continue;
      }

      $parameters = $story['parameters'] ?? NULL;
      $server = is_array($parameters) ? ($parameters['server'] ?? NULL) : NULL;
      $id = is_array($server) ? ($server['id'] ?? NULL) : NULL;

      if (is_string($id) && $id !== '') {
        return $id;
      }
    }

    $this->fail(sprintf('Compiled stories in %s should contain the "%s" story with a server ID', $stories_file, $story_name));
  }

  protected function subtestAhoyDbui(): void {
    $this->logStepStart();

    $this->cmd('ahoy info', ['* phpMyAdmin URL on host      : http://127.0.0.1:', '! Containers are not running.'], '`ahoy info` should show the phpMyAdmin URL');

    // A path that does not exist hides Sequel Ace on macOS hosts.
    $this->cmd('ahoy dbui', ['* Open the database in phpMyAdmin:', '* http://127.0.0.1:', '! Sequel Ace is not installed'], '`ahoy dbui` should fall back to the phpMyAdmin URL', env: ['VORTEX_HOST_SEQUELACE_PATH' => '/nonexistent', 'SHELL_VERBOSITY' => FALSE]);

    $this->logSubstep('Assert that VORTEX_DBUI_CLIENT selects the database client');
    $this->cmd('ahoy dbui', ['* Open the database in phpMyAdmin:', '* /index.php?server=1', '! Sequel Ace'], '`ahoy dbui` should print the phpMyAdmin URL when phpMyAdmin is selected', env: ['VORTEX_DBUI_CLIENT' => 'phpmyadmin', 'SHELL_VERBOSITY' => FALSE]);
    $this->cmdFail('ahoy dbui', ['* Sequel Ace is not installed.', '! phpMyAdmin'], '`ahoy dbui` should skip phpMyAdmin when Sequel Ace is selected', env: ['VORTEX_DBUI_CLIENT' => 'sequelace', 'VORTEX_HOST_SEQUELACE_PATH' => '/nonexistent', 'SHELL_VERBOSITY' => FALSE]);

    $this->logSubstep('Assert that phpMyAdmin opens the project database without a login');
    $this->cmd('docker compose exec -T cli curl -sf', ['* users_field_data', '! pma_username'], 'phpMyAdmin should list the tables of the project database', arg: ['http://dbui/index.php?route=/database/structure&db=drupal']);

    $this->logStepFinish();
  }

  protected function subtestAhoyLighthouse(): void {
    $this->logStepStart();

    $this->logSubstep('Audit the front page and a path passed as an argument');
    $this->cmd('ahoy test-lighthouse / /user/login', [
      '* Pages to audit: 2',
      '* [ OK ] http://webserver:8080/',
      '* [ OK ] http://webserver:8080/user/login',
      '* Performance: ',
      '* SEO: ',
      '* [ OK ] audit-pages',
    ], '`ahoy test-lighthouse` should audit every page and finish without budgets', env: ['SHELL_VERBOSITY' => FALSE], tio: 600);

    $this->logSubstep('Assert that the reports are written for every page');
    foreach (['01-front', '02-user-login'] as $name) {
      foreach (['html', 'json'] as $format) {
        $this->cmd(sprintf('docker compose exec -T cli test -s .logs/lighthouse/%s.report.%s', $name, $format), txt: sprintf('The %s report of %s should exist', $format, $name));
      }
    }

    $this->cmd('docker compose exec -T cli cat .logs/lighthouse/summary.md', ['* | Page | Performance | Accessibility | Best practices | SEO |', '* | http://webserver:8080/user/login |'], 'The summary should list every audited page');

    $this->logSubstep('Assert that scores below the budgets fail the audit');
    $this->cmdFail('ahoy test-lighthouse /', ['* below budget', '* score(s) below the budget.'], '`ahoy test-lighthouse` should fail when scores are below the budgets', env: [
      'VORTEX_LIGHTHOUSE_BUDGET_PERFORMANCE' => '100',
      'VORTEX_LIGHTHOUSE_BUDGET_ACCESSIBILITY' => '100',
      'VORTEX_LIGHTHOUSE_BUDGET_BEST_PRACTICES' => '100',
      'VORTEX_LIGHTHOUSE_BUDGET_SEO' => '100',
      'SHELL_VERBOSITY' => FALSE,
    ], tio: 600);

    $this->logStepFinish();
  }

  protected function subtestAhoyDebug(): void {
    $this->logStepStart();

    $this->logSubstep('Assert default Xdebug state');
    $this->cmd('ahoy cli "php -v"', '! Xdebug', 'Xdebug is not initially enabled in the container.');
    $this->cmd('ahoy info', ['* Xdebug', '* Disabled', '! Enabled'], '`ahoy info` shows that Xdebug is initially disabled.');

    $this->logSubstep('Enable Xdebug');
    $this->cmd('ahoy debug', '* Enabled debug', '`ahoy debug` enables Xdebug and restarts the stack.');
    $this->cmd('ahoy cli "php -v"', '* Xdebug', 'Xdebug is enabled in the container.');
    $this->cmd('ahoy info', ['! Disabled', '* Enabled'], '`ahoy info` shows that Xdebug is enabled.');

    $this->logSubstep('Assert repeated call does not restart the stack');
    $this->cmd('ahoy debug', '* Debug configuration is already enabled.', '`ahoy debug` does not restart the stack when Xdebug is already enabled.');

    $this->logSubstep('Disable Xdebug');
    $this->cmd('ahoy up', '! debug', txt: 'Restart the stack to disable Xdebug.');
    $this->cmd('ahoy cli "php -v"', '! Xdebug', 'Xdebug is not enabled in the container after a restart.');
    $this->cmd('ahoy info', ['* Xdebug', '* Disabled', '! Enabled'], '`ahoy info` shows that Xdebug is disabled after a restart.');

    $this->logStepFinish();
  }

  protected function subtestAhoyReset(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Create untracked files and directories');
    File::dump('untracked_file.txt', 'test content');
    $this->assertFileExists('untracked_file.txt');

    $this->assertFileExists('.idea/idea_file.txt');

    $this->createDevelopmentSettings($webroot);

    File::mkdir('.logs/screenshots');
    $this->assertDirectoryExists('.logs/screenshots');

    $this->logSubstep('Run reset');
    $this->cmd('ahoy reset');
    sleep(10);

    $this->logSubstep('Assert expected files and directories present or absent after reset');
    // Assert that initial Vortex files have not been removed.
    $this->assertCommonFilesPresent($webroot);

    $this->assertDirectoryDoesNotExist($webroot . '/modules/contrib', 'Contributed modules directory has been removed.');
    $this->assertDirectoryDoesNotExist($webroot . '/themes/contrib', 'Contributed themes directory has been removed.');
    $this->assertDirectoryDoesNotExist('vendor', 'Vendor directory has been removed.');
    $this->assertDirectoryDoesNotExist($webroot . '/themes/custom/star_wars/node_modules', 'Theme node_modules directory has been removed.');
    $this->assertDirectoryExists('.logs/screenshots', 'Screenshots directory still exists.');
    $this->assertFileExists($webroot . '/sites/default/settings.local.php', 'Manually created local settings file exists.');
    $this->assertFileExists($webroot . '/sites/default/services.local.yml', 'Manually created local services file exists.');
    $this->assertFileExists('untracked_file.txt', 'Untracked file still exists.');
    $this->assertFileExists('.idea/idea_file.txt', 'IDE config file still exists.');
    $this->assertDirectoryExists('.git', 'Project is still a Git repository.');

    // Cleanup.
    $this->removeDevelopmentSettings($webroot);

    $this->logStepFinish();
  }

  protected function subtestAhoyResetHard(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Re-install tooling so the reset command is available');
    $this->reinstallToolingToVendor();

    $this->logSubstep('Create untracked files and directories');
    File::dump('untracked_file.txt', 'test content');
    $this->assertFileExists('untracked_file.txt');

    $this->assertFileExists('.idea/idea_file.txt');

    $this->createDevelopmentSettings($webroot);

    File::mkdir('.logs/screenshots');
    $this->assertDirectoryExists('.logs/screenshots');

    $this->logSubstep('Run hard reset');
    $this->cmd('ahoy reset --hard');
    sleep(10);

    $this->logSubstep('Assert expected files and directories present or absent after reset');
    $this->assertCommonFilesPresent($webroot);

    $this->assertDirectoryDoesNotExist($webroot . '/modules/contrib', 'Contributed modules directory has been removed.');
    $this->assertDirectoryDoesNotExist($webroot . '/themes/contrib', 'Contributed themes directory has been removed.');
    $this->assertDirectoryDoesNotExist('vendor', 'Vendor directory has been removed.');
    $this->assertDirectoryDoesNotExist($webroot . '/themes/custom/star_wars/node_modules', 'Theme node_modules directory has been removed.');
    $this->assertDirectoryDoesNotExist('.logs/screenshots', 'Screenshots directory has been removed.');
    $this->assertFileDoesNotExist($webroot . '/sites/default/settings.local.php', 'Manually created local settings file has been removed.');
    $this->assertFileDoesNotExist($webroot . '/sites/default/services.local.yml', 'Manually created local services file has been removed.');
    $this->assertFileDoesNotExist('untracked_file.txt', 'Untracked file has been removed.');
    $this->assertFileExists('.idea/idea_file.txt', 'IDE config file still exists.');
    $this->assertDirectoryExists('.git', 'Project is still a Git repository.');

    // Cleanup.
    $this->removeDevelopmentSettings($webroot);

    $this->logStepFinish();
  }

  protected function subtestAhoySolr(): void {
    $this->logStepStart();

    $this->cmd(
      'ahoy cli "curl -s \"http://search:8983/solr/drupal/select?q=*:*&rows=0&wt=json\""',
      'response',
      'Solr is running and responding to queries'
    );

    $this->logStepFinish();
  }

  protected function subtestAhoyRedis(): void {
    $this->logStepStart();

    $this->logSubstep('Redis service is running');
    $this->cmd('ahoy flush-redis', 'OK', 'Redis service should be running initially');

    $this->logSubstep('Disable Redis Drupal integration');
    $this->fileAddVar('.env', 'DRUPAL_REDIS_ENABLED', '0');
    $this->syncToContainer('.env');
    $this->cmd('ahoy up');
    sleep(10);
    $this->cmd('ahoy flush-redis', txt: 'Redis service should be running after integration was disabled');

    $this->logSubstep('Assert that Redis Drupal integration is not working when disabled');
    $this->substepWarmCaches();
    $this->cmd('docker compose exec -T cache redis-cli --scan', '! config', 'Redis should be empty after caches are warmed with integration disabled');
    $this->cmd('docker compose exec -T cli drush core:requirements --filter="title~=#(Redis)#i" --field=severity', 'Warning', 'Redis should not be connected in Drupal');

    $this->fileRestore('.env');
    $this->syncToContainer('.env');

    $this->logSubstep('Enable Redis Drupal integration');
    $this->fileAddVar('.env', 'DRUPAL_REDIS_ENABLED', '1');
    $this->syncToContainer('.env');

    $this->cmd('ahoy up');
    sleep(10);
    $this->cmd('ahoy flush-redis', txt: 'Redis service should be running after integration was enabled');

    $this->logSubstep('Assert that Redis Drupal integration is working when enabled');
    $this->substepWarmCaches();
    $this->cmd('docker compose exec -T cache redis-cli --scan', 'config', 'Redis should have keys after caches are warmed with integration enabled');
    $this->cmd('docker compose exec -T cli drush core:requirements --filter="title~=#(Redis)#i" --field=severity', 'OK', 'Redis should be connected in Drupal');

    $this->logSubstep('Cleanup after test');
    $this->fileRestore('.env');
    $this->syncToContainer('.env');
    $this->cmd('ahoy up cli');

    $this->logStepFinish();
  }

  protected function subtestAhoyFast404(): void {
    $this->logStepStart();

    // Drupal core serves a near-identical 404 page for the same extensions,
    // so the DOCTYPE from `settings.fast_404.php` is what tells the two apart.
    $error_page = '-//W3C//DTD XHTML+RDFa 1.0//EN';
    $derivative = '/sites/default/files/styles/large/public/missing.jpg';

    $this->logSubstep('Assert that the preboot error page is served for a missing asset');
    $this->assertWebpageContains('/missing.png', $error_page, 'Error page from `settings.fast_404.php` should be served');
    $this->assertWebpageContains('/missing.png', 'The requested URL "/missing.png" was not found on this server.', 'Error page should report the request path resolved before Drupal bootstraps');
    $this->cmd('ahoy cli curl -- -sSL -o /dev/null -w "%{http_code}" http://webserver:8080/missing.png | grep -q 404', txt: 'Missing asset should be answered with a 404 status');

    $this->logSubstep('Assert that a missing image derivative is left to Drupal');
    $this->assertWebpageNotContains($derivative, $error_page, 'Image derivatives are exempt from the static file rules, so the preboot handler must let them through');
    $this->assertWebpageContains($derivative, 'drupal-settings-json', 'Drupal should render the 404 page for a derivative of a missing image');
    $this->cmd('ahoy cli curl -- -sSL -o /dev/null -w "%{http_code}" http://webserver:8080' . $derivative . ' | grep -q 404', txt: 'Missing image derivative should be answered with a 404 status');

    $this->logSubstep('Assert that a route served by Drupal is not intercepted');
    $this->assertWebpageNotContains('/robots.txt', $error_page, '`robots.txt` is served by a module, so the preboot handler must let it through');
    $this->assertWebpageContains('/robots.txt', 'User-agent: *', '`robots.txt` should be served by Drupal');

    $this->logSubstep('Assert that a missing page without an extension is left to Drupal');
    $this->assertWebpageNotContains('/some-missing-page', $error_page, 'Path checking is disabled, so Drupal answers paths that carry no file extension');
    // The settings script only ever appears on a page Drupal itself rendered,
    // so it separates a Drupal 404 from a web server one.
    $this->assertWebpageContains('/some-missing-page', 'drupal-settings-json', 'Drupal should render the 404 page for a path that carries no file extension');
    $this->cmd('ahoy cli curl -- -sSL -o /dev/null -w "%{http_code}" http://webserver:8080/some-missing-page | grep -q 404', txt: 'Missing page should be answered with a 404 status');

    $this->logSubstep('Create an image style and source images for derivative generation');
    // An image style without effects keeps the '.png' extension of the source
    // image, which the Fast 404 extension pattern matches.
    // The command parser treats a backslash as an escape character, so the
    // evaluated code uses the global 'Drupal' class instead of namespaced
    // class names.
    $this->cmd('docker compose exec -T cli drush php:eval ' . escapeshellarg('Drupal::entityTypeManager()->getStorage("image_style")->create(["name" => "fast404_test", "label" => "Fast 404 test"])->save();'), txt: 'Image style without effects should be created');
    $this->cmd('docker compose exec -T cli cp web/core/misc/druplicon.png web/sites/default/files/fast404-anonymous.png', txt: 'Source image for the anonymous request should be created');
    $this->cmd('docker compose exec -T cli cp web/core/misc/druplicon.png web/sites/default/files/fast404-authenticated.png', txt: 'Source image for the logged-in request should be created');

    $this->logSubstep('Assert that a missing derivative of an existing image is generated with a valid token for an anonymous user');
    $this->assertImageDerivativeGeneratedWithValidToken('fast404_test', 'fast404-anonymous.png', 'Missing derivative should be generated for an anonymous user');

    $this->logSubstep('Assert that a missing derivative of an existing image is generated with a valid token for a logged-in user');
    $this->assertImageDerivativeGeneratedWithValidToken('fast404_test', 'fast404-authenticated.png', 'Missing derivative should be generated for a logged-in user', $this->fetchSessionCookie());

    $this->logSubstep('Cleanup after test');
    // Deleting the image style also deletes its derivatives.
    $this->cmd('docker compose exec -T cli drush php:eval ' . escapeshellarg('Drupal::entityTypeManager()->getStorage("image_style")->load("fast404_test")->delete();'), txt: 'Image style should be deleted');
    $this->cmd('docker compose exec -T cli rm -f web/sites/default/files/fast404-anonymous.png web/sites/default/files/fast404-authenticated.png', txt: 'Source images should be removed');

    $this->logStepFinish();
  }

  protected function subtestAhoyRenameUserPath(): void {
    $this->logStepStart();

    $status = 'docker compose exec -T cli curl -sS -o /dev/null -w "%{http_code}"';

    $this->logSubstep('Assert that the login form is served from the default user path');
    $this->cmd($status . ' http://webserver:8080/user/login', '200', 'Default login path should be answered with a 200 status');

    $this->logSubstep('Override the user path');
    // The module renames the routes only when the router is rebuilt, so only
    // the cache rebuild needs the variable. 'ahoy cli' forwards 'DRUPAL_*'
    // variables into the container.
    $this->cmd('ahoy drush cr', env: ['DRUPAL_USER_PATH' => '/staff/'], txt: 'Router should be rebuilt with the overridden user path');

    $this->logSubstep('Assert that the login form is served from the overridden user path');
    $this->cmd($status . ' http://webserver:8080/user/login', '404', 'Default login path should be answered with a 404 status');
    $this->cmd($status . ' http://webserver:8080/staff/login', '200', 'Overridden login path should be answered with a 200 status');
    $this->assertWebpageContains('/staff/login', 'user-login-form', 'Overridden login path should show the login form');
    $this->cmd('ahoy drush user:login --no-browser', '* /staff/reset/', 'One-time login link should use the overridden user path');

    $this->logSubstep('Restore the default user path');
    $this->cmd('ahoy drush cr', txt: 'Router should be rebuilt with the default user path');

    $this->logSubstep('Assert that the login form is served from the default user path again');
    $this->cmd($status . ' http://webserver:8080/user/login', '200', 'Default login path should be answered with a 200 status');
    $this->cmd($status . ' http://webserver:8080/staff/login', '404', 'Overridden login path should be answered with a 404 status');

    $this->logStepFinish();
  }

  protected function subtestAhoyWebserverMaintenance(): void {
    $this->logStepStart();

    $page = 'is down for maintenance';
    $status = 'docker compose exec -T cli curl -sS -o /dev/null -w "%{http_code}"';

    $this->logSubstep('Assert that Drupal serves the site before the maintenance page is enabled');
    $this->cmd($status . ' http://webserver:8080/', '200', 'Homepage should be answered with a 200 status');
    $this->assertWebpageContains('/', 'drupal-settings-json', 'Homepage should be rendered by Drupal');

    $this->logSubstep('Enable the maintenance page');
    $this->cmd('ahoy up webserver', env: ['VORTEX_WEBSERVER_MAINTENANCE_MODE' => '1'], txt: '`webserver` container should be recreated with the maintenance page enabled');
    $this->cmd('docker compose exec -T cli wait-for webserver:8080', txt: 'Wait for the webserver to accept connections', tio: 60);
    $this->cmd('docker compose exec -T webserver nginx -t', txt: 'Rendered nginx configuration should be valid');

    $this->logSubstep('Assert that the webserver answers every request with the maintenance page');
    $this->cmd($status . ' http://webserver:8080/', '503', 'Homepage should be answered with a 503 status');
    $this->assertWebpageContains('/', $page, 'Homepage should show the maintenance page');
    $this->assertWebpageNotContains('/', 'drupal-settings-json', 'Homepage should not be rendered by Drupal');
    $this->cmd($status . ' --data name=admin http://webserver:8080/user/login', '503', 'Form submission should be answered with a 503 status');
    $this->cmd($status . ' http://webserver:8080/core/misc/druplicon.png', '503', 'Static file should be answered with a 503 status');

    $this->logSubstep('Assert that the maintenance page does not depend on PHP');
    $this->cmd('docker compose stop appserver', txt: '`appserver` container should be stopped');
    $this->cmd($status . ' http://webserver:8080/', '503', 'Homepage should be answered with a 503 status while PHP is stopped');
    $this->assertWebpageContains('/', $page, 'Homepage should show the maintenance page while PHP is stopped');
    $this->cmd('docker compose start appserver', txt: '`appserver` container should be started');
    $this->cmd('docker compose exec -T cli wait-for appserver:9000', txt: 'Wait for PHP to accept connections', tio: 60);

    $this->logSubstep('Disable the maintenance page');
    $this->cmd('ahoy up webserver', txt: '`webserver` container should be recreated with the maintenance page disabled');
    $this->cmd('docker compose exec -T cli wait-for webserver:8080', txt: 'Wait for the webserver to accept connections', tio: 60);
    $this->cmd($status . ' http://webserver:8080/', '200', 'Homepage should be answered with a 200 status');
    $this->assertWebpageContains('/', 'drupal-settings-json', 'Homepage should be rendered by Drupal');

    $this->logStepFinish();
  }

  protected function subtestAhoyWebserverPrivateBackups(): void {
    $this->logStepStart();

    $status = 'docker compose exec -T cli curl -sS -o /dev/null -w "%{http_code}"';

    $this->logSubstep('Create a public file and files in the private backups, copies and migration files directories');
    $this->cmd('docker compose exec -T cli mkdir -p web/sites/default/files/private/backups/pre_deployment_backups web/sites/other/files/private/backups/.well-known web/sites/default/files/private/copies/files.prod.raw.20260101-000000/.well-known web/sites/other/files/private/copies web/sites/default/files/private/files2/.well-known', txt: 'Private backups, copies and migration files directories should be created');
    $this->cmd('docker compose exec -T cli touch web/sites/default/files/vortex-public.txt web/sites/default/files/private/backups/pre_deployment_backups/export_db_20260101_000000.sql web/sites/other/files/private/backups/vortex-backup.txt web/sites/other/files/private/backups/.well-known/security.txt web/sites/default/files/private/copies/db.prod.raw.20260101-000000.sql web/sites/default/files/private/copies/files.prod.raw.20260101-000000/.well-known/security.txt web/sites/other/files/private/copies/db.prod.raw.20260101-000000.sql web/sites/default/files/private/files2/legacy.txt web/sites/default/files/private/files2/.well-known/security.txt', txt: 'Test files should be created');
    $this->cmd('docker compose exec -T webserver nginx -t', txt: 'Rendered nginx configuration should be valid');

    $this->logSubstep('Assert that a file in the public files directory is served');
    $this->cmd($status . ' http://webserver:8080/sites/default/files/vortex-public.txt', '200', 'Public file should be answered with a 200 status');

    $this->logSubstep('Assert that files in the private backups, copies and migration files directories are not served');
    $this->cmd($status . ' http://webserver:8080/sites/default/files/private/backups/pre_deployment_backups/export_db_20260101_000000.sql', '404', 'Pre-deployment database dump should be answered with a 404 status');
    $this->cmd($status . ' http://webserver:8080/sites/other/files/private/backups/vortex-backup.txt', '404', 'Backup of another site directory should be answered with a 404 status');
    $this->cmd($status . ' http://webserver:8080/sites/other/files/private/backups/.well-known/security.txt', '404', 'Backup matching a nested location of the base image should be answered with a 404 status');
    $this->cmd($status . ' http://webserver:8080/sites/default/files/private/copies/db.prod.raw.20260101-000000.sql', '404', 'Database copy should be answered with a 404 status');
    $this->cmd($status . ' http://webserver:8080/sites/other/files/private/copies/db.prod.raw.20260101-000000.sql', '404', 'Database copy of another site directory should be answered with a 404 status');
    $this->cmd($status . ' http://webserver:8080/sites/default/files/private/copies/files.prod.raw.20260101-000000/.well-known/security.txt', '404', 'Files copy matching a nested location of the base image should be answered with a 404 status');
    $this->cmd($status . ' http://webserver:8080/sites/default/files/private/files2/legacy.txt', '404', 'Migration file should be answered with a 404 status');
    $this->cmd($status . ' http://webserver:8080/sites/default/files/private/files2/.well-known/security.txt', '404', 'Migration file matching a nested location of the base image should be answered with a 404 status');

    $this->logSubstep('Cleanup after test');
    $this->cmd('docker compose exec -T cli rm -rf web/sites/other web/sites/default/files/vortex-public.txt web/sites/default/files/private/backups/pre_deployment_backups/export_db_20260101_000000.sql web/sites/default/files/private/copies web/sites/default/files/private/files2', txt: 'Test files should be removed');

    $this->logStepFinish();
  }

  protected function subtestAhoyStartRecovery(): void {
    $this->logStepStart();

    $status = 'docker compose exec -T cli curl -sS --retry 30 --retry-connrefused --retry-delay 2 -o /dev/null -w "%{http_code}"';

    $this->logSubstep('Stop the stack and remove its network');
    $this->cmd('ahoy stop', txt: 'Stack should be stopped');
    $this->cmd('docker network prune --force --filter label=com.docker.compose.project=' . basename((string) static::$sut), '* _default', 'Project network should be removed while its containers are stopped');

    $this->logSubstep('Assert that the stack starts again');
    $this->cmd('ahoy start', '* Starting containers failed. Recreating them and trying again.', '`ahoy start` should recreate the containers attached to the removed network', tio: 300);

    $this->logSubstep('Assert that the site and its database survived the recreation');
    $this->cmd($status . ' http://webserver:8080/', '200', 'Homepage should be answered with a 200 status', tio: 120);
    $this->assertWebpageContains('/', 'drupal-settings-json', 'Homepage should be rendered by Drupal');

    $this->logSubstep('Assert that a repeated start leaves the containers alone');
    $this->cmd('ahoy start', '! Starting containers failed.', '`ahoy start` should not recreate healthy containers');

    $this->logStepFinish();
  }

  protected function substepWarmCaches(): void {
    $this->logNote('Warming up caches');
    $this->cmd('ahoy drush cr');

    // A front page that needs a login, as on a Drupal 11.5 standard profile
    // site, answers with 403. Any other status means Drupal did not serve it.
    $process = $this->cmd('docker compose exec -T cli curl -sSL -o /dev/null -w "%{http_code}" http://webserver:8080', txt: 'Homepage should be served after the cache rebuild');
    $status = (int) trim($process->getOutput());
    $this->assertContains($status, [200, 403], 'Homepage should be answered by Drupal with a status of 200 or 403');
  }

  protected function assertWebpageContains(string $path, string $content, string $message = ''): void {
    $fetched = $this->fetchWebpageContent($path);
    $this->assertStringContainsString($content, $fetched, $message ?: sprintf('Webpage at %s should contain: %s', $path, $content));
  }

  protected function assertWebpageNotContains(string $path, string $content, string $message = ''): void {
    $fetched = $this->fetchWebpageContent($path);
    $this->assertStringNotContainsString($content, $fetched, $message ?: sprintf('Webpage at %s should not contain: %s', $path, $content));
  }

  protected function assertImageDerivativeGeneratedWithValidToken(string $style, string $filename, string $message, string $cookie = ''): void {
    $derivative = sprintf('web/sites/default/files/styles/%s/public/%s', $style, $filename);
    $url = sprintf('http://webserver:8080/sites/default/files/styles/%s/public/%s', $style, $filename);
    $curl = 'docker compose exec -T cli curl -sS -o /dev/null -w "%{http_code} %{content_type}"' . ($cookie === '' ? '' : ' -b ' . escapeshellarg($cookie));

    // The derivative must not exist yet, or the web server would serve it as a
    // static file without passing the request to PHP.
    $this->cmd('docker compose exec -T cli test ! -f ' . $derivative, txt: 'Image derivative should not exist before it is requested');

    $this->cmd($curl . ' ' . escapeshellarg($url), '404', 'Image derivative request without a token should be answered with a 404 status');
    $this->cmd($curl . ' ' . escapeshellarg($url . '?itok=invalid'), '404', 'Image derivative request with an invalid token should be answered with a 404 status');
    $this->cmd('docker compose exec -T cli test ! -f ' . $derivative, txt: 'Image derivative should not be generated without a valid token');

    $token = trim($this->cmd('docker compose exec -T cli drush php:eval ' . escapeshellarg(sprintf('print Drupal::entityTypeManager()->getStorage("image_style")->load("%s")->getPathToken("public://%s");', $style, $filename)))->getOutput());
    $this->assertNotEmpty($token, 'Image derivative token should be generated');

    $this->cmd($curl . ' ' . escapeshellarg($url . '?itok=' . $token), '200 image/png', $message);
    $this->cmd('docker compose exec -T cli test -f ' . $derivative, txt: 'Image derivative should be saved after it is requested');
  }

  protected function fetchSessionCookie(): string {
    $login_output = $this->cmd('ahoy login', txt: 'One-time login link should be generated')->getOutput();
    if (preg_match('#/user/reset/\d+/\d+/[\w-]+/login#', (string) $login_output, $link_match) !== 1) {
      $this->fail('Output of `ahoy login` should contain a one-time login link');
    }

    $headers = $this->cmd('docker compose exec -T cli curl -sS -o /dev/null -D - ' . escapeshellarg('http://webserver:8080' . $link_match[0]), txt: 'One-time login link should be opened')->getOutput();
    if (preg_match('/^set-cookie:\s*(S?SESS\w+=[^;\s]+)/mi', $headers, $cookie_match) !== 1) {
      $this->fail('Opening the one-time login link should start a session');
    }

    // A failed login also sets a session cookie, so the cookie must open a
    // page that requires a logged-in user.
    $this->cmd('docker compose exec -T cli curl -sS -o /dev/null -w "%{http_code}" -b ' . escapeshellarg($cookie_match[1]) . ' http://webserver:8080/user/1/edit', '200', 'Session should belong to a logged-in user');

    return $cookie_match[1];
  }

  protected function subtestAhoyMigrationFilesPresent(): void {
    $this->logStepStart();

    $this->assertFileExists('web/sites/default/settings.migration.php');
    $this->assertFileExists('web/modules/custom/ys_migrate/src/Plugin/DeployStep/MigrateContentDeployStep.php');
    $this->assertFileExists('web/modules/custom/ys_migrate/ys_migrate.info.yml');
    $this->assertFileExists('web/modules/custom/ys_migrate/migrations/ys_migrate_categories.yml');
    $this->assertFileContainsString('docker-compose.yml', 'database2');
    $this->assertFileContainsString('.env', 'VORTEX_DB2_STORAGE');
    $this->assertFileContainsString('.env', 'VORTEX_DB2_ORIGIN');
    $this->assertFileContainsString('.ahoy.yml', 'dbui2');

    $this->logStepFinish();
  }

  protected function subtestAhoyMigrationImportSanitized(): void {
    $this->logStepStart();

    $this->pullMigrationDatabase();
    $this->cmd('./vendor/bin/vortex import db2 --yes', '* [ OK ] load-db', 'Sanitized migration database should be loaded', env: ['SHELL_VERBOSITY' => FALSE]);

    $this->logStepFinish();
  }

  protected function subtestAhoyMigrationWithoutDb(): void {
    $this->logStepStart();

    $this->cmd('ahoy cli "vendor/bin/drush sql:drop --database=migrate -y"', txt: 'Drop migration database tables', tio: 30);
    $this->cmdFail('./vendor/bin/vortex provision --yes', '* vortex import db2', 'Provision should name the command that loads the migration database', env: ['SHELL_VERBOSITY' => FALSE]);

    $this->logStepFinish();
  }

  protected function subtestAhoyMigrationReloadDb(): void {
    $this->logStepStart();

    $this->logSubstep('Verify database2 container has data from the image');
    $this->cmd(
      'ahoy cli "vendor/bin/drush sql:query --database=migrate \"SHOW TABLES\""',
      '* node',
      'Migration database should have tables from the container image',
      tio: 30,
    );

    $this->logSubstep('Drop all tables in database2 to simulate data loss');
    $this->cmd('ahoy cli "vendor/bin/drush sql:drop --database=migrate -y"', txt: 'Drop migration database tables', tio: 30);

    $this->logSubstep('Verify database2 is empty after drop');
    $this->cmd(
      'ahoy cli "vendor/bin/drush sql:query --database=migrate \"SHOW TABLES\""',
      '! node',
      'Migration database should have no tables after drop',
      tio: 30,
    );

    $this->logSubstep('Reload database2 from the container image');
    $this->reloadDatabaseContainer('database2');

    $this->logSubstep('Verify database2 data is restored after reload');
    $this->cmd(
      'ahoy cli "vendor/bin/drush sql:query --database=migrate \"SHOW TABLES\""',
      '* node',
      'Migration database should have tables restored after reload',
      tio: 30,
    );

    $this->logStepFinish();
  }

  protected function subtestAhoyMigrationProvision(): void {
    $this->logStepStart();

    $this->logSubstep('Provision site with migration database');
    $this->cmd(
      './vendor/bin/vortex provision --yes',
      [
        '* [ OK ] load-db',
        '* Running deploy step "Import migration content".',
      ],
      'Provision with migration should complete successfully',
      env: ['VORTEX_PROVISION_OVERRIDE_DB' => '1', 'SHELL_VERBOSITY' => FALSE],
    );

    $this->logSubstep('Verify migrated taxonomy terms exist in Drupal');
    $sql_file = '.data/verify-migration.sql';
    File::dump($sql_file, "SELECT name FROM taxonomy_term_field_data WHERE vid = 'tags' ORDER BY name;\n");
    $this->syncToContainer($sql_file);

    $this->cmd(
      'ahoy drush sql:query --file=../' . $sql_file,
      [
        '* Jedi Order',
        '* Sith Lords',
        '* Rebel Alliance',
        '* Mandalorians',
        '* Bounty Hunters',
        '* Droids',
      ],
      'Migrated taxonomy terms should exist in the tags vocabulary',
    );

    $this->logSubstep('Verify migration status shows imported items');
    $process = $this->cmd(
      'ahoy cli "vendor/bin/drush migrate:status --format=json"',
      txt: 'Migration status should return JSON output',
    );

    $json = json_decode(trim($process->getOutput()), TRUE);
    $this->assertIsArray($json, 'Migration status output should be valid JSON');
    $this->assertNotEmpty($json, 'Migration status should contain at least one migration');
    $migration = $json[0];
    // @phpstan-ignore-next-line
    $this->assertSame(10, $migration['imported'], 'Migration should have 10 imported items');

    $this->logStepFinish();
  }

  protected function subtestAhoyMigrationSkip(): void {
    $this->logStepStart();

    $this->logSubstep('Test DRUPAL_MIGRATION_SKIP flag');
    $this->fileAddVar('.env', 'DRUPAL_MIGRATION_SKIP', '1');
    $this->syncToContainer('.env');

    $this->cmd(
      './vendor/bin/vortex provision --yes',
      [
        '* Skipped deploy step "Import migration content": DRUPAL_MIGRATION_SKIP is set',
        '! Running deploy step "Import migration content".',
      ],
      'Provision with DRUPAL_MIGRATION_SKIP=1 should skip all migration operations',
      env: ['SHELL_VERBOSITY' => FALSE],
    );

    $this->fileRestore('.env');
    $this->syncToContainer('.env');

    $this->logStepFinish();
  }

}
