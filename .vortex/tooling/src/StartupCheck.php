<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Refuses dangerous settings in the committed '.env'.
 *
 * Every developer, CI and every hosting environment shares that file.
 */
class StartupCheck {

  /**
   * Finds the settings that must not be in '.env'.
   *
   * @param array<string, string> $committed
   *   The variables in '.env', keyed by name.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  public static function findRefused(array $committed): array {
    $problems = [];

    foreach ($committed as $name => $value) {
      $reason = match (TRUE) {
        $name === 'VORTEX_YES' => 'it approves every command',
        $name === 'VORTEX_PROVISION_FROM' => 'it replaces the database on every deployment',
        // An empty value turns sanitizing off too, so only 1 is safe.
        preg_match('/^VORTEX_(?:(?:DB|FILES)\d*_EXPORT|PROVISION)_SANITIZE$/', $name) === 1 && $value !== '1' => 'any value but 1 leaves real data everywhere',
        default => NULL,
      };

      if ($reason !== NULL) {
        $problems[] = (new Finding(Rule::EnvDangerous, sprintf('%s is not allowed in .env: %s. Set it in the shell, .env.local, CI or hosting instead.', $name, $reason)))->describe();
      }
    }

    return $problems;
  }

}
