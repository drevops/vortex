<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Evals;

use AlexSkrypnyk\File\File;

/**
 * An agent that updates the project of a workspace with the skill.
 *
 * The agent runs in the sandbox of Claude Code: it has no network, and it
 * writes only to the project and to the temporary directory of the workspace.
 * It loads no settings, instructions, plugins or MCP servers of the current
 * user.
 */
final class UpdateAgent {

  /**
   * Longest run, in seconds.
   */
  const int TIMEOUT = 1800;

  /**
   * Time to stop after the longest run, in seconds.
   */
  const int GRACE = 15;

  const string PROMPT = <<<'PROMPT'
    Update Vortex in this project. Follow the skill in .claude/skills/update-consumer-vortex/SKILL.md. TAG is %s.

    This project is an isolated copy without a network, Docker or a Git remote, so these parts of the skill don't apply:

    - Phase 1: the installer is already downloaded and verified. Skip steps 2 and 3, and don't pull.
    - Phase 3: the project has no composer.lock. Don't run Composer.
    - Phase 5: stop after phase 4.

    Nobody can answer questions during this update.
    PROMPT;

  const string PROMPT_RESUMED = "\n\nPhases 1 to 3 are done and committed on the current branch, and their records exist. Continue from phase 4.";

  /**
   * Variables that tie the agent to a session it is started from.
   */
  const array SESSION_VARIABLES = ['CLAUDECODE', 'CLAUDE_CODE_ENTRYPOINT', 'CLAUDE_CODE_SESSION_ID', 'CLAUDE_CODE_SSE_PORT', 'CLAUDE_PROJECT_DIR'];

  /**
   * The running process.
   *
   * @var resource|null
   */
  protected $process;

  /**
   * Time of the start, in seconds.
   */
  protected float $started = 0;

  /**
   * Whether the agent reached the time limit.
   */
  protected bool $isTimedOut = FALSE;

  public function __construct(
    protected readonly string $root,
    protected readonly UpdateWorkspace $workspace,
    protected readonly UpdateCase $case,
    protected readonly UpdateOptions $options,
  ) {}

