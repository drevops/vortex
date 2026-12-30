<?php

declare(strict_types=1);

/**
 * Shared recorder for Vortex documentation videos.
 *
 * Each per-video script constructs an instance of this class and orchestrates
 * a sequence of calls (workspace, bootstrap, record, postprocess, render,
 * install). The class is intentionally self-contained: no framework, no
 * composer dependencies.
 */
final class VideoRecorder {

  public const TERMINAL_WIDTH = 140;

  public const TERMINAL_HEIGHT = 42;

  /** Poster timestamp for the install recording (captures the welcome banner). */
  public const POSTER_TIMESTAMP_MS = 2000;

  /** Poster timestamp for command videos that spend their first seconds bootstrapping inside Docker. */
  public const POSTER_TIMESTAMP_MS_LATE = 30000;

  public const LINE_HEIGHT = '1.1';

  /**
   * Height the renderer draws a character at, in column widths.
   *
   * Passed to the renderer, so this is the value it uses rather than a copy of
   * it.
   */
  public const FONT_SIZE = '1.67';

  /**
   * Recorded output markers, keyed by the category they are reported under.
   *
   * A command that fails inside a recording still leaves asciinema exiting
   * zero, so a failure is only visible in the text the command printed.
   */
  public const ISSUE_PATTERNS = [
    'error' => '#\berrors?\b|✖|✗#iu',
    'warning' => '#\bwarn(?:ing|ings|s)?\b#i',
    'failure' => '#\bfail(?:ed|ing|s|ure|ures)?\b#i',
  ];

  /**
   * Fragments removed from a line before it is matched against ISSUE_PATTERNS.
   *
   * Paths, URLs, package names and command line options embed the marker words
   * in identifiers ('symfony/error-handler',
   * '--no-error-on-unmatched-pattern'), and tools report a clean run with an
   * explicit zero count ('0 errors', 'warnings: 0').
   */
  public const ISSUE_EXEMPT_PATTERNS = [
    // Match whole messages first, before the path pattern removes a part.
    // The authors of a package can deprecate every release that satisfies the
    // project's other dependencies.
    '#npm warn deprecated \S+: .*#',
    // The sanitizer reports every server on another host, such as the database
    // container of a local site.
    '#^Warning: The connection to the database server does not use TLS, .*#',
    '#https?://\S+#',
    '#\S+/\S+#',
    '#(?<!\S)-{1,2}[A-Za-z0-9][\w.=-]*#',
    '#\b(?:0|no)\s+(?:new\s+)?(?:errors?|warn(?:ing|ings|s)?|problems?|notices?|fail(?:ed|ures?)?)\b#i',
    '#\b(?:errors?|warn(?:ing|ings|s)?|problems?|notices?|fail(?:ed|ures?)?)\s*[:=]\s*0\b#i',
  ];

  /**
   * Return the rows that give a terminal of the given width a wanted shape.
   *
   * The renderer draws a cell one column wide and FONT_SIZE * LINE_HEIGHT
   * column widths tall, so a terminal's rendered aspect is
   * cols / (rows * FONT_SIZE * LINE_HEIGHT). Solving that for rows fixes the
   * shape of every recording to one number rather than to a pair that has to
   * be kept consistent by hand.
   *
   * @param int $cols
   *   Columns the terminal is recorded at.
   * @param float $aspect
   *   Wanted width divided by height.
   *
   * @return int
   *   Rows to record, rounded to the nearest whole row.
   */
  public static function rowsForAspect(int $cols, float $aspect): int {
    if ($cols < 1) {
      throw new InvalidArgumentException('Columns must be positive, got ' . $cols);
    }
    if ($aspect <= 0) {
      throw new InvalidArgumentException('Aspect must be positive, got ' . $aspect);
    }

    return max(1, (int) round($cols / ($aspect * (float) self::FONT_SIZE * (float) self::LINE_HEIGHT)));
  }

