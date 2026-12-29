<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\Container;
use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Approval;
use DrevOps\VortexTooling\Decision\Decider;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Level;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Outcome;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\Finding;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\Remote\Approved;
use DrevOps\VortexTooling\Remote\Report;
use DrevOps\VortexTooling\Remote\Request;
use DrevOps\VortexTooling\Rule;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Settings;
use DrevOps\VortexTooling\StartupCheck;
use DrevOps\VortexTooling\Step;
use DrevOps\VortexTooling\StepScripts;
use DrevOps\VortexTooling\Variables;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Base class of every command.
 *
 * A command declares its settings as properties with '#[Setting]' attributes,
 * returns what is known from collectFacts() and lists its steps in handle().
 */
abstract class VortexCommand extends Command {

  /**
   * Commands that run when the settings have problems, to help fix them.
   */
  const WITHOUT_STARTUP = ['setup', 'check setup', 'check local'];

  /**
   * Commands that may change something without any approval.
   *
   * The decision still gives them a higher level where one is needed.
   */
  const CHANGES_WITHOUT_APPROVAL = [
    'check setup',
    'pull db',
    'pull db2',
    'pull files',
    'pull files2',
    'pull images',
    'export db',
    'export db2',
    'export files',
    'export files2',
    'login',
    'login registry',
    'show info',
    'drush',
    'exec',
  ];

  /**
   * The beginning of the label of a warning in the approval details.
   */
  const WARNING = 'Warning';

  #[Setting('VORTEX_YES', 'Approve the command without asking', flags: ['yes' => '1'], shortcuts: ['yes' => 'y'])]
  protected bool $isApproved = FALSE;

  #[Setting('VORTEX_CORRECTION_DELAY', 'Seconds to wait before a corrected command runs', option: 'correction-delay')]
  protected int $correctionDelay = 3;

  /**
   * Names of the warnings that are not shown.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_CHECK_IGNORE', 'Warnings about the configuration to leave out, separated by commas, such as copy-stale')]
  protected array $ignoredRules = [];

  #[Setting('VORTEX_SCRIPTS_DIR', "Directory of the project's own scripts, which run before, after or instead of a step")]
  protected string $scriptsDir = './scripts/vortex';

  /**
   * The dataset that the command works with.
   */
  protected Dataset $dataset = Dataset::Db;

  /**
   * The command's settings.
   */
  protected Settings $settings;

  /**
   * The variables that the settings are filled from.
   */
  protected Variables $variables;

  /**
   * The container that the tools of the site run in.
   */
  protected Container $container;

  /**
   * The command input.
   */
  protected InputInterface $input;

  /**
   * The command output.
   */
  protected OutputInterface $output;

  /**
   * The steps, keyed by name.
   *
   * @var array<string, \DrevOps\VortexTooling\Step>
   */
  protected array $steps = [];

  /**
   * The project's own scripts for the steps.
   */
  protected StepScripts $scripts;

  /**
   * The facts that the decision was made from, with a person's answers.
   */
  protected Facts $decidedFacts;

  /**
   * The decision about the command.
   */
  protected Decision $decision;

  /**
   * The warnings about the configuration that the command shows.
   *
   * @var list<\DrevOps\VortexTooling\Finding>
   */
  protected array $warnings = [];

  /**
   * The corrected command line, or NULL if the command runs as it was typed.
   */
  protected ?string $correctedCommandLine = NULL;

  /**
   * The word after '@', or an empty string without one.
   */
  protected string $where = '';

  /**
   * The request of another machine, or NULL if a person runs the command here.
   */
  protected ?Request $request = NULL;

  /**
   * The environment that a request runs in.
   */
  protected HostingEnvironment $here;

  /**
   * Lists the steps by calling step().
   *
   * The settings are filled when this runs. It must not change anything.
   */
  abstract protected function handle(): void;

  /**
   * Gets the dataset that the command works with.
   *
   * @return \DrevOps\VortexTooling\Dataset
   *   The dataset.
   */
  public function getDataset(): Dataset {
    return $this->dataset;
  }

  /**
   * Gets the command's settings.
   *
   * @return \DrevOps\VortexTooling\Settings
   *   The settings.
   */
  public function getSettings(): Settings {
    return $this->settings;
  }

  /**
   * Gets every group of settings that the command reads.
   *
   * @return list<\DrevOps\VortexTooling\Settings>
   *   The command's own settings first, then those of its parts.
   */
  public function getAllSettings(): array {
    return [$this->settings];
  }

