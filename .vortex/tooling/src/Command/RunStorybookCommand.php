<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Exception\RuntimeException as ProcessRuntimeException;
use Symfony\Component\Process\Process;

/**
 * Generates Storybook stories, serves them or builds the component library.
 */
#[AsCommand('run storybook', 'Develop components in Storybook, or build the component library')]
class RunStorybookCommand extends VortexCommand {

  /**
   * What the command can do.
   */
  const ACTIONS = ['dev', 'build', 'stories'];

  /**
   * The Drush command that generates the stories.
   *
   * Without '--force', it skips templates that are older than their stories.
   */
  const GENERATE = ['storybook:generate-all-stories', '--omit-server-url', '--force'];

  /**
   * Microseconds between 2 checks of the output of running programs.
   */
  const OUTPUT_DELAY = 100000;

  #[Setting('WEBROOT', 'Name of the web root directory')]
  protected string $webroot = 'web';

  #[Setting('DRUPAL_THEME', 'Name of the theme')]
  protected string $theme = '';

  #[Setting('VORTEX_STORYBOOK_DIR', "Directory with the Storybook configuration and its npm scripts. Empty for the theme's directory")]
  protected string $dir = '';

  #[Setting('VORTEX_STORYBOOK_STORIES_PATTERN', 'Pattern of the Twig story templates to watch. Empty for every one in the components directory')]
  protected string $storiesPattern = '';

  #[Setting('VORTEX_STORYBOOK_DEV_SCRIPT', 'npm script that starts the development server')]
  protected string $devScript = 'storybook';

  #[Setting('VORTEX_STORYBOOK_BUILD_SCRIPT', 'npm script that builds the component library')]
  protected string $buildScript = 'storybook-build';

  #[Setting('VORTEX_STORYBOOK_PORT', 'Port of the development server in the container')]
  protected int $port = 6006;

  #[Setting('VORTEX_HOST_STORYBOOK_PORT', 'Port of the development server on the host. Empty for the same port')]
  protected string $hostPort = '';

  #[Setting('STORYBOOK_SERVER_URL', 'URL of the site that renders stories for the development server. Empty for the first one in LOCALDEV_URL')]
  protected string $serverUrl = '';

  #[Setting('VORTEX_STORYBOOK_BUILD_SERVER_URL', 'URL of the site that renders stories for the component library. Empty for the site that serves it')]
  protected string $buildServerUrl = '';

  #[Setting('VORTEX_STORYBOOK_LIBRARY_PATH', 'Path that the component library is served at')]
  protected string $libraryPath = '/storybook';

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   * @param int $pollDelay
   *   Microseconds between 2 checks whether the development server is ready.
   */
  public function __construct(protected HttpClient $http = new HttpClient(), protected int $pollDelay = 1000000) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('action', InputArgument::OPTIONAL, 'What to do: dev serves the stories, build builds the component library, stories only generates the stories', '');
    $this->addArgument('arguments', InputArgument::IS_ARRAY, 'With dev, arguments of the development server, after --');
    $this->addOption('watch', NULL, InputOption::VALUE_NONE, 'With stories, generate them again whenever a template changes');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();
    $action = $this->getAction();

    if (!in_array($action, self::ACTIONS, TRUE)) {
      $problems[] = sprintf("Unknown action '%s'. Use 'dev', 'build' or 'stories'.", $action);
    }
    elseif ($action !== 'dev' && $this->getServerArguments() !== []) {
      $problems[] = sprintf("The action '%s' takes no arguments.", $action);
    }

    if ($action === 'dev' && $this->container->hasDocker()) {
      $problems[] = 'The development server runs in the container. Start it with "ahoy storybook".';
    }

    if ($this->dir === '') {
      $this->dir = sprintf('./%s/themes/custom/%s', $this->webroot, $this->theme);
    }

    if ($this->storiesPattern === '') {
      $this->storiesPattern = $this->dir . '/components/**/*.stories.twig';
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $action = $this->getAction();

    if ($action === 'dev') {
      $this->step('stop-server', 'Stop a development server that is still running', $this->stopServer(...));
    }

    $this->step('generate-stories', 'Generate the stories', fn(): string => $this->drush(...self::GENERATE));

    match ($action) {
      'dev' => $this->step('run-server', 'Run the development server', $this->runServer(...)),
      'build' => $this->step('build-library', 'Build the component library', $this->buildLibrary(...)),
      default => NULL,
    };

    if ($action === 'stories' && $this->input->getOption('watch') === TRUE) {
      $this->step('watch-stories', 'Generate the stories again when a template changes', $this->watchStories(...));
    }
  }

  /**
   * Gets the action.
   *
   * @return string
   *   The first argument of the command.
   */
  protected function getAction(): string {
    $action = $this->input->getArgument('action');

    return is_string($action) ? $action : '';
  }

  /**
   * Gets the arguments of the development server.
   *
   * @return list<string>
   *   The arguments.
   */
  protected function getServerArguments(): array {
    return array_values(array_filter((array) $this->input->getArgument('arguments'), is_string(...)));
  }