  public function __construct(
    public readonly string $project_root,
    public readonly string $docs_static_dir,
    public readonly string $renderer_script,
  ) {
    if (!is_dir($this->project_root)) {
      throw new RuntimeException("Project root not found: {$this->project_root}");
    }
    if (!is_dir($this->docs_static_dir)) {
      throw new RuntimeException("Docs static dir not found: {$this->docs_static_dir}");
    }
    if (!is_file($this->renderer_script)) {
      throw new RuntimeException("Renderer script not found: {$this->renderer_script}");
    }
  }

  /**
   * Verify required binaries are on PATH.
   *
   * @param array<string> $extra
   *   Extra binaries to require beyond the base set.
   */
  public function checkDependencies(array $extra = []): void {
    $required = array_values(array_unique(array_merge(
      ['asciinema', 'php', 'composer', 'npx', 'node'],
      $extra,
    )));

    $missing = array_values(array_filter($required, fn(string $cmd): bool => !$this->commandExists($cmd)));

    if ($missing !== []) {
      $this->fail('Missing required dependencies: ' . implode(', ', $missing));
      $this->note('Install commands:');
      $this->note('  brew install asciinema expect composer  # macOS');
      $this->note('  apt-get install asciinema expect-dev composer  # Ubuntu/Debian');
      throw new RuntimeException('Missing dependencies: ' . implode(', ', $missing));
    }

    $this->pass('All required dependencies present');
  }

  /**
   * Build customizer.phar from .vortex/customizer and copy it to $dest.
   */
  public function buildCustomizerPhar(string $dest): void {
    $source_dir = $this->project_root . '/.vortex/customizer';
    $built_phar = $source_dir . '/.build/customizer.phar';

    if (!is_dir($source_dir)) {
      throw new RuntimeException("Vortex customizer source not found: $source_dir");
    }

    $this->info('Building customizer.phar from source');
    $this->note("Source: $source_dir");

    $this->run(['composer', 'install'], $source_dir);
    $this->run(['composer', 'build'], $source_dir);

    if (!is_file($built_phar)) {
      throw new RuntimeException("Build completed but customizer.phar not found at $built_phar");
    }

    if (!copy($built_phar, $dest)) {
      throw new RuntimeException("Failed to copy customizer.phar to $dest");
    }

    $this->pass("customizer.phar built and copied to $dest");
  }

  /**
   * Run the install non-interactively into `$workspace/star_wars`.
   *
   * @param string $uri
   *   `--uri` value for the customizer (typically the project_root so that
   *   the in-development template is used as the source).
   *
   * @return string
   *   Path to the installed project directory ($workspace/star_wars).
   */
  public function runInstall(string $workspace, string $uri): string {
    $customizer = "$workspace/customizer.phar";
    if (!is_file($customizer)) {
      throw new RuntimeException("Vortex customizer not found in workspace: $customizer");
    }

    $this->info('Running the install non-interactively');
    $this->note("URI: $uri");

    $env = [
      'VORTEX_CUSTOMIZER_INSTALL_PROMPT_NAME' => 'Star Wars',
      'VORTEX_CUSTOMIZER_INSTALL_PROMPT_ORG' => 'Rebellion',
    ];

    $this->run([
      'php', 'customizer.phar', 'install',
      '--no-interaction',
      '--destination=star_wars',
      "--uri=$uri",
    ], $workspace, $env);

    $project_dir = "$workspace/star_wars";
    if (!is_dir($project_dir)) {
      throw new RuntimeException("The install did not produce a project at $project_dir");
    }

    $this->pass("Install completed; project at $project_dir");

    return $project_dir;
  }

