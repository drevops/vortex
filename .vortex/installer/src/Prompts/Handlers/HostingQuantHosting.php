<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Prompts\Handlers;

use DrevOps\VortexInstaller\Utils\Env;
use DrevOps\VortexInstaller\Utils\File;

/**
 * Turns the template into a Quant Hosting project.
 *
 * Not a prompt: it acts on the answer of the hosting provider prompt. The
 * template keeps the default stack and layout, and this handler produces the
 * Quant Hosting ones in 3 steps:
 * - process(): the files in the overlay directory replace the default stack
 *   before any other handler changes a file, so every later change applies to
 *   the Quant Hosting files.
 * - the 'HOSTING_QUANT_HOSTING' fences, resolved with every other token.
 * - postProcess(): the application moves into the application directory and
 *   the paths that refer to it are updated.
 */
class HostingQuantHosting extends AbstractHandler {

  /**
   * Directory in the template with the files of the Quant Hosting stack.
   */
  const OVERLAY_DIR = '.quant-hosting';

  /**
   * Directory of the application within the project.
   */
  const APP_DIR = 'src';

  /**
   * Files of the default stack that have no place in the Quant Hosting one.
   */
  const STACK_PATHS = [
    '.docker/cli.dockerfile',
    '.docker/nginx-drupal.dockerfile',
    '.docker/php.dockerfile',
    '.docker/config/cli',
    '.docker/config/nginx',
    '.docker/config/php',
  ];

  /**
   * Paths of the application, moved into the application directory.
   *
   * The web root is added to these at run time.
   */
  const APP_PATHS = [
    '.npmrc',
    '.prettierignore',
    '.prettierrc.json',
    '.stylelintrc.js',
    '.twig-cs-fixer.php',
    'behat.php',
    'composer.json',
    'composer.lock',
    'config',
    'drush',
    'eslint.config.mjs',
    'gherkinlint.json',
    'jest.config.js',
    'package-audit.jsonc',
    'package-lock.json',
    'package.json',
    'patches',
    'patches.lock.json',
    'phpcs.xml',
    'phpstan.neon',
    'phpunit.xml',
    'recipes',
    'rector.php',
    'tests',
  ];

  /**
   * {@inheritdoc}
   */
  public static function processWeight(): int {
    // After Webroot, which renames the web root directory, and before every
    // handler that changes a file of the stack.
    return 22;
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Quant Hosting processing';
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $t = $this->tmpDir;
    $overlay = $t . '/' . self::OVERLAY_DIR;

    if ($this->isSelected() && File::isDir($overlay)) {
      File::remove(array_map(fn(string $path): string => $t . '/' . $path, self::STACK_PATHS));

      // The overlay keeps the default name of the web root, which has been
      // renamed in the template by now.
      $w = $this->chosenWebroot();

      // Dotfiles are part of the overlay, so nothing is filtered out.
      foreach (File::scandir($overlay) as $file) {
        $path = File::toRelative($file, $overlay);
        if (str_starts_with($path, Webroot::WEB . '/')) {
          $path = $w . substr($path, strlen(Webroot::WEB));
        }

        $target = $t . '/' . $path;
        File::mkdir(dirname($target));
        File::rename($file, $target);
      }

      // The tooling defaults describe the default stack.
      Env::writeValueDotenv('VORTEX_DOCTOR_CONTAINER_SERVICES', 'cli database', $t . '/.env');
      Env::writeValueDotenv('VORTEX_LIGHTHOUSE_BASE_URL', 'http://cli', $t . '/.env');
      Env::writeValueDotenv('VORTEX_REFRESH_DB_APP_DIR', '/opt/drupal', $t . '/.env');
      Env::writeValueDotenv('VORTEX_FETCH_FILES_DIR', './' . self::APP_DIR . '/web/sites/default/files', $t . '/.env');
    }

    File::remove($overlay);
  }

