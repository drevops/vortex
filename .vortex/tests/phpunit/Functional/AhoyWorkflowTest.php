<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Functional;

use AlexSkrypnyk\File\File;
use DrevOps\Vortex\Tests\Traits\Subtests\SubtestAhoyTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests Ahoy workflows.
 */
class AhoyWorkflowTest extends FunctionalTestCase {

  use SubtestAhoyTrait;

  protected function setUp(): void {
    parent::setUp();

    static::$sutEnv = [];
    static::$sutPrompts = [];

    $this->dockerCleanup();
  }

  #[Group('p4')]
  public function testAhoyWorkflowStateless(): void {
    static::$sutEnv = ['VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1'];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->subtestAhoyBuild();

    $this->subtestAhoyLogin();

    $this->subtestAhoyDoctor();

    $this->assertFilesTrackedInGit();

    $this->subtestAhoyCli();

    $this->subtestAhoyDotEnv();

    $this->subtestFetchFiles();

    $this->subtestAhoyContainerLogs();

    $this->subtestAhoyComposer();

    $this->subtestAhoyDrush();

    $this->subtestAhoyInfo();

    $this->subtestAhoySolr();

    $this->subtestAhoyDebug();

    $this->subtestAhoyInstallFrontend();

    $this->subtestAhoyCompileFrontend();

    $this->subtestAhoyLint();

    $this->subtestAhoyLintBe();

    $this->subtestAhoyLintBeDebugCalls();

    $this->subtestAhoyLintBeRector();

    $this->subtestAhoyUpdateLintBaseline();

    $this->subtestAhoyLintFe();

    $this->subtestAhoyLintFeDebugCalls();

    $this->subtestAhoyLintSdc();

    $this->subtestAhoyLintTests();

    $this->subtestAhoyFast404();

    $this->subtestAhoyRenameUserPath();

    $this->subtestAhoyWebserverMaintenance();

    $this->subtestAhoyWebserverPrivateBackups();

    $this->subtestAhoyStartRecovery();

    $this->subtestAhoyReset();

    $this->subtestAhoyResetHard();
  }

  #[Group('p0')]
  public function testAhoyWorkflowStateful(): void {
    static::$sutEnv = ['VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1'];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->subtestAhoyBuild();

    $this->subtestVortexExportDb();

    $this->subtestVortexExportDb('mydb.sql');

    $this->subtestVortexImportDb('mydb.sql');

    $this->subtestVortexProvision('mydb.sql');

    $this->pullDatabase();

    $this->subtestVortexProvisionConfig();

    $this->subtestAhoyTest();

    $this->subtestAhoyTestUnit();

    $this->subtestAhoyTestUnitSettingsLocalSkip();

    $this->subtestAhoyTestKernel();

    $this->subtestAhoyTestFunctional();

    $this->subtestAhoyTestFunctionalJavascript();

    $this->subtestAhoyTestJs();

    $this->subtestAhoyTestBdd();

    // Run this test as a last one to make sure that there is no concurrency
    // issues with enabled Redis.
    $this->subtestAhoyRedis();

    $this->subtestAhoyReset();

    $this->subtestAhoyResetHard();
  }

  #[Group('p4')]
  public function testAhoyWorkflowStorybook(): void {
    static::$sutEnv = ['VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1'];
    static::$sutPrompts = ['storybook' => TRUE];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->subtestAhoyBuild();

    $this->assertFilesTrackedInGit();

    $this->logSubstep('Assert that the development modules step installed the Storybook module');
    $this->cmd('ahoy drush pm:list --status=enabled --type=module --format=list', '* storybook', 'Storybook module should be enabled after provisioning');

    $this->logSubstep('Assert that the compiled stories and the built application are generated but not committed');
    $this->assertFileExists('web/themes/custom/star_wars/components/button/button.stories.json', 'Compiled stories should exist after the build');
    $this->gitAssertFilesNotTracked('web/themes/custom/star_wars/components/button/button.stories.json');
    $this->assertFileExists('web/themes/custom/star_wars/storybook-static/index.html', 'Storybook application should be built into the theme');
    $this->gitAssertFilesNotTracked('web/themes/custom/star_wars/storybook-static/index.html');

    $this->subtestAhoyStorybook();
  }

