<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Files;

use DrevOps\VortexTooling\Files\FileSource;
use DrevOps\VortexTooling\Files\TarReader;
use DrevOps\VortexTooling\Tests\Traits\ArchiveTrait;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reading tar archives.
 */
#[CoversClass(FileSource::class)]
#[CoversClass(TarReader::class)]
#[Group('cli')]
class TarReaderTest extends UnitTestCase {

  use ArchiveTrait;

  const END = "\0\0\0\0\0\0\0\0";

  #[DataProvider('dataProviderRead')]
  public function testRead(string $entries, array $expected, int $expected_links = 0): void {
    $data = $entries . str_repeat("\0", 1024);

    foreach ([$data, (string) gzencode($data)] as $archive) {
      $reader = $this->createReader($archive);

      $this->assertSame($expected, self::readSource($reader));
      $this->assertSame($expected_links, $reader->countLinks());
      $this->assertSame($expected, self::readSource($reader), 'It can be read again.');
    }
  }

  public static function dataProviderRead(): array {
    $long = str_repeat('long/', 40) . 'name.txt';
    $large = str_repeat('0123456789', 20000);

    return [
      'empty' => ['', []],
      'files' => [self::createEntry('./a.txt', 'A') . self::createEntry('b/c.txt'), ['a.txt' => 'A', 'b/c.txt' => '']],
      'large file' => [self::createEntry('a', $large) . self::createEntry('b', 'B'), ['a' => $large, 'b' => 'B']],
      'whole block' => [self::createEntry('a', str_repeat('a', 512)) . self::createEntry('b', 'B'), ['a' => str_repeat('a', 512), 'b' => 'B']],
      'directories' => [self::createEntry('./', '', '5') . self::createEntry('a/', '', '5') . self::createEntry('b/') . self::createEntry('a/b', 'B'), ['a/b' => 'B']],
      'old type of a file' => [self::createEntry('a', 'A', "\0"), ['a' => 'A']],
      'links' => [self::createEntry('a', '', '2') . self::createEntry('b', '', '1') . self::createEntry('c', 'C'), ['c' => 'C'], 2],
      'device' => [self::createEntry('a', '', '3'), []],
      'prefix' => [self::createEntry('name', 'A', '0', [345 => 'some/dir']), ['some/dir/name' => 'A']],
      'other values in the prefix of GNU' => [self::createEntry('name', 'A', '0', [257 => 'ustar  ', 345 => '14000000000']), ['name' => 'A']],
      'long name of GNU' => [self::createEntry('././@LongLink', $long . "\0", 'L') . self::createEntry('long', 'A') . self::createEntry('b', 'B'), [$long => 'A', 'b' => 'B']],
      'long link of GNU' => [self::createEntry('././@LongLink', $long . "\0", 'K') . self::createEntry('a', '', '2') . self::createEntry('b', 'B'), ['b' => 'B'], 1],
      'pax path' => [self::createEntry('pax', self::createRecord('path', 'ä b.txt') . self::createRecord('mtime', '1.5'), 'x') . self::createEntry('a', 'A') . self::createEntry('b', 'B'), ['ä b.txt' => 'A', 'b' => 'B']],
      'pax size' => [self::createEntry('pax', self::createRecord('size', '3'), 'x') . self::createEntry('a', 'AAA', '0', [124 => '00000000000']), ['a' => 'AAA']],
      'global pax' => [self::createEntry('pax', self::createRecord('path', 'other'), 'g') . self::createEntry('a', 'A'), ['a' => 'A']],
      'binary size' => [self::createEntry('a', 'AAA', '0', [124 => "\x80" . str_repeat("\0", 10) . "\x03"]), ['a' => 'AAA']],
    ];
  }