  /**
   * Gets the steps.
   *
   * @return array<string, \DrevOps\VortexTooling\Step>
   *   The steps that prepare() listed, keyed by name.
   */
  public function getSteps(): array {
    return $this->steps;
  }

  /**
   * Gets the project's own scripts for the steps.
   *
   * @return \DrevOps\VortexTooling\StepScripts
   *   The scripts that prepare() found.
   */
  public function getScripts(): StepScripts {
    return $this->scripts;
  }

  /**
   * Runs the command for another machine.
   *
   * The command then only reports what it would do, or runs with the approval
   * in the request. It never asks for one, and '--yes' does not count.
   *
   * @param \DrevOps\VortexTooling\Remote\Request $request
   *   The request.
   * @param \DrevOps\VortexTooling\HostingEnvironment $here
   *   The environment that this is.
   */
  public function useRequest(Request $request, HostingEnvironment $here): void {
    $this->request = $request;
    $this->where = $request->where;
    $this->here = $here;
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->settings = new Settings($this, $this->dataset);
    $this->addOption('dry-run', NULL, InputOption::VALUE_NONE, 'Show what would run, and change nothing');

    $lines = [];

    foreach ($this->getAllSettings() as $settings) {
      $this->getDefinition()->addOptions($settings->createOptions());

      foreach ($settings->all() as $name => $setting) {
        $lines[$setting->variable] ??= $this->describeSetting($setting, $settings->getDefault($name));
      }
    }

    if ($lines !== []) {
      $this->setHelp($this->getDescription() . PHP_EOL . PHP_EOL . '<comment>Settings:</comment>' . PHP_EOL . implode(PHP_EOL, $lines));
    }
  }

  /**
   * Describes a setting for the command's help.
   *
   * @param \DrevOps\VortexTooling\Setting $setting
   *   The setting.
   * @param string|null $default
   *   The default, or NULL if the setting is required.
   *
   * @return string
   *   The formatted text.
   */
  protected function describeSetting(Setting $setting, ?string $default): string {
    $note = match (TRUE) {
      $default === NULL => $setting->isSecret() ? 'Required, secret' : 'Required',
      $setting->isSecret() => 'Secret',
      $default === '' => 'Default: empty',
      default => 'Default: ' . $default,
    };

    if ($setting->fallbacks !== []) {
      $note .= '. Also read from: ' . implode(', ', $setting->fallbacks);
    }

    return sprintf('  <info>%s</info>' . PHP_EOL . '    %s. %s', $setting->variable, OutputFormatter::escape($setting->description), OutputFormatter::escape($note));
  }

  /**
   * Runs the stages, in the same order for every command.
   */
  final protected function execute(InputInterface $input, OutputInterface $output): int {
    if ($this->request instanceof Request) {
      return $this->request->approved instanceof Approved ? $this->runApproved($this->request->approved, $input, $output) : $this->report($input, $output);
    }

    $is_dry_run = $input->getOption('dry-run') === TRUE;
    $problems = $this->prepare($input, $output, !$is_dry_run);

    if ($problems !== []) {
      return $this->fail(...$problems);
    }

    $decision = $this->decision;
    $facts = $this->decidedFacts;

    if ($is_dry_run) {
      $this->printDetails($decision, $facts);
      $this->printSteps();
      $this->preview();
      $output->writeln(sprintf('Dry run: nothing was changed. The approval level is "%s".', $decision->level->value));

      return self::SUCCESS;
    }

    if ($decision->level === Level::Confirm || $decision->level === Level::Strict) {
      $this->printDetails($decision, $facts);
    }
    else {
      $this->printRows($this->describeWarnings());
    }

    if ($this->hasChanges() || $this->hasScripts()) {
      $this->printSteps();
    }

    $refusal = $this->requestApproval($decision, $facts);

    if ($refusal !== NULL) {
      return $this->fail($refusal);
    }

    $this->runSteps();

    return self::SUCCESS;
  }

  /**
   * Checks whether another machine only asks what the command would do.
   *
   * @return bool
   *   TRUE if the command must not change anything.
   */
  protected function isReporting(): bool {
    return $this->request instanceof Request && !$this->request->approved instanceof Approved;
  }

  /**
   * Prints what the command would do, for the machine that sent the request.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The command input.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command output.
   *
   * @return int
   *   The exit code. A command that cannot run is reported, and is no failure.
   */
  protected function report(InputInterface $input, OutputInterface $output): int {
    try {
      $problems = $this->prepare($input, $output);
    }
    catch (\RuntimeException $exception) {
      $problems = [$exception->getMessage()];
    }

    $report = $problems === [] ? $this->createReport() : new Report($this->here->name, $this->here->type, $problems);
    // Other output can end without a line break.
    $output->writeln(['', $report->encode()], OutputInterface::OUTPUT_RAW);

    return self::SUCCESS;
  }