  /**
   * Make a project install the in-tree tooling package.
   *
   * A new project gets 'drevops/vortex-tooling' from Packagist, which has no
   * version that matches the template's constraint before the first release.
   *
   * @param string $project_dir
   *   Path to the installed project.
   *
   * @todo Remove once drevops/vortex-tooling is published to packagist.
   */
  public function provideTooling(string $project_dir): void {
    $this->info('Providing the in-tree tooling package');

    $source = "$project_dir/.tooling-source";
    if (!is_dir($source) && !mkdir($source, 0o755, TRUE)) {
      throw new RuntimeException("Failed to create directory: $source");
    }

    foreach (['composer.json', 'src'] as $name) {
      $this->run(['cp', '-R', "{$this->project_root}/.vortex/tooling/$name", $source]);
    }

    $repository = ['type' => 'path', 'url' => '.tooling-source', 'options' => ['symlink' => FALSE, 'versions' => ['drevops/vortex-tooling' => '2.0.0-alpha1']]];

    $composer = json_decode((string) file_get_contents("$project_dir/composer.json"), TRUE, flags: JSON_THROW_ON_ERROR);
    $composer['repositories'][] = $repository;
    // Unpacking a large package into a mounted directory can exceed the limit.
    $composer['config']['process-timeout'] = 0;
    file_put_contents("$project_dir/composer.json", json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");

    $copy = 'COPY composer.json composer.* patches.lock.* .env* /app/';
    $this->replaceInFile("$project_dir/.docker/cli.dockerfile", $copy, $copy . "\nCOPY .tooling-source /app/.tooling-source");

    file_put_contents("$project_dir/.dockerignore", "\n!.tooling-source\n", FILE_APPEND);

    // The script installs the package from a directory 1 level down.
    $repository['url'] = '../.tooling-source';
    $json = json_encode($repository, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $install = 'composer_run --working-dir=vendor-temp install --no-dev --no-interaction';
    $this->replaceInFile("$project_dir/scripts/vortex-tooling.sh", $install, "composer_run --working-dir=vendor-temp config repositories.vortex-tooling --json '$json'\n$install");

    $this->pass('Tooling package provided');
  }

  /**
   * Pull the demo database into a project, whatever hosting it has.
   *
   * A pull from an origin sanitizes the copy in the project's containers, which
   * do not exist before the first build, so the copy stays raw.
   *
   * @param string $project_dir
   *   Path to the installed project.
   */
  public function pullDemoDatabase(string $project_dir): void {
    $this->info('Pulling the demo database');

    if (preg_match('#^VORTEX_DB_ORIGIN_URL_ADDRESS=(https://\S+)$#m', (string) file_get_contents("{$this->project_root}/.env"), $matches) !== 1) {
      throw new RuntimeException('The template has no address of a demo database in .env');
    }

    $env = preg_replace('/^VORTEX_DB_(PULL_FROM|ORIGIN|ORIGIN_URL_ADDRESS)=.*\R/m', '', (string) file_get_contents("$project_dir/.env"));
    file_put_contents("$project_dir/.env", rtrim((string) $env) . "\n\nVORTEX_DB_PULL_FROM=origin\nVORTEX_DB_ORIGIN=url\nVORTEX_DB_ORIGIN_URL_ADDRESS={$matches[1]}\n");

    $this->run(['./scripts/vortex-tooling.sh'], $project_dir);
    $this->run(['./vendor/bin/vortex', 'pull', 'db', '--raw'], $project_dir);

    $this->pass('Demo database pulled');
  }

  /**
   * Replace a text that a file has exactly once.
   */
  protected function replaceInFile(string $path, string $search, string $replacement): void {
    $content = (string) file_get_contents($path);

    if (substr_count($content, $search) !== 1) {
      throw new RuntimeException("Expected exactly 1 occurrence of '$search' in $path");
    }

    file_put_contents($path, str_replace($search, $replacement, $content));
  }

  /**
   * Run `ahoy fresh` in the given project directory.
   */
  public function runAhoyBuild(string $project_dir, string $compose_project_name): void {
    $this->info('Running ahoy fresh (silent, outside recording)');

    $env = [
      'AHOY_CONFIRM_RESPONSE' => '1',
      'AHOY_CONFIRM_WAIT_SKIP' => '1',
      'COMPOSE_PROJECT_NAME' => $compose_project_name,
    ];

    $this->run(['ahoy', 'fresh'], $project_dir, $env);

    $this->pass('ahoy fresh completed');
  }

  /**
   * Check whether at least one container with the given compose project name
   * is currently in 'running' state.
   */
  public function isDockerStackRunning(string $compose_project_name): bool {
    [$stdout, , $exit_code] = $this->runCapture([
      'docker', 'ps',
      '--filter', "name=$compose_project_name",
      '--filter', 'status=running',
      '--format', '{{.Names}}',
    ]);
    if ($exit_code !== 0) {
      return FALSE;
    }
    return trim($stdout) !== '';
  }

  /**
   * Tear down a persistent workspace left over from a previous --keep run.
   *
   * Brings the Docker stack down and clears build artifacts (via `ahoy
   * reset`) before removing the workspace directory, so volumes and the
   * network slot are released first.
   */
  public function teardownPersistentWorkspace(string $workspace, string $compose_project_name): void {
    if (!is_dir($workspace)) {
      return;
    }

    $this->info("Tearing down stale persistent workspace: $workspace");

    $project_dir = "$workspace/star_wars";
    if (is_dir($project_dir) && is_file("$project_dir/docker-compose.yml")) {
      $this->note('Running `ahoy reset` to release Docker resources');
      try {
        $this->run(
          ['ahoy', 'reset'],
          $project_dir,
          [
            'AHOY_CONFIRM_RESPONSE' => '1',
            'AHOY_CONFIRM_WAIT_SKIP' => '1',
            'COMPOSE_PROJECT_NAME' => $compose_project_name,
          ],
        );
      }
      catch (\Throwable $e) {
        $this->note('ahoy reset failed (non-fatal): ' . $e->getMessage());
      }
    }

    $this->info("Removing workspace: $workspace");
    $this->rmrf($workspace);
  }

  /**
   * Run asciinema rec against a target command, producing an asciicast v2 JSON file.
   *
   * @param string $cwd
   *   The cwd for asciinema (and therefore for the recorded command).
   * @param string $cast_path
   *   Output cast file path.
   * @param string $command
   *   Command to record. Passed verbatim to asciinema --command.
   * @param string $title
   *   Display title embedded in the asciicast header.
   * @param array<string,string> $env
   *   Additional env vars to merge into the asciinema process environment.
   */
  public function recordSession(string $cwd, string $cast_path, string $command, string $title, array $env = [], ?int $cols = NULL, ?int $rows = NULL): void {
    $w = $cols ?? self::TERMINAL_WIDTH;
    $h = $rows ?? self::TERMINAL_HEIGHT;
    $size = "{$w}x{$h}";

    $this->info('Recording asciinema session');
    $this->note("cwd: $cwd");
    $this->note("size: $size");
    $this->note("title: $title");
    $this->note("command: $command");
    $this->note("output: $cast_path");

    $this->run([
      'asciinema', 'rec',
      "--window-size=$size",
      '--output-format=asciicast-v2',
      "--title=$title",
      "--command=$command",
      '--overwrite',
      $cast_path,
    ], $cwd, $env);

    if (!is_file($cast_path)) {
      throw new RuntimeException("Recording produced no cast file at $cast_path");
    }

    $this->pass('Recording complete');
  }

  /**
   * Post-process a recorded cast:
   *   - Replace the workspace path with /home/user/demo.
   *   - Replace the project root path with /home/user/vortex.
   *   - Strip any leftover /Users/<name>/ user-home references.
   */
  public function postprocessCast(string $cast_path, ?string $workspace = NULL): void {
    if (!is_file($cast_path)) {
      throw new RuntimeException("Cast file not found: $cast_path");
    }

    $this->info('Post-processing cast');

    $lines = file($cast_path, FILE_IGNORE_NEW_LINES);
    if ($lines === FALSE || count($lines) < 2) {
      throw new RuntimeException("Cast file is empty or malformed: $cast_path");
    }

    $contents = implode("\n", $lines) . "\n";

    if ($workspace !== NULL && $workspace !== '') {
      $contents = str_replace($workspace, '/home/user/demo', $contents);
      $workspace_json = json_encode($workspace);
      $demo_json = json_encode('/home/user/demo');
      if (is_string($workspace_json) && $workspace_json !== '' && is_string($demo_json)) {
        $contents = str_replace($workspace_json, $demo_json, $contents);
      }
    }

    $contents = str_replace($this->project_root, '/home/user/vortex', $contents);
    $project_root_json = json_encode($this->project_root);
    $vortex_json = json_encode('/home/user/vortex');
    if (is_string($project_root_json) && $project_root_json !== '' && is_string($vortex_json)) {
      $contents = str_replace($project_root_json, $vortex_json, $contents);
    }

    $contents = preg_replace('#/Users/[^/]+/#', '/home/user/', $contents);
    if ($contents === NULL) {
      throw new RuntimeException("Failed to anonymise user paths in cast: $cast_path");
    }

    $contents = preg_replace('#(/user/reset/\d+/\d+/)[A-Za-z0-9_-]+(/login)#', '$1[REDACTED]$2', $contents);
    if ($contents === NULL) {
      throw new RuntimeException("Failed to redact login tokens in cast: $cast_path");
    }

    $contents = $this->redactSecrets($contents);

    if (file_put_contents($cast_path, $contents) === FALSE) {
      throw new RuntimeException("Failed to write postprocessed cast: $cast_path");
    }

    $this->pass('Cast post-processed');
  }

  /**
   * Mask credential-like secrets in cast contents with a fixed placeholder.
   *
   * Recorded command output can surface real secrets - for example a
   * 'VORTEX_COMPOSER_PACKAGE_TOKEN' replayed verbatim by a cached Docker build layer, or a
   * token printed by a provisioning step. Published demos must never embed
   * real credentials, so recognised token formats and the literal values of
   * sensitive environment variables are masked before the cast is rendered to
   * SVG and PNG.
   */
  protected function redactSecrets(string $contents): string {
    $placeholder = 'XXXXX';

    $patterns = [
      // GitHub personal access, OAuth, user-to-server, server-to-server and
      // refresh tokens (for example 'ghp_...', 'gho_...').
      '#\bgh[oprsu]_[A-Za-z0-9]{36,255}#',
      // GitHub fine-grained personal access tokens ('github_pat_...').
      '#\bgithub_pat_[A-Za-z0-9_]{22,255}#',
      // AWS access key identifiers.
      '#\b(?:AKIA|ASIA)[A-Z0-9]{16}#',
    ];

    $masked = preg_replace($patterns, $placeholder, $contents);
    if ($masked === NULL) {
      throw new RuntimeException('Failed to mask secret token patterns in cast');
    }

    // Defence in depth: mask the literal values of sensitive environment
    // variables when set, catching tokens whose format the patterns above do
    // not recognise. Short values are skipped to avoid mangling innocuous text.
    foreach (['VORTEX_COMPOSER_PACKAGE_TOKEN', 'GITHUB_TOKEN', 'VORTEX_CONTAINER_REGISTRY_PASS'] as $name) {
      $value = getenv($name);
      if (is_string($value) && strlen($value) >= 8) {
        $masked = str_replace($value, $placeholder, $masked);
      }
    }

    return $masked;
  }

  /**
   * Multiply every event timestamp by $factor (< 1 speeds up, > 1 slows down).
   * Used to make recorded command demos playable in less wall-clock time.
   */
  public function applyTimeScale(string $cast_path, float $factor): void {
    if (!is_file($cast_path)) {
      throw new RuntimeException("Cast file not found: $cast_path");
    }
    if ($factor <= 0) {
      throw new RuntimeException("applyTimeScale factor must be > 0, got $factor");
    }

    $this->info("Applying time scale {$factor}x to cast");

    $lines = file($cast_path, FILE_IGNORE_NEW_LINES);
    if ($lines === FALSE || count($lines) < 2) {
      throw new RuntimeException("Cast file is empty or malformed: $cast_path");
    }

    $output = [$lines[0]];
    for ($i = 1, $n = count($lines); $i < $n; $i++) {
      $line = trim($lines[$i]);
      if ($line === '') {
        continue;
      }
      $event = json_decode($line, TRUE);
      if (!is_array($event) || !isset($event[0]) || !is_numeric($event[0])) {
        $output[] = $lines[$i];
        continue;
      }
      $event[0] = round(((float) $event[0]) * $factor, 6);
      $output[] = json_encode($event, JSON_UNESCAPED_SLASHES);
    }

    if (file_put_contents($cast_path, implode("\n", $output) . "\n") === FALSE) {
      throw new RuntimeException("Failed to write time-scaled cast: $cast_path");
    }

    $this->pass("Cast time-scaled by {$factor}x");
  }

  /**
   * Decode a cast into the plain text the recorded terminal displayed.
   */
  public function castToText(string $cast_path): string {
    if (!is_file($cast_path)) {
      throw new RuntimeException("Cast file not found: $cast_path");
    }

    $lines = file($cast_path, FILE_IGNORE_NEW_LINES);
    if ($lines === FALSE || count($lines) < 2) {
      throw new RuntimeException("Cast file is empty or malformed: $cast_path");
    }

    // The whole stream is joined before it is stripped, because an escape
    // sequence can be split across two recorded events and is only contiguous
    // once they are concatenated.
    $text = '';
    foreach (array_slice($lines, 1) as $line) {
      $line = trim($line);

      if ($line === '') {
        continue;
      }

      $event = json_decode($line, TRUE);

      // Only 'o' events carry terminal output; 'i' and 'r' events carry input
      // and resizes.
      if (is_array($event) && ($event[1] ?? '') === 'o' && isset($event[2])) {
        $text .= (string) $event[2];
      }
    }

    return $this->stripAnsi($text);
  }

  /**
   * Remove the escape sequences that color and position recorded output.
   */
  protected function stripAnsi(string $text): string {
    $patterns = [
      // Operating system commands, such as the window title.
      '#\x1b\][^\x07\x1b]*(?:\x07|\x1b\\\\)#',
      // Control sequence introducer, covering colors and cursor movement.
      '#\x1b\[[0-9;?]*[ -/]*[@-~]#',
      // Two-character escapes left between the sequences above.
      '#\x1b[@-Z\\\\-_]#',
    ];

    $stripped = preg_replace($patterns, '', $text);
    if ($stripped === NULL) {
      throw new RuntimeException('Failed to strip ANSI sequences from cast text');
    }

    // ISSUE_PATTERNS needs the 'u' modifier to carry '✖', and a 'u' pattern
    // returns FALSE rather than no-match on invalid UTF-8, which would hide
    // every marker on the offending line.
    $stripped = mb_scrub($stripped, 'UTF-8');

    // A carriage return redraws the current line, so each redraw becomes its
    // own line rather than overwriting the text that was already recorded.
    return str_replace(["\r\n", "\r"], "\n", $stripped);
  }

  /**
   * Write the plain text transcript of a cast and return its contents.
   */
  public function writeTranscript(string $cast_path, string $transcript_path): string {
    $text = $this->castToText($cast_path);

    $dir = dirname($transcript_path);
    if (!is_dir($dir) && !mkdir($dir, 0o755, TRUE) && !is_dir($dir)) {
      throw new RuntimeException("Failed to create transcript directory: $dir");
    }

    if (file_put_contents($transcript_path, $text) === FALSE) {
      throw new RuntimeException("Failed to write transcript: $transcript_path");
    }

    $this->pass("Transcript written: $transcript_path");

    return $text;
  }

  /**
   * Find the lines of recorded output that report an error or a warning.
   *
   * @return array<int,array{line:int,category:string,text:string}>
   */
  public function findIssues(string $text): array {
    $issues = [];

    foreach (explode("\n", $text) as $index => $line) {
      $line = trim($line);

      if ($line === '') {
        continue;
      }

      $probe = preg_replace(self::ISSUE_EXEMPT_PATTERNS, ' ', $line);
      if ($probe === NULL) {
        throw new RuntimeException('Failed to apply issue exemptions to recorded output');
      }

      foreach (self::ISSUE_PATTERNS as $category => $pattern) {
        if (preg_match($pattern, $probe) === 1) {
          $issues[] = ['line' => $index + 1, 'category' => $category, 'text' => $line];

          break;
        }
      }
    }

    return $issues;
  }

  /**
   * Report the issues found in recorded output and fail when there are any.
   *
   * A published demo is a claim that the command runs clean, so a recording
   * that reports an error, a warning or a failure is not rendered.
   */
  public function assertNoIssues(string $name, string $text): void {
    $issues = $this->findIssues($text);

    if ($issues === []) {
      $this->pass("No errors, warnings or failures recorded in '$name'");

      return;
    }

    $grouped = [];
    foreach ($issues as $issue) {
      $key = $issue['category'] . '|' . $issue['text'];
      $grouped[$key] ??= ['line' => $issue['line'], 'category' => $issue['category'], 'text' => $issue['text'], 'count' => 0];
      $grouped[$key]['count']++;
    }

    $this->fail(sprintf("Recorded '%s' output reports %d issue line(s), %d unique:", $name, count($issues), count($grouped)));

    foreach ($grouped as $issue) {
      $repeat = $issue['count'] > 1 ? sprintf(' (x%d)', $issue['count']) : '';
      $this->note(sprintf('line %d [%s]%s %s', $issue['line'], $issue['category'], $repeat, $this->truncate($issue['text'])));
    }

    throw new RuntimeException(sprintf("Refusing to render '%s': fix the reported lines at the command that emits them and re-record", $name));
  }

  /**
   * Shorten a reported line to keep the issue report readable.
   */
  protected function truncate(string $text, int $length = 160): string {
    return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 3) . '...' : $text;
  }

  /**
   * Render the cast to an animated SVG via svg-term-render.js.
   */
  public function renderSvg(string $cast_path, string $svg_path): void {
    $this->info("Rendering SVG: $svg_path");

    $this->run([
      'node',
      $this->renderer_script,
      $cast_path,
      $svg_path,
      '--line-height', self::LINE_HEIGHT,
      '--font-size', self::FONT_SIZE,
    ]);

    if (!is_file($svg_path)) {
      throw new RuntimeException("SVG render produced no file: $svg_path");
    }

    $this->pass("SVG rendered: $svg_path");
  }

  /**
   * Inspect a cast file and return the timestamp of its last event in ms.
   */
  public function getCastDurationMs(string $cast_path): int {
    $handle = fopen($cast_path, 'r');
    if ($handle === FALSE) {
      throw new RuntimeException("Cannot read cast: $cast_path");
    }

    fgets($handle);
    $last_ts = 0.0;
    while (($line = fgets($handle)) !== FALSE) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      $event = json_decode($line, TRUE);
      if (is_array($event) && isset($event[0]) && is_numeric($event[0])) {
        $last_ts = (float) $event[0];
      }
    }
    fclose($handle);

    return (int) round($last_ts * 1000);
  }

