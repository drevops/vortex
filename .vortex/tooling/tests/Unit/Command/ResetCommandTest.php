<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\ResetCommand;
use DrevOps\VortexTooling\Directory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the 'reset' command.
 *
 * It removes real files, and Git is replaced.
 */
#[CoversClass(ResetCommand::class)]
#[CoversClass(Directory::class)]
#[Group('cli')]
class ResetCommandTest extends CommandTestCase {

  const LIST_IGNORED = 'git ls-files --others -i --exclude-from=.gitignore -z -- . :(exclude)vendor';

  const CLEAN = 'git clean -f -d --exclude=/vendor';

  protected function setUp(): void {
    parent::setUp();

    self::envUnset('WEBROOT');
    symlink('/bin/rm', self::$tmp . '/bin/rm');
    mkdir('project');
    chdir('project');
  }

  #[DataProvider('dataProviderReset')]
  public function testReset(array $input, array $env, array $responses, array $files, array $removed, array $kept, array $calls, array $expected, int $exit_code = 0): void {
    self::envSetMultiple($env);
    $this->createPrograms(['git'], $responses);
    $this->createFiles(array_values($files));

    $tester = $this->runCommand(['command' => 'reset'] + $input);

    $output = $tester->getDisplay() . $tester->getErrorOutput();
    $this->assertSame($exit_code, $tester->getStatusCode(), $output);
    $this->assertStringContainsOrNot($output, $expected);
    $this->assertSame($calls, $this->getCalls());

    foreach ($removed as $path) {
      $this->assertFalse(file_exists($path) || is_link($path), $path . ' is removed.');
    }

    foreach ($kept as $path) {
      $this->assertFileExists($path);
    }
  }

  public static function dataProviderReset(): array {
    $files = [
      'vendor/composer.json',
      'web/core/lib/core.txt',
      'web/modules/contrib/mod/mod.info.yml',
      'web/modules/custom/keep/keep.info.yml',
      'web/themes/custom/t1/build/script.js',
      'web/themes/custom/t1/scss/_components.scss',
      'sub/node_modules/pkg/index.js',
    ];
    $dependencies = ['vendor', 'web/core', 'web/modules/contrib', 'web/themes/custom/t1/build', 'sub/node_modules'];
    $sources = ['web/modules/custom/keep/keep.info.yml', 'web/themes/custom/t1/scss/_components.scss', 'sub'];
    $soft = ['* [ OK ] remove-vendor', '! remove-ignored-files', '! reset-files', '! remove-untracked-files', '! remove-empty-directories'];

    return [
      'soft' => [[], [], [], $files, $dependencies, $sources, [], $soft],
      'word without the dashes is ignored' => [['ignored' => ['hard']], [], [], $files, $dependencies, $sources, [], $soft],
      'custom web root' => [
        [],
        ['WEBROOT' => 'docroot'],
        [],
        ['docroot/core/lib/core.txt', 'docroot/themes/custom/t1/build/script.js', 'web/core/keep.txt'],
        ['docroot/core', 'docroot/themes/custom/t1/build'],
        ['web/core/keep.txt'],
        [],
        $soft,
      ],
      'empty web root' => [
        [],
        ['WEBROOT' => ''],
        [],
        ['core/keep.txt', 'vendor/keep.txt'],
        [],
        ['core/keep.txt', 'vendor/keep.txt'],
        [],
        ['* [FAIL] WEBROOT must be the name of a directory, but it is empty.'],
        1,
      ],
      'dry run' => [
        ['--hard' => TRUE, '--dry-run' => TRUE],
        [],
        [],
        $files,
        [],
        $files,
        [],
        ['* Dry run: nothing was changed. The approval level is "confirm".'],
      ],
      // Directories that become empty are removed, except those of Git.
      'hard' => [
        ['--hard' => TRUE],
        [],
        [self::LIST_IGNORED => ["ignored.txt\0sub/ignored.txt\0"]],
        ['vendor/composer.json', 'web/themes/custom/t1/build/script.js', 'sub/node_modules/pkg/index.js', 'sub/ignored.txt', 'ignored.txt', 'keep/keep.txt', 'empty/dir/', '.git/refs/'],
        ['vendor', 'ignored.txt', 'empty', 'sub', 'web'],
        ['.git/refs', 'keep/keep.txt'],
        [self::LIST_IGNORED, 'git reset --hard', self::CLEAN],
        ['* [ OK ] remove-ignored-files', '* [ OK ] reset-files', '* [ OK ] remove-untracked-files', '* [ OK ] remove-empty-directories', '* [ OK ] remove-vendor'],
      ],
      'hard with a variable' => [
        [],
        ['VORTEX_RESET_HARD' => '1'],
        [],
        [],
        [],
        [],
        [self::LIST_IGNORED, 'git reset --hard', self::CLEAN],
        ['* [ OK ] reset-files'],
      ],
      'files cannot be reset' => [
        ['--hard' => TRUE],
        [],
        ['git reset --hard' => ['', 1]],
        [],
        [],
        [],
        [self::LIST_IGNORED, 'git reset --hard'],
        ['* Failed to reset repository files.', '! [ OK ] remove-vendor'],
        1,
      ],
      'untracked files cannot be removed' => [
        ['--hard' => TRUE],
        [],
        [self::CLEAN => ['', 1]],
        [],
        [],
        [],
        [self::LIST_IGNORED, 'git reset --hard', self::CLEAN],
        ['* Failed to remove untracked files.', '! [ OK ] remove-vendor'],
        1,
      ],
    ];
  }

  public function testHardWithoutGit(): void {
    $this->createFiles(['vendor/keep.txt']);

    $tester = $this->runCommand(['command' => 'reset', '--hard' => TRUE]);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString("[FAIL] Command 'git' is not available.", $tester->getErrorOutput());
    $this->assertFileExists('vendor/keep.txt');
  }

  public function testVendorCannotBeRemoved(): void {
    unlink(self::$tmp . '/bin/rm');
    $this->createPrograms(['rm'], ['rm -rf ./vendor' => ['', 1]]);

    $tester = $this->runCommand(['command' => 'reset']);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('Failed to remove the vendor directory.', $tester->getDisplay() . $tester->getErrorOutput());
  }

  public function testLinksAreNotFollowed(): void {
    $this->createPrograms(['git'], [self::LIST_IGNORED => ["ignored-link\0"]]);
    $this->createFiles(['../outside/node_modules/keep.txt', '../outside/empty/', 'web/core/', 'keep.txt']);
    symlink('../outside', 'link');
    symlink('../outside/node_modules', 'node_modules');
    symlink('../../../outside', 'web/core/outside');
    symlink('../outside', 'ignored-link');

    $tester = $this->runCommand(['command' => 'reset', '--hard' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertFileExists('../outside/node_modules/keep.txt');
    $this->assertDirectoryExists('../outside/empty');
    $this->assertFalse(is_link('ignored-link'));
  }

  /**
   * Creates files.
   *
   * @param list<string> $paths
   *   The paths. One that ends with a slash is an empty directory.
   */
  protected function createFiles(array $paths): void {
    foreach ($paths as $path) {
      $dir = str_ends_with($path, '/') ? $path : dirname($path);

      if (!is_dir($dir)) {
        mkdir($dir, 0755, TRUE);
      }

      if (!str_ends_with($path, '/')) {
        file_put_contents($path, 'x');
      }
    }
  }

}
