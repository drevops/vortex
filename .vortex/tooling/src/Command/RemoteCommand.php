<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Application;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Remote\Approved;
use DrevOps\VortexTooling\Remote\Report;
use DrevOps\VortexTooling\Remote\Request;
use DrevOps\VortexTooling\StepScripts;
use Symfony\Component\Process\Process;

/**
 * Runs another command in an environment of the project, over SSH.
 *
 * The environment reports what the command would do there. The decision and
 * the approval happen here, and the environment runs the command only when it
 * still comes to the same result.
 *
 * The application creates it for a command line with '@environment'.
 */
class RemoteCommand extends VortexCommand {

  use EnvironmentsTrait;
  use SshTrait;

  /**
   * Commands that work only on a developer's or a CI machine.
   */
  const NOT_AT_ENVIRONMENT = [
    'check local',
    'check worktree',
    'convert audit',
    'deploy',
    'open dbui',
    'print ssh-known-hosts',
    'remove environment',
    'reset',
    'run storybook',
    'setup',
    'show info',
    'test lighthouse',
    'upgrade',
  ];

  /**
   * Options that are about the approval, which happens here.
   */
  const LOCAL_OPTIONS = ['yes', 'dry-run', 'correction-delay'];

  /**
   * What the environment said about the command.
   */
  protected Report $report;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\Command\VortexCommand $target
   *   The command to run in the environment.
   * @param string $where
   *   The word after '@': a role, a branch or a pull request.
   */
  public function __construct(protected VortexCommand $target, string $where) {
    $this->where = $where;

    parent::__construct($target->getName());
  }

  /**
   * {@inheritdoc}
   */
  public function getAllSettings(): array {
    return [$this->settings, ...$this->target->getAllSettings()];
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->setDescription($this->target->getDescription());

    parent::configure();

    $definition = $this->target->getNativeDefinition();
    $this->getDefinition()->addArguments($definition->getArguments());
    $this->getDefinition()->addOptions(array_diff_key($definition->getOptions(), $this->getDefinition()->getOptions()));
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    if (in_array($this->getName(), self::NOT_AT_ENVIRONMENT, TRUE)) {
      return new Facts(Operation::Write, remote: Reach::Available);
    }

    $this->checkHostBeforeCli();

    return $this->createFacts($this->findEnvironment(new EnvironmentName($this->where)));
  }