  /**
   * Render a single frame to PNG (1280px wide).
   *
   * @param int|null $at_ms
   *   Cast timestamp (ms) to snapshot. NULL means the last frame of the cast.
   *   When omitted, falls back to POSTER_TIMESTAMP_MS.
   */
  public function renderPng(string $cast_path, string $png_path, ?int $at_ms = NULL): void {
    if ($at_ms === NULL) {
      $at = $this->getCastDurationMs($cast_path);
      $this->note("Using end-of-cast timestamp: {$at}ms");
    }
    else {
      $at = $at_ms;
    }

    $this->info("Rendering PNG poster (at {$at}ms): $png_path");

    $frame_svg = $png_path . '.svg';

    $this->run([
      'node',
      $this->renderer_script,
      $cast_path,
      $frame_svg,
      '--line-height', self::LINE_HEIGHT,
      '--font-size', self::FONT_SIZE,
      '--at', (string) $at,
    ]);

    $this->run([
      // 'sharp-cli' installs its executable as 'sharp'. Outside the docs
      // directory, 'npx' downloads the 'sharp' library, which has none.
      'npx', 'sharp',
      '-i', $frame_svg,
      '-o', $png_path,
      '-f', 'png',
      'resize', '1280',
    ], dirname($this->renderer_script));

    @unlink($frame_svg);

    if (!is_file($png_path)) {
      throw new RuntimeException("PNG render produced no file: $png_path");
    }

    $this->pass("PNG rendered: $png_path");
  }

