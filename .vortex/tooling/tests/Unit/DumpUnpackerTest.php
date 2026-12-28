<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\DumpUnpacker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that a dump is found in a compressed file.
 */
#[CoversClass(DumpUnpacker::class)]
#[Group('cli')]
class DumpUnpackerTest extends UnitTestCase {

  const SQL = "CREATE TABLE a;\n";

  #[DataProvider('dataProviderUnpack')]
  public function testUnpack(string|array $content, string $password = '', ?string $given = NULL): void {
    $this->createFile($content, $password);

    DumpUnpacker::unpack(self::$tmp . '/source', self::$tmp . '/target', $given ?? $password);

    $this->assertStringEqualsFile(self::$tmp . '/target', self::SQL);
  }

  public static function dataProviderUnpack(): array {
    return [
      'plain' => [self::SQL],
      'gzip' => [(string) gzencode(self::SQL)],
      'zip' => [['dump.sql' => self::SQL]],
      'zip with another extension' => [['dump' => self::SQL]],
      'zip in a directory' => [['dumps/' => '', 'dumps/dump.sql' => self::SQL]],
      'zip with other files' => [['README.txt' => 'text', 'DUMP.SQL' => self::SQL]],
      'zip from macOS' => [['dump.sql' => self::SQL, '__MACOSX/._dump.sql' => 'attributes']],
      'zip with a path outside' => [['../../dump.sql' => self::SQL]],
      'zip with a password' => [['dump.sql' => self::SQL], 'password'],
      'zip without a password that is given one' => [['dump.sql' => self::SQL], '', 'password'],
    ];
  }

  #[DataProvider('dataProviderFailures')]
  public function testFailures(string|array $content, string $password, string $given, string $expected): void {
    $this->createFile($content, $password);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected);

    DumpUnpacker::unpack(self::$tmp . '/source', self::$tmp . '/target', $given);
  }

  public static function dataProviderFailures(): array {
    return [
      'no password' => [['dump.sql' => self::SQL], 'password', '', 'The password can be missing or wrong.'],
      'wrong password' => [['dump.sql' => self::SQL], 'password', 'other', 'The password can be missing or wrong.'],
      'several dumps' => [['a.sql' => 'a', 'b.sql' => 'b'], '', '', 'it has 2 files, and 2 of them end with ".sql"'],
      'no dump' => [['a.txt' => 'a', 'b.txt' => 'b'], '', '', 'it has 2 files, and 0 of them end with ".sql"'],
      'cut zip' => ["PK\x03\x04cut", '', '', 'The zip file cannot be read.'],
    ];
  }

  public function testTargetThatCannotBeWritten(): void {
    $this->createFile(self::SQL);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to write to');

    DumpUnpacker::unpack(self::$tmp . '/source', self::$tmp . '/missing/target');
  }

  /**
   * Creates the file to unpack.
   *
   * @param string|array<string, string> $content
   *   The content, or the files of a zip file keyed by name.
   * @param string $password
   *   The password of the zip file.
   */
  protected function createFile(string|array $content, string $password = ''): void {
    if (is_string($content)) {
      file_put_contents(self::$tmp . '/source', $content);

      return;
    }

    $zip = new \ZipArchive();
    $zip->open(self::$tmp . '/source', \ZipArchive::CREATE);

    foreach ($content as $name => $data) {
      str_ends_with($name, '/') ? $zip->addEmptyDir(rtrim($name, '/')) : $zip->addFromString($name, $data);
      if ($password !== '') {
        $zip->setEncryptionName($name, \ZipArchive::EM_AES_256, $password);
      }
    }

    $zip->close();
  }

}
