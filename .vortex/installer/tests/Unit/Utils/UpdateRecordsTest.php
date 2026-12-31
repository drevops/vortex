<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Unit\Utils;

use DrevOps\VortexInstaller\Tests\Unit\UnitTestCase;
use DrevOps\VortexInstaller\Utils\UpdateRecords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(UpdateRecords::class)]
class UpdateRecordsTest extends UnitTestCase {

  #[DataProvider('dataProviderDir')]
  public function testDir(string $version, string $expected): void {
    $this->assertSame($expected, UpdateRecords::dir($version));
  }

  public static function dataProviderDir(): \Iterator {
    yield 'release' => ['1.43.0', '.artifacts/vortex-update-1.43.0'];
    yield 'release with build metadata' => ['1.0.0+2025.11.0', '.artifacts/vortex-update-1.0.0+2025.11.0'];
    yield 'development' => ['develop', '.artifacts/vortex-update-develop'];
    yield 'commit' => ['db95016e6', '.artifacts/vortex-update-db95016e6'];
    yield 'branch' => ['feature/update/records', '.artifacts/vortex-update-feature-update-records'];
  }

}