  /**
   * Creates the report of the prepared command.
   *
   * @return \DrevOps\VortexTooling\Remote\Report
   *   The report.
   */
  protected function createReport(): Report {
    $steps = [];

    foreach ($this->steps as $step) {
      $description = implode(', ', [$step->description, ...$this->scripts->describe($step)]);
      $steps[] = [$step->name, $description, $step->changes];
    }

    $details = $this->describe($this->decision, $this->decidedFacts) + $this->describeWarnings();

    if ($this->scripts->describe() !== []) {
      $details['Scripts'] = implode(', ', $this->scripts->describe());
    }

    return new Report(
      $this->here->name,
      $this->here->type,
      [],
      $this->decidedFacts,
      $this->getFinalCommandLine(),
      $this->getCopy(),
      $details,
      $steps,
      $this->getAcquiaSource(),
    );
  }

  /**
   * Runs the command if it is still exactly what a person approved.
   *
   * @param \DrevOps\VortexTooling\Remote\Approved $approved
   *   What the person approved.
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The command input.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command output.
   *
   * @return int
   *   The exit code.
   */
  protected function runApproved(Approved $approved, InputInterface $input, OutputInterface $output): int {
    $problems = $this->prepare($input, $output);

    if ($problems !== []) {
      return $this->fail(...$problems);
    }

    $differences = $approved->findDifferences(new Approved($this->getFinalCommandLine(), $this->getCopy(), $this->here->identify(), $this->decision->level));

    if ($differences !== []) {
      return $this->fail('This is not what was approved. Nothing was changed.', ...$differences);
    }

    $this->runSteps();

    return self::SUCCESS;
  }

  /**
   * Does every stage before the approval, and changes nothing.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The command input.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command output.
   * @param bool $can_ask
   *   Whether a person may be asked the question of a decision.
   *
   * @return list<string>
   *   Every problem that stops the command. The steps are listed if empty.
   */
  final public function prepare(InputInterface $input, OutputInterface $output, bool $can_ask = FALSE): array {
    $this->input = $input;
    $this->output = $output;
    $this->steps = [];
    $this->correctedCommandLine = NULL;
    $this->warnings = [];

    $problems = $this->startup();

    if ($problems !== [] && !in_array($this->getName(), self::WITHOUT_STARTUP, TRUE)) {
      return $problems;
    }

    $this->scripts = new StepScripts($this->scriptsDir, (string) $this->getName());

    $facts = $this->collectFacts();

    if ($this->request instanceof Request) {
      $facts = $facts->withRemote(Reach::Available);
    }

    $findings = array_values(array_filter($this->checkConfiguration($facts), fn(Finding $finding): bool => !$this->isIgnored($finding->rule)));
    $errors = array_filter($findings, static fn(Finding $finding): bool => $finding->rule->isError());

    if ($errors !== []) {
      return array_values(array_map(static fn(Finding $finding): string => $finding->describe(), $errors));
    }

    $this->warnings = $findings;
    $decision = Decider::decide($facts);

    while ($decision->outcome === Outcome::Ask && $can_ask && $this->hasTerminal()) {
      $facts = $this->ask($decision, $facts);

      if (!$facts instanceof Facts) {
        return [$this->explain($decision)];
      }

      $decision = Decider::decide($facts);
    }

    if ($decision->outcome === Outcome::Ask || $decision->outcome === Outcome::Refuse) {
      return [$this->explain($decision)];
    }

    if ($decision->outcome === Outcome::Correct) {
      $command = $this->correct($decision);

      if ($command === NULL) {
        throw new \LogicException(sprintf('The command "%s" cannot be corrected.', $this->getName()));
      }

      $this->correctedCommandLine = $command;
      $output->writeln(OutputFormatter::escape($this->explain($decision)));
      $output->writeln(['', '  ' . OutputFormatter::escape($command), '']);
    }

    $this->decidedFacts = $facts;
    $this->decision = $decision;
    $this->handle();
    $this->checkLevel($decision);

    return [];
  }

  /**
   * Shows more about a dry run than its steps.
   *
   * It must not change anything.
   */
  protected function preview(): void {}

