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
        $name === 'VORTEX_PROVISION_COPIED_FROM' => 'it makes every deployment treat the database as a new copy',
        // An empty value turns sanitizing off too, so only 1 is safe. A push of
        // files reads the site's own files, but one of a database needs a copy.
        preg_match('/^VORTEX_(?:(?:DB|FILES)\d*_EXPORT|FILES\d*_PUSH|PROVISION)_SANITIZE$/', $name) === 1 && $value !== '1' => 'any value but 1 leaves real data everywhere',
        default => NULL,
      };

      if ($reason !== NULL) {
        $problems[] = (new Finding(Rule::EnvDangerous, sprintf('%s is not allowed in .env: %s. Set it in the shell, .env.local, CI or hosting instead.', $name, $reason)))->describe();
      }
    }

    return $problems;
  }

}
