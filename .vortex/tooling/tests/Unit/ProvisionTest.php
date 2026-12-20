<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tests\Exceptions\QuitErrorException;
use DrevOps\VortexTooling\Tests\Exceptions\QuitSuccessException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests for provision script.
 *
 * @phpcs:disable Drupal.Classes.FullyQualifiedNamespace.UseStatementMissing
 */
#[RunTestsInSeparateProcesses]
#[Group('provision')]
class ProvisionTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    $this->envSetMultiple([
      'VORTEX_PROVISION_SKIP' => '',
      'VORTEX_PROVISION_TYPE' => 'database',
      'VORTEX_PROVISION_FALLBACK_TO_PROFILE' => '0',
      'VORTEX_PROVISION_OVERRIDE_DB' => '0',
      'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '1',
      'VORTEX_PROVISION_USE_MAINTENANCE_MODE' => '0',
      'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '1',
      'VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_UPDATE' => '0',
      'VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_PROVISION' => '0',
      'VORTEX_PROVISION_VERIFY_STATUS_REPORT' => '0',
      'VORTEX_PROVISION_VERIFY_STATUS_REPORT_EXCLUDE' => '',
      'VORTEX_PROVISION_DB' => '',
      'VORTEX_PROVISION_SCRIPTS_DIR' => '/tmp/nonexistent-custom-scripts',
      'WEBROOT' => 'web',
      'DRUPAL_SITE_NAME' => 'Test Site',
      'DRUPAL_SITE_EMAIL' => 'test@example.com',
      'DRUPAL_PROFILE' => 'standard',
      'VORTEX_PROVISION_DB_DIR' => '',
      'VORTEX_DB_DIR' => self::$tmp,
      'VORTEX_PROVISION_DB_FILE' => '',
      'VORTEX_DB_FILE' => 'db.sql',
      'VORTEX_PROVISION_DB_IMAGE' => '',
      'VORTEX_DB_IMAGE' => '',
      'DRUPAL_ADMIN_EMAIL' => '',
    ]);

    // A fixed uid 1 password for the site installs.
    $random_bytes = $this->getFunctionMock('DrevOps\\VortexTooling', 'random_bytes');
    $random_bytes->expects($this->any())->willReturn(str_repeat("\xab", 16));
  }

  public function testSkipProvision(): void {
    $this->envSet('VORTEX_PROVISION_SKIP', '1');

    $this->runScriptEarlyPass('src/vortex-provision', 'Skipped site provisioning as VORTEX_PROVISION_SKIP is set to 1.');
  }

  public function testDatabaseProvisionSiteInstalledNoOverride(): void {
    $this->createDbDumpFile();

    $this->mockDrushStartupSequence(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Started site provisioning.', $output);
    $this->assertStringContainsString('Existing site was found.', $output);
    $this->assertStringContainsString('Site content will be preserved.', $output);
    $this->assertStringContainsString('Sanitization will be skipped for an existing database.', $output);
  }

  public function testDatabaseProvisionSiteInstalledWithOverride(): void {
    $this->createDbDumpFile();

    $this->envSet('VORTEX_PROVISION_OVERRIDE_DB', '1');

    $this->mockDrushStartupSequence(TRUE);

    // Database import delegated to the import-db-file script.
    $this->mockPassthru([
      'cmd' => $this->importDbFileCmd(self::$tmp . '/db.sql'),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Existing site content will be removed and fresh content will be imported', $output);
  }

  public function testDatabaseProvisionNoSiteFreshImport(): void {
    $this->createDbDumpFile();

    $this->mockDrushStartupSequence(FALSE);

    // Database import delegated to the import-db-file script.
    $this->mockPassthru([
      'cmd' => $this->importDbFileCmd(self::$tmp . '/db.sql'),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Existing site was not found.', $output);
    $this->assertStringContainsString('Fresh site content will be imported from the database dump file.', $output);
  }

  public function testDatabaseProvisionNoSiteNoDumpFileFails(): void {
    // Do not create dump file.
    $this->mockDrushStartupSequence(FALSE);

    // Drush sql:drop (called inside provision_from_db before the file check is
    // not reached because the file check happens first).
    // Actually, file check is the first thing in provision_from_db.
    $this->runScriptError('src/vortex-provision', 'Unable to import database from file.');
  }

  public function testDatabaseProvisionNoSiteNoDumpFallbackToProfile(): void {
    // Do not create dump file.
    $this->envSet('VORTEX_PROVISION_FALLBACK_TO_PROFILE', '1');
    $this->createShieldModule();

    $this->mockDrushStartupSequence(FALSE);

    // Drush sql:drop (from provision_from_profile).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('sql:drop'),
      'result_code' => 0,
    ]);

    // Drush site:install (without --existing-config since this is a fallback).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("site:install 'standard' --site-name='Test Site' --site-mail='test@example.com' --account-name=admin --account-pass='abababababababababababababababab' install_configure_form.enable_update_status_module=NULL install_configure_form.enable_update_status_emails=NULL"),
      'result_code' => 0,
    ]);

    // Drush pm:install shield (fallback enables Shield).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:install shield'),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    // Fallback sets VORTEX_PROVISION_POST_OPERATIONS_SKIP=1, so script exits
    // early after environment detection.
    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Database dump file is not available. Falling back to profile installation.', $output);
    $this->assertStringContainsString('Installed a site from the profile.', $output);
  }

  public function testProfileInstallFailureHidesPassword(): void {
    $this->envSet('VORTEX_PROVISION_FALLBACK_TO_PROFILE', '1');

    $this->mockDrushStartupSequence(FALSE);

    $this->mockPassthru([
      'cmd' => $this->drushCmd('sql:drop'),
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->drushCmd("site:install 'standard' --site-name='Test Site' --site-mail='test@example.com' --account-name=admin --account-pass='abababababababababababababababab' install_configure_form.enable_update_status_module=NULL install_configure_form.enable_update_status_emails=NULL"),
      'result_code' => 1,
    ]);

    try {
      $this->runScriptError('src/vortex-provision', 'Drush command failed: site:install');
    }
    catch (QuitErrorException $e) {
      $this->assertStringNotContainsString('abababababababababababababababab', $e->getOutput());
      throw $e;
    }
  }

  public function testDatabaseProvisionFallbackToProfileWithoutShield(): void {
    // Neither the dump file nor the Shield module exists.
    $this->envSetMultiple([
      'VORTEX_PROVISION_FALLBACK_TO_PROFILE' => '1',
      'WEBROOT' => self::$tmp . '/web',
    ]);

    $this->mockDrushStartupSequence(FALSE);

    $this->mockPassthru([
      'cmd' => $this->drushCmd('sql:drop'),
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->drushCmd("site:install 'standard' --site-name='Test Site' --site-mail='test@example.com' --account-name=admin --account-pass='abababababababababababababababab' install_configure_form.enable_update_status_module=NULL install_configure_form.enable_update_status_emails=NULL"),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment). No 'pm:install shield' call is mocked, so
    // an attempt to install Shield fails the test.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Shield is not available, so the site is not protected.', $output);
    $this->assertStringContainsString('Installed a site from the profile.', $output);
    $this->assertStringContainsString('Skipped running of post-provision operations', $output);
  }

  public function testDatabaseProvisionNoSiteDbImageFallbackToProfile(): void {
    $this->envSetMultiple([
      'VORTEX_DB_IMAGE' => 'myorg/db:latest',
      'VORTEX_PROVISION_FALLBACK_TO_PROFILE' => '1',
    ]);
    $this->createShieldModule();

    $this->mockDrushStartupSequence(FALSE);

    // Drush sql:drop (from provision_from_profile).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('sql:drop'),
      'result_code' => 0,
    ]);

    // Drush site:install (without --existing-config since this is a fallback).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("site:install 'standard' --site-name='Test Site' --site-mail='test@example.com' --account-name=admin --account-pass='abababababababababababababababab' install_configure_form.enable_update_status_module=NULL install_configure_form.enable_update_status_emails=NULL"),
      'result_code' => 0,
    ]);

    // Drush pm:install shield (fallback enables Shield).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:install shield'),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Database in the container image is not available. Falling back to profile installation.', $output);
    $this->assertStringContainsString('Installed a site from the profile.', $output);
  }

  public function testDatabaseProvisionNoSiteDbImageNoFallbackFails(): void {
    $this->envSetMultiple([
      'VORTEX_DB_IMAGE' => 'myorg/db:latest',
      'VORTEX_PROVISION_FALLBACK_TO_PROFILE' => '0',
    ]);

    $this->mockDrushStartupSequence(FALSE);

    $this->runScriptError('src/vortex-provision', 'Looks like the database in the container image is corrupted.');
  }

  public function testDatabaseProvisionSiteInstalledDbImage(): void {
    $this->createDbDumpFile();

    $this->envSet('VORTEX_DB_IMAGE', 'myorg/db:latest');

    $this->mockDrushStartupSequence(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Database is baked into the container image.', $output);
    $this->assertStringContainsString('Site content will be preserved.', $output);
  }

  public function testProfileProvisionNoSite(): void {
    $this->envSet('VORTEX_PROVISION_TYPE', 'profile');

    $this->mockDrushStartupSequence(FALSE);

    // Drush sql:drop.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('sql:drop'),
      'result_code' => 0,
    ]);

    // Drush site:install.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("site:install 'standard' --site-name='Test Site' --site-mail='test@example.com' --account-name=admin --account-pass='abababababababababababababababab' install_configure_form.enable_update_status_module=NULL install_configure_form.enable_update_status_emails=NULL"),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Provisioning site from the profile.', $output);
    $this->assertStringContainsString('Existing site was not found.', $output);
    $this->assertStringContainsString('Fresh site content will be created from the profile.', $output);
    $this->assertStringContainsString('Installed a site from the profile.', $output);
  }

  public function testProfileProvisionSiteInstalledNoOverride(): void {
    $this->envSet('VORTEX_PROVISION_TYPE', 'profile');

    $this->mockDrushStartupSequence(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Provisioning site from the profile.', $output);
    $this->assertStringContainsString('Site content will be preserved.', $output);
    $this->assertStringContainsString('Sanitization will be skipped for an existing database.', $output);
  }

  public function testProfileProvisionSiteInstalledWithOverride(): void {
    $this->envSetMultiple([
      'VORTEX_PROVISION_TYPE' => 'profile',
      'VORTEX_PROVISION_OVERRIDE_DB' => '1',
    ]);

    $this->mockDrushStartupSequence(TRUE);

    // Drush sql:drop.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('sql:drop'),
      'result_code' => 0,
    ]);

    // Drush site:install.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("site:install 'standard' --site-name='Test Site' --site-mail='test@example.com' --account-name=admin --account-pass='abababababababababababababababab' install_configure_form.enable_update_status_module=NULL install_configure_form.enable_update_status_emails=NULL"),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Existing site content will be removed and new content will be created from the profile.', $output);
    $this->assertStringContainsString('Installed a site from the profile.', $output);
  }

  public function testPostOperationsWithMaintenanceMode(): void {
    $this->createDbDumpFile();

    $this->envSetMultiple([
      'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '0',
      'VORTEX_PROVISION_USE_MAINTENANCE_MODE' => '1',
    ]);

    $this->mockDrushStartupSequence(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    // Drush maint:set 1.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('maint:set 1'),
      'result_code' => 0,
    ]);

    // Drush updatedb.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('updatedb --no-cache-clear'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (after database updates).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (post-provision).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush pm:install deploy_steps.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:install deploy_steps'),
      'result_code' => 0,
    ]);

    // Drush deploy:hook.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('deploy:hook'),
      'result_code' => 0,
    ]);

    // Drush maint:set 0.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('maint:set 0'),
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Enabling maintenance mode.', $output);
    $this->assertStringContainsString('Completed running database updates.', $output);
    $this->assertStringContainsString('Cache was cleared.', $output);
    $this->assertStringContainsString('Completed deployment hooks.', $output);
    $this->assertStringContainsString('Disabling maintenance mode.', $output);
  }

  public function testPostOperationsWithConfigImport(): void {
    $this->createDbDumpFile();
    $this->createConfigFiles();

    $this->envSetMultiple([
      'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '0',
      'VORTEX_PROVISION_CONFIG_IMPORT_REPEAT' => '0',
    ]);

    $this->mockDrushStartupSequenceWithConfig(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    // Drush config-set system.site uuid.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("config-set system.site uuid 'a1b2c3d4-e5f6-7890-abcd-ef1234567890'"),
      'result_code' => 0,
    ]);

    // Drush updatedb.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('updatedb --no-cache-clear'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (after database updates).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush config:import.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('config:import'),
      'result_code' => 0,
    ]);

    // Drush pm:list (config_split check).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:list --status=enabled'),
      'output' => 'config_split',
      'result_code' => 0,
    ]);

    // Drush config:import (config_split).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('config:import'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (post-provision).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush pm:install deploy_steps.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:install deploy_steps'),
      'result_code' => 0,
    ]);

    // Drush deploy:hook.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('deploy:hook'),
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Updated site UUID from the configuration', $output);
    $this->assertStringContainsString('Completed running database updates.', $output);
    $this->assertStringContainsString('Cache was cleared.', $output);
    $this->assertStringContainsString('Completed configuration import.', $output);
    $this->assertStringNotContainsString('Repeating configuration import.', $output);
    $this->assertStringContainsString('Completed config_split configuration import.', $output);
    $this->assertStringContainsString('Cache was rebuilt.', $output);
    $this->assertStringContainsString('Completed deployment hooks.', $output);
  }

  public function testPostOperationsWithRepeatedConfigImport(): void {
    $this->createDbDumpFile();
    $this->createConfigFiles();

    $this->envSet('VORTEX_PROVISION_POST_OPERATIONS_SKIP', '0');
    $this->envSet('VORTEX_PROVISION_CONFIG_IMPORT_REPEAT', '1');

    $this->mockDrushStartupSequenceWithConfig(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    // Drush config-set system.site uuid.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("config-set system.site uuid 'a1b2c3d4-e5f6-7890-abcd-ef1234567890'"),
      'result_code' => 0,
    ]);

    // Drush updatedb.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('updatedb --no-cache-clear'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (after database updates).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush config:import (initial).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('config:import'),
      'result_code' => 0,
    ]);

    // Drush config:import (repeated).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('config:import'),
      'result_code' => 0,
    ]);

    // Drush pm:list (config_split check) - module not enabled.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:list --status=enabled'),
      'output' => '',
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (post-provision).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush pm:install deploy_steps.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:install deploy_steps'),
      'result_code' => 0,
    ]);

    // Drush deploy:hook.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('deploy:hook'),
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Completed configuration import.', $output);
    $this->assertStringContainsString('Repeating configuration import.', $output);
    $this->assertStringContainsString('Completed repeated configuration import.', $output);
  }

  public function testSummaryOutputIncludesNewVariables(): void {
    $this->createDbDumpFile();

    $this->envSetMultiple([
      'VORTEX_PROVISION_FALLBACK_TO_PROFILE' => '1',
      'VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_UPDATE' => '1',
    ]);

    $this->mockDrushStartupSequence(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Fallback to profile            : Yes', $output);
    $this->assertStringContainsString('Verify config after update     : Yes', $output);
  }

  #[DataProvider('dataProviderVerifyConfigAfterProvision')]
  public function testVerifyConfigAfterProvision(string $verify, bool $has_config, ?string $config_status_output, array $expected, array $not_expected, bool $expect_error = FALSE): void {
    $this->createDbDumpFile();

    $this->envSetMultiple([
      'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '0',
      'VORTEX_PROVISION_USE_MAINTENANCE_MODE' => '1',
      'VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_PROVISION' => $verify,
    ]);

    if ($has_config) {
      $this->mockDrushStartupSequenceWithConfig(TRUE);
    }
    else {
      $this->mockDrushStartupSequence(TRUE);
    }

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    // Drush maint:set 1.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('maint:set 1'),
      'result_code' => 0,
    ]);

    if ($has_config) {
      // Drush config-set system.site uuid.
      $this->mockPassthru([
        'cmd' => $this->drushCmd("config-set system.site uuid 'a1b2c3d4-e5f6-7890-abcd-ef1234567890'"),
        'result_code' => 0,
      ]);
    }

    // Drush updatedb.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('updatedb --no-cache-clear'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (after database updates).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    if ($has_config) {
      // Drush config:import.
      $this->mockPassthru([
        'cmd' => $this->drushCmd('config:import'),
        'result_code' => 0,
      ]);

      // Drush pm:list (config_split check) - module not enabled.
      $this->mockPassthru([
        'cmd' => $this->drushCmd('pm:list --status=enabled'),
        'output' => '',
        'result_code' => 0,
      ]);
    }

    // Drush cache:rebuild (post-provision).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush pm:install deploy_steps.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:install deploy_steps'),
      'result_code' => 0,
    ]);

    // Drush deploy:hook.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('deploy:hook'),
      'result_code' => 0,
    ]);

    // Drush maint:set 0.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('maint:set 0'),
      'result_code' => 0,
    ]);

    if ($config_status_output !== NULL) {
      // Drush config:status (post-provision verification).
      $this->mockPassthru([
        'cmd' => $this->drushCmd('config:status --state=Different --format=list'),
        'output' => $config_status_output,
        'result_code' => 0,
      ]);
    }

    $this->mockQuit($expect_error ? 1 : 0);

    $output = '';
    try {
      $this->runScript('src/vortex-provision');
      $this->fail('Expected the script to quit.');
    }
    catch (QuitSuccessException | QuitErrorException $e) {
      $output = $e->getOutput();
    }

    foreach ($expected as $string) {
      $this->assertStringContainsString($string, $output);
    }
    foreach ($not_expected as $string) {
      $this->assertStringNotContainsString($string, $output);
    }
  }

  public static function dataProviderVerifyConfigAfterProvision(): array {
    return [
      'disabled' => [
        '0',
        TRUE,
        NULL,
        ['Verify config after provision  : No', 'Disabled maintenance mode.', 'Finished site provisioning'],
        ['Verifying that configuration was not changed by post-provision operations.'],
      ],
      'enabled, configuration unchanged' => [
        '1',
        TRUE,
        '',
        [
          'Verify config after provision  : Yes',
          'Verifying that configuration was not changed by post-provision operations.',
          'Verified that post-provision operations did not change configuration.',
          'Finished site provisioning',
        ],
        ['Configuration was changed by post-provision operations.'],
      ],
      'enabled, configuration different' => [
        '1',
        TRUE,
        "core.extension\nviews.view.content\n",
        [
          'Verify config after provision  : Yes',
          'Verifying that configuration was not changed by post-provision operations.',
          'The following configuration items differ from the exported configuration:',
          "core.extension\nviews.view.content",
          'Review the changes and export the updated configuration.',
          'Configuration was changed by post-provision operations.',
        ],
        ['Verified that post-provision operations did not change configuration.', 'Finished site provisioning'],
        TRUE,
      ],
      'enabled, no configuration files' => [
        '1',
        FALSE,
        NULL,
        ['Verify config after provision  : Yes', 'Disabled maintenance mode.', 'Finished site provisioning'],
        ['Verifying that configuration was not changed by post-provision operations.'],
      ],
    ];
  }

  #[DataProvider('dataProviderVerifyStatusReport')]
  public function testVerifyStatusReport(string $verify, string $exclude, ?string $status_command, string $status_output, int $status_exit_code, array $expected, array $not_expected, bool $expect_error = FALSE): void {
    $this->createDbDumpFile();

    $this->envSetMultiple([
      'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '0',
      'VORTEX_PROVISION_VERIFY_STATUS_REPORT' => $verify,
      'VORTEX_PROVISION_VERIFY_STATUS_REPORT_EXCLUDE' => $exclude,
    ]);

    $this->mockDrushStartupSequence(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    // Drush updatedb.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('updatedb --no-cache-clear'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (after database updates).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (post-provision).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush pm:install deploy_steps.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:install deploy_steps'),
      'result_code' => 0,
    ]);

    // Drush deploy:hook.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('deploy:hook'),
      'result_code' => 0,
    ]);

    if ($status_command !== NULL) {
      $this->mockPassthru([
        'cmd' => $this->drushCmd($status_command),
        'output' => $status_output,
        'result_code' => $status_exit_code,
      ]);
    }

    $this->mockQuit($expect_error ? 1 : 0);

    $output = '';
    try {
      $this->runScript('src/vortex-provision');
      $this->fail('Expected the script to quit.');
    }
    catch (QuitSuccessException | QuitErrorException $e) {
      $output = $e->getOutput();
    }

    foreach ($expected as $string) {
      $this->assertStringContainsString($string, $output);
    }
    foreach ($not_expected as $string) {
      $this->assertStringNotContainsString($string, $output);
    }
  }

  public static function dataProviderVerifyStatusReport(): array {
    return [
      'disabled' => [
        '0',
        '',
        NULL,
        '',
        0,
        ['Verify status report           : No', 'Finished site provisioning'],
        ['Verifying that the Drupal status report contains no errors.'],
      ],
      'enabled, no errors' => [
        '1',
        '',
        'core:requirements --severity=2 --field=title --format=list',
        '',
        0,
        [
          'Verify status report           : Yes',
          'Verifying that the Drupal status report contains no errors.',
          'Verified that the Drupal status report contains no errors.',
          'Finished site provisioning',
        ],
        ['Drupal status report contains errors.'],
      ],
      'enabled, errors' => [
        '1',
        '',
        'core:requirements --severity=2 --field=title --format=list',
        "Database updates\nFile system\n",
        0,
        [
          'Verifying that the Drupal status report contains no errors.',
          'The following requirements in the Drupal status report have errors:',
          "Database updates\nFile system",
          "Review the status report with 'drush core:requirements'.",
          'Ignore a known and accepted error with VORTEX_PROVISION_VERIFY_STATUS_REPORT_EXCLUDE.',
          'Drupal status report contains errors.',
        ],
        ['Verified that the Drupal status report contains no errors.', 'Finished site provisioning'],
        TRUE,
      ],
      'enabled, excluded keys' => [
        '1',
        'cron,update_core',
        "core:requirements --severity=2 --field=title --format=list --ignore='cron,update_core'",
        '',
        0,
        ['Verified that the Drupal status report contains no errors.', 'Finished site provisioning'],
        ['Drupal status report contains errors.'],
      ],
      'enabled, report unreadable' => [
        '1',
        '',
        'core:requirements --severity=2 --field=title --format=list',
        '',
        1,
        ['Unable to read the Drupal status report.'],
        ['Verified that the Drupal status report contains no errors.', 'Finished site provisioning'],
        TRUE,
      ],
    ];
  }

  public function testProvisionDbDirFallback(): void {
    $this->envSetMultiple([
      'VORTEX_PROVISION_DB_DIR' => '',
      'VORTEX_DB_DIR' => self::$tmp . '/custom-db-dir',
    ]);

    mkdir(self::$tmp . '/custom-db-dir', 0755, TRUE);
    file_put_contents(self::$tmp . '/custom-db-dir/db.sql', 'SQL DUMP');

    $this->mockDrushStartupSequence(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('custom-db-dir/db.sql', $output);
  }

  public function testDrushCommandFails(): void {
    $this->createDbDumpFile();

    $this->mockPassthru([
      'cmd' => $this->drushCmd('--version'),
      'result_code' => 1,
    ]);

    $this->runScriptError('src/vortex-provision', 'Drush command failed: --version');
  }

  public function testDatabaseImportFails(): void {
    $this->createDbDumpFile();

    $this->mockDrushStartupSequence(FALSE);

    // Database import delegated to the import-db-file script fails.
    $this->mockPassthru([
      'cmd' => $this->importDbFileCmd(self::$tmp . '/db.sql'),
      'result_code' => 1,
    ]);

    $this->runScriptError('src/vortex-provision', 'Failed to import database from dump file.');
  }

  public function testProfileProvisionWithAdminEmail(): void {
    $this->envSetMultiple([
      'VORTEX_PROVISION_TYPE' => 'profile',
      'DRUPAL_ADMIN_EMAIL' => 'admin@example.com',
    ]);

    $this->mockDrushStartupSequence(FALSE);

    // Drush sql:drop.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('sql:drop'),
      'result_code' => 0,
    ]);

    // Drush site:install with --account-mail.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("site:install 'standard' --site-name='Test Site' --site-mail='test@example.com' --account-name=admin --account-pass='abababababababababababababababab' install_configure_form.enable_update_status_module=NULL install_configure_form.enable_update_status_emails=NULL --account-mail='admin@example.com'"),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Installed a site from the profile.', $output);
  }

  public function testProfileProvisionWithExistingConfig(): void {
    $this->envSet('VORTEX_PROVISION_TYPE', 'profile');

    $this->mockDrushStartupSequenceWithConfig(FALSE);

    // Drush sql:drop.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('sql:drop'),
      'result_code' => 0,
    ]);

    // Drush site:install with --existing-config.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("site:install 'standard' --site-name='Test Site' --site-mail='test@example.com' --account-name=admin --account-pass='abababababababababababababababab' install_configure_form.enable_update_status_module=NULL install_configure_form.enable_update_status_emails=NULL --existing-config"),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Installed a site from the profile.', $output);
  }

  public function testPostOperationsWithSanitizeDb(): void {
    $this->createDbDumpFile();

    $this->envSetMultiple([
      'VORTEX_PROVISION_OVERRIDE_DB' => '1',
      'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '0',
      'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '0',
      'VORTEX_PROVISION_SANITIZE_DB_PASSWORD' => 'testpassword',
      'VORTEX_PROVISION_SANITIZE_DB_EMAIL' => 'user+%uid@localhost',
    ]);

    $this->mockDrushStartupSequence(TRUE);

    // Database import delegated to the import-db-file script.
    $this->mockPassthru([
      'cmd' => $this->importDbFileCmd(self::$tmp . '/db.sql'),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    // Drush updatedb.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('updatedb --no-cache-clear'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (after database updates).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (post-provision).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush pm:install deploy_steps.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:install deploy_steps'),
      'result_code' => 0,
    ]);

    // Drush deploy:hook.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('deploy:hook'),
      'result_code' => 0,
    ]);

    // Drush sql:sanitize.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("sql:sanitize --sanitize-password='testpassword' --sanitize-email='user+%uid@localhost'"),
      'result_code' => 0,
    ]);

    // Drush sql:query (reset user 0 mail and name).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("sql:query \"UPDATE \\`users_field_data\\` SET mail = '', name = '' WHERE uid = '0';\""),
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Sanitizing database.', $output);
    $this->assertStringContainsString('Sanitized database using drush sql:sanitize.', $output);
    $this->assertStringContainsString('Reset user 0 username and email.', $output);
  }

  public function testPostOperationsSanitizeDbGeneratedPassword(): void {
    $this->mockPostOperationsUntilSanitize();
    $this->envUnset('VORTEX_PROVISION_SANITIZE_DB_PASSWORD');

    // The setUp() mock of random_bytes() makes the generated password known.
    $password = str_repeat('ab', 16);
    $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $password);

    $this->mockPassthru([
      'cmd' => $this->drushCmd("sql:sanitize --sanitize-password='" . $password . "' --sanitize-email='user+%uid@localhost'"),
      'result_code' => 0,
    ]);

    $this->mockPassthru([
      'cmd' => $this->drushCmd("sql:query \"UPDATE \\`users_field_data\\` SET mail = '', name = '' WHERE uid = '0';\""),
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Sanitized database using drush sql:sanitize.', $output);
  }

  public function testPostOperationsSanitizeDbFailureHidesPassword(): void {
    $this->mockPostOperationsUntilSanitize();

    $this->mockPassthru([
      'cmd' => $this->drushCmd("sql:sanitize --sanitize-password='testpassword' --sanitize-email='user+%uid@localhost'"),
      'result_code' => 1,
    ]);

    try {
      $this->runScriptError('src/vortex-provision', 'Drush command failed: sql:sanitize');
    }
    catch (QuitErrorException $e) {
      $this->assertStringNotContainsString('testpassword', $e->getOutput());
      throw $e;
    }
  }

  /**
   * Mock a database provision with post-operations up to the sanitization.
   */
  protected function mockPostOperationsUntilSanitize(): void {
    $this->createDbDumpFile();

    $this->envSetMultiple([
      'VORTEX_PROVISION_OVERRIDE_DB' => '1',
      'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '0',
      'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '0',
      'VORTEX_PROVISION_SANITIZE_DB_PASSWORD' => 'testpassword',
      'VORTEX_PROVISION_SANITIZE_DB_EMAIL' => 'user+%uid@localhost',
    ]);

    $this->mockDrushStartupSequence(TRUE);

    $this->mockPassthruMultiple([
      ['cmd' => $this->importDbFileCmd(self::$tmp . '/db.sql'), 'result_code' => 0],
      ['cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""), 'output' => 'production', 'result_code' => 0],
      ['cmd' => $this->drushCmd('updatedb --no-cache-clear'), 'result_code' => 0],
      ['cmd' => $this->drushCmd('cache:rebuild'), 'result_code' => 0],
      ['cmd' => $this->drushCmd('cache:rebuild'), 'result_code' => 0],
      ['cmd' => $this->drushCmd('pm:install deploy_steps'), 'result_code' => 0],
      ['cmd' => $this->drushCmd('deploy:hook'), 'result_code' => 0],
    ]);
  }

  public function testPostOperationsWithSanitizeDbFull(): void {
    $this->createDbDumpFile();

    $sanitize_file = self::$tmp . '/sanitize-test.sql';
    file_put_contents($sanitize_file, 'DELETE FROM test_table;');

    $this->envSetMultiple([
      'VORTEX_PROVISION_OVERRIDE_DB' => '1',
      'VORTEX_PROVISION_SANITIZE_DB_SKIP' => '0',
      'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '0',
      'VORTEX_PROVISION_SANITIZE_DB_PASSWORD' => 'testpassword',
      'VORTEX_PROVISION_SANITIZE_DB_EMAIL' => 'user+%uid@localhost',
      'VORTEX_PROVISION_SANITIZE_DB_REPLACE_USERNAME_WITH_EMAIL' => '1',
      'VORTEX_PROVISION_SANITIZE_DB_ADDITIONAL_FILE' => $sanitize_file,
      'DRUPAL_ADMIN_EMAIL' => 'admin@test.com',
    ]);

    $this->mockDrushStartupSequence(TRUE);

    // Database import delegated to the import-db-file script.
    $this->mockPassthru([
      'cmd' => $this->importDbFileCmd(self::$tmp . '/db.sql'),
      'result_code' => 0,
    ]);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    // Drush updatedb.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('updatedb --no-cache-clear'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (after database updates).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (post-provision).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush pm:install deploy_steps.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:install deploy_steps'),
      'result_code' => 0,
    ]);

    // Drush deploy:hook.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('deploy:hook'),
      'result_code' => 0,
    ]);

    // Drush sql:sanitize.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("sql:sanitize --sanitize-password='testpassword' --sanitize-email='user+%uid@localhost'"),
      'result_code' => 0,
    ]);

    // Drush sql:query (replace username with email).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("sql:query \"UPDATE \\`users_field_data\\` SET users_field_data.name=users_field_data.mail WHERE uid <> '0';\""),
      'result_code' => 0,
    ]);

    // Drush sql:query (additional sanitize file).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('sql:query --file=' . escapeshellarg($sanitize_file)),
      'result_code' => 0,
    ]);

    // Drush sql:query (reset user 0 mail and name).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("sql:query \"UPDATE \\`users_field_data\\` SET mail = '', name = '' WHERE uid = '0';\""),
      'result_code' => 0,
    ]);

    // Drush sql:query (update user 1 email).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("sql:query \"UPDATE \\`users_field_data\\` SET mail = 'admin@test.com' WHERE uid = '1';\""),
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Updated username with user email.', $output);
    $this->assertStringContainsString('Applied custom sanitization commands from file.', $output);
    $this->assertStringContainsString('Updated user 1 email.', $output);
  }

  public function testPostOperationsWithVerifyConfig(): void {
    $this->createConfigFiles();

    $this->envSetMultiple([
      'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '0',
      'VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_UPDATE' => '1',
    ]);

    // Set TMPDIR and mock uniqid for predictable paths.
    $tmp = self::$tmp;
    $this->envSet('TMPDIR', $tmp);

    $uniqid_counter = 0;
    $uniqid_mock = $this->getFunctionMock('DrevOps\\VortexTooling', 'uniqid');
    $uniqid_mock->expects($this->any())->willReturnCallback(function () use (&$uniqid_counter): string {
      return 'test' . (++$uniqid_counter);
    });

    $config_before = $tmp . '/config_before_test1';
    $config_after = $tmp . '/config_after_test2';

    $this->mockDrushStartupSequenceWithConfig(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    // Drush config-set system.site uuid.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("config-set system.site uuid 'a1b2c3d4-e5f6-7890-abcd-ef1234567890'"),
      'result_code' => 0,
    ]);

    // Drush config:export (before updatedb).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('config:export --destination=' . escapeshellarg($config_before)),
      'result_code' => 0,
    ]);

    // Drush updatedb.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('updatedb --no-cache-clear'),
      'result_code' => 0,
    ]);

    // Drush config:export (after updatedb).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('config:export --destination=' . escapeshellarg($config_after)),
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (after database updates).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush config:import.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('config:import'),
      'result_code' => 0,
    ]);

    // Drush pm:list (no config_split).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:list --status=enabled'),
      'output' => '',
      'result_code' => 0,
    ]);

    // Drush cache:rebuild (post-provision).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('cache:rebuild'),
      'result_code' => 0,
    ]);

    // Drush pm:install deploy_steps.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('pm:install deploy_steps'),
      'result_code' => 0,
    ]);

    // Drush deploy:hook.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('deploy:hook'),
      'result_code' => 0,
    ]);

    $this->mockQuit(0);
    $this->expectException(QuitSuccessException::class);

    $output = $this->runScript('src/vortex-provision');

    $this->assertStringContainsString('Verified that database updates did not change configuration.', $output);
  }

  public function testPostOperationsWithVerifyConfigFails(): void {
    $this->createConfigFiles();

    $this->envSetMultiple([
      'VORTEX_PROVISION_POST_OPERATIONS_SKIP' => '0',
      'VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_UPDATE' => '1',
    ]);

    // Set TMPDIR and mock uniqid for predictable paths.
    $tmp = self::$tmp;
    $this->envSet('TMPDIR', $tmp);

    $uniqid_counter = 0;
    $uniqid_mock = $this->getFunctionMock('DrevOps\\VortexTooling', 'uniqid');
    $uniqid_mock->expects($this->any())->willReturnCallback(function () use (&$uniqid_counter): string {
      return 'test' . (++$uniqid_counter);
    });

    $this->mockDrushStartupSequenceWithConfig(TRUE);

    // Drush php:eval (environment).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print \\Drupal\\Core\\Site\\Settings::get('environment');\""),
      'output' => 'production',
      'result_code' => 0,
    ]);

    // Drush config-set system.site uuid.
    $this->mockPassthru([
      'cmd' => $this->drushCmd("config-set system.site uuid 'a1b2c3d4-e5f6-7890-abcd-ef1234567890'"),
      'result_code' => 0,
    ]);

    $config_before = $tmp . '/config_before_test1';
    $config_after = $tmp . '/config_after_test2';

    // Pre-seed the export directories with differing content: the mocked
    // 'config:export' calls do not write files, and the comparison must
    // report a difference.
    mkdir($config_before, 0755, TRUE);
    mkdir($config_after, 0755, TRUE);
    file_put_contents($config_before . '/system.site.yml', 'name: before');
    file_put_contents($config_after . '/system.site.yml', 'name: after');

    // Drush config:export (before).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('config:export --destination=' . escapeshellarg($config_before)),
      'result_code' => 0,
    ]);

    // Drush updatedb.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('updatedb --no-cache-clear'),
      'result_code' => 0,
    ]);

    // Drush config:export (after).
    $this->mockPassthru([
      'cmd' => $this->drushCmd('config:export --destination=' . escapeshellarg($config_after)),
      'result_code' => 0,
    ]);

    $this->runScriptError('src/vortex-provision', 'Configuration was changed by database updates.');
  }

  public function testDeploymentLogCapturedWhenEnabled(): void {
    $log_dir = self::$tmp . '/logs';

    $this->envSet('VORTEX_PROVISION_SKIP', '1');
    $this->envSet('VORTEX_PROVISION_LOG', '1');
    $this->envSet('VORTEX_NOTIFY_LOG_DIR', $log_dir);
    $this->envUnset('VORTEX_PROVISION_LOG_ACTIVE');

    $this->mockQuit(0);

    $output = '';
    try {
      $this->runScript('src/vortex-provision');
      $this->fail('Expected QuitSuccessException.');
    }
    catch (QuitSuccessException $e) {
      $output = $e->getOutput();
    }

    // The re-run streams the full provision to the console...
    $this->assertStringContainsString('Started site provisioning.', $output);
    $this->assertStringContainsString('Skipped site provisioning as VORTEX_PROVISION_SKIP is set to 1.', $output);
    $this->assertStringContainsString('Finished site provisioning.', $output);

    // ...and captures the same output to the owner-only log file.
    $log_file = $log_dir . '/provision.log';
    $this->assertFileExists($log_file);
    $this->assertSame('600', substr(sprintf('%o', (int) fileperms($log_file)), -3));

    $captured = (string) file_get_contents($log_file);
    $this->assertStringContainsString('Started site provisioning.', $captured);
    $this->assertStringContainsString('Finished site provisioning.', $captured);
  }

  public function testDeploymentLogNotCapturedWhenDisabled(): void {
    $log_dir = self::$tmp . '/logs';

    $this->envSet('VORTEX_PROVISION_SKIP', '1');
    $this->envSet('VORTEX_PROVISION_LOG', '0');
    $this->envSet('VORTEX_NOTIFY_LOG_DIR', $log_dir);
    $this->envUnset('VORTEX_PROVISION_LOG_ACTIVE');

    $this->mockQuit(0);

    try {
      $this->runScript('src/vortex-provision');
      $this->fail('Expected QuitSuccessException.');
    }
    catch (QuitSuccessException) {
      // Without VORTEX_PROVISION_LOG=1 the log file is never written.
      $this->assertFileDoesNotExist($log_dir . '/provision.log');
    }
  }

  public function testDeploymentLogReentryGuardSkipsCapture(): void {
    $log_dir = self::$tmp . '/logs';

    $this->envSet('VORTEX_PROVISION_SKIP', '1');
    $this->envSet('VORTEX_PROVISION_LOG', '1');
    $this->envSet('VORTEX_NOTIFY_LOG_DIR', $log_dir);
    // The guard marks this as the already-re-entered run, so the capture is
    // skipped and provisioning proceeds in this process.
    $this->envSet('VORTEX_PROVISION_LOG_ACTIVE', '1');

    $this->mockQuit(0);

    $output = '';
    try {
      $this->runScript('src/vortex-provision');
      $this->fail('Expected QuitSuccessException.');
    }
    catch (QuitSuccessException $e) {
      $output = $e->getOutput();
    }

    $this->assertStringContainsString('Skipped site provisioning as VORTEX_PROVISION_SKIP is set to 1.', $output);
    $this->assertFileDoesNotExist($log_dir . '/provision.log');
  }

  public function testDeploymentLogCaptureFailureDoesNotFailProvision(): void {
    // A file where the log directory should be makes directory and log file
    // creation fail, but a logging failure must not fail an otherwise
    // successful provision.
    $blocker = self::$tmp . '/blocker';
    touch($blocker);

    $this->envSet('VORTEX_PROVISION_SKIP', '1');
    $this->envSet('VORTEX_PROVISION_LOG', '1');
    $this->envSet('VORTEX_NOTIFY_LOG_DIR', $blocker . '/logs');
    $this->envUnset('VORTEX_PROVISION_LOG_ACTIVE');

    $this->mockQuit(0);

    $output = '';
    try {
      $this->runScript('src/vortex-provision');
      $this->fail('Expected QuitSuccessException.');
    }
    catch (QuitSuccessException $e) {
      $output = $e->getOutput();
    }

    $this->assertStringContainsString('Finished site provisioning.', $output);
    $this->assertFileDoesNotExist($blocker . '/logs/provision.log');
  }

  public function testDeploymentLogSkippedForSymlinkedDir(): void {
    $target = self::$tmp . '/elsewhere';
    mkdir($target);
    $log_dir = self::$tmp . '/logs';
    symlink($target, $log_dir);

    $this->envSet('VORTEX_PROVISION_SKIP', '1');
    $this->envSet('VORTEX_PROVISION_LOG', '1');
    $this->envSet('VORTEX_NOTIFY_LOG_DIR', $log_dir);
    $this->envUnset('VORTEX_PROVISION_LOG_ACTIVE');

    $this->mockQuit(0);

    $output = '';
    try {
      $this->runScript('src/vortex-provision');
      $this->fail('Expected QuitSuccessException.');
    }
    catch (QuitSuccessException $e) {
      $output = $e->getOutput();
    }

    $this->assertStringContainsString('Skipped writing the provision log as ' . $log_dir . ' is not a directory owned by the current user.', $output);
    $this->assertStringContainsString('Finished site provisioning.', $output);
    $this->assertFileDoesNotExist($target . '/provision.log');
  }

  public function testDeploymentLogReplacesPlantedSymlink(): void {
    $log_dir = self::$tmp . '/logs';
    mkdir($log_dir, 0777);
    $victim = self::$tmp . '/victim.txt';
    file_put_contents($victim, 'original');
    symlink($victim, $log_dir . '/provision.log');

    $this->envSet('VORTEX_PROVISION_SKIP', '1');
    $this->envSet('VORTEX_PROVISION_LOG', '1');
    $this->envSet('VORTEX_NOTIFY_LOG_DIR', $log_dir);
    $this->envUnset('VORTEX_PROVISION_LOG_ACTIVE');

    $this->mockQuit(0);

    try {
      $this->runScript('src/vortex-provision');
      $this->fail('Expected QuitSuccessException.');
    }
    catch (QuitSuccessException) {
      // The planted symlink is replaced by an owner-only file.
    }

    $this->assertSame('original', file_get_contents($victim));
    $this->assertFalse(is_link($log_dir . '/provision.log'));
    $this->assertStringContainsString('Finished site provisioning.', (string) file_get_contents($log_dir . '/provision.log'));
    $this->assertSame('700', substr(sprintf('%o', (int) fileperms($log_dir)), -3));
  }

  protected function drushCmd(string $command): string {
    return './vendor/bin/drush -y ' . $command;
  }

  protected function importDbFileCmd(string $dump_file): string {
    return realpath(__DIR__ . '/../../src') . '/vortex-import-db-file ' . escapeshellarg($dump_file);
  }

  protected function createDbDumpFile(): void {
    file_put_contents(self::$tmp . '/db.sql', 'SQL DUMP CONTENT');
  }

  protected function createShieldModule(): void {
    mkdir(self::$tmp . '/web/modules/contrib/shield', 0755, TRUE);
    $this->envSet('WEBROOT', self::$tmp . '/web');
  }

  protected function createConfigFiles(): void {
    $config_dir = self::$tmp . '/config';
    if (!is_dir($config_dir)) {
      mkdir($config_dir, 0755, TRUE);
    }
    file_put_contents($config_dir . '/system.site.yml', "uuid: a1b2c3d4-e5f6-7890-abcd-ef1234567890\nname: Test Site\n");
    file_put_contents($config_dir . '/core.extension.yml', "module:\n  system: 0\n");
  }

  protected function mockDrushStartupSequence(bool $site_installed, bool $has_config = FALSE): void {
    $config_path = $has_config ? self::$tmp . '/config' : self::$tmp;

    // Drush --version.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('--version'),
      'output' => 'Drush Commandline Tool 13.0.0',
      'result_code' => 0,
    ]);

    // Drush status --field=drupal-version.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('status --field=drupal-version 2>/dev/null'),
      'output' => '10.3.0',
      'result_code' => 0,
    ]);

    // Drush status --fields=bootstrap.
    $this->mockPassthru([
      'cmd' => $this->drushCmd('status --fields=bootstrap 2>/dev/null'),
      'output' => $site_installed ? 'Successful' : '',
      'result_code' => 0,
    ]);

    // Drush php:eval (config_sync_directory).
    $this->mockPassthru([
      'cmd' => $this->drushCmd("php:eval \"print realpath(\\Drupal\\Core\\Site\\Settings::get('config_sync_directory'));\""),
      'output' => $config_path,
      'result_code' => 0,
    ]);
  }

  protected function mockDrushStartupSequenceWithConfig(bool $site_installed): void {
    $this->createConfigFiles();
    $this->mockDrushStartupSequence($site_installed, TRUE);
  }

}
