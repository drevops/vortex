<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Utils;

/**
 * Helpers for reasoning about Vortex major versions.
 *
 * A single installer build serves one major line (for example, the 1.x build
 * resolves the latest 1.x release, the 2.x build resolves the latest 2.x
 * release). These helpers derive the major from the installer's own stamped
 * version and from an installed project, so the installer can both target the
 * right major and refuse cross-major operations.
 */
class Version {

  /**
   * Pattern matching the Vortex badge in a project README.
   *
   * The capture group holds the git reference the badge was stamped with, so
   * a README that matches is one a reference can be read from.
   */
  const BADGE_REGEX = '#badge/Vortex-(.+?)-65ACBC\.svg#';

  /**
   * SemVer releases published under a CalVer tag, keyed by the CalVer release.
   */
  const CALVER_RELEASES = [
    '24.8' => '1.23',
    '24.9' => '1.24',
    '24.10' => '1.25',
    '24.11' => '1.26',
    '25.1' => '1.27',
    '25.3' => '1.28',
    '25.4' => '1.29',
    '25.6' => '1.30',
    '25.7' => '1.31',
    '25.8' => '1.32',
    '25.10' => '1.33',
  ];

  /**
   * Reduce a release version to its major and minor numbers.
   *
   * @param string|null $version
   *   A version string such as "1.42.0" or "v1.42.0". A CalVer release is
   *   converted to the SemVer release it was published as.
   *
   * @return string|null
   *   The version, such as "1.42", or NULL when the string is not a release,
   *   for example a commit SHA or a branch name.
   */
  public static function minor(?string $version): ?string {
    if ($version === NULL || !preg_match('/^\s*v?(\d+)\.(\d+)\.\d+(?:[-+].*)?\s*$/', $version, $matches)) {
      return NULL;
    }

    $minor = $matches[1] . '.' . $matches[2];

    // A CalVer major is a 2-digit year.
    return self::CALVER_RELEASES[$minor] ?? ((int) $matches[1] < 24 ? $minor : NULL);
  }

  /**
   * Check whether a feature is newer than a project.
   *
   * Patch releases add no features, so only the major and minor numbers are
   * compared.
   *
   * @param string $added_after
   *   The last version published before the feature was added.
   * @param string|null $project
   *   The version the project runs.
   *
   * @return bool
   *   TRUE when the project's version is the same or older. FALSE when it is
   *   newer or either version is not a release.
   */
  public static function isNewFeature(string $added_after, ?string $project): bool {
    $feature_minor = self::minor($added_after);
    $project_minor = self::minor($project);

    return $feature_minor !== NULL && $project_minor !== NULL && version_compare($project_minor, $feature_minor, '<=');
  }

  /**
   * Extract the major version number from a version string.
   *
   * @param string|null $version
   *   A version string such as "1.40.0", "v2.0.0", "2.x-dev" or
   *   "1.0.0+2025.11.0". Unstamped or development values (for example
   *   "develop" or "@vortex-installer-version@") have no derivable major.
   *
   * @return int|null
   *   The major version number, or NULL when it cannot be determined.
   */
  public static function major(?string $version): ?int {
    if ($version === NULL) {
      return NULL;
    }

    return preg_match('/^\s*v?(\d+)\./', $version, $matches) ? (int) $matches[1] : NULL;
  }

  /**
   * Build a release tag prefix for a version's major (for example "1.").
   *
   * The trailing dot ensures "1." matches "1.40.0" but not "11.0.0".
   *
   * @param string|null $version
   *   A version string.
   *
   * @return string|null
   *   The dot-terminated major prefix, or NULL when the major is unknown.
   */
  public static function releasePrefix(?string $version): ?string {
    $major = self::major($version);

    return $major === NULL ? NULL : $major . '.';
  }

  /**
   * Extract the major version number from a Composer version constraint.
   *
   * @param string|null $constraint
   *   A constraint such as "^1.1.0", "~2.0" or "2.x-dev".
   *
   * @return int|null
   *   The first major version number in the constraint, or NULL.
   */
  public static function majorFromConstraint(?string $constraint): ?int {
    if ($constraint === NULL) {
      return NULL;
    }

    return preg_match('/(\d+)/', $constraint, $matches) ? (int) $matches[1] : NULL;
  }

  /**
   * Detect the Vortex reference an installed project was last installed from.
   *
   * The README badge records the reference of the installed release, which is
   * the only place the exact version is preserved: composer.json pins the
   * tooling package's major rather than the template's version. Shields.io
   * escapes a literal dash in the label as a double dash.
   *
   * @param string $dir
   *   The project directory.
   *
   * @return string|null
   *   The git reference, or NULL when the badge is absent or unreadable.
   */
  public static function detectProjectRef(string $dir): ?string {
    $readme = $dir . '/README.md';

    if (!File::isReadable($readme)) {
      return NULL;
    }

    $contents = File::read($readme);

    if (!preg_match(self::BADGE_REGEX, $contents, $matches)) {
      return NULL;
    }

    $ref = str_replace('--', '-', $matches[1]);

    return Validator::isGitRef($ref) ? $ref : NULL;
  }

  /**
   * Detect the Vortex major of an installed project from its composer.json.
   *
   * The project's pinned 'drevops/vortex-tooling' major is the provenance
   * signal: a 1.x project requires '^1', a 2.x project requires '^2'. When the
   * package is absent (a fresh directory or a pre-tooling project), the major
   * is undeterminable.
   *
   * @param string $dir
   *   The project directory.
   *
   * @return int|null
   *   The project's major, or NULL when it cannot be determined.
   */
  public static function detectProjectMajor(string $dir): ?int {
    $composer_json = $dir . '/composer.json';

    if (!File::isReadable($composer_json)) {
      return NULL;
    }

    $data = json_decode(File::read($composer_json), TRUE);
    if (!is_array($data)) {
      return NULL;
    }

    $constraint = $data['require']['drevops/vortex-tooling'] ?? NULL;

    return is_string($constraint) ? self::majorFromConstraint($constraint) : NULL;
  }

}
