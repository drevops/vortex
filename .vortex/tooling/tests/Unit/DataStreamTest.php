<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\DataStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reading data from code that writes it.
 */
#[CoversClass(DataStream::class)]
#[Group('cli')]
class DataStreamTest extends UnitTestCase {

  public function testRead(): void {
    $written = [];
    $parts = DataStream::read(static function (\Closure $write) use (&$written): void {
      foreach (['a', '', 'b'] as $data) {
        $written[] = $data;
        $write($data);
      }
    });

    $this->assertSame([], $written, 'Nothing runs before the first part is needed.');
    $this->assertSame('a', $parts->current());
    $this->assertSame(['a'], $written, 'The writer waits.');
    $this->assertSame(['a', '', 'b'], iterator_to_array($parts));
  }

  public function testNothingIsWritten(): void {
    $this->assertSame([], iterator_to_array(DataStream::read(static function (): void {
    })));
  }

  public function testWriterFails(): void {
    $parts = DataStream::read(static function (\Closure $write): never {
      $write('a');

      throw new \RuntimeException('No more data.');
    });

    $this->assertSame('a', $parts->current());

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('No more data.');
    $parts->next();
  }

  public function testReaderStopsEarly(): void {
    $is_closed = FALSE;
    $parts = DataStream::read(static function (\Closure $write) use (&$is_closed): void {
      try {
        $write('a');
        $write('b');
      }
      finally {
        $is_closed = TRUE;
      }
    });

    $this->assertSame('a', $parts->current());
    unset($parts);
    gc_collect_cycles();

    $this->assertTrue($is_closed);
  }

}
