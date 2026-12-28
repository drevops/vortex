<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Files;

use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\Files\FilesSanitizer;
use DrevOps\VortexTooling\Files\LinkedFiles;
use DrevOps\VortexTooling\Files\TarReader;
use DrevOps\VortexTooling\Files\TarStreamReader;
use DrevOps\VortexTooling\Tests\Traits\ArchiveTrait;
use DrevOps\VortexTooling\Tests\Traits\FilesTrait;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

/**
 * Tests sanitizing files while they are read, and in place.
 */
#[CoversClass(FilesLayout::class)]
#[CoversClass(FilesSanitizer::class)]
#[CoversClass(LinkedFiles::class)]
#[CoversClass(TarStreamReader::class)]
#[Group('cli')]
class FilesSanitizerTest extends UnitTestCase {

  use ArchiveTrait;
  use FilesTrait;

  /**
   * Working directory to return to after a test.
   */
  protected string $originalDir;

  protected function setUp(): void {
    parent::setUp();

    $this->originalDir = (string) getcwd();
    chdir(self::$tmp);
    $this->createFilesSanitizer('sanitizer');
  }

  protected function tearDown(): void {
    chdir($this->originalDir);

    parent::tearDown();
  }

  #[DataProvider('dataProviderRead')]
  public function testRead(array $paths, FilesLayout|\Closure $layout, array $expected, int $expected_calls): void {
    $paths = array_values(array_filter($paths, is_string(...)));
    $this->createFiles('.', $paths);
    $layout = $layout instanceof \Closure ? $layout() : $layout;
    $this->assertInstanceOf(FilesLayout::class, $layout);
    $before = $this->readFiles('.');
    $expected = array_combine($expected, array_map(static fn(mixed $path): string => 'sanitized ' . (is_string($path) ? $path : ''), $expected));

    $files = self::readSource($this->createSource($layout));
    ksort($files);
    $this->assertSame($expected, $files);
    $this->assertCount($expected_calls, $this->getSanitizerCalls());

    $archive = '';
    $this->createSource($layout)->writeArchive(static function (string $data) use (&$archive): void {
      $archive .= $data;
    });
    file_put_contents('archive', $archive);
    $files = self::readSource(new TarReader('archive'));
    ksort($files);
    $this->assertSame($expected, $files);
    unlink('archive');

    $this->assertSame($before, array_diff_key($this->readFiles('.'), ['sanitizer.log' => '']), 'The site is not changed, and nothing is left.');
  }

  public static function dataProviderRead(): array {
    $excludes = FilesLayout::GENERATED;

    return [
      'private files in the public ones' => [
        ['files/a.txt', 'files/css/a.css', 'files/styles/large/a.jpg', 'files/media/css/b.css', 'files/private/b.txt', 'files/private/copies/db.sql'],
        static fn(): FilesLayout => new FilesLayout('files', NULL, $excludes),
        ['a.txt', 'media/css/b.css', 'private/b.txt'],
        1,
      ],
      'private files in another place' => [
        ['files/a.txt', 'files/private/old.txt', 'secret/b.txt', 'secret/c/d.txt', 'secret/copies/db.sql'],
        static fn(): FilesLayout => new FilesLayout('files', 'secret', $excludes),
        ['a.txt', 'private/b.txt', 'private/c/d.txt'],
        2,
      ],
      'private files under another name' => [
        ['files/a.txt', 'files/secret/b.txt'],
        static fn(): FilesLayout => new FilesLayout('files', 'files/secret', $excludes),
        ['a.txt', 'private/b.txt'],
        2,
      ],
      'protected directories' => [
        ['files/a.txt', 'files/dumps/db.sql', 'files/private/files2/c.txt', 'files/private/b.txt'],
        static fn(): FilesLayout => new FilesLayout('files', NULL, $excludes, ['files/dumps', 'files/private/files2', 'other']),
        ['a.txt', 'private/b.txt'],
        1,
      ],
      'only private files' => [
        ['secret/b.txt'],
        static fn(): FilesLayout => new FilesLayout('files', 'secret', $excludes),
        ['private/b.txt'],
        1,
      ],
    ];
  }

