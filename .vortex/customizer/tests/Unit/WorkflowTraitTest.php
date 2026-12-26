<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Unit;

use DrevOps\VortexCustomizer\Tests\Traits\WorkflowTrait;
use DrevOps\VortexCustomizer\Utils\File;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversNothing]
class WorkflowTraitTest extends UnitTestCase {

  use WorkflowTrait;

  #[DataProvider('dataProviderWorkflowViolations')]
  public function testWorkflowViolations(string $content, array $expected): void {
    $this->assertSame($expected, static::workflowViolations($content));
  }

  public static function dataProviderWorkflowViolations(): \Iterator {
    yield 'empty permissions' => [
      static::workflow("permissions: {}\n"),
      [],
    ];

    yield 'read-only scopes' => [
      static::workflow("permissions:\n  contents: read\n  pull-requests: read\n"),
      [],
    ];

    yield 'read-all shorthand' => [
      static::workflow("permissions: read-all\n"),
      [],
    ];

    yield 'missing permissions' => [
      static::workflow(''),
      ['The workflow has no top-level "permissions".'],
    ];

    yield 'write scopes' => [
      static::workflow("permissions:\n  contents: write\n  issues: read\n  pull-requests: write\n"),
      ['The top-level "permissions" grants write access: contents, pull-requests.'],
    ];

    yield 'write-all shorthand' => [
      static::workflow("permissions: write-all\n"),
      ['The top-level "permissions" grants write access: write-all.'],
    ];

    yield 'pull_request_target as an event name' => [
      "on: pull_request_target\npermissions: {}\njobs: {}\n",
      ['The workflow uses the "pull_request_target" trigger.'],
    ];

    yield 'pull_request_target in an event list' => [
      "on: [push, pull_request_target]\npermissions: {}\njobs: {}\n",
      ['The workflow uses the "pull_request_target" trigger.'],
    ];

    yield 'pull_request_target in an event map' => [
      "on:\n  pull_request_target:\n    types: [opened]\npermissions: {}\njobs: {}\n",
      ['The workflow uses the "pull_request_target" trigger.'],
    ];

    yield 'every rule broken' => [
      "on:\n  pull_request_target:\njobs: {}\n",
      [
        'The workflow has no top-level "permissions".',
        'The workflow uses the "pull_request_target" trigger.',
      ],
    ];

    yield 'not a mapping' => [
      "just a string\n",
      ['The workflow is not a YAML mapping.'],
    ];
  }

  #[DataProvider('dataProviderBaselineWorkflows')]
  public function testBaselineWorkflows(string $file): void {
    $this->assertSame([], static::workflowViolations(File::read($file)));
  }

  public static function dataProviderBaselineWorkflows(): \Iterator {
    $files = glob(__DIR__ . '/../Fixtures/handler_process/_baseline/.github/workflows/*.yml') ?: [];

    foreach ($files as $file) {
      yield basename($file) => [$file];
    }
  }

  protected static function workflow(string $permissions): string {
    return "on:\n  push:\n    branches: [main]\n" . $permissions . "jobs: {}\n";
  }

}
