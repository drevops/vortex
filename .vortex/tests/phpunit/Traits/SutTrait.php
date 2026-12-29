<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Traits;

use AlexSkrypnyk\File\File;
use AlexSkrypnyk\File\Testing\DirectoryAssertionsTrait;
use AlexSkrypnyk\File\Testing\FileAssertionsTrait;

/**
 * Generic methods for setting up and testing SUT.
 *
 * Workflow-specific methods are withing Subtest\*Trait traits.
 */
trait SutTrait {

  use DirectoryAssertionsTrait;
  use FileAssertionsTrait;

  /**
   * The Vortex customizer binary, relative to the template repository root.
   */
  const CUSTOMIZER_BIN = '.vortex/customizer/customizer';

  /**
   * URL to the test demo database.
   *
   * Tests pull the demo database, so its origin has to be the test database.
   */
  const DEMO_DB_TEST = 'https://github.com/drevops/vortex/releases/download/1.40.0/db.test.sql';

  /**
   * URL for the migration source demo database used in tests.
   */
  const DEMO_DB2_SOURCE_TEST = 'https://github.com/drevops/vortex/releases/download/25.4.0/db_d11.demo_source.sql';

  /**
   * Image name for the test database.
   */
  const VORTEX_DB_IMAGE_TEST = 'drevops/vortex-dev-mariadb-drupal-data-test-11.x:latest';

  /**
   * Image with the test database that matches the modules of the template.
   */
  const VORTEX_DB_IMAGE_TEST_PINNED = 'drevops/vortex-dev-mariadb-drupal-data-test-11.x:1.40.0';

  /**
   * Environment variables to set when running the Vortex customizer.
   *
   * @var array <string, string|int|float|bool>
   */
  protected static $sutEnv = [];

  /**
   * Prompt values to pass via --prompts option.
   *
   * Keyed by handler ID with proper PHP types.
   *
   * @var array<string, mixed>
   */
  protected static array $sutPrompts = [];