  /**
   * Run a subprocess inheriting parent stdio. Throw on non-zero exit.
   *
   * @param array<string> $command
   *   Argv array; passed to proc_open verbatim.
   * @param string|null $cwd
   *   Working directory for the child.
   * @param array<string,string> $env_overrides
   *   Env vars merged on top of the current environment.
   */
  /**
   * Run a subprocess and capture stdout/stderr. Returns [stdout, stderr, exit_code].
   *
   * @param array<string> $command
   * @param array<string,string> $env_overrides
   *
   * @return array{0:string,1:string,2:int}
   */
  public function runCapture(array $command, ?string $cwd = NULL, array $env_overrides = []): array {
    $current_env = getenv();
    if (!is_array($current_env)) {
      $current_env = [];
    }
    $env = $env_overrides === [] ? NULL : array_merge($current_env, $env_overrides);

    $descriptors = [
      0 => ['file', '/dev/null', 'r'],
      1 => ['pipe', 'w'],
      2 => ['pipe', 'w'],
    ];

    $proc = proc_open($command, $descriptors, $pipes, $cwd, $env);
    if (!is_resource($proc)) {
      return ['', '', 1];
    }

    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit_code = proc_close($proc);

    return [$stdout, $stderr, $exit_code];
  }

  public function run(array $command, ?string $cwd = NULL, array $env_overrides = []): int {
    $current_env = getenv();
    if (!is_array($current_env)) {
      $current_env = [];
    }
    $env = $env_overrides === [] ? NULL : array_merge($current_env, $env_overrides);

    $pretty = implode(' ', array_map(fn($arg): string => escapeshellarg((string) $arg), $command));
    $this->note('Running: ' . $pretty . ($cwd !== NULL ? " (in $cwd)" : ''));

    $proc = proc_open($command, [], $pipes, $cwd, $env);
    if (!is_resource($proc)) {
      throw new RuntimeException("Failed to start: $pretty");
    }

    $exit_code = proc_close($proc);
    if ($exit_code !== 0) {
      throw new RuntimeException("Command failed (exit $exit_code): $pretty");
    }

    return $exit_code;
  }

