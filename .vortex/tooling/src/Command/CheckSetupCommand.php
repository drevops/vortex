<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\AccessNeed;
use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Credentials;
use DrevOps\VortexTooling\DataFlow;
use DrevOps\VortexTooling\DataFlowType;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Hosting;
use DrevOps\VortexTooling\EnvironmentKind;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\Finding;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\PlaceKind;
use DrevOps\VortexTooling\Places;
use DrevOps\VortexTooling\Rule;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Checks that this environment has the access that the data flow gives it.
 *
 * Something missing fails the command. Something extra is only a warning. It
 * also reports every problem that a rule finds in the settings.
 */
#[AsCommand('check setup', 'Check that this environment has the settings and the keys it needs, and no others')]
class CheckSetupCommand extends VortexCommand {

  /**
   * The file that is uploaded to test a key.
   */
  const TEST_FILE = __DIR__ . '/../check-setup.txt';

  #[Setting('VORTEX_HOSTING', "The project's hosting: lagoon or acquia. Empty for none")]
  protected string $hosting = '';

  /**
   * Problems with the settings, found before the check.
   *
   * @var list<string>
   */
  protected array $settingProblems = [];

  /**
   * Problems with the settings of datasets that are not used here.
   *
   * @var list<string>
   */
  protected array $unusedProblems = [];

  /**
   * Number of errors that the check has found.
   */
  protected int $errors = 0;

  /**
   * What the rules found, except the access that this environment has.
   *
   * @var list<\DrevOps\VortexTooling\Finding>
   */
  protected array $findings = [];

  /**
   * The rules about the settings.
   */
  protected ConfigurationCheck $configuration;

  /**
   * The data flow of the project.
   */
  protected DataFlow $flow;

  /**
   * The credentials of this environment.
   */
  protected Credentials $credentials;

