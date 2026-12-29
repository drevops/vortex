<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Application;
use DrevOps\VortexTooling\CopyNote;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Hosting;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\HostingCli\AcquiaCli;
use DrevOps\VortexTooling\HostingCli\FailedTaskException;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Remote\Approved;
use DrevOps\VortexTooling\Remote\Report;
use DrevOps\VortexTooling\Remote\Request;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\SignalGuard;
use DrevOps\VortexTooling\StepScripts;
use Symfony\Component\Process\Process;

/**
 * Runs another command in an environment of the project, over SSH.
 *
 * The environment reports what the command would do there. The decision and
 * the approval happen here, and the environment runs the command only when it
 * still comes to the same result.
 *
 * When Acquia itself makes the copy, the environment only leaves a note about
 * it, and this machine asks Acquia. Only the login here has to reach both
 * environments.
 *
 * The application creates it for a command line with '@environment'.
 */
class RemoteCommand extends VortexCommand {

  use EnvironmentsTrait {
    formatChoice as protected formatOptionChoice;
  }
  use SshTrait;

  /**
   * Commands that work only on a developer's or a CI machine.
   */
  const NOT_AT_ENVIRONMENT = [
    'check local',
    'check sanitizer',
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
   * The data that Acquia copies, keyed by the command that asks for it.
   */
  const ACQUIA_COPIES = ['provision' => Dataset::Db, 'pull files' => Dataset::Files];

  #[Setting('VORTEX_HOSTING_ACQUIA_DB_NAME', 'Name of the database on Acquia. Needed only for its backups and copies')]
  protected string $acquiaDbName = '';

  /**
   * The environment that Acquia copies from, or NULL if it copies nothing.
   */
  protected ?HostingEnvironment $source = NULL;

  /**
   * The ID of the task that copies the data.
   */
  protected string $task = '';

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
    $this->source = $report->acquiaSource === '' ? NULL : $this->findSource($environment, $report->acquiaSource);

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
    if ($option !== '@') {
      return $this->formatOptionChoice($environment, $option);
    }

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

    return ['Command' => $command, 'Runs on' => (string) $this->environment?->describe()] + ($this->source instanceof HostingEnvironment ? ['From' => $this->source->describe()] : []) + $this->report->details;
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

    $dataset = self::ACQUIA_COPIES[$this->getName()] ?? NULL;

    if ($this->environment instanceof HostingEnvironment && $this->source instanceof HostingEnvironment && $dataset instanceof Dataset) {
      $this->listCopySteps($this->environment, $this->source, $dataset);
    }
  }

  /**
   * Replaces the steps with those of a copy that Acquia makes.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $target
   *   The environment that gets the copy.
   * @param \DrevOps\VortexTooling\HostingEnvironment $source
   *   The environment to copy from.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The data to copy.
   */
  protected function listCopySteps(HostingEnvironment $target, HostingEnvironment $source, Dataset $dataset): void {
    $is_database = $dataset->isDatabase();
    $data = $is_database ? 'database' : 'files';
    $cli = $this->createAcquiaCli();
    $start = fn(): string => $is_database ? $cli->startDatabaseCopy($target->id, $source->id, $this->acquiaDbName) : $cli->startFilesCopy($target->id, $source->id);
    $notes = implode(', ', array_column($this->steps, 'description'));
    $this->steps = [];

    $this->step('start-copy', sprintf('%s in %s, and ask Acquia to copy the %s from %s', $notes, $target->identify(), $data, $source->identify()), fn() => SignalGuard::run(function () use ($target, $dataset, $start): void {
      try {
        $this->sendApproval($target);
        $this->task = $start();
      }
      catch (\Throwable $throwable) {
        $this->removeNote($target, $dataset);

        throw $throwable;
      }

      $this->printNote('Acquia goes on with the copy, and starts the hook there, also when this command is stopped now.');
    }), changes: sprintf('the %s of %s', $data, $target->name));

    $this->step('wait-for-copy', 'Wait until Acquia has finished', function () use ($cli, $target, $dataset, $is_database): void {
      try {
        $cli->waitForTask($this->task, $is_database ? AcquiaCli::DATABASE_COPY_LIMIT : AcquiaCli::FILES_COPY_LIMIT);
      }
      catch (FailedTaskException $exception) {
        // After any other error, the copy can still finish and need the note.
        $this->removeNote($target, $dataset);

        throw $exception;
      }
    });
  }