  #[DataProvider('dataProviderInvalid')]
  public function testInvalid(string $archive, string $expected): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected);

    self::readSource($this->createReader($archive));
  }

  public static function dataProviderInvalid(): array {
    $archive = self::createTar(['a' => str_repeat('a', 2000)]);
    $entry = self::createEntry('a', 'A');
    $end = str_repeat("\0", 1024);

    return [
      'empty file' => ['', 'The archive is not complete.'],
      'cut in a file' => [substr($archive, 0, 700), 'The archive is not complete.'],
      'without the end' => [$entry, 'The archive is not complete.'],
      'cut gzip' => [substr((string) gzencode($archive), 0, -5), 'The gzip data is not complete.'],
      'text' => [str_repeat('text', 300), 'The file is not a tar archive, or it is damaged.'],
      'wrong checksum' => [substr_replace($archive, 'b', 0, 1), 'The file is not a tar archive, or it is damaged.'],
      'parent' => [self::createTar(['../a' => 'A']), 'The archive has an unsafe path: "../a".'],
      'parent inside' => [self::createTar(['a/../../b' => 'A']), 'The archive has an unsafe path'],
      'absolute' => [self::createTar(['/etc/passwd' => 'A']), 'The archive has an unsafe path: "/etc/passwd".'],
      'unsafe directory' => [self::createEntry('../a/', '', '5') . $end, 'The archive has an unsafe path'],
      'unsafe long name' => [self::createEntry('l', "../../a\0", 'L') . $entry . $end, 'The archive has an unsafe path'],
      'zero byte in a pax path' => [self::createEntry('pax', self::createRecord('path', "a\0b"), 'x') . $entry . $end, 'The archive has an unsafe path'],
      'sparse file of GNU' => [self::createEntry('a', '', 'S') . $end, 'The archive has sparse files'],
      'sparse file of pax' => [self::createEntry('pax', self::createRecord('GNU.sparse.major', '1'), 'x') . $entry . $end, 'The archive has sparse files'],
      'large header' => [self::createEntry('l', '', 'L', [124 => '77777777777']) . $end, 'a header is too large'],
      'wrong pax record' => [self::createEntry('pax', 'text', 'x') . $entry . $end, 'a header cannot be read'],
      'negative size' => [self::createEntry('pax', self::createRecord('size', '-1'), 'x') . $entry . $end, 'an entry has a wrong size'],
    ];
  }

  public function testDataAfterArchive(): void {
    $data = (string) gzencode(self::createTar(['a' => 'A']));

    $this->assertSame(['a' => 'A'], self::readSource($this->createReader($data . "Bye\n", FALSE)));

    $this->expectException(\RuntimeException::class);
    self::readSource($this->createReader($data . "Bye\n"));
  }

  public function testContentThatIsNotRead(): void {
    $paths = [];
    $this->createReader(self::createTar(['a' => str_repeat('a', 200000), 'b' => 'B']))->walk(static function (string $path, int $time) use (&$paths): void {
      $paths[$path] = $time;
    });

    $this->assertSame(['a' => 1000000000, 'b' => 1000000000], $paths);
  }

  /**
   * Creates a pax record.
   *
   * @param string $key
   *   The key.
   * @param string $value
   *   The value, short enough for a length of 2 digits.
   *
   * @return string
   *   The record.
   */
  protected static function createRecord(string $key, string $value): string {
    $record = sprintf(' %s=%s%s', $key, $value, "\n");
    $length = strlen($record) + 1;

    return ($length < 10 ? $length : $length + 1) . $record;
  }

  /**
   * Creates a reader.
   *
   * @param string $data
   *   The archive.
   * @param bool $is_whole_file
   *   Whether the archive is the whole file.
   *
   * @return \DrevOps\VortexTooling\Files\TarReader
   *   The reader.
   */
  protected function createReader(string $data, bool $is_whole_file = TRUE): TarReader {
    file_put_contents(self::$tmp . '/archive', $data);

    return new TarReader(self::$tmp . '/archive', $is_whole_file);
  }

}
