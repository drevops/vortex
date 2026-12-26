<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Utils;

/**
 * Edit the Claude Code project settings file.
 */
class ClaudeSettings {

  /**
   * Remove the rules that pre-approve the given Ahoy commands.
   *
   * The file is edited line by line so the rest of its formatting stays as
   * shipped. A missing file is left alone.
   *
   * @param string $file
   *   Path to the ".claude/settings.json" file.
   * @param array<int, string> $commands
   *   Ahoy command names, such as "test-unit".
   */
  public static function removeAhoyRules(string $file, array $commands): void {
    if (!is_file($file) || !is_readable($file)) {
      return;
    }

    $content = File::read($file);

    foreach ($commands as $command) {
      $content = preg_replace('/^\h*"Bash\(ahoy ' . preg_quote($command, '/') . '\)",?\h*\R/m', '', $content) ?? $content;
    }

    // Removing the last rule of a list leaves a comma before the closing
    // bracket.
    $content = preg_replace('/,(\h*\R\h*\])/', '$1', $content) ?? $content;

    File::dump($file, $content);
  }

}