  /**
   * Creates the facts, with what the environment says when it is reached.
   *
   * @param \DrevOps\VortexTooling\Decision\Reach $reach
   *   Whether there is exactly 1 environment.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected function createFacts(Reach $reach): Facts {
    $environment = $this->environment;

    if (!$environment instanceof HostingEnvironment) {
      return new Facts(Operation::Read, remote: $reach);
    }

    $this->output->writeln(sprintf('Asking "%s" over SSH.', $environment->name));
    $process = $this->connect($environment, $this->createRequest(), TRUE);
    $report = Report::find($process->getOutput());

    if (!$report instanceof Report) {
      throw new \RuntimeException($this->explainConnection($environment, $process));
    }

    $this->checkIdentity($environment, $report->name, $report->type);

    if (!$report->facts instanceof Facts) {
      throw new \RuntimeException(sprintf('The environment "%s" refused the command:%s', $environment->name, PHP_EOL . implode(PHP_EOL, $report->problems)));
    }

    $this->report = $report;

    return $report->facts;
  }

  /**
   * {@inheritdoc}
   */
  protected function ask(Decision $decision, Facts $facts): ?Facts {
    // Another name cannot help when no environment matches.
    return $decision->reason === Reason::ChooseEnvironment && $this->chooseEnvironment() ? $this->createFacts(Reach::Available) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return match ($decision->reason) {
      Reason::ChooseEnvironment, Reason::DeployFirst => $this->explainEnvironment('@'),
      default => (string) $decision->reason?->message(),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function formatChoice(HostingEnvironment $environment, string $option): string {
    [$prefix, $word] = $this->findChoice($environment);

    return $prefix . $this->formatCommandLine($word);
  }

  /**
   * {@inheritdoc}
   */
  protected function formatCommandLine(?string $where = NULL): string {
    if (!$this->isHidingArguments()) {
      return parent::formatCommandLine($where);
    }

    $arguments = array_filter((array) $this->input->getArgument('arguments'), is_string(...));

    return sprintf('%s %s %s%s', $this->formatProgram($where), $this->getName(), $this->quoteArgument(reset($arguments) ?: ''), count($arguments) > 1 ? ' [arguments hidden]' : '');
  }

  /**
   * Checks whether the arguments of another program are left out.
   *
   * They can hold secrets, and output without a terminal usually goes to a log.
   *
   * @return bool
   *   TRUE if only the name of the program is printed.
   */
  protected function isHidingArguments(): bool {
    return in_array($this->getName(), Application::PASSING, TRUE) && (!$this->hasTerminal() || !$this->hasTerminalOutput());
  }

  /**
   * Checks whether everything that is printed goes to a terminal.
   *
   * @return bool
   *   FALSE if the output or the error output is redirected.
   */
  protected function hasTerminalOutput(): bool {
    return stream_isatty(STDOUT) && stream_isatty(STDERR);
  }

  /**
   * {@inheritdoc}
   */
  protected function correct(Decision $decision): string {
    return Report::clean($this->report->command);
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    $command = $this->isHidingArguments() ? $this->formatCommandLine() : Report::clean($this->report->command);

    return ['Command' => $command, 'Runs on' => (string) $this->environment?->describe()] + $this->report->details;
  }

  /**
   * {@inheritdoc}
   *
   * The environment checks its own configuration.
   */
  protected function checkConfiguration(Facts $facts): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  protected function describeWarnings(): array {
    return array_filter($this->report->details, static fn(string $label): bool => str_starts_with($label, self::WARNING . ' ('), ARRAY_FILTER_USE_KEY);
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    // The project's scripts run in the environment, not here.
    $this->scripts = new StepScripts('', (string) $this->getName());

    foreach ($this->report->steps as [$name, $description, $changes]) {
      $this->step($name, $description, static fn(): null => NULL, $changes);
    }
  }

  /**
   * {@inheritdoc}
   *
   * The environment runs all of its steps in 1 connection.
   */
  protected function runSteps(): void {
    if (!$this->environment instanceof HostingEnvironment) {
      throw new \LogicException('There is no environment to run the command in.');
    }

    $approved = new Approved($this->report->command, $this->report->copy, $this->environment->identify(), $this->decision->level);
    $process = $this->connect($this->environment, $this->createRequest()->withApproval($approved));

    if (!$process->isSuccessful()) {
      throw new \RuntimeException($this->explainConnection($this->environment, $process));
    }
  }

  /**
   * Creates the request for the environment, without an approval.
   *
   * @return \DrevOps\VortexTooling\Remote\Request
   *   The request, with the arguments and the options that were typed.
   */
  protected function createRequest(): Request {
    $definition = $this->target->getNativeDefinition();
    $parameters = [];

    foreach ($definition->getArguments() as $name => $argument) {
      $value = $this->input->getArgument($name);

      if ($value !== $argument->getDefault()) {
        $parameters[$name] = $value;
      }
    }

    foreach (array_diff_key($definition->getOptions(), array_flip(self::LOCAL_OPTIONS)) as $name => $option) {
      $value = $this->input->getOption($name);

      if ($value !== $option->getDefault()) {
        // The console prints a flag with TRUE as '--flag=1'.
        $parameters['--' . $name] = $option->acceptValue() ? $value : NULL;
      }
    }

    return new Request((string) $this->getName(), $parameters, $this->where, $this->output->isDecorated());
  }

  /**
   * Sends a request to an environment.
   *
   * The request goes to the standard input, because other users of a machine
   * can see the arguments of its processes.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param \DrevOps\VortexTooling\Remote\Request $request
   *   The request.
   * @param bool $is_quiet
   *   Whether only the errors are printed.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function connect(HostingEnvironment $environment, Request $request, bool $is_quiet = FALSE): Process {
    $command_line = $this->getEnvironmentCommandLine($environment, RunRequestCommand::NAME);

    return $is_quiet ? $this->connectQuietly($command_line, $request->encode()) : $this->runProcess($command_line, [], $request->encode());
  }

  /**
   * Explains why an environment did not do what it was asked to.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param \Symfony\Component\Process\Process $process
   *   The finished SSH client.
   *
   * @return string
   *   The explanation.
   */
  protected function explainConnection(HostingEnvironment $environment, Process $process): string {
    $failure = $this->explainFailedConnection($environment, $process);

    if ($failure !== NULL) {
      return $failure;
    }

    if (!isset($this->report)) {
      return sprintf('The environment "%s" did not say what the command would do: exit code %d. The deployed code needs a version of Vortex whose commands can run over SSH.', $environment->name, $process->getExitCode());
    }

    return sprintf('The command failed in "%s" with exit code %d.', $environment->name, $process->getExitCode());
  }

}