  protected function prepareSut(string $webroot = 'web'): void {
    $this->logStepStart();

    $this->logSubstep('Prepare global gitconfig');
    $this->prepareGlobalGitconfig();

    $this->logSubstep('Prepare global gitignore');
    $this->prepareGlobalGitignore();

    $this->logSubstep('Assert that SUT does not have common files before installation');
    $this->assertCommonFilesAbsent($webroot);

    $this->logSubstep('Run the Vortex customizer to initialise the project with the default settings');
    $this->runInstall();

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
   * Inject a path repository for drevops/vortex-tooling into the SUT.
   *
   * The customizer install command strips '.vortex/tooling' and the path
   * repository from the SUT's composer.json so consumer sites resolve
   * drevops/vortex-tooling from packagist. Until the package is published, the
   * SUT cannot resolve it, so the workflow tests would fail at the Dockerfile's
   * composer install step. This method copies the in-tree tooling into the SUT
   * at '.tooling-source' (deliberately outside '.vortex/' so the SUT keeps no
   * '.vortex/' directory at runtime), re-injects the path repository into
   * composer.json, re-injects the COPY into cli.dockerfile, and adjusts
   * '.dockerignore' and '.gitignore.artifact' so the tooling source enters the
   * build context but never the deployment artifact.
   *
   * @todo Remove once drevops/vortex-tooling is published to packagist.
   */
  protected function injectTestingTooling(): void {
    $sut_root = static::locationsSut();
    $source_tooling = static::locationsRoot() . DIRECTORY_SEPARATOR . '.vortex' . DIRECTORY_SEPARATOR . 'tooling';
    $target_tooling = $sut_root . DIRECTORY_SEPARATOR . '.tooling-source';

    if (is_dir($source_tooling)) {
      File::copy($source_tooling, $target_tooling);
    }

    $composer_json_path = $sut_root . DIRECTORY_SEPARATOR . 'composer.json';
    if (file_exists($composer_json_path)) {
      $composer = json_decode((string) file_get_contents($composer_json_path), TRUE);
      if (is_array($composer)) {
        $repositories = isset($composer['repositories']) && is_array($composer['repositories']) ? $composer['repositories'] : [];
        $repositories[] = [
          'type' => 'path',
          'url' => '.tooling-source',
          'options' => [
            'symlink' => FALSE,
            'versions' => [
              'drevops/vortex-tooling' => '2.0.0-alpha1',
            ],
          ],
        ];
        $composer['repositories'] = $repositories;
        file_put_contents($composer_json_path, json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
      }
    }

    $dockerfile_path = $sut_root . DIRECTORY_SEPARATOR . '.docker' . DIRECTORY_SEPARATOR . 'cli.dockerfile';
    if (file_exists($dockerfile_path)) {
      $content = (string) file_get_contents($dockerfile_path);
      $needle = 'COPY composer.json composer.* patches.lock.* .env* /app/';
      $replacement = $needle . "\n\n# Test-only: enables path-repo resolution.\nCOPY .tooling-source /app/.tooling-source";
      file_put_contents($dockerfile_path, str_replace($needle, $replacement, $content));
    }

    $dockerignore_path = $sut_root . DIRECTORY_SEPARATOR . '.dockerignore';
    if (file_exists($dockerignore_path)) {
      file_put_contents($dockerignore_path, file_get_contents($dockerignore_path) . "\n# Test-only: allow tooling source in build context.\n!.tooling-source\n.tooling-source/tests\n.tooling-source/playground\n.tooling-source/vendor\n");
    }

    $gitignore_artifact_path = $sut_root . DIRECTORY_SEPARATOR . '.gitignore.artifact';
    if (file_exists($gitignore_artifact_path)) {
      file_put_contents($gitignore_artifact_path, file_get_contents($gitignore_artifact_path) . "\n# Test-only: exclude tooling source from the deployment artifact.\n/.tooling-source\n");
    }

    $this->reinstallToolingToVendor();
  }

  /**
   * Copy the in-tree tooling package into the SUT vendor/ directory.
   *
   * Use when a test needs 'vendor/drevops/vortex-tooling/' present without
   * running a full Composer install (e.g. after 'ahoy reset' has wiped
   * vendor and the next step depends on a shipped script).
   *
   * @todo Remove once drevops/vortex-tooling is published to packagist.
   */
  protected function reinstallToolingToVendor(): void {
    $sut_root = static::locationsSut();
    $sut_source = $sut_root . DIRECTORY_SEPARATOR . '.tooling-source';
    $repo_source = static::locationsRoot() . DIRECTORY_SEPARATOR . '.vortex' . DIRECTORY_SEPARATOR . 'tooling';
    $target = $sut_root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'drevops' . DIRECTORY_SEPARATOR . 'vortex-tooling';

    // Prefer the in-SUT copy (injected by injectTestingTooling); fall back
    // to the template-root copy for tests that bypass injectTestingTooling.
    $source = is_dir($sut_source) ? $sut_source : $repo_source;

    if (is_dir($source)) {
      // The bootstrap script takes a missing autoloader for an unfinished
      // installation and tries to resolve the package from packagist.
      if (!file_exists($sut_root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php')) {
        $this->installToolingLibraries($source, $sut_root);
      }

      File::copy($source, $target);
      $this->linkToolingBinaries($sut_root, $target);
    }
  }

  /**
   * Install the tooling's libraries and an autoloader into 'vendor/'.
   *
   * The result is the same as from 'scripts/vortex-tooling.sh', which cannot
   * find the package before it is published.
   *
   * @todo Remove once drevops/vortex-tooling is published to packagist.
   */
  protected function installToolingLibraries(string $source, string $sut_root): void {
    $project = static::$tmp . DIRECTORY_SEPARATOR . 'tooling-libraries';
    File::remove($project);

    File::dump($project . DIRECTORY_SEPARATOR . 'composer.json', json_encode([
      'repositories' => [
        [
          'type' => 'path',
          'url' => $source,
          'options' => [
            'symlink' => FALSE,
            'versions' => ['drevops/vortex-tooling' => '2.0.0-alpha1'],
          ],
        ],
      ],
      'require' => ['drevops/vortex-tooling' => '2.0.0-alpha1'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

    $this->cmd('composer --working-dir=' . escapeshellarg($project) . ' install --no-dev --no-interaction --no-progress', txt: 'Install the libraries of the Vortex tooling', tio: 300, ito: 300);

    // Without this file 'composer install' replaces every copied package.
    File::remove($project . '/vendor/composer/installed.json');
    File::copy($project . '/vendor', $sut_root . DIRECTORY_SEPARATOR . 'vendor');
    File::remove($project);
  }

  /**
   * Link the tooling package's Composer 'bin' entries into 'vendor/bin/'.
   *
   * The package is copied into 'vendor/' directly, bypassing Composer, so the
   * 'vendor/bin/' proxies a real install would generate are absent. Host-side
   * recipes invoke the user-facing scripts as 'vendor/bin/vortex-*', so each
   * 'bin' entry is symlinked back to its script in the copied package.
   */
  protected function linkToolingBinaries(string $sut_root, string $target): void {
    $manifest = $target . DIRECTORY_SEPARATOR . 'composer.json';

    if (!is_file($manifest)) {
      return;
    }

    $config = json_decode((string) file_get_contents($manifest), TRUE);
    $bins = is_array($config) && is_array($config['bin'] ?? NULL) ? $config['bin'] : [];

    if (empty($bins)) {
      return;
    }

    $bin_dir = $sut_root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'bin';
    File::mkdir($bin_dir);

    foreach ($bins as $bin) {
      if (!is_string($bin)) {
        continue;
      }

      $proxy = $bin_dir . DIRECTORY_SEPARATOR . basename($bin);
      $relative = '..' . DIRECTORY_SEPARATOR . 'drevops' . DIRECTORY_SEPARATOR . 'vortex-tooling' . DIRECTORY_SEPARATOR . $bin;

      if (!is_link($proxy) && !file_exists($proxy)) {
        symlink($relative, $proxy);
      }
    }
  }

  protected function runInstall(array $arguments = []): void {
    $this->runCustomizer('install', $arguments);
  }

  protected function runUpdate(array $arguments = []): void {
    $this->runCustomizer('update', $arguments);
  }

  protected function runCustomizer(string $verb, array $arguments = []): void {
    $this->logNote('Switch to the project root directory');
    chdir(static::locationsRoot());

    $this->installCustomizerDependencies();

    // @todo Convert options to $arguments once
    // ProcessTrait::processParseCommand() is fixed.
    $cmd = sprintf('php %s %s --no-interaction --destination=%s', static::CUSTOMIZER_BIN, $verb, escapeshellarg(static::locationsSut()));

    if (!empty(static::$sutPrompts)) {
      $cmd .= ' --prompts=' . escapeshellarg((string) json_encode(static::$sutPrompts));
    }

    $this->logNote(sprintf('Run the Vortex customizer to %s the project', $verb));
    $this->cmd(
      $cmd,
      arg: $arguments,
      env: static::$sutEnv + [
        // Use a unique temporary directory for each run. This is where the
        // Vortex codebase is downloaded for processing.
        'VORTEX_CUSTOMIZER_INSTALL_TMP_DIR' => static::locationsTmp(),
        // Point the customizer to the local template repository as the source
        // of the Vortex codebase. During development, ensure any pending
        // changes are committed to the template repository.
        'VORTEX_CUSTOMIZER_INSTALL_TEMPLATE_REPO' => static::locationsRoot(),
        // Tests pull the demo database, so its origin has to be the test
        // database.
        //
        // This overrides the *demo database* with the *test demo database*,
        // which is required for running test assertions ("star wars")
        // against an expected data set.
        //
        // The customizer will load this environment variable, and it will
        // take precedence over the value in the .env file.
        'VORTEX_DB_ORIGIN_URL_ADDRESS' => static::DEMO_DB_TEST,
      ],
      txt: 'Run the Vortex customizer'
    );

    $this->logNote('Switch back to the SUT directory after the customizer has run');
    chdir(static::locationsSut());

    $this->adjustCodebaseForUnmountedVolumes();

    $this->logNote('Smoke test the installation processing');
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

  /**
   * Install the Vortex customizer's own dependencies, once per run.
   */
  protected function installCustomizerDependencies(): void {
    $customizer_dir = static::$root . '/.vortex/customizer';

    if (is_dir($customizer_dir . '/vendor')) {
      return;
    }

    $this->logNote('Installing dependencies of the Vortex customizer');
    $this->cmd('composer --working-dir=' . escapeshellarg($customizer_dir) . ' install --no-interaction --no-progress');
    $this->assertDirectoryExists($customizer_dir . '/vendor', 'Vortex customizer vendor directory should exist after installing dependencies');
  }

  protected function buildCustomizer(): string {
    $customizer_dir = static::$root . '/.vortex/customizer';
    $customizer_phar = $customizer_dir . '/.build/customizer.phar';

    $this->installCustomizerDependencies();

    $this->cmd('composer --working-dir=' . escapeshellarg($customizer_dir) . ' build', env: ['SHELL_VERBOSITY' => -1], txt: 'Build the Vortex customizer PHAR');
    $this->assertFileExists($customizer_phar, 'Vortex customizer PHAR should be built');

    $this->cmd('php ' . escapeshellarg($customizer_phar) . ' --version');
    $this->logNote('Built Vortex customizer: ' . trim($this->processGet()->getOutput()));

    return $customizer_phar;
  }

  protected function pullDatabase(bool $copy_to_container = FALSE): void {
    $this->logStepStart();

    $this->removeDatabaseCopies();

    $this->cmd(
      './vendor/bin/vortex pull db --raw --yes',
      env: [
        'VORTEX_DB_ORIGIN_URL_ADDRESS' => static::DEMO_DB_TEST,
        // The site is not in the repository of the CI job that runs the tests.
        // A pull of real data is refused in CI when the repository is public.
        'CIRCLE_REPOSITORY_URL' => FALSE,
        'GITHUB_EVENT_PATH' => FALSE,
        'GITHUB_REPOSITORY' => FALSE,
      ],
      txt: 'Demo database pulled from ' . static::DEMO_DB_TEST,
    );

    $this->assertFilesWildcardExists('.data/db.origin.raw.*.sql');

    if ($copy_to_container) {
      $this->logNote('Copy database file to container');
      $this->cmd('docker compose exec -T cli mkdir -p .data', txt: 'Create .data directory in the container');
      $this->cmd('docker compose cp -L .data/. cli:/app/.data', txt: 'Copy database dump into container');
    }

    $this->logStepFinish();
  }

  /**
   * Remove the copies of the database from the host.
   */
  protected function removeDatabaseCopies(): void {
    File::remove(glob('.data/db.*.*.*.sql') ?: []);
    $this->assertFilesWildcardDoNotExist('.data/db.*.*.*.sql');
  }

  /**
   * Adjust the codebase for unmounted volumes.
   *
   * This method modifies the codebase files to ensure
   * that the project can be built and run without mounted Docker volumes in
   * environments such as CI/CD pipelines (which also replicate some hosting
   * environments).
   */
  protected function adjustCodebaseForUnmountedVolumes(): void {
    if ($this->volumesMounted()) {
      $this->logNote('Skipping removing of host dependencies as volumes are mounted');
      return;
    }

    $this->assertFileExists('docker-compose.yml', 'docker-compose.yml should exist to adjust it for unmounted volumes');

    $this->logNote('Removing host dependencies in docker-compose.yml as volumes are not mounted');

    File::removeLineInFile('docker-compose.yml', '###');
    $this->assertFileNotContainsString('docker-compose.yml', '###', 'Lines with ### should be removed from docker-compose.yml');

    File::replaceContentInFile('docker-compose.yml', '##', '');
    $this->assertFileNotContainsString('docker-compose.yml', '##', 'Lines with ## should be removed from docker-compose.yml');
  }

  /**
   * Pulls the migration database.
   *
   * @param bool $is_raw
   *   Whether to pull it as it is. Sanitizing it needs the running stack.
   */
  protected function pullMigrationDatabase(bool $is_raw = FALSE): void {
    $this->logStepStart();

    $this->cmd(
      './vendor/bin/vortex pull db2 --yes' . ($is_raw ? ' --raw' : ''),
      env: [
        // The site is not in the repository of the CI job that runs the tests.
        // A pull of real data is refused in CI when the repository is public.
        'CIRCLE_REPOSITORY_URL' => FALSE,
        'GITHUB_EVENT_PATH' => FALSE,
        'GITHUB_REPOSITORY' => FALSE,
      ],
      txt: 'Migration database should be pulled',
    );

    $this->assertFilesWildcardExists(sprintf('.data/db2.origin.%s.*.sql', $is_raw ? 'raw' : 'sanitized'));

    $this->logStepFinish();
  }

  /**
   * Adjust Ahoy configuration for unmounted volumes.
   *
   * This is similar to adjustCodebaseForUnmountedVolumes() but is called only
   * for local Ahoy-based workflows. We need to do this to allow testing local
   * workflows where the volumes are mounted in the CI environment where the
   * volumes are not mounted.
   */
  protected function adjustAhoyForUnmountedVolumes(): void {
    if ($this->volumesMounted()) {
      $this->logNote('Skipping adjusting of Ahoy configuration as volumes are mounted');
      return;
    }

    $this->assertFileExists('.ahoy.yml', '.ahoy.yml should exist to adjust it for unmounted volumes');

    $this->logNote('Adjusting .ahoy.yml as volumes are not mounted');

    $this->assertFileContainsString(
      '.ahoy.yml',
      '      ./vendor/bin/vortex provision --yes',
      '`ahoy fresh` should provision the site'
    );
    // The autoloader in 'vendor' includes files from Drupal core.
    $copy = '      docker compose cp -L cli:/app/vendor . >/dev/null; mkdir -p "${WEBROOT}"; docker compose cp -L "cli:/app/${WEBROOT}/core" "${WEBROOT}/" >/dev/null; if [ -d .data ]; then docker compose exec -T cli mkdir -p .data; docker compose cp -L .data/. cli:/app/.data; fi; ';
    $import = '      if [ -n "$(find .data -name \'db2.*.sql\' 2>/dev/null)" ]; then ./vendor/bin/vortex import db2';
    // The first command that runs the tooling needs the copied files.
    $command = str_contains((string) file_get_contents('.ahoy.yml'), $import) ? $import : '      ./vendor/bin/vortex provision --yes';
    File::replaceContentInFile('.ahoy.yml', $command, $copy . ltrim($command));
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

    // Assert Drupal files are present.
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
    $this->assertFileDoesNotExist('.github/workflows/build-test-deploy.combined.yml');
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
    $this->assertFileExists('.docker/cli.dockerfile');
    $this->assertFileExists('.docker/config/database/my.cnf');
    $this->assertFileExists('.docker/config/nginx/maintenance.conf');
    $this->assertFileExists('.docker/config/nginx/maintenance.html');
    $this->assertFileExists('.docker/config/nginx/private-backups.conf');
    $this->assertFileExists('.docker/database.dockerfile');
    $this->assertFileExists('.docker/nginx-drupal.dockerfile');
    $this->assertFileExists('.docker/php.dockerfile');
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
    $this->assertDirectoryExists('config/ci');
    $this->assertDirectoryExists('config/default');
    $this->assertDirectoryExists('config/dev');
    $this->assertDirectoryExists('config/local');
    $this->assertDirectoryExists('config/stage');

    // Patches directory.
    $this->assertFileExists('patches/.gitkeep');

    // Vortex tooling is shipped via the 'drevops/vortex-tooling' Composer
    // package and bootstrapped by 'scripts/vortex-tooling.sh'.
    $this->assertFileExists('composer.json');
    $this->assertFileContainsString('composer.json', '"drevops/vortex-tooling"');
    $this->assertFileExists('scripts/vortex-tooling.sh');

    // Test files.
    $this->assertFileExists('tests/behat/bootstrap/FeatureContext.php');
    $this->assertDirectoryExists('tests/behat/features');

    // Root configuration files.
    $this->assertFileExists('.ahoy.local.example.yml');
    $this->assertFileExists('.ahoy.yml');
    $this->assertFileExists('.dockerignore');
    $this->assertFileExists('.editorconfig');
    $this->assertFileExists('.env');
    $this->assertFileExists('.env.local.example');
    $this->assertFileExists('.gitignore');
    $this->assertFileExists('behat.php');
    $this->assertFileExists('composer.json');
    $this->assertFileExists('docker-compose.yml');
    $this->assertFileExists('gherkinlint.json');
    $this->assertFileExists('phpcs.xml');
    $this->assertFileExists('phpstan.neon');
    $this->assertFileDoesNotExist('phpstan-baseline.neon');
    $this->assertFileExists('phpunit.xml');
    $this->assertFileExists('sanitizer.yml');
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

    $this->assertFileDoesNotExist('.github/workflows/vortex-deploy-docs.yml');
    $this->assertFileDoesNotExist('.github/workflows/vortex-mirror-tooling.yml');
    $this->assertFileDoesNotExist('.github/workflows/vortex-test-docs.yml');
    $this->assertFileDoesNotExist('.github/workflows/vortex-test-common.yml');
    $this->assertFileDoesNotExist('.github/workflows/vortex-test-customizer.yml');

    if (file_exists('.circleci/config.yml')) {
      $this->assertFileNotContainsString('.circleci/config.yml', 'vortex-dev', 'CircleCI config should not contain development Vortex references');
    }

    // Assert that documentation was processed correctly.
    if (file_exists('README.md')) {
      $this->assertFileNotContainsString('README.md', '# Vortex');
    }

    // Check directory doesn't contain .vortex references.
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
    $this->assertFileExists($webroot . '/modules/custom/sw_base/src/Plugin/DeployStep/EnableDevelopmentModulesDeployStep.php');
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
    // committed Drupal Scaffold files drifted from the files shipped with the
    // installed Drupal core version and have to be re-committed.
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
    $this->gitAssertFilesTracked('composer.lock');
    $this->gitAssertFilesTracked($webroot . '/themes/custom/star_wars/package-lock.json');

    // A site with a database image has no dumps.
    $dumps = glob('.data/*') ?: [];

    if ($dumps !== []) {
      $this->gitAssertFilesNotTracked($dumps);
    }

    // Assert that local settings were not added to the git repository.
    $this->gitAssertFilesNotTracked($webroot . '/sites/default/settings.local.php');
    $this->gitAssertFilesNotTracked($webroot . '/sites/default/services.local.yml');
    $this->gitAssertFilesNotTracked('docker-compose.override.yml');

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
    File::dump('.data/db.origin.raw.20260101-000000.sql');

    File::dump($webroot . '/sites/default/services.local.yml');
    File::dump($webroot . '/sites/default/settings.local.php');
    File::dump("docker-compose.override.yml", 'version: "2.3"');
  }

}