  /**
   * Waits for the approval that the decision needs.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return string|null
   *   Why the command must not run, or NULL if it may.
   */
  protected function requestApproval(Decision $decision, Facts $facts): ?string {
    $approval = new Approval($this->output, $this->hasTerminal(), $this->isApproved, $this->correctionDelay);

    return $approval->request($decision->level, $facts->environment);
  }

  /**
   * Prints problems and stops the command.
   *
   * @param string ...$problems
   *   The problems.
   *
   * @return int
   *   The exit code.
   */
  protected function fail(string ...$problems): int {
    foreach ($problems as $problem) {
      $this->printError('[FAIL] ' . $problem);
    }

    return self::FAILURE;
  }

  /**
   * Fills the settings.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  protected function startup(): array {
    $this->variables = Variables::load((string) getcwd());
    $this->container = new Container($this->variables);

    $problems = array_merge(StartupCheck::findRefused($this->variables->committed()), $this->settings->fill($this->input, $this->variables));

    // Some commands run although '.env' has a problem. It never approves them,
    // also when a container gets its values as ordinary variables.
    if ($this->input->getOption('yes') !== TRUE && array_key_exists('VORTEX_YES', $this->variables->committed())) {
      $this->isApproved = FALSE;
    }

    if ($this->correctionDelay < 0) {
      $problems[] = sprintf('VORTEX_CORRECTION_DELAY must be 0 or more, but it is "%d".', $this->correctionDelay);
    }

    return array_merge($problems, Rule::findIgnoreProblems($this->ignoredRules));
  }

  /**
   * Finds problems in the configuration about what the command is going to do.
   *
   * It runs after collectFacts(), and must not change anything. An error stops
   * the command. A warning is shown with the approval details.
   *
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return list<\DrevOps\VortexTooling\Finding>
   *   The findings, also the ones that the project ignores.
   */
  protected function checkConfiguration(Facts $facts): array {
    $is_changing_site = in_array($facts->operation, [Operation::Import, Operation::Provision, Operation::Sanitize], TRUE);

    return $is_changing_site ? (new ConfigurationCheck($this->variables))->findUnclearProduction() : [];
  }

  /**
   * Checks whether the project ignores what a rule finds.
   *
   * @param \DrevOps\VortexTooling\Rule $rule
   *   The rule.
   *
   * @return bool
   *   TRUE if it does. An error is never ignored.
   */
  protected function isIgnored(Rule $rule): bool {
    return !$rule->isError() && in_array($rule->value, $this->ignoredRules, TRUE);
  }

  /**
   * Prints a line to the error output.
   *
   * @param string $text
   *   The text.
   */
  protected function printError(string $text): void {
    $error_output = $this->output instanceof ConsoleOutputInterface ? $this->output->getErrorOutput() : $this->output;
    $error_output->writeln(sprintf('<fg=red>%s</>', OutputFormatter::escape($text)));
  }

  /**
   * Finds out what the decision and handle() need to know.
   *
   * It must not change anything.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts. A command that only prints information keeps the default.
   */
  protected function collectFacts(): Facts {
    return new Facts(Operation::Read, Location::detect($this->variables->all()));
  }

  /**
   * Asks a person the question of a decision.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision, whose reason says what to ask.
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts that led to it.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts|null
   *   The facts with the answer, or NULL without one. The command then stops.
   */
  protected function ask(Decision $decision, Facts $facts): ?Facts {
    return NULL;
  }

  /**
   * Changes the command to its corrected form.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision, whose reason says what to correct.
   *
   * @return string|null
   *   The corrected command line, or NULL if the command has no other form.
   */
  protected function correct(Decision $decision): ?string {
    return NULL;
  }

  /**
   * Explains why the command does not run as it was typed.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   *
   * @return string
   *   The explanation.
   */
  protected function explain(Decision $decision): string {
    $message = (string) $decision->reason?->message();
    $needs_docker = $decision->reason === Reason::RunOnHost || $decision->reason === Reason::SanitizeNeedsDocker;

    if (!$needs_docker || Location::detect($this->variables->all())->isHosting()) {
      return $message;
    }

    return sprintf("%s To run it on the host:\n\n  %s\n", $message, $this->formatCommandLine());
  }

  /**
   * Gets the copy that the command uses.
   *
   * @return string
   *   The name or the path, or an empty string if it uses none. It has to be
   *   the same every time the same command is prepared.
   */
  protected function getCopy(): string {
    return '';
  }

  /**
   * Gets the environment that Acquia itself has to copy from.
   *
   * @return string
   *   The word that names it, or an empty string if Acquia copies nothing.
   */
  protected function getAcquiaSource(): string {
    return '';
  }