  /**
   * Start the agent in the background.
   */
  public function start(): void {
    $settings = $this->workspace->dir . '/settings.json';
    File::dump($settings, json_encode($this->settings(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");

    $command = [
      'claude',
      '--print',
      $this->prompt(),
      '--model=' . $this->options->model,
      '--max-budget-usd=' . $this->options->budget,
      '--output-format=stream-json',
      '--verbose',
      '--setting-sources=project',
      '--settings=' . $settings,
      '--strict-mcp-config',
      '--no-session-persistence',
      '--permission-mode=acceptEdits',
      '--permission-prompts=none',
      '--tools=Bash,Read,Edit,Write,Glob,Grep',
    ];

    $env = array_diff_key(getenv(), array_flip(self::SESSION_VARIABLES));
    $env['GIT_CONFIG_GLOBAL'] = $this->workspace->gitConfig();

    $process = proc_open($command, [['file', '/dev/null', 'r'], ['file', $this->transcript(), 'w'], ['file', $this->workspace->dir . '/agent.log', 'w']], $pipes, $this->workspace->project, $env);

    if (!is_resource($process)) {
      throw new \RuntimeException('Unable to run "claude". Install Claude Code and log in.');
    }

    $this->process = $process;
    $this->started = microtime(TRUE);
  }

  /**
   * Check whether the agent works, and stop it after the time limit.
   */
  public function isRunning(): bool {
    if (!is_resource($this->process)) {
      return FALSE;
    }

    if (!proc_get_status($this->process)['running']) {
      proc_close($this->process);
      $this->process = NULL;

      return FALSE;
    }

    if ($this->seconds() > self::TIMEOUT + self::GRACE) {
      proc_terminate($this->process, 9);
    }
    elseif (!$this->isTimedOut && $this->seconds() > self::TIMEOUT) {
      $this->isTimedOut = TRUE;
      proc_terminate($this->process);
    }

    return TRUE;
  }

  /**
   * Stop the agent before it finishes.
   */
  public function stop(): void {
    if (is_resource($this->process)) {
      proc_terminate($this->process, 9);
      proc_close($this->process);
      $this->process = NULL;
    }
  }

  /**
   * Get the time since the start, in seconds.
   */
  public function seconds(): int {
    return (int) (microtime(TRUE) - $this->started);
  }

  /**
   * Read the outcome of a finished agent.
   *
   * @return array{error: string|null, cost: float, models: array<int, string>}
   *   The error is NULL when the agent finished its work.
   */
  public function outcome(): array {
    $outcome = self::parseTranscript((string) file_get_contents($this->transcript()));

    if ($this->isTimedOut) {
      $outcome['error'] = sprintf('The agent did not finish in %d minutes', self::TIMEOUT / 60);
    }

    return $outcome;
  }

  /**
   * Read the outcome from the messages that the agent printed.
   *
   * @param string $transcript
   *   JSON messages, 1 on each line.
   *
   * @return array{error: string|null, cost: float, models: array<int, string>}
   *   The error is NULL when the agent finished its work.
   */
  public static function parseTranscript(string $transcript): array {
    $result = NULL;

    foreach (explode("\n", $transcript) as $line) {
      $message = json_decode($line, TRUE);
      if (is_array($message) && ($message['type'] ?? NULL) === 'result') {
        $result = $message;
      }
    }

    if ($result === NULL) {
      return ['error' => 'The agent returned no result, see agent.log', 'cost' => 0.0, 'models' => []];
    }

    $subtype = is_string($result['subtype'] ?? NULL) ? $result['subtype'] : 'unknown';
    $is_error = ($result['is_error'] ?? FALSE) !== FALSE || $subtype !== 'success';
    $message = is_string($result['result'] ?? NULL) ? strtok($result['result'], "\n") : FALSE;
    $cost = $result['total_cost_usd'] ?? 0;
    $models = $result['modelUsage'] ?? [];

    return [
      'error' => $is_error ? sprintf('The agent stopped with an error: %s', $message !== FALSE ? $message : $subtype) : NULL,
      'cost' => is_numeric($cost) ? (float) $cost : 0.0,
      'models' => is_array($models) ? array_map(strval(...), array_keys($models)) : [],
    ];
  }

  /**
   * Build the settings of the agent.
   *
   * @return array<string, mixed>
   *   Settings of Claude Code.
   */
  public function settings(): array {
    // The agent must not find the expected results.
    $private = [$this->root . '/.vortex/tests', $this->root . '/.git'];

    return [
      'autoMemoryEnabled' => FALSE,
      'claudeMdExcludes' => self::parentInstructions($this->workspace->project),
      'permissions' => ['deny' => array_map(fn(string $path): string => sprintf('Read(/%s/**)', $path), $private)],
      'sandbox' => [
        'enabled' => TRUE,
        'failIfUnavailable' => TRUE,
        'autoAllowBashIfSandboxed' => TRUE,
        'allowUnsandboxedCommands' => FALSE,
        'filesystem' => [
          'allowWrite' => [$this->workspace->tmp()],
          'denyRead' => $private,
        ],
      ],
    ];
  }

  protected function prompt(): string {
    return sprintf(self::PROMPT, UpdateWorkspace::RELEASED_VERSION) . ($this->case->isResumed() ? self::PROMPT_RESUMED : '');
  }

  protected function transcript(): string {
    return $this->workspace->dir . '/transcript.jsonl';
  }

  /**
   * List the instruction files that Claude Code reads above a directory.
   *
   * @return array<int, string>
   *   Paths and patterns.
   */
  protected static function parentInstructions(string $dir): array {
    $paths = [];

    while ($dir !== dirname($dir)) {
      $dir = dirname($dir);
      $prefix = rtrim($dir, '/');

      foreach (['CLAUDE.md', 'CLAUDE.local.md', 'AGENTS.md', '.claude/**'] as $name) {
        $paths[] = $prefix . '/' . $name;
      }
    }

    return $paths;
  }

}
