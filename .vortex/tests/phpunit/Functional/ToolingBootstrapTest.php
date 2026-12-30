<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Functional;

use AlexSkrypnyk\File\File;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that 'scripts/vortex-tooling.sh' installs a working CLI.
 */
class ToolingBootstrapTest extends FunctionalTestCase {

  /**
   * Directory to return to after the test.
   */
  protected string $originalDir = '';

  protected function setUp(): void {
    // Only locations are required: the test runs the script and Composer in a
    // temporary directory. No SUT or Docker stack is involved, so the heavy
    // parent setUp is intentionally not called.
    $this->originalDir = File::cwd();
    self::locationsInit($this->originalDir . '/../..');
    $this->prepareProject();
  }

  protected function tearDown(): void {
    chdir($this->originalDir);

    if ($this->tearDownShouldCleanup()) {
      static::locationsTearDown();
    }
  }

  #[Group('p1')]
  public function testFreshClone(): void {
    $this->logSubstep('Install the CLI without a "vendor" directory');
    $this->cmd('./scripts/vortex-tooling.sh', '* Finished Vortex tooling installation', tio: 300, ito: 300);
    $this->assertCliWorks();
    $this->assertDirectoryExists('vendor/symfony/console');
    $this->assertFileDoesNotExist('vendor/composer/installed.json', 'Composer treats the copied packages as not installed.');
    $this->assertDirectoryDoesNotExist('vendor-temp');
    $this->assertFileDoesNotExist('composer.lock');

    $this->logSubstep('Run the script a second time');
    $this->cmd('./scripts/vortex-tooling.sh', '! Started Vortex tooling installation');
    $this->assertCliWorks();

    $this->logSubstep('Repair an installation without the autoloader');
    File::remove('vendor/autoload.php');
    $this->cmd('./scripts/vortex-tooling.sh', '* Finished Vortex tooling installation', tio: 300, ito: 300);
    $this->assertCliWorks();

    $this->logSubstep('Replace the installation with the one from Composer');
    File::dump('vendor/symfony/console/bootstrap_marker.txt');
    $this->cmd('composer install --no-interaction --no-progress', tio: 300, ito: 300);
    $this->assertFileExists('vendor/composer/installed.json');
    $this->assertFileDoesNotExist('vendor/symfony/console/bootstrap_marker.txt', 'Composer replaced the copied library.');
    $this->assertCliWorks();
    $this->cmd('./scripts/vortex-tooling.sh', '! Started Vortex tooling installation');
  }

  #[Group('p1')]
  public function testLockedLibraryVersions(): void {
    // The oldest version allowed by the tooling, so that an unpinned
    // resolution cannot select it.
    $this->cmd('composer require --no-install --no-interaction --no-blocking symfony/console:7.4.0', tio: 300, ito: 300);

    $this->cmd('./scripts/vortex-tooling.sh', '* Finished Vortex tooling installation', tio: 300, ito: 300);
    $this->assertCliWorks();

    $installed = require File::cwd() . '/vendor/composer/installed.php';
    $lock = json_decode((string) file_get_contents('composer.lock'), TRUE);
    if (!is_array($installed) || !is_array($installed['versions']) || !is_array($lock) || !is_array($lock['packages'])) {
      throw new \RuntimeException('Unable to read the installed or the locked packages.');
    }

    $locked = array_column($lock['packages'], 'version', 'name');
    $this->assertSame('v7.4.0', $locked['symfony/console']);

    foreach ($installed['versions'] as $name => $package) {
      // The root package and the replaced packages have no locked version.
      if (is_array($package) && isset($package['pretty_version'], $locked[$name])) {
        $this->assertSame($locked[$name], $package['pretty_version'], sprintf('Package "%s" is installed at the locked version.', $name));
      }
    }
  }

  #[Group('p1')]
  public function testUnlockedVersionsFollowDependencyPolicy(): void {
    $composer = json_decode((string) file_get_contents('composer.json'), TRUE);
    if (!is_array($composer)) {
      throw new \RuntimeException('Unable to read the project composer.json.');
    }

    // A cooldown longer than the age of any library withholds all of them.
    $composer['config'] = ['policy' => ['cooldown' => ['period' => '36500 days']]];
    File::dump('composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

    $this->cmdFail('./scripts/vortex-tooling.sh', '* cooldown', env: ['SHELL_VERBOSITY' => FALSE], tio: 300, ito: 300);
    $this->assertDirectoryDoesNotExist('vendor/symfony');
    $this->assertDirectoryDoesNotExist('vendor-temp');
  }

  #[Group('p1')]
  public function testVendorManagedByComposer(): void {
    File::dump('vendor/composer/installed.json', '{"packages": []}');
    File::dump('vendor/autoload.php', "<?php // Project autoloader.\n");

    $this->cmd('./scripts/vortex-tooling.sh', ["* Run 'composer install' to install it.", '! Started Vortex tooling installation']);

    $this->assertDirectoryDoesNotExist('vendor/drevops');
    $this->assertFileDoesNotExist('vendor/bin/vortex', 'The project autoloader does not include the application.');
    $this->assertStringEqualsFile('vendor/autoload.php', "<?php // Project autoloader.\n");
    $this->assertStringEqualsFile('vendor/composer/installed.json', '{"packages": []}');
    $this->assertDirectoryDoesNotExist('vendor/symfony');
  }

  /**
   * Assert that the CLI starts and lists its commands.
   */
  protected function assertCliWorks(): void {
    $this->cmd('vendor/bin/vortex list', '* show variables', env: ['SHELL_VERBOSITY' => FALSE]);
  }

  /**
   * Create a project with the script and the in-tree tooling, and enter it.
   */
  protected function prepareProject(): void {
    $root = static::locationsRoot();
    $project = static::$tmp . '/project';

    File::copy($root . '/scripts/vortex-tooling.sh', $project . '/scripts/vortex-tooling.sh');
    chmod($project . '/scripts/vortex-tooling.sh', 0755);
    File::copy($root . '/.vortex/tooling/src', $project . '/.vortex/tooling/src');
    File::copy($root . '/.vortex/tooling/composer.json', $project . '/.vortex/tooling/composer.json');

    File::dump($project . '/composer.json', json_encode([
      'name' => 'vortex-test/project',
      'require' => ['drevops/vortex-tooling' => '^2.0@alpha'],
      'repositories' => [
        [
          'type' => 'path',
          'url' => '.vortex/tooling',
          'options' => ['versions' => ['drevops/vortex-tooling' => '2.0.0-alpha1']],
        ],
      ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

    chdir($project);
  }

}
