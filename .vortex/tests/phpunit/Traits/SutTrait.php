<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Traits;

use AlexSkrypnyk\File\File;

/**
 * Generic methods for setting up and testing SUT.
 *
 * Workflow-specific methods live in the Subtests\Subtest*Trait traits.
 */
trait SutTrait {

  /**
   * URL to the test demo database.
   *
   * Tests use the demo database via 'ahoy fetch-db', so the fetch URL is
   * pointed at the test database.
   */
  const VORTEX_INSTALLER_DEMO_DB_TEST = 'https://github.com/drevops/vortex/releases/download/1.40.0/db.test.sql';

  /**
   * URL for the migration source demo database used in tests.
   */
  const VORTEX_INSTALLER_DEMO_DB2_SOURCE_TEST = 'https://github.com/drevops/vortex/releases/download/25.4.0/db_d11.demo_source.sql';

  /**
   * Image name for the test database.
   */
  const VORTEX_DB_IMAGE_TEST = 'drevops/vortex-dev-mariadb-drupal-data-test-11.x:1.40.0';

  /**
   * Environment variables to set when running the installer.
   *
   * @var array <string, string|int|float|bool>
   */
  protected static array $sutInstallerEnv = [];

  /**
   * Prompt values to pass via --prompts option.
   *
   * Keyed by handler ID with proper PHP types.
   *
   * @var array<string, mixed>
   */
  protected static array $sutInstallerPrompts = [];

  /**
   * Directory of the application within the SUT, empty for the SUT root.
   */
  protected static string $sutAppDir = '';

  /**
   * Directory of the application within the container.
   */
  protected static string $sutContainerDir = '/app';

  /**
   * URL of the web server within the stack.
   */
  protected static string $sutWebserverUrl = 'http://nginx:8080';

  /**
   * Names of the environment variables that this test has set for the stack.
   *
   * @var array<int, string>
   */
  protected static array $sutStackEnv = [];

  /**
   * Reset the layout of the SUT to the default stack.
   */
  protected function resetSutLayout(): void {
    static::$sutAppDir = '';
    static::$sutContainerDir = '/app';
    static::$sutWebserverUrl = 'http://nginx:8080';

    foreach (static::$sutStackEnv as $name) {
      putenv($name);
      unset($_SERVER[$name], $_ENV[$name]);
    }
    static::$sutStackEnv = [];
  }

  /**
   * Set an environment variable for the commands that run the stack.
   *
   * The commands of the tests take their environment from the variables that
   * the PHP process was started with, so the superglobals are set as well.
   */
  protected function setSutStackEnv(string $name, string $value): void {
    putenv($name . '=' . $value);
    $_SERVER[$name] = $value;
    $_ENV[$name] = $value;
    static::$sutStackEnv[] = $name;
  }

  /**
   * Reload the web server of the Quant Hosting stack after a build.
   *
   * Without mounted volumes, the web server starts with the production set
   * of packages of the image in OPcache. Drupal derives its cache key prefix
   * from that set, so without a reload the web server and Drush would use
   * different caches after the development packages are installed.
   */
  protected function reloadSutWebserver(): void {
    if (static::$sutAppDir === '' || $this->volumesMounted()) {
      return;
    }

    $this->logNote('Reloading the web server as volumes are not mounted');
    $this->cmd('docker compose exec -T cli apachectl graceful');
  }

  /**
   * Assert that the stack runs as set: with or without mounted volumes.
   */
  protected function assertSutVolumes(): void {
    $probe = $this->app('volumes-probe.txt');
    File::dump($probe, 'probe');

    $command = 'docker compose exec -T cli test -f ' . $this->containerPath($probe);
    if ($this->volumesMounted()) {
      $this->cmd($command, txt: 'A file created on the host should be in the container as volumes are mounted');
    }
    else {
      $this->cmdFail($command, txt: 'A file created on the host should not be in the container as volumes are not mounted');
    }

    File::remove($probe);
  }

  /**
   * Install the SUT with Quant Hosting as the hosting provider.
   *
   * The application is in 'src/' on the host and in '/opt/drupal' in the
   * container, and the web server runs in the 'cli' service.
   */
  protected function useQuantHosting(): void {
    static::$sutInstallerPrompts['hosting_provider'] = 'quant_hosting';
    static::$sutAppDir = 'src';
    static::$sutContainerDir = '/opt/drupal';
    static::$sutWebserverUrl = 'http://cli';
  }

  /**
   * Get the path of an application file from the SUT root.
   */
  protected function app(string $path = ''): string {
    if (static::$sutAppDir === '') {
      return $path;
    }

    return $path === '' ? static::$sutAppDir : static::$sutAppDir . '/' . $path;
  }

  /**
   * Get the path from the application directory of a path from the SUT root.
   */
  protected function appRelative(string $path): string {
    if (static::$sutAppDir !== '' && str_starts_with($path, static::$sutAppDir . '/')) {
      return substr($path, strlen(static::$sutAppDir) + 1);
    }

    return $path;
  }

