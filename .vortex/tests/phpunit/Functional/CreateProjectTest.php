<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that 'composer create-project' turns the template into a project.
 */
class CreateProjectTest extends FunctionalTestCase {

  #[Group('p2')]
  #[DataProvider('dataProviderCreateProject')]
  public function testCreateProject(string $options, bool $has_dependencies): void {
    $this->installCustomizerDependencies();

    $this->logSubstep('Create a project from the exported codebase');
    // Symlinks are off because the customizer changes the files of the project.
    $repository = (string) json_encode(['type' => 'path', 'url' => static::$repo, 'options' => ['symlink' => FALSE]], JSON_UNESCAPED_SLASHES);
    // A 'platform.php' in the global Composer configuration can be lower than
    // the version that the template requires.
    $this->cmd(
      sprintf('composer create-project drevops/vortex:@dev %s --repository=%s --ignore-platform-req=php --no-interaction --no-progress %s', escapeshellarg(static::$sut), escapeshellarg($repository), $options),
      ['* [ OK ] customize', '* [ OK ] create-repository', ($has_dependencies ? '*' : '!') . ' [ OK ] update-dependencies'],
      env: [
        'SHELL_VERBOSITY' => FALSE,
        'VORTEX_CUSTOMIZER_PATH' => static::$root . '/' . static::CUSTOMIZER_BIN,
      ],
      tio: 1800,
      ito: 900,
    );
    // Composer replaces the directory, so the current one no longer exists.
    chdir(static::$sut);

    $this->logSubstep('Assert that the project is customized');
    $this->gitAssertIsRepository(static::$sut);
    $this->assertDirectoryDoesNotExist('.vortex');
    $this->assertFileDoesNotExist('README.dist.md');
    $this->assertSame([], glob('.github/workflows/vortex-*.yml'));
    $this->assertFileContainsString('.env', 'VORTEX_PROJECT=star_wars');
    $this->assertFileContainsString('README.md', 'badge/Vortex-');
    $this->assertDirectoryExists('web/themes/custom/star_wars');

    $composer_json = json_decode((string) file_get_contents('composer.json'), TRUE);
    $this->assertIsArray($composer_json);
    $this->assertSame('star_wars_org/star_wars', $composer_json['name']);
    $this->assertArrayNotHasKey('scripts', $composer_json);
    $this->assertStringNotContainsString('.vortex', (string) json_encode($composer_json['repositories'], JSON_UNESCAPED_SLASHES));

    $this->logSubstep('Assert that the CLI does not depend on the template files');
    $this->assertFalse(is_link('vendor/drevops/vortex-tooling'));
    $this->cmd('./vendor/bin/vortex list', '* show variables', env: ['SHELL_VERBOSITY' => FALSE]);

    $this->logSubstep('Assert that the packages match the answers');
    $this->assertSame($has_dependencies, is_dir('web/core'));
    $this->assertSame($has_dependencies, is_file('composer.lock'));

    if ($has_dependencies) {
      $this->cmd('composer validate --no-check-publish', '* is valid', env: ['SHELL_VERBOSITY' => FALSE]);
      $this->cmd('composer install --dry-run --no-interaction', '* Nothing to install, update or remove', env: ['SHELL_VERBOSITY' => FALSE]);
    }
    else {
      $this->cmd('composer update --no-install --no-interaction --no-progress', txt: 'Dependencies of the project resolve', tio: 600, ito: 600);
    }
  }

  public static function dataProviderCreateProject(): \Iterator {
    yield 'with dependencies' => ['', TRUE];
    yield 'without dependencies' => ['--no-install', FALSE];
  }

}