  public function info(string $msg): void {
    fwrite(STDERR, "\033[0;34m[INFO]\033[0m $msg\n");
  }

  public function note(string $msg): void {
    fwrite(STDERR, "       $msg\n");
  }

  public function pass(string $msg): void {
    fwrite(STDERR, "\033[0;32m[ OK ]\033[0m $msg\n");
  }

  public function fail(string $msg): void {
    fwrite(STDERR, "\033[0;31m[FAIL]\033[0m $msg\n");
  }

  protected function commandExists(string $cmd): bool {
    $path = getenv('PATH');
    if (!is_string($path) || $path === '') {
      return FALSE;
    }
    foreach (explode(PATH_SEPARATOR, $path) as $dir) {
      if ($dir === '') {
        continue;
      }
      $candidate = $dir . DIRECTORY_SEPARATOR . $cmd;
      if (is_file($candidate) && is_executable($candidate)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  public function rmrf(string $path): void {
    if (is_link($path) || is_file($path)) {
      @unlink($path);
      return;
    }
    if (!is_dir($path)) {
      return;
    }
    $entries = scandir($path);
    if ($entries === FALSE) {
      return;
    }
    foreach ($entries as $entry) {
      if ($entry === '.' || $entry === '..') {
        continue;
      }
      $this->rmrf("$path/$entry");
    }
    @rmdir($path);
  }

}