  /**
   * Get the path in the container of a path given from the SUT root.
   *
   * The files of the application directory and the files of the SUT root are
   * in the same directory in the container.
   */
  protected function containerPath(string $path = ''): string {
    $path = ltrim($path, '/');

    if (static::$sutAppDir !== '') {
      if ($path === static::$sutAppDir) {
        $path = '';
      }
      elseif (str_starts_with($path, static::$sutAppDir . '/')) {
        $path = substr($path, strlen(static::$sutAppDir) + 1);
      }
    }

    return rtrim(static::$sutContainerDir . '/' . $path, '/');
  }

  protected function prepareSut(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Prepare global gitconfig');
    $this->prepareGlobalGitconfig();

    $this->logSubstep('Prepare global gitignore');
    $this->prepareGlobalGitignore();

    $this->logSubstep('Assert that SUT does not have common files before installation');
    $this->assertCommonFilesAbsent($webroot);

    $this->logSubstep('Run the installer to initialise the project with the default settings');
    $this->runInstaller();

    $this->logSubstep('Assert that SUT has common files after installation');
    $this->assertCommonFilesPresent($webroot);

    $this->logSubstep('Inject test-only path repository for drevops/vortex-tooling');
    $this->injectTestingTooling();

    $this->logSubstep('Assert that created SUT is a git repository');
    $this->gitAssertIsRepository(static::$sut);

    $this->logSubstep('Add all Vortex files to new git repository');
    $this->gitCommitAll(static::locationsSut(), 'Added Vortex files');

    $this->logSubstep('Create git-excluded files');
    File::dump(static::locationsSut() . DIRECTORY_SEPARATOR . '.idea/idea_file.txt');

    $this->logStepFinish();
  }

  /**
   * Point the SUT at the in-tree drevops/vortex-tooling package.
   *
   * @see .vortex/tests/inject-tooling
   *
   * @todo Remove once drevops/vortex-tooling is published to packagist.
   */
  protected function injectTestingTooling(): void {
    $this->cmd('php', txt: 'Inject the in-tree tooling into the SUT', arg: [static::locationsRoot() . '/.vortex/tests/inject-tooling', static::locationsSut()]);
  }

  /**
   * Copy the in-tree tooling package into the SUT vendor/ directory.
   *
   * Use when a test needs 'vendor/drevops/vortex-tooling/' present without
   * running a full Composer install (e.g. after 'ahoy reset' has wiped
   * vendor and the next step depends on a shipped script).
   *
   * @see .vortex/tests/inject-tooling
   *
   * @todo Remove once drevops/vortex-tooling is published to packagist.
   */
  protected function reinstallToolingToVendor(): void {
    $this->cmd('php', txt: 'Copy the in-tree tooling into the SUT vendor directory', arg: [static::locationsRoot() . '/.vortex/tests/inject-tooling', '--vendor', static::locationsSut()]);
  }

  protected function runInstaller(array $arguments = []): void {
    $this->logNote('Switch to the project root directory');
    chdir(static::locationsRoot());

    if (!is_dir(static::$root . '/.vortex/installer/vendor')) {
      $this->logNote('Installing dependencies of the Vortex installer');
      $this->cmd('composer --working-dir=' . escapeshellarg(static::$root . '/.vortex/installer') . ' install --no-interaction --no-progress');
    }

    // @todo Convert options to $arguments once
    // ProcessTrait::processParseCommand() is fixed.
    $cmd = sprintf('php .vortex/installer/installer.php --no-interaction --destination=%s', escapeshellarg(static::locationsSut()));

    if (!empty(static::$sutInstallerPrompts)) {
      $cmd .= ' --prompts=' . escapeshellarg((string) json_encode(static::$sutInstallerPrompts));
    }

    $this->logNote('Run the installer script');
    $this->cmd(
      $cmd,
      arg: $arguments,
      env: static::$sutInstallerEnv + [
        // Use a unique temporary directory for each installer run.
        // This is where the installer script downloads the Vortex codebase
        // for processing.
        'VORTEX_INSTALLER_TMP_DIR' => static::locationsTmp(),
        // Point the installer to the local template repository as the source
        // of the Vortex codebase. During development, ensure any pending
        // changes are committed to the template repository.
        'VORTEX_INSTALLER_TEMPLATE_REPO' => static::locationsRoot(),
        // Tests use the demo database via 'ahoy fetch-db', so the URL points
        // to the test demo database. The "star wars" assertions expect its
        // data set.
        //
        // The installer loads this variable, and it takes precedence over
        // the value in the .env file.
        'VORTEX_FETCH_DB_URL' => static::VORTEX_INSTALLER_DEMO_DB_TEST,
      ],
      txt: 'Run the installer'
    );

    $this->logNote('Switch back to the SUT directory after the installer has run');
    chdir(static::locationsSut());

    $this->adjustCodebaseForUnmountedVolumes();

    $this->logNote('Smoke test the installer processing');
    $this->assertDirectoryNotContainsString('.', 'your_site');
    $this->assertDirectoryNotContainsString('.', 'ys_base');
    $this->assertDirectoryNotContainsString('.', 'ys_demo');
    $this->assertDirectoryNotContainsString('.', 'ys_search');
    $this->assertDirectoryNotContainsString('.', 'YOURSITE');
    $this->assertDirectoryNotContainsString('.', 'YourSite');
    $this->assertDirectoryNotContainsString('.', 'your_site_theme');
    $this->assertDirectoryNotContainsString('.', 'your_org');
    $this->assertDirectoryNotContainsString('.', 'YOURORG');
    $this->assertDirectoryNotContainsString('.', 'www.your-site-domain.example');
    // Assert all special comments were removed.
    $this->assertDirectoryNotContainsString('.', '#;');
    $this->assertDirectoryNotContainsString('.', '#;<');
    $this->assertDirectoryNotContainsString('.', '#;>');
  }

