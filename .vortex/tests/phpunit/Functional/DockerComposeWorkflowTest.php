<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Functional;

use AlexSkrypnyk\File\File;
use DrevOps\Vortex\Tests\Traits\Subtests\SubtestDockerComposeTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests Docker Compose workflows.
 */
class DockerComposeWorkflowTest extends FunctionalTestCase {

  use SubtestDockerComposeTrait;

  protected function setUp(): void {
    parent::setUp();

    static::$sutEnv = [];
    static::$sutPrompts = [];

    // Docker Compose tests replicate read-only environments.
    $this->forceVolumesUnmounted();

    $this->dockerCleanup();
  }

  #[Group('p1')]
  public function testDockerComposeWorkflowFull(): void {
    $this->prepareSut();

    $this->logSubstep('Building stack with Docker Compose');
    $this->subtestDockerComposeBuild();

    $this->subtestDockerComposeDotEnv();

    $this->subtestDockerComposeTimezone();

    $this->subtestDockerComposeDrushPhpIni();

    $this->subtestDockerComposeDatabaseConfig();

    $this->subtestDockerComposePhpConfig();

    $this->subtestSolr();

    $this->logSubstep('Installing development dependencies');
    $this->cmd('docker compose exec -T cli composer install --prefer-dist', txt: 'Install development dependencies with Composer', tio: 10 * 60);
    $this->cmd('docker compose exec -T cli bash -cl "npm ci"', txt: 'Install development dependencies with npm', tio: 10 * 60);

    $this->logSubstep('Running the Vortex application next to the scripts');
    $this->cmd('docker compose exec -T cli vendor/bin/vortex list', '* show variables', txt: 'List the application commands');
    $this->cmd('docker compose exec -T cli vendor/bin/vortex show variables', '* VORTEX_PROVISION_TYPE', txt: 'Show variables with the application');
    $this->cmd('docker compose exec -T cli vendor/bin/vortex-show-variables', '* VORTEX_PROVISION_TYPE=database', txt: 'Show variables with the script');

    $this->logSubstep('Linting backend code');
    $this->cmd('docker compose exec -T cli vendor/bin/phpcs', txt: 'Lint code with PHPCS', tio: 10 * 60);
    $this->cmd('docker compose exec -T cli vendor/bin/phpstan', txt: 'Lint code with PHPStan', tio: 10 * 60);
    $this->cmd('docker compose exec -T cli vendor/bin/rector', txt: 'Lint code with Rector', tio: 10 * 60);

    $this->logSubstep('Linting front-end code');
    $this->cmd('docker compose exec -T cli vendor/bin/twig-cs-fixer lint', txt: 'Lint code with TwigCS', tio: 10 * 60);
    $this->cmd('docker compose exec -T cli npm run lint', txt: 'Lint code with module linters', tio: 10 * 60);
    $this->cmd('docker compose exec -T cli bash -cl "npm run --prefix=\${WEBROOT}/themes/custom/\${DRUPAL_THEME} lint"', txt: 'Lint code with theme linters', tio: 10 * 60);

    $this->pullDatabase(TRUE);

    $this->logSubstep('Provisioning with direct script execution');
    $this->cmd('docker compose exec -T cli ./vendor/bin/vortex provision --yes', txt: 'Provision the site in the container', tio: 10 * 60);

    $this->subtestDockerComposeVortexDrush();

    $this->logSubstep('Run tests');
    $this->cmd('docker compose exec -T cli vendor/bin/phpunit', txt: 'Run PHPUnit tests');
    $this->cmd('docker compose exec -T cli vendor/bin/behat', txt: 'Run Behat tests');
  }