  #[Group('p4')]
  public function testAhoyWorkflowDbui(): void {
    static::$sutEnv = ['VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1'];
    static::$sutPrompts = ['services' => ['clamav', 'dbui', 'redis', 'solr']];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->subtestAhoyBuild();

    $this->subtestAhoyDbui();
  }

  #[Group('p4')]
  public function testAhoyWorkflowLighthouse(): void {
    static::$sutEnv = ['VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1'];
    static::$sutPrompts = ['lighthouse' => TRUE];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->subtestAhoyBuild();

    $this->subtestAhoyLighthouse();
  }

  #[Group('p3')]
  public function testAhoyBuildIdempotence(): void {
    static::$sutEnv = ['VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1'];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->logSubstep('Initial build of the project.');
    $this->subtestAhoyBuild();
    $this->assertFilesTrackedInGit();

    $this->logSubstep('Run BDD tests on built project');
    $this->subtestAhoyTestBddFast();

    $this->logSubstep('Re-build project to check that the results are identical.');
    $this->subtestAhoyBuild();
    $this->assertFilesTrackedInGit(skip_commit: TRUE);

    $this->logSubstep('Run BDD tests again on re-built project');
    $this->subtestAhoyTestBddFast();
  }

  #[Group('p4')]
  public function testAhoyWorkflowDatabaseFromImageStorageInImage(): void {
    static::$sutPrompts = [
      'data_flow' => 'sanitized_push_image',
    ];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->logSubstep('Verify environment configuration');
    $this->assertFileContainsString('.env', 'VORTEX_DB_STORAGE=image', '.env should store the database in an image');
    $this->assertFileContainsString('.env', 'VORTEX_DB_PULL_FROM=depot2', '.env should pull the database image from its depot');
    // Assert that demo config was removed as a part of the installation.
    $this->assertFileNotContainsString('.env', 'VORTEX_DB_IMAGE=drevops/vortex-dev-mariadb-drupal-data-demo-11.x:latest', '.env should not contain demo database image');
    $this->assertFileNotContainsString('.env', 'VORTEX_DB_ORIGIN_URL_ADDRESS=', '.env should not contain the URL of a database');

    $this->fileAddVar('.env', 'VORTEX_DB_IMAGE', self::VORTEX_DB_IMAGE_TEST);
    $this->fileAddVar('.env', 'VORTEX_DB_DEPOT2_REGISTRY_HOST', 'docker.io');
    $this->fileAddVar('.env', 'VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY', explode(':', self::VORTEX_DB_IMAGE_TEST)[0]);

    // Do not use demo database - testing demo database discovery is
    // another test.
    $this->fileAddVar('.env', 'VORTEX_CUSTOMIZER_INSTALL_IS_DEMO_DB_FETCH_SKIP', 1);

    // Explicitly specify that we do not want to login into the public registry
    // to use test image.
    $this->fileAddVar('.env', 'VORTEX_CONTAINER_REGISTRY_USER', '');
    $this->fileAddVar('.env', 'VORTEX_CONTAINER_REGISTRY_PASS', '');

    // The test image has no name of a copy, so it counts as real data.
    $this->cmd('./vendor/bin/vortex pull db --raw --yes', '* [ OK ] pull-image', 'Database image should be pulled', env: ['SHELL_VERBOSITY' => FALSE], tio: 600);

    // The published 'latest' image can have modules that the template does not
    // ship, and Drupal does not run database updates then.
    $this->cmd('docker pull --quiet ' . self::VORTEX_DB_IMAGE_TEST_PINNED, txt: 'Pinned database image should be pulled', tio: 600, ito: 600);
    $this->cmd('docker tag ' . self::VORTEX_DB_IMAGE_TEST_PINNED . ' ' . self::VORTEX_DB_IMAGE_TEST, txt: 'Pinned database image should be used as the latest one');

    $this->subtestAhoyBuild();

    $this->subtestAhoyInfo(db_image: self::VORTEX_DB_IMAGE_TEST);

    // Assert that the database was not fetched
    // because VORTEX_CUSTOMIZER_INSTALL_IS_DEMO_DB_FETCH_SKIP was set.
    $this->assertFilesWildcardDoNotExist('.data/db.*.sql');

    $this->logSubstep('Test database reload functionality');
    $this->assertWebpageContains('/', 'This test page is sourced from the Vortex database container image', 'Homepage should show test content from database image');

    $this->logSubstep('Change homepage content and assert that the change was applied');
    $this->cmd('ahoy drush config-set system.site page.front /user -y', txt: 'Change homepage to user page');
    $this->assertWebpageNotContains('/', 'This test page is sourced from the Vortex database container image', 'Homepage should not show initial test content after config change');

    $this->logSubstep('Reload database from the container image and assert that the initial content is restored');
    $this->reloadDatabaseContainer('database');
    // @note Redis caches are not flushed automatically on cache clear as it
    // may be clearing too much.
    // For now, we are manually clearing Redis cache after DB reload. A human
    // operator would make a call to do it manually depending on the hosting,
    // website size, traffic, etc.
    // @see https://www.drupal.org/project/redis/issues/2765895
    $this->cmd('ahoy flush-redis', txt: "`ahoy flush-redis` flushes Redis cache after database reload", tio: 30);
    $this->subtestAhoyInfo(db_image: self::VORTEX_DB_IMAGE_TEST);
    $this->assertWebpageContains('/', 'This test page is sourced from the Vortex database container image', 'Homepage should show initial test content after database reload');

    // The previous step was only testing the image re-loading capability (we
    // used the content in the image to check that the database reload from
    // image worked), but we did not verify that the site is fully functional.
    // We now should run the updates and check the rest of the site.
    $this->cmd('ahoy drush updb -y', txt: 'Run database updates after reload', tio: 60);
    $this->cmd('ahoy drush cr', txt: 'Clear caches after reload', tio: 30);

    // Other stack assertions - these run only for this container
    // image-related test.
    $this->assertFilesTrackedInGit();

    $this->subtestAhoyContainerLogs();

    $this->subtestAhoyLogin();

    $this->subtestExportDbImage('mydb.tar');

    // Cannot run all the tests as DB was refreshed and the provisioning
    // did not run (the post-provisioning hooks did not enable the modules).
    $this->subtestAhoyTestBddFast(tags: 'smoke');
  }

