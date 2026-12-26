<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\AssignAuthorPr;
use DrevOps\VortexCustomizer\Prompts\Handlers\LabelMergeConflictsPr;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;
use DrevOps\VortexCustomizer\Tests\Support\Key;

#[CoversClass(AssignAuthorPr::class)]
#[CoversClass(LabelMergeConflictsPr::class)]
class PullRequestHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'auto assign pr - prompt' => [
      [AssignAuthorPr::id() => Key::ENTER],
      [AssignAuthorPr::id() => TRUE] + $expected_defaults,
    ];
    yield 'auto assign pr - discovery' => [
      [],
      [AssignAuthorPr::id() => TRUE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/assign-author.yml');
      },
    ];
    yield 'auto assign pr - discovery - removed' => [
      [],
      [AssignAuthorPr::id() => FALSE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
      },
    ];
    yield 'auto assign pr - discovery - non-Vortex' => [
      [],
      [AssignAuthorPr::id() => TRUE] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.github/workflows/assign-author.yml');
      },
    ];
    yield 'auto assign pr - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // No assign-author.yml workflow and not installed - fall back.
      },
    ];
    yield 'label merge conflicts - prompt' => [
      [LabelMergeConflictsPr::id() => Key::ENTER],
      [LabelMergeConflictsPr::id() => TRUE] + $expected_defaults,
    ];
    yield 'label merge conflicts - discovery' => [
      [],
      [LabelMergeConflictsPr::id() => TRUE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
        File::dump(static::$sut . '/.github/workflows/label-merge-conflict.yml');
      },
    ];
    yield 'label merge conflicts - discovery - removed' => [
      [],
      [LabelMergeConflictsPr::id() => FALSE] + $expected_installed,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        $test->stubVortexProject($config);
      },
    ];
    yield 'label merge conflicts - discovery - non-Vortex' => [
      [],
      [LabelMergeConflictsPr::id() => TRUE] + $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test, Config $config): void {
        File::dump(static::$sut . '/.github/workflows/label-merge-conflict.yml');
      },
    ];
    yield 'label merge conflicts - discovery - invalid' => [
      [],
      $expected_defaults,
      function (AbstractHandlerDiscoveryTestCase $test): void {
        // No label-merge-conflict.yml workflow and not installed - fall back.
      },
    ];
  }

}