  protected function buildInstaller(): string {
    $installer_dir = static::$root . '/.vortex/installer';
    $installer_phar = $installer_dir . '/build/installer.phar';

    if (!is_dir($installer_dir)) {
      $this->logNote('Installing dependencies of the Vortex installer');
      $this->cmd('composer --working-dir=' . escapeshellarg($installer_dir) . ' install --no-interaction --no-progress');
      $this->assertDirectoryExists($installer_dir . '/vendor', 'Vortex installer vendor directory should exist after installing dependencies');
    }

    $this->cmd('composer --working-dir=' . escapeshellarg($installer_dir) . ' build', env: ['SHELL_VERBOSITY' => -1], txt: 'Build the Vortex installer PHAR');
    $this->assertFileExists($installer_phar, 'Installer PHAR should be built');

    $this->cmd('php ' . escapeshellarg($installer_phar) . ' --version');
    $this->logNote('Built Vortex installer: ' . trim($this->processGet()->getOutput()));

    return $installer_phar;
  }

  protected function fetchDatabase(bool $copy_to_container = FALSE): void {
    $this->logStepStart();

    File::remove('.data/db.sql');
    $this->assertFileDoesNotExist('.data/db.sql', 'File .data/db.sql should not exist before fetching the database.');

    $this->cmd(
      './' . $this->app('vendor/bin/vortex-fetch-db'),
      env: ['VORTEX_FETCH_DB_URL' => static::VORTEX_INSTALLER_DEMO_DB_TEST],
      txt: 'Demo database fetched from ' . static::VORTEX_INSTALLER_DEMO_DB_TEST,
    );

    $this->assertFileExists('.data/db.sql', 'File .data/db.sql should exist after fetching the database.');

    if ($copy_to_container && file_exists('.data/db.sql')) {
      $this->logNote('Copy database file to container');
      $this->cmd('docker compose exec -T cli mkdir -p .data', txt: 'Create .data directory in the container');
      $this->cmd('docker compose cp -L .data/db.sql cli:' . $this->containerPath('.data/db.sql'), txt: 'Copy database dump into container');
    }

    $this->logStepFinish();
  }

  /**
   * Adjust the codebase for unmounted volumes.
   *
   * The method modifies the codebase files so the project can be built and
   * run without mounted Docker volumes in environments such as CI/CD
   * pipelines, which also replicate some hosting environments.
   */
  protected function adjustCodebaseForUnmountedVolumes(): void {
    if ($this->volumesMounted()) {
      $this->logNote('Skipping removing of host dependencies as volumes are mounted');
      return;
    }

    $this->assertFileExists('docker-compose.yml', 'docker-compose.yml should exist to adjust it for unmounted volumes');

    // The host mounts of the Quant Hosting stack are in the override file,
    // which CI replaces with its own file.
    if (static::$sutAppDir !== '') {
      $this->logNote('Using docker-compose.ci.yml in place of the override file as volumes are not mounted');
      $this->assertFileExists('docker-compose.ci.yml', 'docker-compose.ci.yml should exist to run the stack without mounted volumes');
      $this->setSutStackEnv('COMPOSE_FILE', 'docker-compose.yml:docker-compose.ci.yml');
      // The Ahoy workflows use the front-end tooling, which only the
      // development image has.
      $this->setSutStackEnv('VORTEX_CI_APP_BUILD_TARGET', 'dev');

      return;
    }

    $this->logNote('Removing host dependencies in docker-compose.yml as volumes are not mounted');

    File::removeLineInFile('docker-compose.yml', '###');
    $this->assertFileNotContainsString('docker-compose.yml', '###', 'Lines with ### should be removed from docker-compose.yml');

    File::replaceContentInFile('docker-compose.yml', '##', '');
    $this->assertFileNotContainsString('docker-compose.yml', '##', 'Lines with ## should be removed from docker-compose.yml');
  }