  #[Group('p1')]
  public function testAhoyWorkflowProfileStandard(): void {
    static::$sutPrompts = [
      'starter' => 'install_profile_core',
      'provision_type' => 'profile',
    ];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->logSubstep('Verify environment configuration');
    $this->assertFileContainsString('.env', 'VORTEX_PROVISION_TYPE=profile', '.env should contain profile provision type');
    $this->assertFileContainsString('.env', 'DRUPAL_PROFILE=standard');

    $this->fileAddVar('.env', 'VORTEX_CUSTOMIZER_INSTALL_IS_DEMO_DB_FETCH_SKIP', 1);

    $this->subtestAhoyBuild();

    $this->subtestAhoyInfo();

    $this->assertWebpageNotContains('/', 'demo site', 'Homepage should not show any demo database content');

    // Cannot run all the tests as DB was refreshed and the provisioning
    // did not run (the post-provisioning hooks did not enable the modules).
    $this->subtestAhoyTestBddFast(tags: 'smoke');
  }

  #[Group('p2')]
  public function testAhoyWorkflowProfileDrupalCms(): void {
    static::$sutPrompts = [
      'starter' => 'install_profile_drupalcms',
      'provision_type' => 'profile',
    ];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->logSubstep('Verify environment configuration');
    $this->assertFileContainsString('.env', 'VORTEX_PROVISION_TYPE=profile', '.env should contain profile provision type');
    $this->assertFileContainsString('.env', 'DRUPAL_PROFILE=../recipes/drupal_cms_starter');

    $this->fileAddVar('.env', 'VORTEX_CUSTOMIZER_INSTALL_IS_DEMO_DB_FETCH_SKIP', 1);

    $this->subtestAhoyBuild();

    $this->assertFileContainsString('composer.json', '"drupal/cms"');
    $this->assertFileContainsString('composer.json', '"drupal/drupal_cms_starter"');
    $this->assertFileContainsString('composer.json', '"wikimedia/composer-merge-plugin"');
    $this->assertFileContainsString('composer.json', '"vendor/drupal/cms/composer.json"');

    $this->subtestAhoyInfo();

    $this->assertWebpageContains('/', 'Your hero content goes here', 'Homepage should show Drupal CMS starter content');

    // Cannot run all the tests as DB was refreshed and the provisioning
    // did not run (the post-provisioning hooks did not enable the modules).
    $this->subtestAhoyTestBddFast(tags: 'smoke,counter');
  }

