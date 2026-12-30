<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Functional;

use AlexSkrypnyk\File\File;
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

    $this->logSubstep('Create a project from an archive of the current commit');
    $this->cmd(
      sprintf('composer create-project drevops/vortex:2.x-dev %s --repository=%s --no-cache --no-interaction --no-progress %s', escapeshellarg(static::$sut), escapeshellarg($this->createTemplateRepository()), $options),
      ['* [ OK ] customize', '* [ OK ] create-repository', ($has_dependencies ? '*' : '!') . ' [ OK ] update-dependencies'],
      env: [
        'SHELL_VERBOSITY' => FALSE,
        'VORTEX_CUSTOMIZER_PATH' => static::$root . '/' . static::CUSTOMIZER_BIN,
      ],
      tio: 1800,
      ito: 900,
    );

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

  /**
   * Create a Composer repository with an archive of the current commit.
   *
   * @return string
   *   The path of the repository file, which is the shipped one with the
   *   address of the archive replaced.
   */
  protected function createTemplateRepository(): string {
    $archive = static::$tmp . '/template.zip';
    // GitHub puts the files of an archive into a directory as well.
    $this->cmd(sprintf('git -C %s archive --format=zip --prefix=vortex-2.x/ --output=%s HEAD', escapeshellarg(static::$root), escapeshellarg($archive)));

    $repository = json_decode((string) file_get_contents(static::$root . '/.vortex/packages.json'), TRUE);
    $this->assertIsArray($repository);
    $this->assertSame('https://github.com/drevops/vortex/archive/refs/heads/2.x.zip', $repository['packages']['drevops/vortex']['2.x-dev']['dist']['url']);
    $repository['packages']['drevops/vortex']['2.x-dev']['dist']['url'] = $archive;

    $path = static::$tmp . '/repository/packages.json';
    File::dump($path, (string) json_encode($repository, JSON_UNESCAPED_SLASHES));

    return 'file://' . $path;
  }

}
