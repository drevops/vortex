<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Functional\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CiProvider::class)]
class CiProviderHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'ciprovider_gha' => [
      static::cw(function ($test): void {
          $test->prompts[CiProvider::id()] = CiProvider::GITHUB_ACTIONS;
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', '1.x');
          $test->assertFileNotContainsString(static::$sut . '/.github/workflows/build-test-deploy.combined.yml', '2.x');
          $test->assertFileDoesNotExist(static::$sut . '/.github/workflows/build-test-deploy.split.yml');
          $test->assertFileDoesNotExist(static::$sut . '/tests/phpunit/CircleCiSplitConfigTest.php');
      }),
    ];
    yield 'ciprovider_circleci' => [
      static::cw(function ($test): void {
          $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertFileNotContainsString(static::$sut . '/.circleci/config.yml', '1.x');
          $test->assertFileNotContainsString(static::$sut . '/.circleci/config.yml', '2.x');
          $test->assertFileContainsString(static::$sut . '/.circleci/config.yml', 'refresh-database:');
          $test->assertFileContainsString(static::$sut . '/.circleci/config.yml', 'build-test-deploy:');
          $test->assertFileDoesNotExist(static::$sut . '/.github/workflows/build-test-deploy.combined.yml');
          $test->assertFileDoesNotExist(static::$sut . '/.github/workflows/build-test-deploy.split.yml');
          $test->assertFileDoesNotExist(static::$sut . '/.circleci/config.split.yml');
          $test->assertFileDoesNotExist(static::$sut . '/tests/phpunit/CircleCiSplitConfigTest.php');
      }),
    ];
  }

}
