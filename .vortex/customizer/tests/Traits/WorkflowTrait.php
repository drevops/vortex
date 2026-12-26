<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Tests\Traits;

use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\Yaml;

/**
 * Checks GitHub Actions workflows against the permission and trigger rules.
 *
 * A workflow must declare a top-level 'permissions' that grants no write
 * scope, so every job starts from a read-only token and widens it itself. It
 * must not use the 'pull_request_target' trigger, which runs with a write
 * token and the repository secrets on pull requests from forks.
 */
trait WorkflowTrait {

  /**
   * Assert that every workflow in a directory follows the rules.
   *
   * @param string $dir
   *   The directory with the workflow files.
   */
  protected function assertWorkflowsFollowRules(string $dir): void {
    $files = glob($dir . '/*.yml') ?: [];

    foreach ($files as $file) {
      $this->assertSame([], static::workflowViolations(File::read($file)), sprintf('Workflow %s breaks the permission or trigger rules.', $file));
    }
  }

  /**
   * Find the rules that a workflow breaks.
   *
   * @param string $content
   *   The workflow YAML.
   *
   * @return string[]
   *   1 message per broken rule, or an empty array.
   */
  protected static function workflowViolations(string $content): array {
    $workflow = Yaml::parse($content);

    if (!is_array($workflow)) {
      return ['The workflow is not a YAML mapping.'];
    }

    $violations = [];

    if (!array_key_exists('permissions', $workflow)) {
      $violations[] = 'The workflow has no top-level "permissions".';
    }
    else {
      $scopes = static::workflowWriteScopes($workflow['permissions']);

      if ($scopes !== []) {
        $violations[] = sprintf('The top-level "permissions" grants write access: %s.', implode(', ', $scopes));
      }
    }

    if (in_array('pull_request_target', static::workflowTriggers($workflow['on'] ?? NULL), TRUE)) {
      $violations[] = 'The workflow uses the "pull_request_target" trigger.';
    }

    return $violations;
  }

  /**
   * List the scopes that a 'permissions' value grants write access to.
   *
   * @param mixed $permissions
   *   A 'permissions' value: a scope map or a 'read-all' or 'write-all'
   *   shorthand.
   *
   * @return string[]
   *   The scopes with write access, or 'write-all'.
   */
  protected static function workflowWriteScopes(mixed $permissions): array {
    if ($permissions === 'write-all') {
      return ['write-all'];
    }

    if (!is_array($permissions)) {
      return [];
    }

    return array_keys(array_filter($permissions, fn(mixed $access): bool => $access === 'write'));
  }

  /**
   * List the event names that an 'on' value triggers on.
   *
   * @param mixed $on
   *   An 'on' value: an event name, a list of event names or an event map.
   *
   * @return string[]
   *   The event names.
   */
  protected static function workflowTriggers(mixed $on): array {
    if (is_string($on)) {
      return [$on];
    }

    if (!is_array($on)) {
      return [];
    }

    return array_is_list($on) ? array_map(strval(...), $on) : array_map(strval(...), array_keys($on));
  }

}
