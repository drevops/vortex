# Testing System Guide

## Overview

This directory holds **PHPUnit** integration tests that exercise complete
workflows in real Docker containers. Tests run against an actual Drupal site
with real database and services. Slow execution (~minutes).

## Setup

```bash
cd .vortex
ahoy install  # Install dependencies (run once)
```

## Commands

```bash
cd .vortex/tests

composer install         # Install dependencies
composer lint            # Run phpcs, phpstan, rector --dry-run
composer lint-fix        # Run rector, phpcbf
composer test            # Run both suites below
composer test-unit       # Unit suite, with coverage of the shipped test traits
composer test-functional # Functional suite, no coverage
```

The unit suite covers the test traits the template ships to consumer sites
(`web/modules/custom/ys_base/tests/src/Traits/`), which reach the autoloader
through a PSR-4 mapping in `composer.json`. Coverage is configured in
`phpunit.xml`; `test-unit` widens `pcov.directory` to the repository root
because those traits sit outside this directory.

## PHPUnit - Integration Testing Workflows

**Use when**: Changed ahoy commands, Docker setup, or need to test full
build/deploy workflow.

**References**:
- `vendor/alexskrypnyk/phpunit-helpers/README.md` - Test helpers, traits,
  assertions
- `vendor/alexskrypnyk/file/README.md` - File operations, batch processing

```bash
cd .vortex/tests
./vendor/bin/phpunit                          # All tests
./vendor/bin/phpunit --filter "TestClassName" # Specific test
```

### Site builds and CI batches

A site build takes 2 to 4 minutes in CI and is the largest part of the run
time. Before adding a workflow test, look for a test that already builds a
site with the same or compatible answers, and add a subtest to it. A subtest
that destroys the site, such as `subtestAhoyReset()`, goes last.

The slowest of the `p0` to `p5` groups sets the duration of the workflow.
After adding or moving a slow test, compare the `Run tests` step of the 6
jobs and keep them close to each other.

### cmd() Function

Combines `processRun()` + `assertProcessSuccessful()` + assertions:

```php
$this->cmd('ahoy drush cr');                    // Simple
$this->cmd('ahoy info', 'Project name');        // With assertion
$this->cmd('ahoy info', ['line1', 'line2']);    // Multiple
$this->cmd('ahoy reset', inp: ['y'], tio: 300); // Named params
```

### cmdFail() Function

```php
$this->cmdFail('ahoy lint-be', tio: 120);
```

### Output Prefixes

**CRITICAL**: If using ANY prefix, ALL strings must have prefixes.

- `+` exact match present
- `*` substring present
- `-` exact match absent
- `!` substring absent

```php
// ✅ All prefixed
$this->cmd('ahoy info', ['* Xdebug', '! Enabled']);

// ❌ Mixed - throws exception
$this->cmd('ahoy info', ['Xdebug', '! Enabled']);
```

### Cross-Platform File Operations

Use `AlexSkrypnyk\File\File` class:

```php
use AlexSkrypnyk\File\File;

File::mkdir($path);
File::dump($path, $content);
File::remove($path);
File::rmdir($path);
```

Use `self::$tmp` for temporary files (auto-cleaned).

## Update skill evals

`eval-update-skill` lets Claude Code update small projects with the
`update-consumer-vortex` skill and reports a pass rate for each case. The
runs cost money, so CI doesn't run them, and you ask the user before you
start them. See "Evaluate the update skill" in
`.vortex/docs/content/contributing/maintenance/template.mdx` for the cases,
the options and when to run them.

- `phpunit/Evals/UpdateCases.php` defines the cases: the 2 template
  versions, the project's change, the checks and a reference solution.
- `UpdateSkillEvalsTest` in the functional suite tests every case without an
  agent: the checks must fail before the solution and pass after it. Run it
  after you change a case.

## Shell script patterns

Shipped scripts follow a shared structure - see the Tooling package section
in [`.vortex/CLAUDE.md`](../CLAUDE.md#tooling-package).

## Test maintenance

When updating PHPUnit tests:

1. Update the test class.
2. Run `ahoy update-snapshots` from `.vortex/` (see Snapshots in
   `.vortex/CLAUDE.md`).