  /**
   * Adjust Ahoy configuration for unmounted volumes.
   *
   * Similar to adjustCodebaseForUnmountedVolumes(), but called only for
   * local Ahoy-based workflows. This allows testing local workflows, which
   * mount volumes, in the CI environment where volumes are not mounted.
   */
  protected function adjustAhoyForUnmountedVolumes(): void {
    if ($this->volumesMounted()) {
      $this->logNote('Skipping adjusting of Ahoy configuration as volumes are mounted');
      return;
    }

    $this->assertFileExists('.ahoy.yml', '.ahoy.yml should exist to adjust it for unmounted volumes');

    $this->logNote('Adjusting .ahoy.yml as volumes are not mounted');

    // The commands of the Quant Hosting stack run as the web server user,
    // who owns the mounted codebase. The codebase built into the image is
    // owned by root, so the commands run as root, as they do in CI.
    if (static::$sutAppDir !== '') {
      $this->assertFileContainsString('.ahoy.yml', 'docker compose exec --user www-data -e HOME=/tmp $(env', '`ahoy cli` should run commands as the web server user');
      File::replaceContentInFile('.ahoy.yml', 'docker compose exec --user www-data -e HOME=/tmp $(env', 'docker compose exec $(env');
    }

    $this->assertFileContainsString(
      '.ahoy.yml',
      '      ahoy cli ./vendor/bin/vortex-provision',
      '`ahoy provision` should exist in .ahoy.yml'
    );
    File::replaceContentInFile('.ahoy.yml',
      '      ahoy cli ./vendor/bin/vortex-provision',
      '      if [ -d .data ]; then docker compose exec -T cli mkdir -p .data; docker compose cp -L .data/. cli:' . $this->containerPath('.data') . '; fi; ahoy cli ./vendor/bin/vortex-provision',
    );
  }

  protected function assertCommonFilesPresent(string $webroot = 'web', string $project_name = 'star_wars', string $vortex_version = 'develop'): void {
    $this->assertVortexFilesPresent($webroot);

    // Assert that project name is correct.
    $this->assertFileExists('.env');
    $this->assertFileContainsString('.env', 'VORTEX_PROJECT=' . $project_name);

    // Assert that Vortex version was replaced in README.md.
    $this->assertFileExists('README.md');
    $this->assertFileContainsString('README.md', sprintf('badge/Vortex-%s-65ACBC.svg', $vortex_version));
    $this->assertFileContainsString('README.md', 'https://github.com/drevops/vortex/tree/' . $vortex_version);
    $this->assertFileNotContainsString('README.md', 'The following list includes');
    $this->assertFileDoesNotExist('README.dist.md');

    $this->assertFileContainsString('README.md', 'This repository was created using the [Vortex](https://github.com/drevops/vortex) Drupal project template', 'Assert that Vortex footnote remains.');

    $this->assertDrupalFilesPresent($webroot);
  }

  protected function assertCommonFilesAbsent(string $webroot = 'web'): void {
    // Example directories and files that should not exist after Vortex removed.
    $this->assertDirectoryDoesNotExist($webroot . '/modules/custom/ys_base');
    $this->assertDirectoryDoesNotExist($webroot . '/modules/custom/ys_demo');
    $this->assertDirectoryDoesNotExist($webroot . '/modules/custom/ys_search');
    $this->assertFileDoesNotExist($webroot . '/modules/custom/ys_base/tests/src/Functional/YourSiteCoreFunctionalTestBase.php');
    $this->assertFileDoesNotExist($webroot . '/modules/custom/ys_base/tests/src/Functional/YourSiteExampleFunctionalTest.php');
    $this->assertFileDoesNotExist($webroot . '/modules/custom/ys_base/tests/src/Kernel/YourSiteCoreKernelTestBase.php');
    $this->assertFileDoesNotExist($webroot . '/modules/custom/ys_base/tests/src/Kernel/YourSiteExampleKernelTest.php');
    $this->assertFileDoesNotExist($webroot . '/modules/custom/ys_base/tests/src/Unit/YourSiteCoreUnitTestBase.php');
    $this->assertFileDoesNotExist($webroot . '/modules/custom/ys_base/tests/src/Unit/YourSiteExampleUnitTest.php');
    $this->assertDirectoryDoesNotExist($webroot . '/profiles/custom/your_site_profile');

    // Example settings files that should not exist.
    $this->assertFileDoesNotExist($webroot . '/sites/default/example.services.local.yml');
    $this->assertFileDoesNotExist($webroot . '/sites/default/example.settings.local.php');

    // Documentation and CI files that should not exist in some contexts.
    $this->assertFileDoesNotExist('.ahoy.yml');
    $this->assertFileDoesNotExist('.circleci/config.yml');
    $this->assertFileDoesNotExist('.github/workflows/build-test-deploy.yml');
    $this->assertFileDoesNotExist('.github/workflows/refresh-database.yml');
    $this->assertFileDoesNotExist('README.md');
    $this->assertFileDoesNotExist('docs/faqs.md');

    // Core Drupal files that should not exist in webroot after Vortex removal.
    $this->assertFileDoesNotExist($webroot . '/sites/default/settings.php');
    $this->assertFileDoesNotExist($webroot . '/sites/default/services.yml');

    // Drupal Scaffold files that should not exist in some contexts.
    $this->assertFileDoesNotExist($webroot . '/.editorconfig');
    $this->assertFileDoesNotExist($webroot . '/.eslintignore');
    $this->assertFileDoesNotExist($webroot . '/.gitattributes');
    $this->assertFileDoesNotExist($webroot . '/autoload.php');
    $this->assertFileDoesNotExist($webroot . '/index.php');
    $this->assertFileDoesNotExist($webroot . '/robots.txt');
    $this->assertFileDoesNotExist($webroot . '/update.php');
  }