  /**
   * Gets the command line in the form that runs.
   *
   * @return string
   *   The command line, with secrets hidden.
   */
  protected function getFinalCommandLine(): string {
    return $this->correctedCommandLine ?? $this->formatCommandLine();
  }

  /**
   * Formats the start of a command line, before the name of a command.
   *
   * @param string|null $where
   *   The word after '@', or NULL for the one that was typed.
   *
   * @return string
   *   The program, with '@environment' if there is one.
   */
  protected function formatProgram(?string $where = NULL): string {
    $where ??= $this->where;

    return 'vendor/bin/vortex' . ($where === '' ? '' : ' @' . $this->quoteArgument($where));
  }

  /**
   * Quotes a value for a command line when it needs that.
   *
   * @param string $value
   *   The value.
   *
   * @return string
   *   The value, which can be pasted into a shell.
   */
  protected function quoteArgument(string $value): string {
    return preg_match('#^[\w./-]+$#D', $value) === 1 ? $value : escapeshellarg($value);
  }

  /**
   * Formats the command line that was typed.
   *
   * @param string|null $where
   *   The word after '@', or NULL for the one that was typed.
   *
   * @return string
   *   The command line, with secrets hidden.
   */
  protected function formatCommandLine(?string $where = NULL): string {
    $name = (string) $this->getName();
    // The input quotes a name of several words as 1 argument.
    $arguments = (string) preg_replace('/(?<!\S)' . preg_quote(escapeshellarg($name), '/') . '(?!\S)/', $name, (string) $this->input, 1);

    $settings = array_merge(...array_map(static fn(Settings $settings): array => array_values($settings->all()), $this->getAllSettings()));

    foreach ($settings as $setting) {
      if ($setting->option === NULL || !$setting->isSecret()) {
        continue;
      }

      foreach (array_filter((array) $this->input->getOption($setting->option), is_string(...)) as $value) {
        $arguments = str_replace([escapeshellarg($value), $value], Redactor::REPLACEMENT, $arguments);
      }
    }

    return Redactor::redactUrls($this->formatProgram($where) . ' ' . $arguments);
  }

  /**
   * Checks whether a person can answer questions.
   *
   * @return bool
   *   TRUE if the standard input is a terminal.
   */
  protected function hasTerminal(): bool {
    return $this->input->isInteractive() && stream_isatty(STDIN);
  }

  /**
   * Checks that a command that changes something has an approval level.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   */
  protected function checkLevel(Decision $decision): void {
    if ($decision->level === Level::None && $this->hasChanges() && !in_array($this->getName(), self::CHANGES_WITHOUT_APPROVAL, TRUE)) {
      throw new \LogicException(sprintf('The command "%s" changes something without an approval.', $this->getName()));
    }
  }

