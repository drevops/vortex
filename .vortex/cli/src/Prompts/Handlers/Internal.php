<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Prompts\Handlers;

use AlexSkrypnyk\File\ContentFile\ContentFile;
use DrevOps\VortexCli\Utils\Config;
use DrevOps\VortexCli\Utils\Env;
use DrevOps\VortexCli\Utils\File;
use DrevOps\VortexCli\Utils\JsonManipulator;
use DrevOps\VortexCli\Utils\Strings;
use DrevOps\VortexCli\Utils\Yaml;

class Internal extends AbstractHandler {

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Internal processing';
  }

  public function discover(): null|string|bool|array {
    // Noop.
    return NULL;
  }

  public function process(): void {
    $t = $this->tmpDir;

    $version = (string) $this->config->get(Config::VERSION);

    $this->processDemoMode($this->responses, $t);

    // Replace version placeholders.
    File::replaceContentAsync([
      'VORTEX_VERSION_URLENCODED' => str_replace('-', '--', $version),
      'VORTEX_VERSION' => $version,
    ]);

    // Remove code required for Vortex maintenance.
    File::removeTokenAsync('VORTEX_DEV');

    // The CircleCI deploy filter is a single-line regex, so the Vortex-only
    // '*.x' branch deploy target cannot be wrapped in a line-based VORTEX_DEV
    // fence. Strip the inline alternative here instead.
    File::replaceContentAsync('|^[0-9]+\.x$', '');

    // A workflow job condition is a single-line expression, so the Vortex-only
    // template repository guard is stripped inline as well.
    File::replaceContentAsync(" && github.repository != 'drevops/vortex'", '');

    // Enable commented out code and process complex content transformations.
    File::replaceContentAsync(function (string $content, ContentFile $file) use ($t): string {
      // Remove all other comments.
      $content = File::removeToken($content, '#;', '#;');

      // Enable commented out code.
      $content = File::replaceContent($content, '##### ', '');

      // Process empty lines, but exclude specific files and directories.
      $ignore_empty_line_processing = [
        '/web/sites/default/default.settings.php',
        '/web/sites/default/default.services.yml',
        '/.docker/config/solr/config-set/',
        '/patches/',
      ];
      // A temporary directory with a trailing slash would strip the leading
      // slash that the exclusion paths start with. Windows returns mixed
      // separators, and the exclusion paths use '/'.
      $relative_path = '/' . ltrim(str_replace(rtrim(File::toForwardSlashes($t), '/'), '', File::toForwardSlashes($file->getPathname())), '/');
      $should_ignore = FALSE;
      foreach ($ignore_empty_line_processing as $item_path) {
        if (str_starts_with($relative_path, $item_path)) {
          $should_ignore = TRUE;
          break;
        }
      }

      if (!$should_ignore) {
        $content = File::collapseEmptyLines($content);
        if (in_array($file->getExtension(), ['yml', 'yaml'], TRUE)) {
          $content = Yaml::collapseFirstEmptyLinesInLiteralBlock($content);
        }
        $content = Strings::removeTrailingSpaces($content);
      }

      return $content;
    });

    if (file_exists($t . DIRECTORY_SEPARATOR . 'README.dist.md')) {
      rename($t . DIRECTORY_SEPARATOR . 'README.dist.md', $t . DIRECTORY_SEPARATOR . 'README.md');
    }

    // Remove Vortex internal files.
    File::remove($t . DIRECTORY_SEPARATOR . '.vortex');

    // The template at the installed reference, such as 'stable', can ship
    // maintenance skills in '.claude/skills'.
    File::remove($t . DIRECTORY_SEPARATOR . '.claude' . DIRECTORY_SEPARATOR . 'skills');

    File::remove($t . '/.github/FUNDING.yml');
    File::remove($t . 'CODE_OF_CONDUCT.md');
    File::remove($t . 'CONTRIBUTING.md');
    File::remove($t . 'LICENSE');
    File::remove($t . 'SECURITY.md');

    // Remove Vortex internal CircleCI configs.
    $files = glob($t . '/.circleci/vortex-*.yml');
    if ($files) {
      foreach ($files as $file) {
        @unlink($file);
      }
    }

    // Remove Vortex internal GHAs.
    $files = glob($t . '/.github/workflows/vortex-*.yml');
    if ($files) {
      foreach ($files as $file) {
        File::remove($file);
      }
    }

    // Remove private package from composer.json.
    // Also remove the path repository that points at the in-tree
    // .vortex/tooling package - consumer sites get drevops/vortex-tooling
    // from packagist instead.
    $composer_json_path = $t . DIRECTORY_SEPARATOR . 'composer.json';
    if (file_exists($composer_json_path)) {
      $content = file_get_contents($composer_json_path);
      $composer_json = json_decode((string) $content, FALSE);
      if ($composer_json !== NULL) {
        if (isset($composer_json->require->{'drevops/generic-private-package'})) {
          unset($composer_json->require->{'drevops/generic-private-package'});
        }

        if (isset($composer_json->repositories)) {
          $composer_json->repositories = array_values(array_filter($composer_json->repositories, fn($repo): bool => (!isset($repo->url) || !str_contains($repo->url, 'drevops/generic-private-package')) && (!isset($repo->type) || $repo->type !== 'path' || !isset($repo->url) || $repo->url !== '.vortex/tooling')));
        }

        file_put_contents($composer_json_path, json_encode($composer_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
      }
    }

    // Remove the Vortex maintenance plugin from the Claude Code settings: the
    // plugin is the '.vortex' directory, which consumer sites do not receive.
    $claude_settings_path = $t . '/.claude/settings.json';
    $cj = JsonManipulator::fromFile($claude_settings_path);
    if ($cj instanceof JsonManipulator) {
      $cj->removeSubNode('enabledPlugins', 'vortex@vortex');
      $cj->removeMainKeyIfEmpty('enabledPlugins');
      $cj->removeSubNode('extraKnownMarketplaces', 'vortex');
      $cj->removeMainKeyIfEmpty('extraKnownMarketplaces');
      file_put_contents($claude_settings_path, $cj->getContents());
    }

    // Execute all queued batch tasks from all handlers.
    File::runDirectoryTasks($this->config->get(Config::TMP));
  }

  protected function processDemoMode(array $responses, string $dir): void {
    $is_demo = $this->config->get(Config::IS_DEMO);

    if (is_null($is_demo)) {
      if ($responses[Starter::id()] !== Starter::LOAD_DATABASE_DEMO) {
        $is_demo = FALSE;
      }
      // Check if it should be enabled based on the provision type and database
      // download source.
      elseif ($responses[ProvisionType::id()] === ProvisionType::DATABASE) {
        $db_file_exists = file_exists(Env::get('VORTEX_DB_DIR', './.data') . DIRECTORY_SEPARATOR . Env::get('VORTEX_DB_FILE', 'db.sql'));
        $has_comment = File::contains($this->dstDir . '/.env', 'Override project-specific values for demonstration purposes');

        // Demo mode can only be used if the user selected a URL or a container
        // registry download source. This is because the demo mode would not
        // have access to integrations with providers to pull the database
        // from.
        if ($responses[DatabaseFetchSource::id()] === DatabaseFetchSource::URL) {
          // For a downloading from URL, demo mode is enabled if the database
          // file does not exist or if there is an explicit comment in the
          // destination .env file that indicates that this is a demo mode.
          $is_demo = !$db_file_exists || $has_comment;
        }
        elseif ($responses[DatabaseFetchSource::id()] === DatabaseFetchSource::CONTAINER_REGISTRY) {
          // For a downloading from container registry, demo mode is enabled if
          // there is an explicit comment in the destination .env file that
          // indicates that this is a demo mode.
          $is_demo = $has_comment;
        }
        else {
          // For any other download source, demo mode is not applicable.
          $is_demo = FALSE;
        }
      }
      else {
        // Not a database-driven provision type (a profile-driven), so demo is
        // not applicable.
        $is_demo = FALSE;
      }
    }

    if (!$is_demo) {
      File::removeTokenAsync('DEMO_MODE');
    }

    $this->config->set(Config::IS_DEMO, $is_demo);
  }

  /**
   * {@inheritdoc}
   */
  public function postInstall(): ?string {
    $output = '';

    if (!$this->isInstalled()) {
      $output .= PHP_EOL;
      $output .= 'Add and commit all files:' . PHP_EOL;
      $output .= '  cd ' . $this->config->getDst() . PHP_EOL;
      $output .= '  git add -A' . PHP_EOL;
      $output .= '  git commit -m "Initial commit."' . PHP_EOL;
      $output .= PHP_EOL;
    }

    return $output;
  }

}