  #[DataProvider('dataProviderInPlace')]
  public function testInPlace(array $paths, \Closure $layout, array $expected, int $expected_calls): void {
    $this->createFiles('.', array_values(array_filter($paths, is_string(...))));
    $layout = $layout();
    $this->assertInstanceOf(FilesLayout::class, $layout);

    $this->createSource($layout)->sanitizeInPlace();

    ksort($expected);
    $this->assertSame($expected, array_diff_key($this->readFiles('.'), ['sanitizer' => '', 'sanitizer.log' => '']));
    $this->assertSame(array_fill(0, $expected_calls, '--in-place'), $this->getSanitizerCalls());
  }

  public static function dataProviderInPlace(): array {
    return [
      'nothing to leave alone' => [
        ['files/a.txt', 'files/.htaccess', 'files/css/css_1.css', 'files/styles/large/a.jpg', 'files/private/b.txt'],
        static fn(): FilesLayout => new FilesLayout('files'),
        ['files/a.txt' => 'sanitized a.txt', 'files/.htaccess' => 'real', 'files/styles/large/a.jpg' => 'sanitized styles/large/a.jpg', 'files/private/b.txt' => 'sanitized private/b.txt'],
        1,
      ],
      'copies' => [
        ['files/a.txt', 'files/.htaccess', 'files/css/css_1.css', 'files/private/b.txt', 'files/private/copies/db.sql', 'files/private/files2/c.txt'],
        static fn(): FilesLayout => new FilesLayout('files', NULL, [], ['files/private/files2']),
        ['files/a.txt' => 'sanitized a.txt', 'files/.htaccess' => 'real', 'files/private/b.txt' => 'sanitized private/b.txt', 'files/private/copies/db.sql' => 'real', 'files/private/files2/c.txt' => 'real'],
        2,
      ],
      'private files in another place' => [
        ['files/a.txt', 'secret/b.txt', 'secret/copies/db.sql'],
        static fn(): FilesLayout => new FilesLayout('files', 'secret'),
        ['files/a.txt' => 'sanitized a.txt', 'secret/b.txt' => 'sanitized private/b.txt', 'secret/copies/db.sql' => 'real'],
        2,
      ],
      'private files under another name' => [
        ['files/a.txt', 'files/secret/b.txt'],
        static fn(): FilesLayout => new FilesLayout('files', 'files/secret'),
        ['files/a.txt' => 'sanitized a.txt', 'files/secret/b.txt' => 'sanitized private/b.txt'],
        2,
      ],
    ];
  }

  #[DataProvider('dataProviderFailure')]
  public function testFailure(int $exit_code, int $cut, string $expected): void {
    $this->createFiles('files', ['a.txt']);
    $this->createFilesSanitizer('sanitizer', $exit_code, $cut);
    $source = $this->createSource(new FilesLayout('files'));

    foreach ([static fn(): array => self::readSource($source), static fn() => $source->writeArchive(static fn(): null => NULL)] as $read) {
      try {
        $read();
        $this->fail('Nothing was thrown.');
      }
      catch (\RuntimeException $exception) {
        $this->assertStringContainsString($expected, $exception->getMessage());
        $this->assertStringContainsString('complete', $exception->getMessage() . ($exit_code === 0 ? '' : ' complete'));
      }
    }
  }

  public static function dataProviderFailure(): array {
    return [
      'fails' => [2, 2048, 'failed'],
      'fails after a complete archive' => [1, 0, 'failed'],
      'stops early' => [0, 1024, 'not complete'],
    ];
  }