  #[Group('p5')]
  public function testAhoyWorkflowMigration(): void {
    static::$sutEnv = [
      'VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1',
    ];
    static::$sutPrompts = [
      'migration' => TRUE,
    ];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    // Verify the install produced the migration infrastructure.
    $this->subtestAhoyMigrationFilesPresent();

    // `ahoy fresh` loads a copy that is already here. The stack that sanitizes
    // a copy does not run yet.
    $this->fileAddVar('.env', 'VORTEX_DB2_ORIGIN_URL_ADDRESS', static::DEMO_DB2_SOURCE_TEST);
    $this->pullMigrationDatabase(is_raw: TRUE);

    $this->subtestAhoyBuild();

    $this->pullDatabase();

    $this->subtestAhoyMigrationImportSanitized();

    $this->subtestAhoyMigrationProvision();

    $this->subtestAhoyMigrationWithoutDb();

    // The database is empty now, and a skipped migration does not read it.
    $this->subtestAhoyMigrationSkip();
  }

  #[Group('p5')]
  public function testAhoyWorkflowMigrationDatabaseFromImage(): void {
    static::$sutEnv = [
      'VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1',
    ];
    static::$sutPrompts = [
      'migration' => TRUE,
    ];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    // Verify the install produced the migration infrastructure.
    $this->subtestAhoyMigrationFilesPresent();

    $this->logSubstep('Store the migration database in an image');
    $this->fileAddVar('.env', 'VORTEX_DB2_STORAGE', 'image');
    $this->fileAddVar('.env', 'VORTEX_DB2_IMAGE', self::VORTEX_DB_IMAGE_TEST);

    // Skip migration during build - we are testing the container reload
    // mechanism, not actual migrations. The test image has a standard Drupal
    // database, not the migration source data.
    $this->fileAddVar('.env', 'DRUPAL_MIGRATION_SKIP', '1');

    $this->subtestAhoyBuild();

    $this->subtestAhoyMigrationReloadDb();
  }

