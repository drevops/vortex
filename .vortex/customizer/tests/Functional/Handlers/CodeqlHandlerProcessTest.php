<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\Codeql;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Codeql::class)]
class CodeqlHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'codeql_enabled' => [
      static::cw(fn($test): true => $test->prompts[Codeql::id()] = TRUE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileContainsString(static::$sut . '/.github/workflows/audit.yml', 'github/codeql-action/init');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/audit.yml', 'VORTEX_CI_CODEQL_ENABLED');
      }),
    ];
    yield 'codeql_disabled' => [
      static::cw(fn($test): false => $test->prompts[Codeql::id()] = FALSE),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/audit.yml', 'codeql:');
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/audit.yml', 'VORTEX_CI_CODEQL');
          $test->assertFileContainsString(static::$sut . '/.github/workflows/audit.yml', 'github/codeql-action/upload-sarif');
      }),
    ];
  }

}
