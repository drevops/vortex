<?php

namespace DrevOps\VortexCustomizer\Tests\Helpers;

class TuiOutput {

  const INSTALL_STARTING = 'Starting project installation';

  const INSTALL_DOWNLOADING = 'Downloading Vortex';

  const INSTALL_CUSTOMIZING = 'Customizing Vortex for your project';

  const INSTALL_PREPARING_DESTINATION = 'Preparing destination directory';

  const INSTALL_COPYING_FILES = 'Copying files to the destination directory';

  const INSTALL_PREPARING_DEMO = 'Preparing demo content';

  // Footer: handler-specific setup links.
  const FOOTER_SETUP_GHA = 'Setup GitHub Actions:';

  // Footer: Ready to build.
  const FOOTER_READY_TO_BUILD = 'Ready to build';

  const FOOTER_BUILD_THE_SITE = 'Build the site:';

  const FOOTER_AHOY_BUILD = 'ahoy build';

  // Footer: Installation complete.
  const FOOTER_FINISHED_INSTALLING = 'Finished installing Vortex';

  const FOOTER_GIT_ADD = 'git add -A';

  const FOOTER_GIT_COMMIT = 'git commit -m "Initial commit."';

  const INSTALL_ERROR_MISSING_GIT = 'Installation failed with an error: Missing required command: git.';

  const INSTALL_ERROR_MISSING_TAR = 'Installation failed with an error: Missing required command: tar.';

  const INSTALL_ERROR_MISSING_COMPOSER = 'Installation failed with an error: Missing required command: Composer.';

  const INSTALL_ERROR_DOWNLOAD_FAILED = 'Installation failed with an error: Failed to download Vortex.';

  const INSTALL_ERROR_PREFIX = 'failed with an error:';

  const INSTALL_ERROR_MACHINE_NAME_REJECTED = 'Installation failed with an error: Invalid value for field "machine_name"';

  /**
   * Mark constants as present (should contain in output).
   *
   * @param array<string> $constants
   *   Array of constant values.
   *
   * @return array<string>
   *   Array with '* ' prefix added to each constant.
   */
  public static function present(array $constants): array {
    return array_map(fn($c) => '* ' . $c, $constants);
  }

  /**
   * Mark constants as absent (should NOT contain in output).
   *
   * @param array<string> $constants
   *   Array of constant values.
   *
   * @return array<string>
   *   Array with '! ' prefix added to each constant.
   */
  public static function absent(array $constants): array {
    return array_map(fn($c) => '! ' . $c, $constants);
  }

}
