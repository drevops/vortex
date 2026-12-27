<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * The rules that find settings which weaken or break the data flow.
 *
 * The value is the name that people see, and use in 'VORTEX_CHECK_IGNORE'.
 */
enum Rule: string {

  // Real data can be sent to a depot that developers read.
  case DepotRaw = 'depot-raw';

  // The settings do not match any 1 data flow.
  case PresetsMixed = 'presets-mixed';

  // A depot exists, but the usual pull reads Production.
  case PullProduction = 'pull-production';

  // The newest copy in a depot is too old.
  case CopyStale = 'copy-stale';

  // A key can write to a depot where nothing pushes.
  case KeyTooWide = 'key-too-wide';

  // An environment has a key that its data flow does not give it.
  case AccessTooWide = 'access-too-wide';

  // The cache of CI would hold real data, and the repository is public.
  case CachePublic = 'cache-public';

  // The database of Production would come from an image.
  case ImageProduction = 'image-production';

  // The hosting and the project disagree on which environment is Production.
  case ProductionUnclear = 'production-unclear';

  // The project uses database images and has no registry depot.
  case ImageNoRegistry = 'image-no-registry';

  // The committed '.env' has a setting that is not allowed there.
  case EnvDangerous = 'env-dangerous';

  /**
   * Checks whether what the rule finds stops a command.
   *
   * @return bool
   *   TRUE for an error, FALSE for a warning, which can be ignored.
   */
  public function isError(): bool {
    return in_array($this, [self::CachePublic, self::ImageProduction, self::ImageNoRegistry, self::EnvDangerous], TRUE);
  }

  /**
   * Finds the names that 'VORTEX_CHECK_IGNORE' cannot have.
   *
   * @param list<string> $names
   *   The names in the variable.
   *
   * @return list<string>
   *   Every problem found.
   */
  public static function findIgnoreProblems(array $names): array {
    $problems = [];

    foreach ($names as $name) {
      $rule = self::tryFrom($name);

      if ($rule instanceof self && !$rule->isError()) {
        continue;
      }

      $allowed = array_column(array_filter(self::cases(), static fn(self $case): bool => !$case->isError()), 'value');
      $problems[] = $rule instanceof self
        ? sprintf('VORTEX_CHECK_IGNORE cannot have "%s", because it is an error and not a warning. Fix the setting that it is about.', $name)
        : sprintf('VORTEX_CHECK_IGNORE has an unknown warning "%s". Use %s.', Redactor::redactUrls($name), implode(', ', $allowed));
    }

    return $problems;
  }

}
