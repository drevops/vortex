<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Files;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\Files\FilesWriter;
use DrevOps\VortexTooling\Files\FileTree;
use DrevOps\VortexTooling\Files\TarReader;
use DrevOps\VortexTooling\Files\TarWriter;
use DrevOps\VortexTooling\GzipEncoder;
use DrevOps\VortexTooling\Tests\Traits\ArchiveTrait;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use DrevOps\VortexTooling\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests finding, archiving and writing the files of a site.
 */
#[CoversClass(FilesLayout::class)]
#[CoversClass(FilesWriter::class)]
#[CoversClass(FileTree::class)]
#[CoversClass(GzipEncoder::class)]
#[CoversClass(TarWriter::class)]
#[Group('cli')]
class FilesTest extends UnitTestCase {

  use ArchiveTrait;

  /**
   * Working directory to return to after a test.
   */
  protected string $originalDir;

  protected function setUp(): void {
    parent::setUp();

    Environment::reset();

    self::envUnsetPrefix('VORTEX_');
    self::envUnsetPrefix('LAGOON_');
    self::envUnsetPrefix('AH_');
    self::envUnset('WEBROOT');
    self::envUnset('DRUPAL_PRIVATE_FILES');
    $this->originalDir = (string) getcwd();
    chdir(self::$tmp);
  }