  /**
   * Stops the server and the watcher of an earlier run, which hold the port.
   */
  protected function stopServer(): void {
    foreach (['node .*storybook dev', 'node .*chokidar .*storybook:generate-all-stories'] as $pattern) {
      $this->capture(['pkill', '-f', $pattern]);
    }
  }

  /**
   * Builds the component library.
   */
  protected function buildLibrary(): void {
    $process = $this->runProcess($this->container->wrap($this->getNpmCommand($this->buildScript, $this->buildServerUrl)), $this->variables->all());

    if (!$process->isSuccessful()) {
      throw new \RuntimeException('Failed to build the Storybook application.');
    }

    $this->printNote(sprintf('Storybook library: %s%s', $this->getSiteUrl(), $this->libraryPath));
  }

  /**
   * Generates the stories whenever a template changes, until it is stopped.
   */
  protected function watchStories(): void {
    if (!$this->runProcess($this->container->wrap($this->getWatchCommand()), $this->variables->all())->isSuccessful()) {
      throw new \RuntimeException('Watching the templates failed.');
    }
  }

  /**
   * Runs the development server and the watcher until the server stops.
   */
  protected function runServer(): void {
    $server_url = $this->serverUrl === '' ? $this->getSiteUrl() : $this->serverUrl;
    $arguments = ['--', '--port', (string) $this->port, '--quiet', '--ci', ...$this->getServerArguments()];

    try {
      $watcher = $this->start($this->getWatchCommand());
      $server = $this->start([...$this->getNpmCommand($this->devScript, $server_url), ...$arguments]);
    }
    catch (ProcessRuntimeException $exception) {
      throw new \RuntimeException('Unable to start the Storybook development server.', 0, $exception);
    }

    try {
      $is_ready = $this->waitForServer($server, $watcher);

      while ($server->isRunning()) {
        // Checking a process also prints its new output.
        $watcher->isRunning();
        usleep(self::OUTPUT_DELAY);
      }
    }
    finally {
      $watcher->stop();
    }

    $exit_code = (int) $server->getExitCode();

    if (!$is_ready) {
      $exit_code === 0 ? $this->printNote('Storybook development server exited.') : throw new \RuntimeException('Storybook development server did not start.');
    }

    if ($exit_code !== 0) {
      throw new \RuntimeException(sprintf('Storybook development server stopped with exit code %d.', $exit_code), $exit_code);
    }
  }

  /**
   * Waits until the development server answers or stops.
   *
   * @param \Symfony\Component\Process\Process $server
   *   The server.
   * @param \Symfony\Component\Process\Process $watcher
   *   The watcher, whose output is printed meanwhile.
   *
   * @return bool
   *   TRUE if the server answered.
   */
  protected function waitForServer(Process $server, Process $watcher): bool {
    // Any HTTP response means that the server is listening.
    while ($this->http->request('GET', 'http://localhost:' . $this->port)->status === 0) {
      if (!$server->isRunning()) {
        return FALSE;
      }

      $watcher->isRunning();
      usleep($this->pollDelay);
    }

    $this->printNote(sprintf('Storybook is ready at http://localhost:%s', $this->hostPort === '' ? $this->port : $this->hostPort));

    return TRUE;
  }

  /**
   * Starts a program that runs next to this one.
   *
   * @param list<string> $command_line
   *   The program and its arguments.
   *
   * @return \Symfony\Component\Process\Process
   *   The running process.
   */
  protected function start(array $command_line): Process {
    $process = new Process($command_line, env: $this->variables->all(), timeout: NULL);

    $process->start(function (string $type, string $data): void {
      $this->output->write($data, FALSE, OutputInterface::OUTPUT_RAW);
    });

    return $process;
  }

  /**
   * Gets the command line of an npm script of Storybook.
   *
   * @param string $script
   *   The script.
   * @param string $server_url
   *   URL of the site that renders the stories.
   *
   * @return list<string>
   *   The command line.
   */
  protected function getNpmCommand(string $script, string $server_url): array {
    return ['env', 'STORYBOOK_SERVER_URL=' . $server_url, 'npm', '--prefix=' . $this->dir, 'run', $script];
  }

  /**
   * Gets the command line of the program that watches the templates.
   *
   * @return list<string>
   *   The command line.
   */
  protected function getWatchCommand(): array {
    return [
      'env',
      // chokidar-cli runs its command through SHELL, which the container does
      // not export.
      'SHELL=/bin/sh',
      $this->dir . '/node_modules/.bin/chokidar',
      $this->storiesPattern,
      '-c',
      './vendor/bin/drush -y ' . implode(' ', self::GENERATE),
    ];
  }

  /**
   * Gets the first URL of the local site.
   *
   * @return string
   *   The URL with a scheme, or an empty string if LOCALDEV_URL is not set.
   */
  protected function getSiteUrl(): string {
    $url = trim(explode(',', $this->variables->get('LOCALDEV_URL')->value ?? '')[0]);

    return $url === '' || str_contains($url, '://') ? $url : 'http://' . $url;
  }

}