  /**
   * The kind of this environment.
   */
  protected EnvironmentKind $kind;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http = new HttpClient()) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    $this->errors = 0;
    $this->unusedProblems = [];
    $this->configuration = new ConfigurationCheck($this->variables);
    $this->flow = new DataFlow($this->variables);
    $this->credentials = new Credentials($this->variables);
    $this->kind = EnvironmentKind::detect($this->variables->all());

    if (!in_array($this->hosting, ['', Hosting::Lagoon->value, Hosting::Acquia->value], TRUE)) {
      $problems[] = 'VORTEX_HOSTING must be lagoon or acquia.';
    }

    foreach (Dataset::cases() as $dataset) {
      $found = (new Places($this->variables, $dataset))->findProblems();

      if ($this->flow->usesDataset($this->kind, $dataset)) {
        array_push($problems, ...$found);
      }
      else {
        array_push($this->unusedProblems, ...$found);
      }
    }

    $this->settingProblems = array_values(array_unique([...$problems, ...$this->flow->findProblems()]));

    return $this->settingProblems;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('check-access', 'Check the access of this environment', $this->checkAccess(...), changes: $this->describeChanges());
  }

  /**
   * Describes what the check changes for a moment.
   *
   * @return string
   *   The depots that get a test file, or an empty string if none does.
   */
  protected function describeChanges(): string {
    $labels = [];

    foreach ($this->flow->findNeeds($this->kind) as $need) {
      $storage = $need->target instanceof Place && $need->target->kind === PlaceKind::Depot ? Storage::create($need->target, $this->http) : NULL;

      if ($storage instanceof Storage && $this->canTestWriting($need) && $storage->findProblems() === []) {
        $labels[] = $this->describeTarget($storage->place);
      }
    }

    return $labels === [] ? '' : sprintf('only a test file, which it removes: %s', implode(', ', $labels));
  }

  /**
   * Compares the access of this environment with the data flow.
   */
  protected function checkAccess(): void {
    $environment = $this->describeEnvironment();
    $this->output->writeln(OutputFormatter::escape('Environment: ' . $environment));
    $this->output->writeln('Data flow: ' . ($this->flow->getType()->value ?? 'none'));

    foreach ($this->settingProblems as $problem) {
      $this->printMissing($problem);
    }

    foreach (array_diff($this->unusedProblems, $this->settingProblems) as $problem) {
      $this->printExtra($problem . ' It is not used here.');
    }

    $raw = array_filter($this->configuration->findRawDatabases(), fn(Dataset $dataset): bool => $this->flow->usesDataset($this->kind, $dataset));
    $public_cache = $this->configuration->findPublicCache($this->http, ...$raw);
    $this->findings = array_merge($this->configuration->findInSettings(), $public_cache);

    foreach (array_filter($this->findings, static fn(Finding $finding): bool => $finding->rule->isError()) as $finding) {
      $this->printMissing($finding->describe());
    }

    $needs = $this->flow->findNeeds($this->kind);

    foreach ($needs as $need) {
      $this->checkNeed($need);
    }

    $this->checkExtra($needs);

    if ($needs === [] && $this->errors === 0) {
      $this->printLine('info', '✓', 'nothing has to be reached from here');
    }

    $this->printWarnings();

    if ($this->errors > 0) {
      throw new \RuntimeException(sprintf('The setup of %s is not complete. Errors: %d.', $environment, $this->errors));
    }
  }

  /**
   * Prints the warnings that the project does not ignore.
   */
  protected function printWarnings(): void {
    $warnings = array_filter($this->findings, fn(Finding $finding): bool => !$finding->rule->isError() && !$this->isIgnored($finding->rule));

    if ($warnings === []) {
      return;
    }

    $this->output->writeln('Warnings');

    foreach ($warnings as $finding) {
      $this->output->writeln(OutputFormatter::escape(sprintf('  %-18s %s', $finding->rule->value, $finding->text)));
    }
  }

  /**
   * Checks that the environment has an access.
   *
   * @param \DrevOps\VortexTooling\AccessNeed $need
   *   The need.
   */
  protected function checkNeed(AccessNeed $need): void {
    $target = $need->target;
    $label = $this->describeNeed($need);

    $storage = $target instanceof Place && $target->kind === PlaceKind::Depot ? Storage::create($target, $this->http) : NULL;

    $missing = match (TRUE) {
      $storage instanceof Storage => $storage->findProblems(),
      $target instanceof Place => $this->credentials->findMissingForPlace($target),
      $target instanceof EnvironmentName => $this->credentials->findMissingForHosting($this->getHosting(), $this->needsAcquiaSsh()),
      default => $this->credentials->findMissingForDeployment(),
    };

    if ($missing !== []) {
      foreach ($need->isRequired ? array_diff($missing, $this->settingProblems) : [] as $problem) {
        $this->printMissing(sprintf('%s: %s Set it for %s.', $label, $problem, $this->describeEnvironment()));
      }

      return;
    }

    // The key of an origin can be limited to 1 file, so it cannot be tested by
    // listing the others.
    if ($storage instanceof Storage) {
      $this->checkStorage($need, $storage, $label);

      return;
    }

    $this->printLine('info', '✓', $label . ($target === NULL ? '' : ': the login is set, and was not tested'));
  }

  /**
   * Checks what a key can do in a depot.
   *
   * @param \DrevOps\VortexTooling\AccessNeed $need
   *   The need.
   * @param \DrevOps\VortexTooling\Storage\Storage $storage
   *   The depot.
   * @param string $label
   *   The text that describes the need.
   */
  protected function checkStorage(AccessNeed $need, Storage $storage, string $label): void {
    try {
      $names = $storage->listCopies();

      if ($need->isWrite) {
        $this->testWriting($storage);
      }
    }
    catch (\RuntimeException $exception) {
      $text = sprintf('%s: %s', $label, $exception->getMessage());
      $need->isRequired ? $this->printMissing($text) : $this->printExtra($text);

      return;
    }

    $this->printLine('info', '✓', $label);

    $dataset = $storage->place->dataset;
    array_push($this->findings, ...$this->configuration->findStaleCopy($storage->place, Copy::findNewest($names, $dataset, $this->configuration->isSanitized($dataset, 'PULL'))));

    if ($this->canTestWriting($need) && !$need->isWrite) {
      $this->checkReadOnly($storage);
    }
  }

  /**
   * Checks that a key cannot write to a depot.
   *
   * @param \DrevOps\VortexTooling\Storage\Storage $storage
   *   The depot.
   */
  protected function checkReadOnly(Storage $storage): void {
    $label = 'write ' . $this->describeTarget($storage->place);
    $names = implode(', ', $this->credentials->findSetForPlace($storage->place));

    try {
      $is_writable = $this->testWriting($storage, FALSE);
    }
    catch (\RuntimeException $exception) {
      $this->printExtra(sprintf('%s: not needed here. Use a key that can only read in %s. %s', $label, $names, $exception->getMessage()), Rule::KeyTooWide);

      return;
    }

    if ($is_writable) {
      $this->printExtra(sprintf('%s: not needed here. Use a key that can only read in %s', $label, $names), Rule::KeyTooWide);
    }
  }

  /**
   * Uploads a test file to a depot and removes it.
   *
   * @param \DrevOps\VortexTooling\Storage\Storage $storage
   *   The depot.
   * @param bool $is_required
   *   Whether a refused upload is a problem.
   *
   * @return bool
   *   TRUE if the depot accepted the file.
   *
   * @throws \RuntimeException
   *   When the file stays in the depot, or a required upload was refused.
   */
  protected function testWriting(Storage $storage, bool $is_required = TRUE): bool {
    // No copy has a name like this, so nothing pulls or loads the file.
    $name = sprintf('vortex-check-setup-%s.txt', bin2hex(random_bytes(8)));

    try {
      $storage->upload(self::TEST_FILE, $name);
    }
    catch (\RuntimeException $exception) {
      $this->removeUnconfirmed($storage, $name);

      return $is_required ? throw $exception : FALSE;
    }

    try {
      $storage->remove($name);
    }
    catch (\RuntimeException $exception) {
      throw new \RuntimeException(sprintf('The test file %s is still in the depot, so remove it by hand. %s', $name, $exception->getMessage()), 0, $exception);
    }

    return TRUE;
  }

  /**
   * Removes a test file whose upload failed.
   *
   * A lost response fails an upload that the depot has accepted.
   *
   * @param \DrevOps\VortexTooling\Storage\Storage $storage
   *   The depot.
   * @param string $name
   *   The name of the file.
   */
  protected function removeUnconfirmed(Storage $storage, string $name): void {
    try {
      $storage->remove($name);
    }
    catch (\RuntimeException) {
      // Usually there is no file, or the key cannot change anything.
    }
  }

  /**
   * Warns about the credentials that this environment does not need.
   *
   * @param array<string, \DrevOps\VortexTooling\AccessNeed> $needs
   *   The needs, keyed by AccessNeed::getKey().
   */
  protected function checkExtra(array $needs): void {
    foreach (Dataset::cases() as $dataset) {
      foreach ((new Places($this->variables, $dataset))->all() as $place) {
        $names = isset($needs[AccessNeed::getKey($place)]) ? [] : $this->credentials->findSetForPlace($place);
        $this->printExtraLogin('read ' . $place->getFullLabel(), $names);
      }
    }

    $is_hosting_read = array_filter($needs, static fn(AccessNeed $need): bool => $need->target instanceof EnvironmentName) !== [];

    foreach ([Hosting::Lagoon, Hosting::Acquia] as $hosting) {
      $names = $is_hosting_read && $hosting === $this->getHosting() ? [] : $this->credentials->findSetForHosting($hosting);
      $this->printExtraLogin(sprintf('read prod (%s)', $hosting->value), $names);
    }

    $this->printExtraLogin('deploy', isset($needs[AccessNeed::getKey(NULL)]) ? [] : $this->credentials->findSetForDeployment());
  }

  /**
   * Reports a login that this environment does not need.
   *
   * A maintainer can have it on their own machine.
   *
   * @param string $label
   *   What the login allows.
   * @param list<string> $names
   *   The variables with the login, or an empty array if there is none.
   */
  protected function printExtraLogin(string $label, array $names): void {
    if ($names === []) {
      return;
    }

    if ($this->kind === EnvironmentKind::Local) {
      $this->printLine('comment', '-', sprintf('%s: only a maintainer needs it here. It comes from %s', $label, implode(', ', $names)));

      return;
    }

    $this->printExtra(sprintf('%s: not needed here. Remove %s', $label, implode(', ', $names)), Rule::AccessTooWide);
  }

  /**
   * Checks whether a key's access to a depot is tested by writing.
   *
   * @param \DrevOps\VortexTooling\AccessNeed $need
   *   The need.
   *
   * @return bool
   *   TRUE if the environment has to write, or must not and the project wants
   *   to know.
   */
  protected function canTestWriting(AccessNeed $need): bool {
    return $need->isWrite || (!$need->canWrite && !$this->isIgnored(Rule::KeyTooWide));
  }

  /**
   * Checks whether Acquia has to be reached over SSH.
   *
   * @return bool
   *   TRUE for sanitized copies and files. Its API gives only raw backups.
   */
  protected function needsAcquiaSsh(): bool {
    return $this->flow->getType() === DataFlowType::SanitizedPull || ($this->kind === EnvironmentKind::Local && $this->flow->getType(Dataset::Files)?->isPull() === TRUE);
  }

  /**
   * Gets the project's hosting.
   *
   * @return \DrevOps\VortexTooling\Decision\Hosting
   *   The hosting, or None if the setting is wrong.
   */
  protected function getHosting(): Hosting {
    return Hosting::tryFrom($this->hosting) ?? Hosting::None;
  }

  /**
   * Describes this environment for people.
   *
   * @return string
   *   The name, and in CI also the job, such as 'ci, job test'.
   */
  protected function describeEnvironment(): string {
    $variables = $this->variables->all();
    $job = $this->kind->isCi() ? EnvironmentKind::findJob($variables) : '';

    return EnvironmentName::detect($variables)->name . ($job === '' ? '' : ', job ' . $job);
  }

  /**
   * Describes a need for people.
   *
   * @param \DrevOps\VortexTooling\AccessNeed $need
   *   The need.
   *
   * @return string
   *   The text, such as 'read depot (s3)'.
   */
  protected function describeNeed(AccessNeed $need): string {
    if ($need->target === NULL) {
      return 'deploy';
    }

    $verbs = array_keys(array_filter(['read' => $need->isRead, 'write' => $need->isWrite || !$need->isRead]));

    return implode(' and ', $verbs) . ' ' . $this->describeTarget($need->target);
  }

  /**
   * Describes a place for people.
   *
   * @param \DrevOps\VortexTooling\Place|\DrevOps\VortexTooling\EnvironmentName $target
   *   The place.
   *
   * @return string
   *   The text. A dataset other than the database is named too.
   */
  protected function describeTarget(Place|EnvironmentName $target): string {
    if ($target instanceof EnvironmentName) {
      return $target->name . ($this->getHosting() === Hosting::None ? '' : sprintf(' (%s)', $this->hosting));
    }

    return $target->getFullLabel();
  }

  /**
   * Prints an error, and counts it.
   *
   * @param string $text
   *   The text.
   */
  protected function printMissing(string $text): void {
    $this->errors++;
    $this->printLine('fg=red', '✗', $text);
  }

  /**
   * Prints a warning.
   *
   * @param string $text
   *   The text.
   * @param \DrevOps\VortexTooling\Rule|null $rule
   *   The rule that found it, or NULL if it is not about a rule. A rule that
   *   the project ignores prints nothing.
   */
  protected function printExtra(string $text, ?Rule $rule = NULL): void {
    if ($rule instanceof Rule && $this->isIgnored($rule)) {
      return;
    }

    $this->printLine('fg=yellow', '!', $rule instanceof Rule ? (new Finding($rule, $text))->describe() : $text);
  }

  /**
   * Prints a result.
   *
   * @param string $style
   *   The style of the sign.
   * @param string $sign
   *   The sign.
   * @param string $text
   *   The text.
   */
  protected function printLine(string $style, string $sign, string $text): void {
    $this->output->writeln(sprintf('  <%s>%s</> %s', $style, $sign, OutputFormatter::escape($text)));
  }

}
