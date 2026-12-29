<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\CiProvider;
use DrevOps\VortexCustomizer\Prompts\Handlers\Codeql;
use DrevOps\VortexCustomizer\Prompts\Handlers\DataFlow;
use DrevOps\VortexCustomizer\Prompts\Handlers\Pipeline;
use DrevOps\VortexCustomizer\Tests\Support\Key;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\File;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Pipeline::class)]
class PipelineHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'pipeline - prompt' => [
      [Pipeline::id() => Key::ENTER],
      [Pipeline::id() => Pipeline::COMBINED] + $expected_defaults,
    ];
    yield 'pipeline - prompt - split' => [
      [DataFlow::id() => DataFlow::SANITIZED_PUSH_IMAGE, Pipeline::id() => Pipeline::SPLIT],
      [DataFlow::id() => DataFlow::SANITIZED_PUSH_IMAGE, Pipeline::id() => Pipeline::SPLIT] + $expected_defaults,
    ];
    yield 'pipeline - prompt - split without a database image' => [
      [DataFlow::id() => DataFlow::SANITIZED_PUSH, Pipeline::id() => Pipeline::SPLIT],
      'split',
    ];
    yield 'pipeline - prompt - combined with a database image' => [
      [DataFlow::id() => DataFlow::SANITIZED_PUSH_IMAGE, Pipeline::id() => Pipeline::COMBINED],
      'combined',
    ];
    yield 'pipeline - prompt - no CI provider' => [
      [CiProvider::id() => CiProvider::NONE],
      [CiProvider::id() => CiProvider::NONE, Codeql::id() => NULL, Pipeline::id() => NULL] + $expected_defaults,
    ];

    $image = "VORTEX_DB_STORAGE=image\nVORTEX_DB_PULL_FROM=depot2\n";
    $gha = [CiProvider::id() => CiProvider::GITHUB_ACTIONS, Codeql::id() => TRUE];
    $circleci = [CiProvider::id() => CiProvider::CIRCLECI];
    $discovered = [
      'gha combined' => [$gha, '.github/workflows/build-test-deploy.combined.yml', '', '', DataFlow::SANITIZED_PULL, Pipeline::COMBINED],
      'gha split' => [$gha, '.github/workflows/build-test-deploy.split.yml', '', $image, DataFlow::SANITIZED_PUSH_IMAGE, Pipeline::SPLIT],
      'gha split without a database image' => [$gha, '.github/workflows/build-test-deploy.split.yml', '', '', DataFlow::SANITIZED_PULL, Pipeline::COMBINED],
      'circleci combined' => [$circleci, '.circleci/config.yml', 'jobs:', '', DataFlow::SANITIZED_PULL, Pipeline::COMBINED],
      'circleci split' => [$circleci, '.circleci/config.yml', 'VORTEX_CI_IMAGE_REPOSITORY: docker.io/org/site-ci', $image, DataFlow::SANITIZED_PUSH_IMAGE, Pipeline::SPLIT],
    ];

    foreach ($discovered as $name => [$ci, $file, $content, $dotenv, $flow, $pipeline]) {
      yield 'pipeline - discovery - ' . $name => [
        [],
        [DataFlow::id() => $flow, Pipeline::id() => $pipeline] + $ci + $expected_installed,
        function (AbstractHandlerDiscoveryTestCase $test, Config $config) use ($file, $content, $dotenv): void {
          $test->stubVortexProject($config);
          File::dump(static::$sut . '/' . $file, $content);
          file_put_contents(static::$sut . '/.env', $dotenv);
        },
      ];
    }
  }

}