  protected function tearDown(): void {
    chdir($this->originalDir);
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderLayout')]
  public function testLayout(array $variables, string $expected_public, string $expected_private): void {
    self::envSetMultiple($variables);

    $layout = FilesLayout::create(Variables::load((string) getcwd()));
    $root = realpath(self::$tmp);

    $this->assertSame($root . $expected_public, $layout->publicDir);
    $this->assertSame(str_starts_with($expected_private, '/srv') ? $expected_private : $root . $expected_private, $layout->privateDir);
  }

  public static function dataProviderLayout(): array {
    return [
      'defaults' => [[], '/web/sites/default/files', '/web/sites/default/files/private'],
      'other web root' => [['WEBROOT' => 'docroot'], '/docroot/sites/default/files', '/docroot/sites/default/files/private'],
      'other directory' => [['VORTEX_FILES_DIR' => './files/'], '/files', '/files/private'],
      'private files from the web root' => [['DRUPAL_PRIVATE_FILES' => '../private'], '/web/sites/default/files', '/private'],
      'absolute private files' => [['DRUPAL_PRIVATE_FILES' => '/srv-that-does-not-exist/private'], '/web/sites/default/files', '/srv-that-does-not-exist/private'],
    ];
  }

  #[DataProvider('dataProviderExcluded')]
  public function testExcluded(string $path, bool $expected): void {
    $this->assertSame($expected, (new FilesLayout('files', NULL, ['css', '/js/', 'private/tmp', '*.log', 'a.b']))->isExcluded($path));
  }

  public static function dataProviderExcluded(): array {
    return [
      'directory' => ['css', TRUE],
      'file in it' => ['css/a/b.css', TRUE],
      'slashes around' => ['js/a.js', TRUE],
      'other name' => ['css2/a.css', FALSE],
      'same name in another directory' => ['media/css/a.css', FALSE],
      'private' => ['private/tmp/a', TRUE],
      'pattern' => ['debug.log', TRUE],
      'pattern does not cross a slash' => ['logs/debug.log', FALSE],
      'point is not a pattern' => ['aXb', FALSE],
      'line break at the end' => ["css\n", FALSE],
      'copies' => ['private/copies/db.sql', TRUE],
      'copies in other case' => ['private/COPIES/db.sql', TRUE],
      'files2 is not excluded by its name' => ['private/files2/a', FALSE],
    ];
  }

  public function testTree(): void {
    $this->createFiles('files', ['a.txt' => 'A', 'css/a.css' => 'css', 'private/secret.txt' => 'S', 'private/copies/db.sql' => 'copy', 'private/backups/db.sql' => 'copy']);
    symlink('a.txt', 'files/link');
    $tree = new FileTree(new FilesLayout('files', NULL, ['css'], ['files/private/backups', 'files/missing']));

    $this->assertSame(['a.txt' => 'A', 'private/secret.txt' => 'S'], self::readSource($tree));
    $this->assertSame(1, $tree->countLinks());
    $this->assertFalse($tree->isEmpty());
    $this->assertTrue((new FileTree(new FilesLayout('missing')))->isEmpty());
  }

  public function testTreeWithPrivateFilesInAnotherPlace(): void {
    $this->createFiles('files', ['a.txt' => 'A', 'private/old.txt' => 'old', 'secret/b.txt' => 'B']);

    $this->assertSame(['a.txt' => 'A', 'private/b.txt' => 'B'], self::readSource(new FileTree(new FilesLayout('files', 'files/secret'))));
  }

  public function testFiles2OnHosting(): void {
    self::envSetMultiple(['LAGOON_KUBERNETES' => 'cluster', 'LAGOON_ENVIRONMENT_TYPE' => 'production', 'LAGOON_GIT_BRANCH' => 'main', 'VORTEX_DB_DIR' => './.data', 'VORTEX_FILES_DIR' => 'files']);
    $this->createFiles('files', ['a.txt' => 'A', 'private/files2/b.txt' => 'B']);

    $this->assertSame(['a.txt' => 'A'], self::readSource(new FileTree(FilesLayout::create(Variables::load((string) getcwd())))));
  }

  public function testUnreadableDirectory(): void {
    $this->createFiles('files', ['a/b.txt' => 'B']);
    chmod('files/a', 0000);

    try {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessage('Unable to read the directory');
      self::readSource(new FileTree(new FilesLayout('files')));
    }
    finally {
      chmod('files/a', 0755);
    }
  }

  public function testArchive(): void {
    $files = ['a.txt' => str_repeat('A', 70000), 'b/block' => str_repeat('b', 512), 'empty' => '', str_repeat('long/', 30) . 'ä.txt' => 'L'];
    $this->createFiles('files', $files);
    touch('files/a.txt', 1000000000);
    $this->writeArchive('files');

    $source = new TarReader('archive');
    $this->assertEquals($files, self::readSource($source));

    (new FilesWriter(new FilesLayout('copy')))->write($source);
    $this->assertSame(1000000000, filemtime('copy/a.txt'));
  }

  public function testArchiveOfUnreadableFile(): void {
    $this->createFiles('files', ['a.txt' => 'A']);
    chmod('files/a.txt', 0000);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to read a.txt.');
    $this->writeArchive('files');
  }

  public function testArchiveOfRemovedFile(): void {
    $data = '';
    (new TarWriter(static function (string $part) use (&$data): void {
      $data .= $part;
    }))->addFile('a.txt', 'missing');

    $this->assertSame('', $data);
  }

  public function testArchiveOfFileThatGetsShorter(): void {
    $this->createFiles('files', ['a.txt' => str_repeat('A', 200000)]);
    $writer = new TarWriter(static fn(): bool => file_put_contents('files/a.txt', 'A') === 1);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('a.txt changed while it was read. Run the command again.');
    $writer->addFile('a.txt', 'files/a.txt');
  }

  public function testWrite(): void {
    $this->createFiles('files', ['same.txt' => 'same', 'other.txt' => 'old', 'only-here.txt' => 'mine', 'css/a.css' => 'mine', 'private/copies/db.sql' => 'mine', 'private/backups/db.sql' => 'mine']);
    chmod('files/other.txt', 0444);
    symlink('only-here.txt', 'files/link.txt');
    file_put_contents('archive', self::createTar([
      'same.txt' => 'same',
      'other.txt' => 'new',
      'new/a.txt' => 'A',
      'link.txt' => 'L',
      'css/a.css' => 'theirs',
      'private/a.txt' => 'P',
      'private/copies/db.sql' => 'theirs',
      'private/backups/db.sql' => 'theirs',
      'private/backups' => 'theirs',
    ]));
    $writer = new FilesWriter(new FilesLayout('files', NULL, ['css'], ['files/private/backups']));
    $source = new TarReader('archive');

    $writer->check($source);
    $this->assertStringEqualsFile('files/other.txt', 'old', 'A check changes nothing.');

    $writer->write($source);
    $this->assertSame([3, 1, 1], [$writer->added, $writer->replaced, $writer->unchanged]);
    $this->assertSame(0444, fileperms('files/other.txt') & 0777);
    $this->assertFalse(is_link('files/link.txt'));

    foreach (['same.txt' => 'same', 'other.txt' => 'new', 'only-here.txt' => 'mine', 'new/a.txt' => 'A', 'link.txt' => 'L', 'css/a.css' => 'mine', 'private/a.txt' => 'P', 'private/copies/db.sql' => 'mine', 'private/backups/db.sql' => 'mine'] as $path => $content) {
      $this->assertStringEqualsFile('files/' . $path, $content);
    }

    $this->assertSame([], glob('files/.vortex-*'));
  }

  #[DataProvider('dataProviderExecutable')]
  public function testExecutable(string $path, bool $expected): void {
    file_put_contents('archive', self::createTar([$path => 'theirs']));
    $writer = new FilesWriter(new FilesLayout('files'));

    $writer->write(new TarReader('archive'));

    $this->assertSame($expected, !file_exists('files/' . $path));
    $this->assertSame((int) $expected, $writer->executable);
  }

  public static function dataProviderExecutable(): array {
    return [
      'htaccess' => ['.htaccess', TRUE],
      'htaccess in a directory' => ['media/.htaccess', TRUE],
      'htaccess in other case' => ['.HTAccess', TRUE],
      'private htaccess' => ['private/.htaccess', TRUE],
      'settings of PHP' => ['a/.user.ini', TRUE],
      'settings of IIS' => ['web.config', TRUE],
      'PHP' => ['a.php', TRUE],
      'PHP in other case' => ['a.PhP', TRUE],
      'old PHP' => ['a.php5', TRUE],
      'phtml' => ['a.phtml', TRUE],
      'phar' => ['a.phar', TRUE],
      'another extension after it' => ['a.php.jpg', TRUE],
      'text' => ['a.txt', FALSE],
      'name of a directory' => ['a.php/b.txt', FALSE],
      'name with the word' => ['about-php.pdf', FALSE],
      'other extension' => ['a.phpx', FALSE],
    ];
  }

  public function testControlCharactersInError(): void {
    $this->createFiles('files', ["a\e[2Jb/c.txt" => 'C']);
    file_put_contents('archive', self::createTar(["a\e[2Jb" => 'theirs']));

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('/a [2Jb is a directory here, but a file in the copy.');
    (new FilesWriter(new FilesLayout('files')))->check(new TarReader('archive'));
  }

  #[DataProvider('dataProviderWriteRefused')]
  public function testWriteRefused(string $path, string $expected): void {
    $this->createFiles('files', ['dir/a.txt' => 'A', 'file' => 'F']);
    $this->createFiles('outside', ['a.txt' => 'mine']);
    symlink(self::$tmp . '/outside', 'files/link');
    file_put_contents('archive', self::createTar([$path => 'theirs']));

    try {
      (new FilesWriter(new FilesLayout('files')))->check(new TarReader('archive'));
      $this->fail('The path has to be refused.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString($expected, $exception->getMessage());
    }

    $this->assertStringEqualsFile('outside/a.txt', 'mine');
  }

  public static function dataProviderWriteRefused(): array {
    return [
      'file in place of a directory' => ['dir', 'is a directory here, but a file in the copy.'],
      'directory in place of a file' => ['file/a', 'is a file here, but a directory in the copy.'],
      'through a link' => ['link/a.txt', 'is a link here, but a directory in the copy.'],
    ];
  }

  public function testWriteToDirectoryThatIsNotWritable(): void {
    $this->createFiles('files', ['a.txt' => 'A']);
    file_put_contents('archive', self::createTar(['b/c.txt' => 'C']));
    chmod('files', 0555);

    try {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessage('Unable to create the directory');
      (new FilesWriter(new FilesLayout('files')))->write(new TarReader('archive'));
    }
    finally {
      chmod('files', 0755);
    }
  }

  /**
   * Creates files.
   *
   * @param string $dir
   *   The directory.
   * @param array<string, string> $files
   *   Contents keyed by path.
   */
  protected function createFiles(string $dir, array $files): void {
    foreach ($files as $path => $content) {
      $file = $dir . '/' . $path;

      if (!is_dir(dirname($file))) {
        mkdir(dirname($file), 0755, TRUE);
      }

      file_put_contents($file, $content);
    }
  }

  /**
   * Writes the files of a directory to 'archive'.
   *
   * @param string $dir
   *   The directory.
   */
  protected function writeArchive(string $dir): void {
    $data = '';
    $encoder = new GzipEncoder(static function (string $part) use (&$data): void {
      $data .= $part;
    });
    $writer = new TarWriter($encoder->add(...));
    $writer->addTree(new FileTree(new FilesLayout($dir)));
    $writer->finish();
    $encoder->finish();
    file_put_contents('archive', $data);
  }

}