  #[Group('p3')]
  public function testAhoyUpgradeVortexLatest(): void {
    // For test performance, we only export the current codebase without git
    // history in the setUp(). For this test, though, we need git history to
    // simulate Vortex template repository.
    $this->logSubstep('Prepare Vortex template repository');
    $this->gitInitRepo(static::$repo);
    $this->gitCommitAll(static::$repo, 'Initial Vortex template commit');
    $this->gitAssertClean(static::$repo, 'Git working tree of the Vortex template repository should be clean');

    $this->logSubstep('Add custom files to SUT');
    File::dump('test1.txt', 'test content');
    // File resides in directory that is included in Vortex when initialised.
    File::dump('.docker/test2.txt', 'test docker content');
    $this->gitInitRepo(static::$sut);
    $this->gitCommitAll(static::$sut, 'First commit');

    $this->logSubstep('Run the Vortex customizer to populate SUT with Vortex files');
    $this->runInstall();
    $this->assertCommonFilesPresent();
    $this->gitCommitAll(static::$sut, 'Init Vortex');

    // Assert that custom files were preserved.
    $this->assertFileExists('test1.txt', 'Custom file should be preserved after Vortex installation');
    $this->assertFileExists('.docker/test2.txt', 'Custom file in Vortex directory should be preserved');
    $this->gitAssertClean(static::$sut, 'SUT git working tree should be clean after Vortex installation');

    $this->logSubstep('Simulate dependencies installation');
    $this->createInstalledDependenciesStub();

    // Simulate an upgrade from an older Vortex version that shipped scripts
    // at 'scripts/vortex/' before they were extracted into the
    // 'drevops/vortex-tooling' Composer package. The customizer should remove
    // this legacy directory on update.
    File::dump('scripts/vortex/deploy.sh', '#!/usr/bin/env bash');
    File::dump('scripts/vortex/notify.sh', '#!/usr/bin/env bash');
    $this->assertFileExists('scripts/vortex/deploy.sh', 'Legacy scripts/vortex/ exists before update.');

    $this->gitCommitAll(static::$sut, 'Added SUT dependencies');

    $this->logSubstep('Adding new commits to Vortex');

    File::append(static::$repo . '/docker-compose.yml', "\n# Update 1 to Vortex in docker-compose.yml");
    File::append(static::$repo . '/web/themes/custom/your_site_theme/eslint.config.mjs', "\n// Update 1 to Vortex in eslint.config.mjs");
    $latest_commit1 = $this->gitCommitAll(static::$repo, 'Added update 1 to Vortex');
    $this->logNote(sprintf('Update 1 Vortex version commit hash: %s', $latest_commit1));

    File::append(static::$repo . '/docker-compose.yml', "\n# Update 2 to Vortex in docker-compose.yml");
    File::append(static::$repo . '/web/themes/custom/your_site_theme/eslint.config.mjs', "\n// Update 2 to Vortex in eslint.config.mjs");
    $latest_commit2 = $this->gitCommitAll(static::$repo, 'Added update 2 to Vortex');
    $this->logNote(sprintf('Update 2 Vortex version commit hash: %s', $latest_commit2));

    $this->logSubstep('Build the Vortex customizer to be used for update');
    $customizer_bin = $this->buildCustomizer();

    $this->logSubstep('Update Vortex from the template repository');
    $this->cmd('ahoy upgrade-vortex', env: [
      // Use environment variable for this test instead of the option.
      'VORTEX_CUSTOMIZER_INSTALL_TEMPLATE_REPO' => static::$repo,
      'VORTEX_CUSTOMIZER_PATH' => $customizer_bin,
      // Do not suppress the customizer output so it could be used in
      // assertions.
      'SHELL_VERBOSITY' => FALSE,
    ]);
    $this->assertProcessOutputContains(static::$repo);
    $this->assertProcessOutputNotContains($latest_commit1);
    $this->assertProcessOutputNotContains($latest_commit2);
    $this->assertProcessOutputContains('HEAD');
    $this->gitAssertIsRepository(static::$sut);
    $this->assertCommonFilesPresent(vortex_version: 'develop');

    $this->logSubstep('Assert that committed files were updated');
    $this->assertFileContainsString('docker-compose.yml', '# Update 1 to Vortex in docker-compose.yml', 'docker-compose.yml should contain update 1 changes');
    $this->assertFileContainsString('docker-compose.yml', '# Update 2 to Vortex in docker-compose.yml', 'docker-compose.yml should contain update 2 changes');
    $this->assertFileContainsString('web/themes/custom/star_wars/eslint.config.mjs', '// Update 1 to Vortex in eslint.config.mjs', 'Theme eslint.config.mjs should contain update 1 changes');
    $this->assertFileContainsString('web/themes/custom/star_wars/eslint.config.mjs', '// Update 2 to Vortex in eslint.config.mjs', 'Theme eslint.config.mjs should contain update 2 changes');

    $this->logSubstep('Assert that legacy scripts/vortex/ was removed');
    $this->assertDirectoryDoesNotExist('scripts/vortex', 'Legacy scripts/vortex/ directory was removed by the customizer install command.');

    $this->logSubstep('Assert that new changes need to be manually resolved');
    $this->gitAssertNotClean(static::$sut, 'Git working tree should not be clean after Vortex update');

    $this->logSubstep('Assert that the local Vortex customizer was kept');
    $this->assertFileExists($customizer_bin, 'Local Vortex customizer should be kept after the upgrade');
  }

