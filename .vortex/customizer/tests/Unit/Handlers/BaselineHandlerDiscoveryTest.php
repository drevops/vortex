<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit\Handlers;

use DrevOps\VortexCustomizer\Prompts\Handlers\Internal;
use DrevOps\VortexCustomizer\Form\TuiAdapter;
use DrevOps\VortexCustomizer\Form\VortexForm;
use DrevOps\VortexCustomizer\Process\Processor;
use DrevOps\VortexCustomizer\Utils\Config;
use DrevOps\VortexCustomizer\Utils\Converter;
use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\Git;
use DrevOps\VortexCustomizer\Utils\JsonManipulator;
use DrevOps\VortexCustomizer\Utils\Tui;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Internal::class)]
#[CoversClass(VortexForm::class)]
#[CoversClass(TuiAdapter::class)]
#[CoversClass(Processor::class)]
#[CoversClass(JsonManipulator::class)]
#[CoversClass(Converter::class)]
#[CoversClass(Env::class)]
#[CoversClass(File::class)]
#[CoversClass(Git::class)]
#[CoversClass(Tui::class)]
class BaselineHandlerDiscoveryTest extends AbstractHandlerDiscoveryTestCase {

  public static function dataProviderRunPrompts(): \Iterator {
    $expected_defaults = static::getExpectedDefaults();
    $expected_installed = static::getExpectedInstalled();
    yield 'defaults' => [
      [],
      $expected_defaults,
    ];
    yield 'installed project' => [
      [],
      $expected_installed,
      function (BaselineHandlerDiscoveryTest $test, Config $config): void {
        $test->stubComposerJsonValue('type', 'drupal-project');
        $test->stubComposerJsonValue('name', 'myproject_org/myproject');
        $test->stubVortexProject($config);
      },
    ];
    yield 'installed project - minimal' => [
      [],
      $expected_installed,
      function (BaselineHandlerDiscoveryTest $test, Config $config): void {
        $test->stubComposerJsonValue('name', 'myproject_org/myproject');
        $test->stubVortexProject($config);
      },
    ];
  }

}