  public function testLinksTakeNoSpace(): void {
    $this->createFiles('files', ['a.txt', 'b/c.txt']);
    $links = new LinkedFiles(['x/a.txt' => self::$tmp . '/files/a.txt', 'gone.txt' => self::$tmp . '/files/gone.txt', 'c.txt' => self::$tmp . '/files/b/c.txt'], self::$tmp . '/files');
    $path = $links->getPath();

    $this->assertSame(['c.txt' => 'real', 'x/a.txt' => 'real'], $this->readFiles($path));
    $this->assertSame(fileinode('files/a.txt'), fileinode($path . '/x/a.txt'));
    $this->assertSame(0700, fileperms($path) & 0777);

    unset($links);
    $this->assertDirectoryDoesNotExist($path);
    $this->assertSame(['a.txt' => 'real', 'b/c.txt' => 'real'], $this->readFiles('files'));
  }

  public function testLinksAreApplied(): void {
    $this->createFiles('files', ['same.txt', 'changed.txt', 'removed.txt']);
    $files = [];

    foreach (['same.txt', 'changed.txt', 'removed.txt'] as $path) {
      $files[$path] = self::$tmp . '/files/' . $path;
    }

    $links = new LinkedFiles($files, self::$tmp);
    unlink($links->getPath() . '/changed.txt');
    file_put_contents($links->getPath() . '/changed.txt', 'new');
    unlink($links->getPath() . '/removed.txt');
    $links->apply();

    $this->assertSame(['changed.txt' => 'new', 'same.txt' => 'real'], $this->readFiles('files'));
  }

  public function testCountLinks(): void {
    $this->createFiles('.', ['files/a.txt', 'secret/b.txt']);
    symlink('b.txt', 'secret/link.txt');
    $source = $this->createSource(new FilesLayout('files', 'secret'));

    self::readSource($source);
    $this->assertSame(1, $source->countLinks());

    $source->writeArchive(static fn(): null => NULL);
    $this->assertSame(1, $source->countLinks());
  }

  public function testLinksThatCannotBeApplied(): void {
    if (posix_getuid() === 0) {
      $this->markTestSkipped('Root bypasses directory permissions.');
    }

    $this->createFiles('files', ['a.txt']);
    $links = new LinkedFiles(['a.txt' => self::$tmp . '/files/a.txt'], self::$tmp);
    unlink($links->getPath() . '/a.txt');
    chmod('files', 0555);

    try {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessage('Unable to replace ' . self::$tmp . '/files/a.txt.');
      $links->apply();
    }
    finally {
      chmod('files', 0755);
    }
  }

  public function testFileThatCannotBeLinked(): void {
    mkdir('files/dir', 0755, TRUE);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to create a hard link to ' . self::$tmp . '/files/dir.');

    // No filesystem has hard links to directories.
    new LinkedFiles(['dir' => self::$tmp . '/files/dir'], self::$tmp);
  }

  #[DataProvider('dataProviderIsInside')]
  public function testIsInside(string $path, string $dir, bool $expected): void {
    mkdir('files');

    $this->assertSame($expected, FilesLayout::isInside($path, $dir));
  }

  public static function dataProviderIsInside(): array {
    return [
      'the same' => ['files', './files/', TRUE],
      'inside' => ['files/a/b', 'files', TRUE],
      'other case' => ['FILES/a', 'files', TRUE],
      'through the parent' => ['other/../files/a', 'files', TRUE],
      'other name' => ['files2', 'files', FALSE],
      'parent' => ['.', 'files', FALSE],
      'root' => ['/a', '/', TRUE],
    ];
  }

  /**
   * Creates the source.
   *
   * @param \DrevOps\VortexTooling\Files\FilesLayout $layout
   *   Where the files are.
   *
   * @return \DrevOps\VortexTooling\Files\FilesSanitizer
   *   The source.
   */
  protected function createSource(FilesLayout $layout): FilesSanitizer {
    return new FilesSanitizer($layout, static function (string ...$arguments): \Generator {
      $process = new Process([self::$tmp . '/sanitizer', 'export', 'files', '--profile=site', ...array_values($arguments)]);
      $process->run();

      // Parts of any size have to work.
      foreach (str_split($process->getOutput(), 700) as $data) {
        yield $data;
      }

      if (!$process->isSuccessful()) {
        throw new \RuntimeException('sanitizer failed');
      }
    });
  }

}
