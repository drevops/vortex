<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;

/**
 * Tests saving and checking copies.
 */
#[CoversClass(CopyWriter::class)]
#[Group('cli')]
class CopyWriterTest extends UnitTestCase {

  const SANITIZED = 'db.prod.sanitized.20261225-020000.sql';

  const RAW = 'db.prod.raw.20261225-020000.sql';

  const FILES = 'files.prod.sanitized.20261225-020000';

  const DUMP = "-- Sanitizer database dump\nSELECT 1;\n\n-- Dump completed on: Fri, 25 Dec 2026 02:00:00 +0000\n";

  /**
   * The directory with the copies, which does not exist before a test.
   */
  protected string $dir;

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    // PHP keeps using the built-in function in code that has already called it,
    // so the mock is defined before the first test.
    self::defineFunctionMock('DrevOps\\VortexTooling', 'time');
  }

  protected function setUp(): void {
    parent::setUp();

    $this->dir = self::$tmp . '/data/copies';
  }

  public function testSaveExport(): void {
    $path = $this->dir . '/' . self::SANITIZED;

    CopyWriter::saveExport($path, function (string $temporary) use ($path): void {
      file_put_contents($temporary, self::DUMP);

      $this->assertSame(dirname($path), dirname($temporary));
      $this->assertNotInstanceOf(Copy::class, Copy::parse(basename($temporary)));
      $this->assertFileDoesNotExist($path);
    });

    $this->assertStringEqualsFile($path, self::DUMP);
    $this->assertSame([self::SANITIZED], $this->listDir());
    $this->assertSame(strtotime('2026-12-25 02:00:00 UTC'), filemtime($path));
    $this->assertNotInstanceOf(Copy::class, Copy::findPulledLast($this->dir, Dataset::Db));
    $this->assertSame(self::SANITIZED, (string) Copy::findForPush($this->dir, Dataset::Db, TRUE));
  }

  public function testSaveExportOfFiles(): void {
    CopyWriter::saveExport($this->dir . '/' . self::FILES, function (string $temporary): void {
      mkdir($temporary . '/sub', 0755, TRUE);
      file_put_contents($temporary . '/sub/a.txt', 'a');
    });

    $this->assertStringEqualsFile($this->dir . '/' . self::FILES . '/sub/a.txt', 'a');
    $this->assertSame([self::FILES], $this->listDir());
    $this->assertSame(self::FILES, (string) Copy::findForPush($this->dir, Dataset::Files, TRUE));
  }

  public function testSaveExportWithOtherName(): void {
    $this->mockTime(1000);

    CopyWriter::saveExport($this->dir . '/before.sql', fn(string $temporary): int|false => file_put_contents($temporary, 'data'));

    $this->assertSame(['before.sql'], $this->listDir());
    $this->assertSame(1000, filemtime($this->dir . '/before.sql'));
  }

  #[DataProvider('dataProviderPulledPermissions')]
  public function testPulledPermissions(string $name, int $expected): void {
    $umask = umask(0022);

    try {
      CopyWriter::savePulled($this->dir . '/' . $name, fn(string $temporary): int|false => file_put_contents($temporary, self::DUMP));
      $after = umask();
    }
    finally {
      umask($umask);
    }

    $this->assertSame($expected, fileperms($this->dir . '/' . $name) & 0777);
    $this->assertSame(0022, $after);
  }

  public static function dataProviderPulledPermissions(): array {
    return [
      'raw' => [self::RAW, 0600],
      'sanitized' => [self::SANITIZED, 0644],
    ];
  }

  #[DataProvider('dataProviderPullDate')]
  public function testPullDate(string $now, string $expected): void {
    $this->mockTime((int) strtotime($now));
    $path = $this->dir . '/' . self::RAW;

    CopyWriter::savePulled($path, fn(string $temporary): int|false => file_put_contents($temporary, 'data'));

    $this->assertSame(strtotime($expected), filemtime($path));
    $this->assertSame(self::RAW, (string) Copy::findPulledLast($this->dir, Dataset::Db));

    touch($path, 1);
    CopyWriter::markPulled($path);
    clearstatcache();

    $this->assertSame(strtotime($expected), filemtime($path));
    $this->assertSame(self::RAW, (string) Copy::findPulledLast($this->dir, Dataset::Db));
  }

  public static function dataProviderPullDate(): array {
    return [
      'later than the export' => ['2026-12-26 09:00:00 UTC', '2026-12-26 09:00:00 UTC'],
      'in the second of the export' => ['2026-12-25 02:00:00 UTC', '2026-12-25 02:00:01 UTC'],
    ];
  }

  public function testMarkPulledGoesBackToEarlierCopy(): void {
    mkdir($this->dir, 0755, TRUE);
    file_put_contents($this->dir . '/' . self::SANITIZED, self::DUMP);
    touch($this->dir . '/' . self::SANITIZED, 1000);
    file_put_contents($this->dir . '/' . self::RAW, 'data');
    touch($this->dir . '/' . self::RAW, 2000);

    $this->assertSame(self::RAW, (string) Copy::findPulledLast($this->dir, Dataset::Db));

    CopyWriter::markPulled($this->dir . '/' . self::SANITIZED);

    $this->assertSame(self::SANITIZED, (string) Copy::findPulledLast($this->dir, Dataset::Db));
  }

  public function testPullsInSameSecondKeepTheirOrder(): void {
    $this->mockTime(strtotime('2026-12-25 02:00:00 UTC'));
    $names = [self::RAW, 'db.prod.raw.20261220-020000.sql', 'db.prod.raw.20261221-020000.sql'];

    foreach ($names as $name) {
      CopyWriter::savePulled($this->dir . '/' . $name, fn(string $temporary): int|false => file_put_contents($temporary, 'data'));
      $this->assertSame($name, (string) Copy::findPulledLast($this->dir, Dataset::Db));
    }

    foreach ($names as $name) {
      CopyWriter::markPulled($this->dir . '/' . $name);
      $this->assertSame($name, (string) Copy::findPulledLast($this->dir, Dataset::Db));
    }
  }

  public function testMarkPulledMissing(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to set the date of');

    CopyWriter::markPulled($this->dir . '/' . self::RAW);
  }

  #[DataProvider('dataProviderFailedWrite')]
  public function testFailedWrite(string $name, \Closure $write, string $expected): void {
    try {
      CopyWriter::savePulled($this->dir . '/' . $name, $write);
      $this->fail('A failed write has to throw an exception.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString($expected, $exception->getMessage());
    }

    $this->assertSame([], $this->listDir());
  }

  public static function dataProviderFailedWrite(): array {
    return [
      'exception half way' => [
        self::RAW,
        function (string $temporary): never {
          file_put_contents($temporary, 'half');
          throw new \RuntimeException('Connection lost.');
        },
        'Connection lost.',
      ],
      'exception half way through a directory' => [
        self::FILES,
        function (string $temporary): never {
          mkdir($temporary . '/sub', 0755, TRUE);
          file_put_contents($temporary . '/sub/a.txt', 'a');
          symlink('/', $temporary . '/link');
          throw new \RuntimeException('Connection lost.');
        },
        'Connection lost.',
      ],
      'nothing written' => [self::RAW, function (): void {}, self::RAW . ' does not exist.'],
      'empty' => [self::RAW, touch(...), self::RAW . ' is empty.'],
      'sanitized dump cut short' => [self::SANITIZED, fn(string $temporary): int|false => file_put_contents($temporary, substr(self::DUMP, 0, -10)), self::SANITIZED . ' is not complete'],
    ];
  }

  public function testFailedWriteKeepsExistingCopy(): void {
    $path = $this->dir . '/' . self::SANITIZED;
    CopyWriter::savePulled($path, fn(string $temporary): int|false => file_put_contents($temporary, self::DUMP));

    try {
      CopyWriter::savePulled($path, fn(string $temporary): int|false => file_put_contents($temporary, 'half'));
      $this->fail('An incomplete dump has to throw an exception.');
    }
    catch (\RuntimeException) {
      $this->assertStringEqualsFile($path, self::DUMP);
    }
  }

  public function testKilledWriteLeavesNoCopy(): void {
    $code = sprintf('require %s; %s::savePulled(%s, function (string $temporary): void { file_put_contents($temporary, "half"); posix_kill(getmypid(), SIGKILL); });', var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', TRUE), CopyWriter::class, var_export($this->dir . '/' . self::RAW, TRUE));
    $process = new Process([PHP_BINARY, '-r', $code]);

    try {
      $process->run();
      $this->fail('The process has to be killed: ' . $process->getErrorOutput());
    }
    catch (ProcessSignaledException $exception) {
      $this->assertSame(SIGKILL, $exception->getSignal());
    }

    $names = $this->listDir();
    $this->assertCount(1, $names);
    $this->assertNotInstanceOf(Copy::class, Copy::parse($names[0]));
    $this->assertNotInstanceOf(Copy::class, Copy::findPulledLast($this->dir, Dataset::Db));
  }

  public function testDirectoryCannotBeCreated(): void {
    file_put_contents(self::$tmp . '/data', 'a file');

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to create the directory');

    CopyWriter::savePulled($this->dir . '/' . self::RAW, fn(string $temporary): int|false => file_put_contents($temporary, 'data'));
  }

  public function testCopyCannotBeRenamed(): void {
    mkdir($this->dir . '/' . self::RAW . '/taken', 0755, TRUE);

    try {
      CopyWriter::savePulled($this->dir . '/' . self::RAW, fn(string $temporary): int|false => file_put_contents($temporary, 'data'));
      $this->fail('A failed rename has to throw an exception.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString('Unable to save', $exception->getMessage());
    }

    $this->assertSame([self::RAW], $this->listDir());
  }

  #[DataProvider('dataProviderCheck')]
  public function testCheck(string $name, ?string $content, ?string $expected): void {
    $path = self::$tmp . '/' . $name;
    $content === NULL ? mkdir($path) : file_put_contents($path, $content);

    if ($expected !== NULL) {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessage($name . ' ' . $expected);
    }
    else {
      $this->expectNotToPerformAssertions();
    }

    CopyWriter::check($path);
  }

  public static function dataProviderCheck(): array {
    $incomplete = 'is not complete';

    return [
      'sanitized dump' => [self::SANITIZED, self::DUMP, NULL],
      'long sanitized dump' => [self::SANITIZED, str_repeat("SELECT 1;\n", 1000) . self::DUMP, NULL],
      'sanitized dump without the last line' => [self::SANITIZED, "SELECT 1;\n", $incomplete],
      'sanitized dump cut in the last line' => [self::SANITIZED, substr(self::DUMP, 0, -1), $incomplete],
      'sanitized dump with more after the last line' => [self::SANITIZED, self::DUMP . "SELECT 1;\n", $incomplete],
      'sanitized dump with the words inside a line' => [self::SANITIZED, "INSERT '-- Dump completed on: now\n", $incomplete],
      'dump of the database client' => [self::SANITIZED, "SELECT 1;\n-- Dump completed on 2026-12-25  2:00:00\n", $incomplete],
      'empty sanitized dump' => [self::SANITIZED, '', 'is empty.'],
      'raw dump' => [self::RAW, "SELECT 1;\n", NULL],
      'other name' => ['client.sql', 'SELECT 1;', NULL],
      'other name and empty' => ['client.sql', '', 'is empty.'],
      'archive' => [self::FILES . '.tar.gz', 'data', NULL],
      'directory without files' => [self::FILES, NULL, NULL],
      'directory instead of a dump' => [self::RAW, NULL, 'has to be a file.'],
      'file instead of a directory' => [self::FILES, 'data', 'has to be a directory.'],
    ];
  }

  public function testCheckUnreadable(): void {
    $path = self::$tmp . '/client.sql';
    file_put_contents($path, 'data');
    chmod($path, 0000);

    if (is_readable($path)) {
      $this->markTestSkipped('The current user can read a file without read permissions.');
    }

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('client.sql cannot be read.');

    CopyWriter::check($path);
  }

  /**
   * Fixes the time that the class sees.
   */
  protected function mockTime(int $time): void {
    $this->getFunctionMock('DrevOps\\VortexTooling', 'time')->expects($this->any())->willReturn($time);
  }

  /**
   * Lists everything in the directory with the copies.
   *
   * @return list<string>
   *   The names.
   */
  protected function listDir(): array {
    return array_values(array_diff(scandir($this->dir) ?: [], ['.', '..']));
  }

}
