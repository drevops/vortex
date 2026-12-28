<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Hosting;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentKind;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Remote\CopyOffer;

/**
 * Gets a copy from an environment of the project over SSH.
 *
 * The command has to use EnvironmentsTrait and SshTrait too.
 *
 * @phpstan-require-extends \DrevOps\VortexTooling\Command\PullDbPlaceCommand
 */
trait ServedCopyTrait {

  use ReceivesCopyTrait;

  /**
   * Seconds that the clock of an environment can be ahead.
   */
  const CLOCK_TOLERANCE = 300;

  /**
   * The word that names the environment to pull from.
   */
  protected EnvironmentName $from;

  /**
   * Whether the copy still has to be made.
   */
  protected bool $isNew = FALSE;

  /**
   * Sets the environment to pull from.
   *
   * @param \DrevOps\VortexTooling\EnvironmentName $from
   *   The word that names it.
   * @param bool $is_named
   *   Whether it was given on the command line.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  public function useEnvironment(EnvironmentName $from, bool $is_named): array {
    $this->from = $from;
    $this->isPlaceNamed = $is_named;

    return $this->findAgeProblems();
  }

  /**
   * Checks whether only Acquia itself can bring the data here.
   *
   * @return bool
   *   TRUE in an environment on Acquia.
   */
  public function isBetweenAcquiaEnvironments(): bool {
    return $this->getHosting() === Hosting::Acquia && Location::detect($this->variables->all())->isHosting();
  }

  /**
   * {@inheritdoc}
   */
  public function describePlace(): array {
    if ($this->isBetweenAcquiaEnvironments()) {
      return ['From' => $this->from->name, 'Copy' => 'made by Acquia'];
    }

    return [
      'From' => (string) $this->environment?->describe(),
      'Copy' => $this->copy . ($this->isNew ? ', which is made now' : ''),
    ] + parent::describePlace();
  }

  /**
   * {@inheritdoc}
   */
  protected function getLabel(): string {
    return $this->environment?->identify() . ($this->isInDataFlow() ? '' : ', break glass');
  }

  /**
   * {@inheritdoc}
   *
   * 2 words can name the same environment, such as a role and its branch.
   */
  protected function getPlace(): EnvironmentName {
    foreach ($this->flow->findNeeds(EnvironmentKind::detect($this->variables->all()), $this->getDataset()) as $need) {
      if ($this->environment instanceof HostingEnvironment && $need->target instanceof EnvironmentName && in_array($this->environment, $this->environments->find($need->target), TRUE)) {
        return $need->target;
      }
    }

    return $this->from;
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    if ($this->isBetweenAcquiaEnvironments()) {
      return sprintf('the %s of "%s", copied by Acquia', $this->getDataset()->isDatabase() ? 'database' : 'files', $this->from->name);
    }

    // The name of a new copy has the time in it.
    return $this->isNew ? sprintf('a new %s copy from %s', $this->getMark()->value, $this->environment?->identify()) : parent::getCopy();
  }

  /**
   * {@inheritdoc}
   */
  protected function ask(Decision $decision, Facts $facts): ?Facts {
    // Another name cannot help when no environment matches.
    return $decision->reason === Reason::ChooseEnvironment && $this->chooseEnvironment() ? $this->createFacts(Reach::Available) : NULL;
  }

  /**
   * Checks whether an environment is Production.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return bool
   *   TRUE if it is.
   */
  protected function isProduction(HostingEnvironment $environment): bool {
    return $environment->type === Environment::PRODUCTION;
  }

  /**
   * Finds the sanitized copy to take from the environment.
   *
   * Only Production keeps copies up to date, so any other environment always
   * makes a new one.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   */
  protected function findSanitizedCopy(HostingEnvironment $environment): void {
    $this->output->writeln(sprintf('Asking "%s" over SSH.', $environment->name));
    $dataset = $this->getDataset();
    $offer = $this->askForCopies($environment);
    $this->isNew = $this->isNewWanted || $offer->found === '' || !$this->isProduction($environment);

    $copy = Copy::parse($this->isNew ? $offer->new : $offer->found);

    if (!$copy instanceof Copy || !$copy->sanitized || $copy->dataset !== $dataset || $copy->extension !== ($dataset->isDatabase() ? 'sql' : '')) {
      throw new \RuntimeException(sprintf('The environment "%s" did not name a sanitized copy of the %s.', $environment->name, $dataset->isDatabase() ? 'database' : 'files'));
    }

    $expected = new Copy($dataset, $this->findCopySource($environment), TRUE, $copy->time, $copy->extension);

    // A wrong name could pass for a copy of another place, or stay the newest
    // one.
    if ($copy->from !== $expected->from || $copy->time->getTimestamp() > time() + self::CLOCK_TOLERANCE) {
      throw new \RuntimeException(sprintf('The environment "%s" named the copy %s, but its name has to begin with "%s.%s." and its time cannot be in the future.', $environment->name, $copy, strtolower($dataset->value), $expected->from));
    }

    $this->copy = $copy;
  }