  #[Group('p3')]
  public function testAhoyUpgradeVortexRef(): void {
    // For test performance, we only export the current codebase without git
    // history in the setUp(). For this test, though, we need git history to
    // simulate Vortex template repository.
    $this->logSubstep('Prepare Vortex template repository');
    $this->gitInitRepo(static::$repo);
    $this->gitCommitAll(static::$repo, 'Initial Vortex template commit');
    $this->gitAssertClean(static::$repo, 'Git working tree of the Vortex template repository should be clean');

    $this->logSubstep('Add custom files to SUT');
    File::dump('test1.txt', 'test content');
    // File resides in directory that is included in Vortex when initialised.
    File::dump('.docker/test2.txt', 'test docker content');
    $this->gitInitRepo(static::$sut);
    $this->gitCommitAll(static::$sut, 'First commit');

    $this->logSubstep('Run the Vortex customizer to populate SUT with Vortex files');
    $this->runInstall();
    $this->assertCommonFilesPresent();
    $this->gitCommitAll(static::$sut, 'Init Vortex');

    // Assert that custom files were preserved.
    $this->assertFileExists('test1.txt', 'Custom file should be preserved after Vortex installation');
    $this->assertFileExists('.docker/test2.txt', 'Custom file in Vortex directory should be preserved');
    $this->gitAssertClean(static::$sut, 'SUT git working tree should be clean after Vortex installation');

    $this->logSubstep('Simulate dependencies installation');
    $this->createInstalledDependenciesStub();
    $this->gitCommitAll(static::$sut, 'Added SUT dependencies');

    $this->logSubstep('Adding new commits to Vortex');

    File::append(static::$repo . '/docker-compose.yml', "\n# Update 1 to Vortex in docker-compose.yml");
    File::append(static::$repo . '/web/themes/custom/your_site_theme/eslint.config.mjs', "\n// Update 1 to Vortex in eslint.config.mjs");
    $latest_commit1 = $this->gitCommitAll(static::$repo, 'Added update 1 to Vortex');
    $this->logNote(sprintf('Update 1 Vortex version commit hash: %s', $latest_commit1));

    File::append(static::$repo . '/docker-compose.yml', "\n# Update 2 to Vortex in docker-compose.yml");
    File::append(static::$repo . '/web/themes/custom/your_site_theme/eslint.config.mjs', "\n// Update 2 to Vortex in eslint.config.mjs");
    $latest_commit2 = $this->gitCommitAll(static::$repo, 'Added update 2 to Vortex');
    $this->logNote(sprintf('Update 2 Vortex version commit hash: %s', $latest_commit2));

    $this->logSubstep('Build the Vortex customizer to be used for update');
    $customizer_bin = $this->buildCustomizer();

    $this->logSubstep('Update Vortex from the template repository');
    // Use the option instead of `VORTEX_CUSTOMIZER_INSTALL_TEMPLATE_REPO`
    // variable.
    $this->cmd('ahoy upgrade-vortex --uri=' . static::$repo . '#' . $latest_commit1, txt: 'Update Vortex to a specific version', env: [
      'VORTEX_CUSTOMIZER_PATH' => $customizer_bin,
      // Do not suppress the customizer output so it could be used in
      // assertions.
      'SHELL_VERBOSITY' => FALSE,
    ]);
    $this->assertProcessOutputContains(static::$repo);
    $this->assertProcessOutputContains($latest_commit1);
    $this->assertProcessOutputNotContains($latest_commit2);
    $this->gitAssertIsRepository(static::$sut);
    $this->assertCommonFilesPresent(vortex_version: $latest_commit1);

    $this->logSubstep('Assert that committed files were updated');
    $this->assertFileContainsString('docker-compose.yml', '# Update 1 to Vortex in docker-compose.yml', 'docker-compose.yml should contain update 1 changes');
    $this->assertFileNotContainsString('docker-compose.yml', '# Update 2 to Vortex in docker-compose.yml', 'docker-compose.yml should not contain update 2 changes');
    $this->assertFileContainsString('web/themes/custom/star_wars/eslint.config.mjs', '// Update 1 to Vortex in eslint.config.mjs', 'Theme eslint.config.mjs should contain update 1 changes');
    $this->assertFileNotContainsString('web/themes/custom/star_wars/eslint.config.mjs', '// Update 2 to Vortex in eslint.config.mjs', 'Theme eslint.config.mjs should not contain update 2 changes');

    $this->logSubstep('Assert that new changes need to be manually resolved');
    $this->gitAssertNotClean(static::$sut, 'Git working tree should not be clean after Vortex update');

    $this->logSubstep('Assert that the local Vortex customizer was kept');
    $this->assertFileExists($customizer_bin, 'Local Vortex customizer should be kept after the upgrade');
  }

  #[Group('p2')]
  public function testAhoyWorkflowProvisionFallbackToProfile(): void {
    static::$sutEnv = ['VORTEX_CUSTOMIZER_INSTALL_IS_DEMO' => '1'];
    $this->prepareSut();
    $this->adjustAhoyForUnmountedVolumes();

    $this->logSubstep('Build the site with database dump');
    $this->subtestAhoyBuild();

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
  }

}
