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

    $workflow_build = $t . '/.github/workflows/build-test-deploy.yml';
    $workflow_audit = $t . '/.github/workflows/audit.yml';
    $workflows = [
      $workflow_build,
      $t . '/.github/workflows/refresh-database.yml',
    ];

    // Tooling runs from the application directory on the host. Commands that
    // run inside a container, where the application directory is the working
    // directory, keep the path.
    self::replaceInFiles([$t . '/.ahoy.yml', $workflow_audit, ...$workflows], [
      '/(?<!cli |lighthouse )\.\/vendor\/bin\/vortex-/' => './' . self::APP_DIR . '/vendor/bin/vortex-',
    ]);

    // CI runs the code built into the image, so its Compose file replaces the
    // override file, which mounts the code from the host.
    self::replaceInFiles($workflows, [
      "  DOCKER_CONFIG: /tmp/.docker\n" => implode("\n", [
        '  DOCKER_CONFIG: /tmp/.docker',
        '  # CI runs the code built into the image, so its Compose file replaces the',
        '  # override file, which mounts the code from the host.',
        '  COMPOSE_FILE: docker-compose.yml:docker-compose.ci.yml',
        '  # The linters and the tests use Node.js and PCOV, which only the',
        '  # development stage of the application image has.',
        '  VORTEX_CI_APP_BUILD_TARGET: dev',
      ]) . "\n",
    ]);

    $install_step_end = "        env:\n          PACKAGE_TOKEN: \${{ secrets.PACKAGE_TOKEN }}\n\n";
    $npm_ci = " -T cli bash -c \"npm ci\"\n";

    // The image keeps only the compiled assets of the theme, so the packages
    // that the linters of the theme use are installed in the lint job.
    if (File::isReadable($workflow_build) && File::contains($workflow_build, 'Lint theme code with NodeJS linters')) {
      $lint_step = '      - name: Validate Composer configuration is normalized';
      self::replaceInFiles([$workflow_build], [
        $npm_ci . $install_step_end . $lint_step => $npm_ci . implode("\n", [
          '          # The image keeps only the compiled assets of the theme, so the',
          '          # packages its linters use are installed here.',
          '          if [ "${VORTEX_FRONTEND_BUILD_SKIP:-0}" != "1" ]; then',
          '            docker compose exec $(env | cut -f1 -d= | sed \'s/^/-e /\') -T cli bash -c "npm --prefix=\${WEBROOT}/themes/custom/\${DRUPAL_THEME} ci"',
          '          fi',
        ]) . "\n" . $install_step_end . $lint_step,
      ]);
    }

    // The web server starts with the production packages of the image.
    $provision_step = '      - name: Provision site';
    self::replaceInFiles([$workflow_build], [
      $npm_ci . $install_step_end . $provision_step => $npm_ci . implode("\n", [
        '          # The web server started with the production packages of the image.',
        '          # Drupal derives its cache key prefix from the set of packages, so',
        '          # the web server is reloaded to use the same caches as Drush.',
        '          docker compose exec -T cli apachectl graceful',
      ]) . "\n" . $install_step_end . $provision_step,
    ]);

    // The packages that are audited are in the application directory.
    self::replaceInFiles([$workflow_audit], [
      'composer audit --locked' => 'composer --working-dir=' . self::APP_DIR . ' audit --locked',
      '--report-type full)' => '--report-type full --directory ' . self::APP_DIR . ')',
      '[ -f package-audit.jsonc ] && args+=(--config package-audit.jsonc)' => '[ -f ' . self::APP_DIR . '/package-audit.jsonc ] && args+=(--config ' . self::APP_DIR . '/package-audit.jsonc)',
      'dir="${WEBROOT}/themes/' => 'dir="' . self::APP_DIR . '/${WEBROOT}/themes/',
      'composer-audit.json composer' => 'composer-audit.json composer ' . self::APP_DIR . '/composer.lock',
      "npm-audit.json npm\n" => 'npm-audit.json npm ' . self::APP_DIR . "/package-lock.json\n",
      'npm "${WEBROOT}/themes/' => 'npm "' . self::APP_DIR . '/${WEBROOT}/themes/',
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
   * Directory in which the handlers discover the values of a project.
   *
   * The handlers look for the files of the application, such as composer.json
   * and the configuration of the tools, in the root of a project. A Quant
   * Hosting project keeps them in the application directory, so the handlers
   * get a directory of links to the entries of both.
   *
   * @param string $dir
   *   The destination directory.
   *
   * @return string
   *   The directory of links for a Quant Hosting project, the destination
   *   directory for any other project.
   */
  public static function discoveryDir(string $dir): string {
    $app = $dir . '/' . self::APP_DIR;
    $compose = $dir . '/docker-compose.yml';

    if (!is_file($app . '/composer.json') || !is_file($compose) || !str_contains((string) file_get_contents($compose), 'x-quant-labels')) {
      return $dir;
    }

    $view = sys_get_temp_dir() . '/vortex-installer-discovery-' . md5($dir) . '-' . getmypid();

    // Another handler may have built the links already: build them again, as
    // the project may have changed since.
    static::removeDiscoveryDir($view);
    if (!@mkdir($view, 0700, TRUE)) {
      return $dir;
    }
    register_shutdown_function(static::removeDiscoveryDir(...), $view);

    // An entry of the project root takes precedence over an entry of the
    // application directory with the same name.
    foreach ([$dir, $app] as $source) {
      foreach (scandir($source) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..' || ($source === $dir && $entry === self::APP_DIR) || file_exists($view . '/' . $entry)) {
          continue;
        }

        if (!@symlink($source . '/' . $entry, $view . '/' . $entry)) {
          static::removeDiscoveryDir($view);

          return $dir;
        }
      }
    }

    return $view;
  }

  /**
   * Remove a directory of links made for the discovery.
   *
   * @param string $view
   *   Path to the directory.
   */
  protected static function removeDiscoveryDir(string $view): void {
    if (!is_dir($view)) {
      return;
    }

    foreach (scandir($view) ?: [] as $entry) {
      if ($entry === '.' || $entry === '..') {
        continue;
      }

      // On Windows, a link to a directory is removed as a directory: unlink()
      // refuses it. Neither call follows the link, so the target is kept.
      if (!@unlink($view . '/' . $entry)) {
        @rmdir($view . '/' . $entry);
      }
    }

    @rmdir($view);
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