  #[Group('p5')]
  public function testDockerComposeWorkflowNoTheme(): void {
    static::$sutPrompts = ['theme' => 'olivero'];
    $this->prepareSut();

    $this->logSubstep('Building stack with Docker Compose');
    $this->subtestDockerComposeBuild(build_theme: FALSE);

    $this->logSubstep('Installing development dependencies');
    $this->cmd('docker compose exec -T cli composer install --prefer-dist', txt: 'Install development dependencies with Composer', tio: 10 * 60);
    $this->cmd('docker compose exec -T cli bash -cl "npm ci"', txt: 'Install development dependencies with npm', tio: 10 * 60);

    $this->logSubstep('Linting backend code');
    $this->cmd('docker compose exec -T cli vendor/bin/phpcs', txt: 'Lint code with PHPCS', tio: 10 * 60);
    $this->cmd('docker compose exec -T cli vendor/bin/phpstan', txt: 'Lint code with PHPStan', tio: 10 * 60);
    $this->cmd('docker compose exec -T cli vendor/bin/rector', txt: 'Lint code with Rector', tio: 10 * 60);

    $this->logSubstep('Linting front-end code');
    $this->cmd('docker compose exec -T cli vendor/bin/twig-cs-fixer lint', txt: 'Lint code with TwigCS', tio: 10 * 60);
    $this->cmd('docker compose exec -T cli npm run lint', txt: 'Lint code with module linters', tio: 10 * 60);

    $this->pullDatabase(TRUE);

    $this->logSubstep('Provisioning with direct script execution');
    $this->cmd('docker compose exec -T cli ./vendor/bin/vortex provision --yes', txt: 'Provision the site in the container', tio: 10 * 60);

    $this->logSubstep('Run tests');
    $this->cmd('docker compose exec -T cli vendor/bin/phpunit', txt: 'Run PHPUnit tests');
    $this->cmd('docker compose exec -T cli vendor/bin/behat', txt: 'Run Behat tests');
  }

  #[Group('p1')]
  public function testDockerComposeWorkflowNoFe(): void {
    $this->prepareSut();

    $this->logSubstep('Building stack with Docker Compose');
    $this->subtestDockerComposeBuild(env: ['VORTEX_FRONTEND_BUILD_SKIP' => '1'], build_theme: FALSE);
  }

  /**
   * Test Package token handling during build.
   *
   * Set TEST_VORTEX_COMPOSER_PACKAGE_TOKEN to a GitHub token with access to
   * the private package to also test the build with and without the token.
   * Without it, the private package is not added and only the 'auth.json'
   * exclusion from the image is tested.
   */
  #[Group('p2')]
  public function testDockerComposePackageToken(): void {
    $this->prepareSut();

    $vortex_composer_package_token = (string) getenv('TEST_VORTEX_COMPOSER_PACKAGE_TOKEN');

    if ($vortex_composer_package_token !== '') {
      $this->logSubstep('Adding private package to composer.json');
      File::remove('composer.lock');
      $this->cmd('composer config repositories.test-private-package vcs git@github.com:drevops/test-private-package.git');
      $this->cmd('composer require --no-update drevops/test-private-package:^1');
      $this->assertFileContainsString('composer.json', 'drevops/test-private-package', 'composer.json should contain private package');
      File::remove('composer.lock');
    }

    $this->logSubstep('Adding a decoy auth.json to the build context');
    // The bogus token leaves both build outcomes unchanged, so the assertion
    // below tests only whether the file reaches the image.
    File::dump('auth.json', json_encode(['github-oauth' => ['github.com' => 'decoy-token']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

    if ($vortex_composer_package_token === '') {
      $this->logNote('TEST_VORTEX_COMPOSER_PACKAGE_TOKEN is not set - skipping the private package build tests.');
      $this->logSubstep('Building without the private package - should succeed');
      $this->cmd('docker compose build cli --no-cache', txt: 'Build stack images without the private package should succeed', env: ['VORTEX_COMPOSER_PACKAGE_TOKEN' => FALSE], tio: 15 * 60);
    }
    else {
      $this->logSubstep('Building without VORTEX_COMPOSER_PACKAGE_TOKEN - should fail');
      $this->cmdFail('docker compose build cli --no-cache', out: '* did not complete successfully', txt: 'Build stack images without token should fail', env: ['VORTEX_COMPOSER_PACKAGE_TOKEN' => FALSE], tio: 15 * 60);

      $this->logSubstep('Building with VORTEX_COMPOSER_PACKAGE_TOKEN - should succeed');
      $this->cmd('docker compose build cli --no-cache', txt: 'Build stack images with token should succeed', env: ['VORTEX_COMPOSER_PACKAGE_TOKEN' => $vortex_composer_package_token], tio: 15 * 60);
    }

    $this->logSubstep('Asserting that auth.json is absent from the built image');
    $this->assertFileExists('auth.json', 'auth.json should still exist in the build context');
    $this->cmd('docker compose run --rm --no-deps -T --entrypoint bash cli -c "test ! -f /app/auth.json"', txt: 'Built image should not contain auth.json');
  }

}