  protected function assertVortexFilesPresent(string $webroot = 'web'): void {
    // Docker configuration files.
    if (static::$sutAppDir === '') {
      $this->assertFileExists('.docker/cli.dockerfile');
      $this->assertFileExists('.docker/config/nginx/maintenance.conf');
      $this->assertFileExists('.docker/config/nginx/maintenance.html');
      $this->assertFileExists('.docker/nginx-drupal.dockerfile');
      $this->assertFileExists('.docker/php.dockerfile');
    }
    else {
      // The Quant Hosting stack serves the site and runs the CLI commands
      // from a single application image.
      $this->assertFileExists('.docker/app.dockerfile');
      $this->assertFileExists('.docker/entrypoints/50-provision.sh');
      $this->assertFileExists('docker-compose.override.yml');
      $this->assertFileExists('docker-compose.ci.yml');
      $this->assertFileDoesNotExist('.docker/cli.dockerfile');
      $this->assertFileDoesNotExist('.docker/nginx-drupal.dockerfile');
      $this->assertFileDoesNotExist('.docker/php.dockerfile');
      $this->assertDirectoryDoesNotExist('.docker/config/nginx');
      $this->assertFileDoesNotExist('composer.json', 'The application should not be in the project root');
      $this->assertDirectoryDoesNotExist('web', 'The web root should not be in the project root');
      $this->assertDirectoryDoesNotExist('.quant-hosting', 'The overlay directory should be removed');
    }
    $this->assertFileExists('.docker/config/database/my.cnf');
    $this->assertFileExists('.docker/database.dockerfile');
    $this->assertFileExists('.docker/scripts/.gitkeep');
    $this->assertFileExists('.docker/solr.dockerfile');

    // Solr configuration files.
    $this->assertFileExists('.docker/config/solr/config-set/accents_en.txt');
    $this->assertFileExists('.docker/config/solr/config-set/accents_und.txt');
    $this->assertFileExists('.docker/config/solr/config-set/elevate.xml');
    $this->assertFileExists('.docker/config/solr/config-set/protwords_en.txt');
    $this->assertFileExists('.docker/config/solr/config-set/protwords_und.txt');
    $this->assertFileExists('.docker/config/solr/config-set/schema.xml');
    $this->assertFileExists('.docker/config/solr/config-set/schema_extra_fields.xml');
    $this->assertFileExists('.docker/config/solr/config-set/schema_extra_types.xml');
    $this->assertFileExists('.docker/config/solr/config-set/solrconfig.xml');
    $this->assertFileExists('.docker/config/solr/config-set/solrconfig_extra.xml');
    $this->assertFileExists('.docker/config/solr/config-set/solrconfig_index.xml');
    $this->assertFileExists('.docker/config/solr/config-set/solrconfig_query.xml');
    $this->assertFileExists('.docker/config/solr/config-set/solrconfig_requestdispatcher.xml');
    $this->assertFileExists('.docker/config/solr/config-set/solrcore.properties');
    $this->assertFileExists('.docker/config/solr/config-set/stopwords_en.txt');
    $this->assertFileExists('.docker/config/solr/config-set/stopwords_und.txt');
    $this->assertFileExists('.docker/config/solr/config-set/synonyms_en.txt');
    $this->assertFileExists('.docker/config/solr/config-set/synonyms_und.txt');

    // GitHub files.
    $this->assertFileExists('.github/PULL_REQUEST_TEMPLATE.md');

    // Configuration directories.
    $this->assertDirectoryExists($this->app('config/ci'));
    $this->assertDirectoryExists($this->app('config/default'));
    $this->assertDirectoryExists($this->app('config/dev'));
    $this->assertDirectoryExists($this->app('config/local'));
    $this->assertDirectoryExists($this->app('config/stage'));

    // Patches directory.
    $this->assertFileExists($this->app('patches/.gitkeep'));

    // Script files.
    $this->assertFileExists('scripts/provision-00-enable-demo-modules.sh');
    $this->assertFileExists('scripts/provision-10-enable-dev-modules.sh');
    $this->assertFileExists('scripts/provision-30-search-index.sh');
    $this->assertFileExists('scripts/provision-40-example.sh');

    // Vortex tooling is shipped via the 'drevops/vortex-tooling' Composer
    // package and bootstrapped by 'scripts/vortex-tooling.sh'.
    $this->assertFileExists($this->app('composer.json'));
    $this->assertFileContainsString($this->app('composer.json'), '"drevops/vortex-tooling"');
    $this->assertFileExists('scripts/vortex-tooling.sh');

    $this->assertFileExists('scripts/sanitize.sql');

    // Test files.
    $this->assertFileExists($this->app('tests/behat/bootstrap/FeatureContext.php'));
    $this->assertDirectoryExists($this->app('tests/behat/features'));

    // Root configuration files.
    $this->assertFileExists('.ahoy.local.example.yml');
    $this->assertFileExists('.ahoy.yml');
    $this->assertFileExists('.dockerignore');
    $this->assertFileExists('.editorconfig');
    $this->assertFileExists('.env');
    $this->assertFileExists('.env.local.example');
    $this->assertFileExists('.gitignore');
    $this->assertFileExists($this->app('behat.php'));
    $this->assertFileExists($this->app('composer.json'));
    $this->assertFileExists('docker-compose.yml');
    $this->assertFileExists($this->app('gherkinlint.json'));
    $this->assertFileExists($this->app('phpcs.xml'));
    $this->assertFileExists($this->app('phpstan.neon'));
    $this->assertFileDoesNotExist($this->app('phpstan-baseline.neon'));
    $this->assertFileExists($this->app('phpunit.xml'));
    $this->assertFileDoesNotExist('.gitattributes');

    // Documentation files.
    $this->assertFileExists('README.md');
    $this->assertFileExists('docs/faqs.md');
    $this->assertFileExists('docs/releasing.md');
    $this->assertFileExists('docs/testing.md');

    // Assert that Vortex files are removed.
    $this->assertDirectoryDoesNotExist('.vortex');
    $this->assertFileDoesNotExist('LICENSE');
    $this->assertFileDoesNotExist('CODE_OF_CONDUCT.md');
    $this->assertFileDoesNotExist('.github/FUNDING.yml');

    $this->assertFileExists('.github/workflows/assign-author.yml');
    $this->assertFileExists('.github/workflows/label-merge-conflict.yml');
    $this->assertFileExists('.github/workflows/draft-release-notes.yml');

    $this->assertFileDoesNotExist('.github/workflows/vortex-release.yml');
    $this->assertFileDoesNotExist('.github/workflows/vortex-test-docs.yml');
    $this->assertFileDoesNotExist('.github/workflows/vortex-test-common.yml');
    $this->assertFileDoesNotExist('.github/workflows/vortex-test-didi.yml');
    $this->assertFileDoesNotExist('.github/workflows/vortex-test-installer.yml');

    if (file_exists('.circleci/config.yml')) {
      $this->assertFileNotContainsString('.circleci/config.yml', 'vortex-dev', 'CircleCI config should not contain development Vortex references');
    }

    // Assert that documentation was processed correctly.
    if (file_exists('README.md')) {
      $this->assertFileNotContainsString('README.md', '# Vortex');
    }

    $this->assertDirectoryNotContainsString('.', '/\.vortex');
  }

