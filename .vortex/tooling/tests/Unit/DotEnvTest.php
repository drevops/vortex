<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\DotEnv;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the parser of '.env' files.
 */
#[CoversClass(DotEnv::class)]
#[Group('cli')]
class DotEnvTest extends UnitTestCase {

  #[DataProvider('dataProviderParse')]
  public function testParse(string $content, array $expected): void {
    file_put_contents(self::$tmp . '/.env', $content);

    $this->assertSame($expected, DotEnv::parse(self::$tmp . '/.env'));
  }

  public static function dataProviderParse(): array {
    return [
      'empty file' => ['', []],
      'plain values' => ["A=1\nB=two words\n", ['A' => '1', 'B' => 'two words']],
      'empty value' => ["A=\n", ['A' => '']],
      'double quotes' => ["A=\"two words\"\n", ['A' => 'two words']],
      'single quotes' => ["A='two words'\n", ['A' => 'two words']],
      'quotes that do not match' => ["A='text\"\n", ['A' => "'text\""]],
      'equals signs in a value' => ["A=https://example.com/db.sql?a=b&c=d==\n", ['A' => 'https://example.com/db.sql?a=b&c=d==']],
      'comments and lines without a value' => ["# A=1\n  # B=2\n\nC\nD=4\n", ['D' => '4']],
      'export' => ["export A=1\n", ['A' => '1']],
      'repeated name' => ["A=1\nA=2\n", ['A' => '2']],
    ];
  }

  public function testParseMissingFile(): void {
    $this->assertSame([], DotEnv::parse(self::$tmp . '/missing'));
  }

}