  /**
   * {@inheritdoc}
   */
  public function postProcess(): void {
    if (!$this->isSelected()) {
      return;
    }

    $t = $this->tmpDir;
    $a = $t . '/' . self::APP_DIR;
    $w = $this->chosenWebroot();

    File::mkdir($a);

    foreach ([...self::APP_PATHS, $w] as $path) {
      if (File::exists($t . '/' . $path)) {
        File::rename($t . '/' . $path, $a . '/' . $path);
      }
    }

    // The web server and the CLI are the same service.
    self::replaceInFiles([$a . '/behat.php', $a . '/phpunit.xml'], ['http://nginx:8080' => 'http://cli']);
    self::replaceInFiles([
      $a . '/tests/phpunit/Drupal/EnvironmentSettingsTest.php',
      $a . '/' . $w . '/sites/default/includes/providers/settings.container.php',
    ], ["'^nginx\$'" => "'^cli\$'"]);

    // The audit workflow is not adapted to the application directory yet.
    $workflows = [
      $t . '/.github/workflows/build-test-deploy.yml',
      $t . '/.github/workflows/refresh-database.yml',
    ];

    // Tooling runs from the application directory on the host. Commands that
    // run inside the container, where the application directory is the working
    // directory, keep the path.
    self::replaceInFiles([$t . '/.ahoy.yml', ...$workflows], [
      '/(?<!cli )\.\/vendor\/bin\/vortex-/' => './' . self::APP_DIR . '/vendor/bin/vortex-',
    ]);

    // Location of the application within the container.
    self::replaceInFiles($workflows, [
      '/(?<![\w.])\/app\//' => '/opt/drupal/',
      'composer validate --strict' => 'composer --working-dir=' . self::APP_DIR . ' validate --strict',
      // Code coverage is switched on only for the commands that collect it.
      '-T cli vendor/bin/phpunit' => '-T cli php -d pcov.enabled=1 vendor/bin/phpunit',
    ]);

    self::replaceInFiles([$t . '/.ahoy.yml'], [
      // Commands run as the web server user, so the files they write to the
      // mounted codebase are not owned by root on the host.
      'docker compose exec $(env' => 'docker compose exec --user www-data -e HOME=/tmp $(env',
      // Code coverage is switched on only for the commands that collect it.
      'ahoy cli vendor/bin/phpunit' => 'ahoy cli php -d pcov.enabled=1 vendor/bin/phpunit',
      'ahoy up cli php nginx' => 'ahoy up cli',
    ]);

    self::replaceInFiles([$t . '/.gitignore', $t . '/.dockerignore'], [
      '/^(!?\/?)(' . preg_quote($w, '/') . '\/|recipes\/|drush\/|vendor$|node_modules$|composer\.lock$|patches\.lock\.json$)/m' => '$1' . self::APP_DIR . '/$2',
      // The override file is part of the project, so personal overrides get
      // another name.
      'docker-compose.override.yml' => 'docker-compose.local.yml',
    ]);

    // Directories listed in the guide for AI agents.
    self::replaceInFiles([$t . '/AGENTS.md'], [
      '/^- `(' . preg_quote($w, '/') . '\/|config\/default\/|patches\/)/m' => '- `' . self::APP_DIR . '/$1',
    ]);

    self::replaceInFiles([$t . '/renovate.json'], [
      '/"(!?)((?:composer|package)\.json)"/' => '"$1' . self::APP_DIR . '/$2"',
    ]);
  }

  /**
   * Check whether Quant Hosting is the chosen hosting provider.
   */
  protected function isSelected(): bool {
    return ($this->responses[HostingProvider::id()] ?? NULL) === HostingProvider::QUANT_HOSTING;
  }

  /**
   * Get the name of the web root directory chosen for the project.
   */
  protected function chosenWebroot(): string {
    $w = $this->responses[Webroot::id()] ?? NULL;

    return is_string($w) && $w !== '' ? $w : Webroot::WEB;
  }

  /**
   * Replace content in the files that exist.
   *
   * @param array<int, string> $files
   *   Paths to the files.
   * @param array<string, string> $replacements
   *   Replacements keyed by a string or a regular expression to search for.
   */
  protected static function replaceInFiles(array $files, array $replacements): void {
    foreach ($files as $file) {
      if (!File::isReadable($file)) {
        continue;
      }

      foreach ($replacements as $search => $replace) {
        File::replaceContentInFile($file, $search, $replace);
      }
    }
  }

}
