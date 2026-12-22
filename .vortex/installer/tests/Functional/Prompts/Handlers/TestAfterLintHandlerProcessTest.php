<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\AiCodeInstructions;
use DrevOps\VortexInstaller\Prompts\Handlers\CiProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\ProvisionType;
use DrevOps\VortexInstaller\Prompts\Handlers\TestAfterLint;
use DrevOps\VortexInstaller\Utils\Yaml;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(TestAfterLint::class)]
class TestAfterLintHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'test_after_lint_gha' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->prompts[CiProvider::id()] = CiProvider::GITHUB_ACTIONS;
        $test->prompts[TestAfterLint::id()] = TRUE;
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSame(['fetch-database', 'lint'], static::ghaNeeds())),
    ];
    yield 'test_after_lint_gha_profile' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->prompts[CiProvider::id()] = CiProvider::GITHUB_ACTIONS;
        $test->prompts[ProvisionType::id()] = ProvisionType::PROFILE;
        $test->prompts[TestAfterLint::id()] = TRUE;
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSame('lint', static::ghaNeeds())),
    ];
    yield 'test_after_lint_circleci' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
        $test->prompts[AiCodeInstructions::id()] = TRUE;
        $test->prompts[TestAfterLint::id()] = TRUE;
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSame(['fetch-database', 'lint'], static::circleciRequires())),
    ];
    yield 'test_after_lint_circleci_profile' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
        $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
        $test->prompts[AiCodeInstructions::id()] = TRUE;
        $test->prompts[ProvisionType::id()] = ProvisionType::PROFILE;
        $test->prompts[TestAfterLint::id()] = TRUE;
      }),
      static::cw(fn(AbstractHandlerProcessTestCase $test) => $test->assertSame(['lint'], static::circleciRequires())),
    ];
  }

  /**
   * Get the dependencies of the 'build' job in the GitHub Actions workflow.
   */
  protected static function ghaNeeds(): mixed {
    $config = Yaml::parseFile(static::$sut . TestAfterLint::GHA_CONFIG);

    return $config['jobs']['build']['needs'] ?? NULL;
  }

  /**
   * Get the dependencies of the 'build' job in the CircleCI workflow.
   */
  protected static function circleciRequires(): mixed {
    $config = Yaml::parseFile(static::$sut . TestAfterLint::CIRCLECI_CONFIG);
    $builds = array_column($config['workflows']['commit']['jobs'], 'build');

    return $builds[0]['requires'] ?? NULL;
  }

}