  /**
   * Removes the note about a copy that Acquia did not make.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $target
   *   The environment with the note.
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The data that was not copied.
   */
  protected function removeNote(HostingEnvironment $target, Dataset $dataset): void {
    $mark = CopyNote::findMark($this->decision, $this->decidedFacts);
    $command = implode(' ', [RemoveCopyNoteCommand::NAME, strtolower($dataset->value), $mark->value]);
    $process = $this->connectQuietly($this->getEnvironmentCommandLine($target, $command));

    if (!$process->isSuccessful()) {
      $this->printError(sprintf('The note in "%1$s" may still be there. It counts for the next copy to "%1$s", until it expires after %2$d minutes.', $target->name, intdiv(CopyNote::LIFETIME, 60)));
    }
  }

  /**
   * Finds the environment that Acquia has to copy from.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $target
   *   The environment that gets the copy.
   * @param string $word
   *   The word that the target gave for the source.
   *
   * @return \DrevOps\VortexTooling\HostingEnvironment
   *   The source.
   */
  protected function findSource(HostingEnvironment $target, string $word): HostingEnvironment {
    $dataset = self::ACQUIA_COPIES[$this->getName()] ?? NULL;
    $typed = $dataset instanceof Dataset ? $this->input->getOption('from') : NULL;

    // The login here can reach more than the target can, so the target must not
    // choose another source than the person did.
    if (!$dataset instanceof Dataset || $this->getHosting() !== Hosting::Acquia || (is_string($typed) && $typed !== $word)) {
      throw new \RuntimeException(sprintf('The environment "%s" asked for a copy from "%s", which is not what this command does. Nothing was changed.', $target->name, $word));
    }

    if (!is_string($typed)) {
      throw new \RuntimeException(sprintf('The settings of "%1$s" name "%2$s" to copy from. To approve that source, add --from=%2$s.', $target->name, $word));
    }

    if ($dataset->isDatabase() && $this->acquiaDbName === '') {
      throw new \RuntimeException('VORTEX_HOSTING_ACQUIA_DB_NAME is required to copy a database on Acquia, but it has no value.');
    }

    $this->environmentName = new EnvironmentName($word);
    $matches = $this->environments->find($this->environmentName);
    $source = count($matches) === 1 ? $matches[0] : NULL;

    if (count($matches) > 1 && $this->hasTerminal() && $this->input->getOption('dry-run') !== TRUE) {
      $source = $this->chooseEnvironment() ? $this->environment : NULL;
      $this->environment = $target;
    }

    if (!$source instanceof HostingEnvironment) {
      throw new \RuntimeException($this->explainEnvironment('from'));
    }

    if ($source->id === $target->id) {
      throw new \RuntimeException(sprintf('"%s" cannot be copied to itself.', $target->name));
    }

    return $source;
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

    if ($this->source instanceof HostingEnvironment) {
      parent::runSteps();

      return;
    }

    $this->sendApproval($this->environment);
  }

  /**
   * Makes the environment run the approved steps.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   */
  protected function sendApproval(HostingEnvironment $environment): void {
    $approved = new Approved($this->report->command, $this->report->copy, $environment->identify(), $this->decision->level);
    $process = $this->connect($environment, $this->createRequest()->withApproval($approved));

    if (!$process->isSuccessful()) {
      throw new \RuntimeException($this->explainConnection($environment, $process));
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