  /**
   * Adds a step.
   *
   * @param string $name
   *   The name, unique in the command. The project's scripts for the step have
   *   the same name.
   * @param string $description
   *   What the step does.
   * @param \Closure $run
   *   The work. It throws an exception to fail the step.
   * @param string $changes
   *   What the step changes, such as 'the database'. Empty if nothing.
   * @param bool $independent
   *   Whether the later steps run even if this one fails.
   * @param \DrevOps\VortexTooling\Contract|null $contract
   *   What the step is given and what must be true after it.
   */
  protected function step(string $name, string $description, \Closure $run, string $changes = '', bool $independent = FALSE, ?Contract $contract = NULL): void {
    $reserved = [StepScripts::BEFORE, StepScripts::AFTER];

    if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $name) !== 1 || in_array($name, $reserved, TRUE)) {
      throw new \LogicException(sprintf('"%s" cannot be the name of a step. Use lowercase words with hyphens, and not "%s" or "%s".', $name, ...$reserved));
    }

    if (isset($this->steps[$name])) {
      throw new \LogicException(sprintf('The step "%s" is already defined.', $name));
    }

    $this->steps[$name] = new Step($name, $description, $run, $changes, $independent, $contract);
  }

  /**
   * Prepares another command, so that this one can use its facts and steps.
   *
   * @param self $command
   *   The command. This command has to have its options.
   * @param \DrevOps\VortexTooling\Variables|null $variables
   *   The variables to fill its settings from, or NULL for the ones of this
   *   command.
   *
   * @return list<string>
   *   Every problem of its settings, each naming its variable.
   */
  protected function prepareCommand(self $command, ?Variables $variables = NULL): array {
    $command->input = $this->input;
    $command->output = $this->output;
    $command->where = $this->where;
    $command->variables = $variables ?? $this->variables;
    $command->container = new Container($command->variables);
    $command->steps = [];

    return $command->settings->fill($this->input, $command->variables);
  }

  /**
   * Adds the steps of a prepared command.
   *
   * @param self $command
   *   The command.
   */
  protected function takeSteps(self $command): void {
    $command->handle();

    foreach ($command->steps as $step) {
      $this->step($step->name, $step->description, $step->run, $step->changes, $step->independent, $step->contract);
    }
  }

  /**
   * Checks whether any step changes something.
   *
   * @return bool
   *   TRUE if at least 1 step does.
   */
  protected function hasChanges(): bool {
    return array_filter($this->steps, static fn(Step $step): bool => $step->changes !== '') !== [];
  }

  /**
   * Checks whether the project has a script for this run.
   *
   * @return bool
   *   TRUE if at least 1 script runs.
   */
  protected function hasScripts(): bool {
    return $this->scripts->describe() !== [] || array_filter(array_map($this->scripts->describe(...), $this->steps)) !== [];
  }

  /**
   * Prints where the command runs and which data it moves.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   */
  protected function printDetails(Decision $decision, Facts $facts): void {
    $this->printRows($this->describe($decision, $facts) + $this->describeWarnings());
  }

  /**
   * Prints labels with their values.
   *
   * @param array<string, string> $rows
   *   The values, keyed by label.
   */
  protected function printRows(array $rows): void {
    if ($rows === []) {
      return;
    }

    $table = new Table($this->output);
    $table->setStyle('compact');

    foreach ($rows as $label => $value) {
      $table->addRow([$label, OutputFormatter::escape($value)]);
    }

    $table->render();
  }

  /**
   * Describes the warnings about the configuration.
   *
   * @return array<string, string>
   *   The texts, keyed by a label with the name of the rule.
   */
  protected function describeWarnings(): array {
    $rows = [];

    foreach ($this->warnings as $finding) {
      $label = sprintf('%s (%s)', self::WARNING, $finding->rule->value);
      $rows[$label] = isset($rows[$label]) ? $rows[$label] . ' ' . $finding->text : $finding->text;
    }

    return $rows;
  }

  /**
   * Describes the command for the person who approves it.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return array<string, string>
   *   The details, keyed by label.
   */
  protected function describe(Decision $decision, Facts $facts): array {
    $details = [
      'Command' => 'vortex ' . $this->getName(),
      'Runs on' => $facts->environment === '' ? $facts->location->value : $facts->environment,
    ];

    if ($decision->data instanceof Mark) {
      $details['Data'] = $decision->data === Mark::Raw ? 'real data' : 'sanitized';
    }

    if ($facts->isReplacingProtected() || $decision->level === Level::Strict) {
      $details['Changes'] = sprintf("REPLACES PRODUCTION'S %s", !$facts->dataset->isDatabase() ? 'FILES' : 'DATABASE');
    }

    return $details;
  }

  /**
   * Prints the steps, what each one changes and the scripts for it.
   */
  protected function printSteps(): void {
    $table = new Table($this->output);
    $table->setStyle('compact');

    foreach ($this->steps as $step) {
      $table->addRow([
        $step->name,
        OutputFormatter::escape($step->description),
        $step->changes === '' ? '' : OutputFormatter::escape('changes ' . $step->changes),
        OutputFormatter::escape(implode(', ', $this->scripts->describe($step))),
      ]);
    }

    $table->render();

    if ($this->scripts->describe() !== []) {
      $this->output->writeln(OutputFormatter::escape('The whole command: ' . implode(', ', $this->scripts->describe())));
    }
  }

  /**
   * Runs the steps in order.
   *
   * A failed step stops the command, except an independent one. That one fails
   * the command after the last step. A step fails when one of its scripts does.
   */
  protected function runSteps(): void {
    $failed = [];
    // Running 'show steps' for itself lists the scripts and the steps again.
    $scripts = $this->scripts;

    $this->runHook($scripts->getBefore());

    foreach ($this->steps as $step) {
      try {
        $this->runHook($scripts->getBefore($step), $step);
        $this->runTask($step->description, $step->name, fn() => $this->runStep($step, $scripts->getReplacement($step)));
        $this->runHook($scripts->getAfter($step), $step);
      }
      catch (\Throwable $throwable) {
        if (!$step->independent) {
          throw $throwable;
        }

        $this->printError($throwable->getMessage());
        $failed[] = $step->name;
      }
    }

    if ($failed !== []) {
      throw new \RuntimeException(sprintf('Failed: %s.', implode(', ', $failed)));
    }

    $this->runHook($scripts->getAfter());
  }

  /**
   * Does the work of a step, or runs the script that replaces it.
   *
   * @param \DrevOps\VortexTooling\Step $step
   *   The step.
   * @param string|null $script
   *   The path of the script that replaces the step, or NULL if none does.
   */
  protected function runStep(Step $step, ?string $script): void {
    if ($script === NULL) {
      ($step->run)();
      $step->contract?->verify();

      return;
    }

    $this->output->writeln(OutputFormatter::escape('Replaced by ' . $script));
    $run = fn() => $this->runScript($script, $step);
    $step->contract instanceof Contract ? $step->contract->runReplacement($run) : $run();

    try {
      $step->contract?->verify();
    }
    catch (\RuntimeException $exception) {
      throw new \RuntimeException(sprintf('The script %s replaced the step "%s" and broke its contract. %s', $script, $step->name, $exception->getMessage()), 0, $exception);
    }
  }

  /**
   * Runs a script that goes before or after a step or the whole command.
   *
   * @param string|null $script
   *   The path of the script, or NULL if there is none.
   * @param \DrevOps\VortexTooling\Step|null $step
   *   The step, or NULL for the whole command.
   */
  protected function runHook(?string $script, ?Step $step = NULL): void {
    if ($script !== NULL) {
      $this->runTask('Run ' . $script, $script, fn() => $this->runScript($script, $step));
    }
  }

  /**
   * Does work, and prints when it starts and how it ends.
   *
   * @param string $description
   *   What the work does.
   * @param string $name
   *   The name to print with the result.
   * @param \Closure $run
   *   The work.
   */
  protected function runTask(string $description, string $name, \Closure $run): void {
    $this->output->writeln(sprintf('<fg=blue>[TASK] %s</>', OutputFormatter::escape($description)));

    try {
      $run();
    }
    catch (\Throwable $throwable) {
      $this->output->writeln(sprintf('<fg=red>[FAIL] %s</>', OutputFormatter::escape($name)));

      throw $throwable;
    }

    $this->output->writeln(sprintf('<fg=green>[ OK ] %s</>', OutputFormatter::escape($name)));
  }

  /**
   * Runs one of the project's scripts.
   *
   * The script gets every variable, with the settings as this command uses
   * them, and what the step's contract gives. It does not get the approval of
   * '--yes', which is for this command only.
   *
   * @param string $script
   *   The path of the script.
   * @param \DrevOps\VortexTooling\Step|null $step
   *   The step, or NULL for the whole command.
   */
  protected function runScript(string $script, ?Step $step): void {
    $given = $step?->contract?->getGiven() ?? [];
    $settings = array_diff_key($this->settings->getValues(), ['VORTEX_YES' => TRUE]);

    // The parts of a command read their settings only when they run.
    foreach (array_slice($this->getAllSettings(), 1) as $part) {
      $settings += $part->findGiven($this->input);
    }

    $process = $this->runProcess(StepScripts::getCommandLine($script), $given + $settings + $this->variables->all());

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('The script %s failed with exit code %d.', $script, $process->getExitCode()));
    }
  }

  /**
   * Runs Drush and prints its output as it arrives.
   *
   * On the host, Drush runs in the container with the host's values.
   *
   * @param string ...$arguments
   *   The Drush command and its arguments.
   *
   * @return string
   *   The standard output.
   */
  protected function drush(string ...$arguments): string {
    return $this->runDrush(array_values($arguments));
  }

  /**
   * Runs Drush and prints only its errors.
   *
   * @param string ...$arguments
   *   The Drush command and its arguments.
   *
   * @return string
   *   The standard output.
   */
  protected function drushQuietly(string ...$arguments): string {
    return $this->runDrush(array_values($arguments), TRUE);
  }

  /**
   * Runs Drush.
   *
   * @param list<string> $arguments
   *   The Drush command and its arguments.
   * @param bool $is_quiet
   *   Whether the standard output is left out of the command's output.
   *
   * @return string
   *   The standard output.
   */
  protected function runDrush(array $arguments, bool $is_quiet = FALSE): string {
    $process = $this->runSiteProcess($this->buildDrushCommand($arguments), is_quiet: $is_quiet);

    if (!$process->isSuccessful()) {
      // The other arguments can hold secrets.
      throw new \RuntimeException(sprintf('Drush command "%s" failed with exit code %d.', $arguments[0] ?? '', $process->getExitCode()));
    }

    return $process->getOutput();
  }

  /**
   * Runs a program of the site, in the container when started on the host.
   *
   * @param list<string> $command_line
   *   The program and its arguments.
   * @param resource|null $input
   *   The standard input, or NULL for none.
   * @param bool $is_quiet
   *   Whether the standard output is left out of the command's output.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function runSiteProcess(array $command_line, mixed $input = NULL, bool $is_quiet = FALSE): Process {
    // Drupal's settings read the variables of '.env' from the environment.
    return $this->runProcess($this->container->wrap($command_line), $this->variables->all(), $input, $is_quiet);
  }

  /**
   * Gets the command that runs Drush where the site is.
   *
   * @param string ...$arguments
   *   The Drush command and its arguments.
   *
   * @return list<string>
   *   The command. It has to run with the variables in use as its environment.
   */
  protected function getDrushCommand(string ...$arguments): array {
    return $this->container->wrap($this->buildDrushCommand(array_values($arguments)));
  }

  /**
   * Builds the command line of Drush.
   *
   * @param list<string> $arguments
   *   The Drush command and its arguments.
   *
   * @return list<string>
   *   The command line, for the place where the site is.
   */
  protected function buildDrushCommand(array $arguments): array {
    $connection = $this->dataset->getConnection();
    $command = ['./vendor/bin/drush', '-y', ...$arguments];

    return $connection === 'default' ? $command : [...$command, '--database=' . $connection];
  }

  /**
   * Runs a program and hands over its standard output as it arrives.
   *
   * The data is not kept in memory or printed. The error output is printed.
   *
   * @param list<string> $command_line
   *   The program and its arguments.
   * @param array<string, string|false> $env
   *   The environment variables.
   * @param \Closure $receive
   *   Receives each part of the standard output. An exception it throws stops
   *   the program.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function streamProcess(array $command_line, array $env, \Closure $receive): Process {
    $process = new Process($command_line, env: $env, timeout: NULL);
    // Process saves the output that it keeps to a temporary file.
    $process->disableOutput();

    $process->run(function (string $type, string $data) use ($receive): void {
      if ($type === Process::OUT) {
        $receive($data);

        return;
      }

      $this->printOutput($data);
    });

    return $process;
  }

  /**
   * Prints a part of a program's output.
   *
   * @param string $data
   *   The part.
   */
  protected function printOutput(string $data): void {
    $this->output->write($data, FALSE, OutputInterface::OUTPUT_RAW);
  }

  /**
   * Runs a program and prints its output as it arrives.
   *
   * @param list<string> $command_line
   *   The program and its arguments.
   * @param array<string, string> $env
   *   The environment variables.
   * @param resource|string|null $input
   *   The standard input, or NULL for none.
   * @param bool $is_quiet
   *   Whether the standard output is left out of the command's output.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function runProcess(array $command_line, array $env, mixed $input = NULL, bool $is_quiet = FALSE): Process {
    $process = new Process($command_line, env: $env, input: $input, timeout: NULL);

    $process->run(function (string $type, string $data) use ($is_quiet): void {
      if (!$is_quiet || $type === Process::ERR) {
        $this->printOutput($data);
      }
    });

    return $process;
  }

  /**
   * Runs a program and prints nothing.
   *
   * @param list<string> $command_line
   *   The program and its arguments.
   * @param string|null $input
   *   The standard input, or NULL for none.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process, also when the program failed.
   */
  protected function capture(array $command_line, ?string $input = NULL): Process {
    $process = new Process($command_line, env: $this->variables->all(), input: $input, timeout: NULL);
    $process->run();

    return $process;
  }

  /**
   * Runs Drush and prints nothing.
   *
   * @param string ...$arguments
   *   The Drush command and its arguments.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process, also when Drush failed.
   */
  protected function captureDrush(string ...$arguments): Process {
    return $this->capture($this->container->wrap($this->buildDrushCommand(array_values($arguments))));
  }

  /**
   * Checks that a program is installed.
   *
   * @param string $name
   *   The name of the program.
   */
  protected function requireProgram(string $name): void {
    if ((new ExecutableFinder())->find($name) === NULL) {
      throw new \RuntimeException(sprintf("Command '%s' is not available.", $name));
    }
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

  /**
   * Prints an indented line.
   *
   * @param string $text
   *   The text.
   */
  protected function printNote(string $text): void {
    $this->output->writeln('       ' . OutputFormatter::escape($text));
  }

}