  protected function assertDrupalFilesPresent(string $webroot = 'web'): void {
    // Stub profile removed.
    $this->assertDirectoryDoesNotExist($webroot . '/profiles/custom/your_site_profile');
    // Stub code modules removed.
    $this->assertDirectoryDoesNotExist($webroot . '/modules/custom/ys_base');
    $this->assertDirectoryDoesNotExist($webroot . '/modules/custom/ys_demo');
    // Stub theme removed.
    $this->assertDirectoryDoesNotExist($webroot . '/themes/custom/your_site_theme');

    // Site core module created.
    $this->assertDirectoryExists($webroot . '/modules/custom/sw_base');
    $this->assertFileExists($webroot . '/modules/custom/sw_base/sw_base.deploy.php');
    $this->assertFileExists($webroot . '/modules/custom/sw_base/sw_base.info.yml');
    $this->assertFileExists($webroot . '/modules/custom/sw_base/tests/src/Functional/ExampleTest.php');
    $this->assertFileExists($webroot . '/modules/custom/sw_base/tests/src/Functional/SwBaseFunctionalTestBase.php');
    $this->assertFileExists($webroot . '/modules/custom/sw_base/tests/src/Kernel/ExampleTest.php');
    $this->assertFileExists($webroot . '/modules/custom/sw_base/tests/src/Kernel/SwBaseKernelTestBase.php');
    $this->assertFileExists($webroot . '/modules/custom/sw_base/tests/src/Unit/ExampleTest.php');
    $this->assertFileExists($webroot . '/modules/custom/sw_base/tests/src/Unit/SwBaseUnitTestBase.php');

    // Site search module created.
    $this->assertDirectoryExists($webroot . '/modules/custom/sw_search');
    $this->assertFileExists($webroot . '/modules/custom/sw_search/sw_search.info.yml');

    // Site demo module created.
    $this->assertDirectoryExists($webroot . '/modules/custom/sw_demo');
    $this->assertFileExists($webroot . '/modules/custom/sw_demo/sw_demo.info.yml');
    $this->assertFileExists($webroot . '/modules/custom/sw_demo/src/Hook/SwDemoHooks.php');
    $this->assertFileDoesNotExist($webroot . '/modules/custom/sw_demo/sw_demo.module');
    $this->assertFileExists($webroot . '/modules/custom/sw_demo/src/Plugin/Block/CounterBlock.php');
    $this->assertFileExists($webroot . '/modules/custom/sw_demo/tests/src/Unit/CounterBlockTest.php');
    $this->assertFileExists($webroot . '/modules/custom/sw_demo/tests/src/Kernel/CounterBlockTest.php');
    $this->assertFileExists($webroot . '/modules/custom/sw_demo/tests/src/FunctionalJavascript/CounterBlockTest.php');

    // Drupal Scaffold files exist.
    $this->assertFileDoesNotExist($webroot . '/.editorconfig');
    $this->assertFileDoesNotExist($webroot . '/.eslintignore');
    $this->assertFileDoesNotExist($webroot . '/.eslintrc.json');
    $this->assertFileDoesNotExist($webroot . '/.gitattributes');
    $this->assertFileExists($webroot . '/autoload.php');
    $this->assertFileExists($webroot . '/index.php');
    $this->assertFileDoesNotExist($webroot . '/robots.txt');
    $this->assertFileDoesNotExist($webroot . '/update.php');

    // Settings files exist.
    $this->assertDirectoryExists($webroot . '/sites/default/includes/');
    $this->assertFileExists($webroot . '/sites/default/default.services.yml');
    $this->assertFileExists($webroot . '/sites/default/default.settings.php');
    $this->assertFileExists($webroot . '/sites/default/example.services.local.yml');
    $this->assertFileExists($webroot . '/sites/default/example.settings.local.php');
    $this->assertFileExists($webroot . '/sites/default/settings.php');
  }