  /**
   * Finds the word that the environment uses for itself in a copy's name.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return string
   *   The word, such as 'prod' or 'pr-123'.
   */
  protected function findCopySource(HostingEnvironment $environment): string {
    $names = array_map(EnvironmentName::getVariable(...), EnvironmentName::ROLES);

    return EnvironmentName::detect($environment->variables + array_intersect_key($this->variables->all(), array_flip($names)))->name;
  }

  /**
   * {@inheritdoc}
   *
   * The person typed the name of the command that this one is a part of.
   */
  protected function formatCommandLine(?string $where = NULL): string {
    $name = (string) $this->input->getFirstArgument();

    return str_replace(' ' . escapeshellarg($name), ' ' . $name, parent::formatCommandLine($where));
  }

  /**
   * Asks the environment which copies it has.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param string $name
   *   Name of the copy to ask about, or an empty string for the newest one.
   *
   * @return \DrevOps\VortexTooling\Remote\CopyOffer
   *   The answer. The environment confirmed its name and its type.
   */
  protected function askForCopies(HostingEnvironment $environment, string $name = ''): CopyOffer {
    $process = $this->connectQuietly($this->getServeCommand($environment, 'find', $name === '' && !$this->getDataset()->isDatabase() ? strtolower($this->getDataset()->value) : $name));
    $offer = $process->isSuccessful() ? CopyOffer::find($process->getOutput()) : NULL;

    if (!$offer instanceof CopyOffer) {
      throw new \RuntimeException($this->explainFailedConnection($environment, $process) ?? sprintf('The environment "%s" did not say which copies it has: exit code %d. The deployed code needs a version of Vortex that can send copies.', $environment->name, $process->getExitCode()));
    }

    $this->checkIdentity($environment, $offer->name, $offer->type);

    return $offer;
  }

  /**
   * Adds the step that makes the new copy in the environment, if there is one.
   */
  protected function addExportStep(): void {
    $environment = $this->environment;

    if (!$this->isNew || !$this->sanitize || !$environment instanceof HostingEnvironment) {
      return;
    }

    $name = (string) $this->copy;
    $contract = new Contract(sprintf('"%s" has the sanitized export %s', $environment->name, $name), fn(): bool => $this->hasExport($environment), ['VORTEX_STEP_COPY' => $name]);
    $this->step('export-copy', sprintf('Export %s in %s', $name, $environment->identify()), fn() => $this->exportCopy($environment), changes: 'the copies in ' . $environment->name, contract: $contract);
  }

  /**
   * Checks whether the environment has the new export.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return bool
   *   TRUE if it does.
   */
  protected function hasExport(HostingEnvironment $environment): bool {
    $name = (string) $this->copy;

    return $this->askForCopies($environment, $name)->found === $name;
  }

  /**
   * Exports the sanitized copy in the environment.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   */
  protected function exportCopy(HostingEnvironment $environment): void {
    $this->checkResult($environment, $this->runProcess($this->getServeCommand($environment, 'export', (string) $this->copy), []));
  }

  /**
   * Gets the command line that runs 'vortex serve copy' in the environment.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param string $action
   *   The action.
   * @param string $name
   *   The name of a copy or 'files', without characters that a shell changes.
   *
   * @return list<string>
   *   The SSH client and its arguments.
   */
  protected function getServeCommand(HostingEnvironment $environment, string $action, string $name = ''): array {
    return $this->getEnvironmentCommandLine($environment, rtrim(ServeCopyCommand::NAME . ' ' . $action . ' ' . $name));
  }

}
