<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Tests\Functional\Prompts\Handlers;

use DrevOps\VortexInstaller\Prompts\Handlers\CiProvider;
use DrevOps\VortexInstaller\Prompts\Handlers\DependencyUpdatesAutomerge;
use DrevOps\VortexInstaller\Prompts\Handlers\DependencyUpdatesProvider;
use DrevOps\VortexInstaller\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DependencyUpdatesProvider::class)]
#[CoversClass(DependencyUpdatesAutomerge::class)]
class DependencyUpdatesProviderHandlerProcessTest extends AbstractHandlerProcessTestCase {

  public static function dataProviderHandlerProcess(): \Iterator {
    yield 'deps_updates_provider_ci_gha' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[DependencyUpdatesProvider::id()] = DependencyUpdatesProvider::RENOVATEBOT_CI),
    ];
    yield 'deps_updates_provider_ci_circleci' => [
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $test->prompts[DependencyUpdatesProvider::id()] = DependencyUpdatesProvider::RENOVATEBOT_CI;
          $test->prompts[CiProvider::id()] = CiProvider::CIRCLECI;
      }),
    ];
    yield 'deps_updates_provider_app' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[DependencyUpdatesProvider::id()] = DependencyUpdatesProvider::RENOVATEBOT_APP),
    ];
    yield 'deps_updates_provider_none' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): string => $test->prompts[DependencyUpdatesProvider::id()] = DependencyUpdatesProvider::NONE),
    ];
    yield 'deps_updates_automerge_some' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): array => $test->prompts[DependencyUpdatesAutomerge::id()] = [DependencyUpdatesAutomerge::DRUPAL_CORE, DependencyUpdatesAutomerge::CI_TOOLS, DependencyUpdatesAutomerge::GITHUB_ACTIONS]),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $config = json_decode(File::read(static::$sut . '/renovate.json'), TRUE);
          $test->assertSame([
            'php-all-except-core-minor-patch' => FALSE,
            'php-drupal-core-minor-patch' => TRUE,
            'js-all-minor-patch' => FALSE,
            'container-images-all-major-minor-patch' => FALSE,
            'ci-tools-all-major-minor-patch' => TRUE,
            'ci-tools-renovate-major-minor-patch' => TRUE,
            'github-actions-all-major-minor-patch' => TRUE,
          ], array_column($config['packageRules'], 'automerge', 'groupSlug'));
      }),
    ];
    yield 'deps_updates_automerge_none' => [
      static::cw(fn(AbstractHandlerProcessTestCase $test): array => $test->prompts[DependencyUpdatesAutomerge::id()] = []),
      static::cw(function (AbstractHandlerProcessTestCase $test): void {
          $config = json_decode(File::read(static::$sut . '/renovate.json'), TRUE);
          $test->assertSame([
            'php-all-except-core-minor-patch' => FALSE,
            'php-drupal-core-minor-patch' => FALSE,
            'js-all-minor-patch' => FALSE,
            'container-images-all-major-minor-patch' => FALSE,
            'ci-tools-all-major-minor-patch' => FALSE,
            'ci-tools-renovate-major-minor-patch' => FALSE,
            'github-actions-all-major-minor-patch' => FALSE,
          ], array_column($config['packageRules'], 'automerge', 'groupSlug'));

          $groups = array_filter($config['packageRules'], fn(array $rule): bool => isset($rule['groupSlug']));
          $test->assertSame([
            'php-all-except-core-minor-patch' => '12 hours',
            'js-all-minor-patch' => '12 hours',
            'container-images-all-major-minor-patch' => '12 hours',
            'ci-tools-all-major-minor-patch' => '12 hours',
            'ci-tools-renovate-major-minor-patch' => '12 hours',
            'github-actions-all-major-minor-patch' => '12 hours',
          ], array_column($groups, 'minimumReleaseAge', 'groupSlug'));

          $lagoon = array_values(array_filter($config['packageRules'], fn(array $rule): bool => ($rule['matchPackageNames'] ?? []) === ['uselagoon/**']));
          $test->assertCount(1, $lagoon);
          $test->assertSame('0 days', $lagoon[0]['minimumReleaseAge']);
          $test->assertArrayNotHasKey('automerge', $lagoon[0]);

          $tooling = array_values(array_filter($config['packageRules'], fn(array $rule): bool => ($rule['matchPackageNames'] ?? []) === ['drevops/vortex-tooling']));
          $test->assertCount(1, $tooling);
          $test->assertSame('0 days', $tooling[0]['minimumReleaseAge']);
          $test->assertArrayNotHasKey('automerge', $tooling[0]);
      }),
    ];
  }

}