  protected function assertThemeFilesPresent(string $webroot = 'web'): void {
    $this->assertDirectoryExists($webroot . '/themes/custom/star_wars');
    $this->assertDirectoryExists($webroot . '/themes/custom/star_wars/scss');
    $this->assertDirectoryExists($webroot . '/themes/custom/star_wars/images');
    $this->assertDirectoryExists($webroot . '/themes/custom/star_wars/fonts');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/.gitignore');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/js/star_wars.js');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/package.json');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/package-lock.json');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/postcss.config.js');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/star_wars.info.yml');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/star_wars.libraries.yml');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/src/Hook/StarWarsHooks.php');
    $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/star_wars.theme');

    $this->assertFileExists($webroot . '/themes/custom/star_wars/tests/src/Functional/ExampleTest.php');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/tests/src/Functional/StarWarsFunctionalTestBase.php');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/tests/src/Kernel/ExampleTest.php');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/tests/src/Kernel/StarWarsKernelTestBase.php');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/tests/src/Unit/ExampleTest.php');
    $this->assertFileExists($webroot . '/themes/custom/star_wars/tests/src/Unit/StarWarsUnitTestBase.php');
  }

  protected function assertThemeFilesAbsent(string $webroot = 'web'): void {
    $this->assertDirectoryDoesNotExist($webroot . '/themes/custom/your_site_theme');
  }

  protected function assertFilesTrackedInGit(string $webroot = 'web', bool $skip_commit = FALSE): void {
    // Modified or new files in the webroot at this point mean that the
    // committed Drupal Scaffold files drifted from the files shipped with
    // the installed Drupal core version. They have to be re-committed.
    $this->gitAssertCleanPath($webroot, message: 'Drupal Scaffold files in the webroot should not be modified or added by the build');

    $this->createDevelopmentSettings($webroot);

    if (!$skip_commit) {
      $this->gitCommitAll('.', 'Commit fully built project');
    }

    // Assert that Drupal Scaffold files were added to the git repository.
    $this->gitAssertFilesTracked($webroot . '/autoload.php');
    $this->gitAssertFilesTracked($webroot . '/autoload_runtime.php');
    $this->gitAssertFilesTracked($webroot . '/index.php');
    $this->gitAssertFilesNotTracked($webroot . '/.gitignore');
    $this->gitAssertFilesNotTracked($webroot . '/robots.txt');
    $this->gitAssertFilesNotTracked($webroot . '/update.php');

    // Assert that lock files were added to the git repository.
    $this->gitAssertFilesTracked($this->app('composer.lock'));
    $this->gitAssertFilesTracked($webroot . '/themes/custom/star_wars/package-lock.json');

    $this->gitAssertFilesNotTracked('.data/db.sql');

    // Assert that local settings were not added to the git repository.
    $this->gitAssertFilesNotTracked($webroot . '/sites/default/settings.local.php');
    $this->gitAssertFilesNotTracked($webroot . '/sites/default/services.local.yml');
    if (static::$sutAppDir === '') {
      $this->gitAssertFilesNotTracked('docker-compose.override.yml');
    }
    else {
      // The override file holds the local settings of the Quant Hosting
      // stack, so it is a part of the project.
      $this->gitAssertFilesTracked('docker-compose.override.yml');
    }

    // Assert that built assets were not added to the git repository.
    $this->gitAssertFilesNotTracked($webroot . '/themes/custom/star_wars/build/css/star_wars.min.css');
    $this->gitAssertFilesNotTracked($webroot . '/themes/custom/star_wars/build/js/star_wars.js');

    $this->removeDevelopmentSettings($webroot);
  }

  protected function prepareGlobalGitconfig(): void {
    shell_exec('git config --global init.defaultBranch >/dev/null || git config --global init.defaultBranch "main"');
  }

  protected function prepareGlobalGitignore(): void {
    $current_excludes_file = trim(shell_exec('git config --global core.excludesfile 2>/dev/null') ?: '');

    if (empty($_SERVER['HOME']) || !is_string($_SERVER['HOME']) || !is_dir($_SERVER['HOME'])) {
      throw new \RuntimeException('Unable to determine user home directory from $_SERVER["HOME"].');
    }

    $filename = empty($current_excludes_file) ? strval($_SERVER['HOME']) . '/.gitignore' : $current_excludes_file;

    if (File::exists($filename)) {
      $this->logNote('Global excludes file already exists: ' . $filename);
      return;
    }

    $content = <<<EOT
##
## Temporary files generated by various OSs and IDEs
##
Thumbs.db
._*
.DS_Store
.idea
.idea/*
*.sublime*
.project
.netbeans
.vscode
.vscode/*
nbproject
nbproject/*
EOT;

    File::dump($filename, $content);
    $this->logNote('Created global excludes file: ' . $filename);

    if (empty($current_excludes_file)) {
      shell_exec('git config --global core.excludesfile ' . escapeshellarg($filename));
      $this->logNote('Configured git to use global excludes file: ' . $filename);
    }
  }

  protected function createDevelopmentSettings(string $webroot = 'web'): void {
    $this->logNote('Create local settings');

    $this->assertFileExists($webroot . '/sites/default/example.settings.local.php');
    $this->assertFileExists($webroot . '/sites/default/example.services.local.yml');

    File::copy($webroot . '/sites/default/example.settings.local.php', $webroot . '/sites/default/settings.local.php');
    $this->assertFileExists($webroot . '/sites/default/settings.local.php', 'Manually created local settings file exists.');

    File::copy($webroot . '/sites/default/example.services.local.yml', $webroot . '/sites/default/services.local.yml');
    $this->assertFileExists($webroot . '/sites/default/services.local.yml', 'Manually created local services file exists.');
  }

  protected function removeDevelopmentSettings(string $webroot = 'web'): void {
    $this->logNote('Remove local settings');

    File::remove([
      $webroot . '/sites/default/settings.local.php',
      $webroot . '/sites/default/services.local.yml',
    ]);
    $this->assertFileDoesNotExist($webroot . '/sites/default/settings.local.php', 'Manually created local settings file has been removed.');
    $this->assertFileDoesNotExist($webroot . '/sites/default/services.local.yml', 'Manually created local services file has been removed.');
  }

  public function createInstalledDependenciesStub(string $webroot = 'web'): void {
    File::dump('composer.lock');

    $this->reinstallToolingToVendor();

    File::dump($webroot . '/modules/contrib/somemodule/somemodule.info.yml');
    File::dump($webroot . '/themes/contrib/sometheme/sometheme.info.yml');
    File::dump($webroot . '/profiles/contrib/someprofile/someprofile.info.yml');
    File::dump($webroot . '/sites/default/somesettingsfile.php');
    File::dump($webroot . '/sites/default/files/somepublicfile.php');
    File::dump('vendor/somevendor/somepackage/somepackage.php');
    File::dump('vendor/somevendor/somepackage/somepackage with spaces.php');
    File::dump('vendor/somevendor/somepackage/composer.json');
    File::dump($webroot . '/themes/custom/zzzsomecustomtheme/node_modules/somevendor/somepackage/somepackage.js');

    File::dump($webroot . '/modules/themes/custom/zzzsomecustomtheme/build/js/zzzsomecustomtheme.min.js');
    File::dump('.logs/screenshots/s1.jpg');
    File::dump('.data/db.sql');

    File::dump($webroot . '/sites/default/services.local.yml');
    File::dump($webroot . '/sites/default/settings.local.php');
    File::dump('docker-compose.override.yml', 'version: "2.3"');
  }

}
