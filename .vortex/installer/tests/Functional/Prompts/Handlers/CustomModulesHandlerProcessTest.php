<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexInstaller\Prompts\Handlers\CustomModules;
use DrevOps\VortexInstaller\Prompts\Handlers\Services;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CustomModules::class)]
class CustomModulesHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'custom_modules_no_base' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[CustomModules::id()] = [CustomModules::SEARCH, CustomModules::NEWRELIC, CustomModules::DEMO];
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSutNotContains('_base')),
    ];
    yield 'custom_modules_no_demo' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[CustomModules::id()] = [CustomModules::BASE, CustomModules::SEARCH, CustomModules::NEWRELIC];
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertSutNotContains('_demo');
          $test->assertSutNotContains('counter_block');
          $test->assertDirectoryExists(static::$sut . '/recipes/page');
      }),
    ];
    yield 'custom_modules_no_newrelic' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[CustomModules::id()] = [CustomModules::BASE, CustomModules::SEARCH, CustomModules::DEMO];
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertSutNotContains('_newrelic');
          $test->assertSutNotContains('NewRelicBrowser');
      }),
    ];
    yield 'custom_modules_no_search' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[CustomModules::id()] = [CustomModules::BASE, CustomModules::NEWRELIC, CustomModules::DEMO];
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertSutNotContains('_search');
          $test->assertDirectoryExists(static::$sut . '/recipes/page');
          $test->assertFileDoesNotExist(static::$sut . '/tests/behat/features/search.feature');
      }),
    ];
    yield 'custom_modules_none' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): array => $test->prompts[CustomModules::id()] = []),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertSutNotContains('_base');
          $test->assertSutNotContains('_demo');
          $test->assertSutNotContains('_newrelic');
          $test->assertSutNotContains('_search');
          $test->assertDirectoryDoesNotExist(static::$sut . '/recipes/page');
      }),
    ];
    yield 'custom_modules_search_without_solr' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          // Search module selected but Solr service deselected - safety net
          // should force-remove search module.
          $test->prompts[CustomModules::id()] = [CustomModules::BASE, CustomModules::SEARCH, CustomModules::NEWRELIC, CustomModules::DEMO];
          $test->prompts[Services::id()] = [Services::CLAMAV, Services::REDIS];
          $test->prompts[AiCodeInstructions::id()] = TRUE;
      }),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->assertSutNotContains('_search');
          $test->assertDirectoryExists(static::$sut . '/recipes/page');
      }),
    ];
  }

}
