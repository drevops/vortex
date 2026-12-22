<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\Codeql;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Codeql::class)]
class CodeqlHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'codeql_enabled' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): true => $test->prompts[Codeql::id()] = TRUE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.github/workflows/audit.yml', 'github/codeql-action/init');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/audit.yml', 'VORTEX_CI_CODEQL_SKIP');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/audit.yml', 'VORTEX_CI_CODE_SCANNING_ENABLED');
      }),
    ];
    yield 'codeql_disabled' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): false => $test->prompts[Codeql::id()] = FALSE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/audit.yml', 'scan-code:');
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/audit.yml', 'VORTEX_CI_CODEQL');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/audit.yml', 'github/codeql-action/upload-sarif');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/audit.yml', 'VORTEX_CI_CODE_SCANNING_ENABLED');
      }),
    ];
  }

}
