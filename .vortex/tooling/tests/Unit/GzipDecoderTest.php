<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\GzipDecoder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests unpacking gzip data.
 */
#[CoversClass(GzipDecoder::class)]
#[Group('cli')]
class GzipDecoderTest extends UnitTestCase {

  #[DataProvider('dataProviderAdd')]
  public function testAdd(int $length, bool $has_members, string $data, string $expected): void {
    $unpacked = '';
    $decoder = new GzipDecoder(static function (string $part) use (&$unpacked): void {
      $unpacked .= $part;
    }, $has_members);

    foreach (str_split($data, max(1, $length)) as $part) {
      $decoder->add($part);
    }

    $decoder->finish();
    $this->assertSame($expected, $unpacked);
  }

  public static function dataProviderAdd(): array {
    $first = (string) gzencode("first\x00\xff");
    $second = (string) gzencode('second');

    return [
      'whole' => [1000, FALSE, $first, "first\x00\xff"],
      'byte by byte' => [1, FALSE, $first, "first\x00\xff"],
      'other data after it' => [1000, FALSE, $first . 'Bye', "first\x00\xff"],
      'other data after it, byte by byte' => [1, FALSE, $first . 'Bye', "first\x00\xff"],
      'several members' => [1000, TRUE, $first . $second, "first\x00\xffsecond"],
      'several members, byte by byte' => [1, TRUE, $first . $second, "first\x00\xffsecond"],
      'only the first member' => [1000, FALSE, $first . $second, "first\x00\xff"],
    ];
  }

  #[DataProvider('dataProviderInvalid')]
  public function testInvalid(string $data, string $expected): void {
    file_put_contents(self::$tmp . '/a.gz', $data);

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected);

    GzipDecoder::decodeFile(self::$tmp . '/a.gz', self::$tmp . '/a');
  }

  public static function dataProviderInvalid(): array {
    $data = (string) gzencode(str_repeat('data', 100));

    return [
      'cut' => [substr($data, 0, -5), 'The gzip data is not complete.'],
      'empty' => ['', 'The gzip data is not complete.'],
      'not gzip' => ['<html>not found</html>', 'The data is not valid gzip data.'],
      'wrong checksum' => [substr($data, 0, -8) . 'xxxxxxxx', 'The data is not valid gzip data.'],
    ];
  }

  public function testDecodeFile(): void {
    $data = random_bytes(200000);
    file_put_contents(self::$tmp . '/a.gz', gzencode($data));

    GzipDecoder::decodeFile(self::$tmp . '/a.gz', self::$tmp . '/a');

    $this->assertSame(sha1($data), sha1_file(self::$tmp . '/a'));
  }

  public function testMissingFile(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to open');

    GzipDecoder::decodeFile(self::$tmp . '/missing.gz', self::$tmp . '/a');
  }

  public function testFileThatCannotBeRead(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to read a.');

    GzipDecoder::read(GzipDecoder::open(self::$tmp . '/a', 'wb'), 'a');
  }

  public function testFileThatCannotBeWritten(): void {
    touch(self::$tmp . '/a');
    $writer = GzipDecoder::createWriter(GzipDecoder::open(self::$tmp . '/a', 'rb'), 'a');

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unable to write to a.');

    $writer('data');
  }

}
