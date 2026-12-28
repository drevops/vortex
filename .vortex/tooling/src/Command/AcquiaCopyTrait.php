<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\CopyNote;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\Remote\Request;
use DrevOps\VortexTooling\StepScripts;

/**
 * Prepares an environment on Acquia for a copy that Acquia itself makes.
 *
 * The environment only leaves a note. The machine that sent the request asks
 * Acquia for the copy, because an environment has no login that can read
 * another one. A hook of the environment finishes the job.
 *
 * The command has to have the place to copy from in '$from'.
 *
 * @see \DrevOps\VortexTooling\Command\RemoteCommand
 *
 * @phpstan-require-extends \DrevOps\VortexTooling\Command\VortexCommand
 */
trait AcquiaCopyTrait {

  /**
   * Checks whether Acquia itself makes the copy.
   *
   * @return bool
   *   TRUE between 2 environments on Acquia.
   */
  abstract protected function isCopiedByAcquia(): bool;

  /**
   * {@inheritdoc}
   */
  protected function getAcquiaSource(): string {
    return $this->isCopiedByAcquia() ? $this->from : '';
  }

  /**
   * Checks that another machine sent the command.
   */
  protected function checkIsRequested(): void {
    if (!$this->request instanceof Request) {
      $where = EnvironmentName::detect($this->variables->all())->name;

      throw new \RuntimeException(sprintf("Acquia copies data between its environments, and the request for a copy has to come from your own machine. Run this command there:\n\n  %s\n", $this->formatCommandLine($where)));
    }
  }

  /**
   * Gets what the copy is in the end.
   *
   * @return \DrevOps\VortexTooling\Decision\Mark
   *   The mark. Production is never sanitized.
   */
  protected function getAcquiaMark(): Mark {
    return $this->decidedFacts->location === Location::Production || $this->decision->data === Mark::Raw ? Mark::Raw : Mark::Sanitized;
  }

  /**
   * Describes what the copy is in the end, for the person who approves it.
   *
   * @return string
   *   The description.
   */
  protected function describeAcquiaData(): string {
    return $this->getAcquiaMark() === Mark::Raw ? 'real data' : 'real data at first, then sanitized by the hook there';
  }

  /**
   * Lists the step that leaves the note.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The data that is copied.
   */
  protected function listNoteStep(Dataset $dataset): void {
    $mark = $this->getAcquiaMark();

    if ($mark === Mark::Sanitized) {
      $this->checkHook($dataset);
    }

    // The data is not here yet, so the project's scripts cannot work on it.
    $this->scripts = new StepScripts('', (string) $this->getName());

    $note = new CopyNote($dataset, $this->variables);
    $contract = new Contract($note->path . ' exists', $note->exists(...));
    $this->step('leave-note', sprintf('Leave a note that the copy has to be %s', $mark === Mark::Raw ? 'real data' : 'sanitized'), fn() => $note->write($mark, $this->here->name), changes: 'the private files', contract: $contract);
  }

  /**
   * Checks that a hook of the deployed code can sanitize the copy.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The data that is copied.
   */
  protected function checkHook(Dataset $dataset): void {
    $event = $dataset->isDatabase() ? 'post-db-copy' : 'post-files-copy';
    $hooks = [];

    foreach (['common', $this->here->name] as $dir) {
      array_push($hooks, ...array_filter(glob(sprintf('hooks/%s/%s/*', $dir, $event)) ?: [], is_file(...)));
    }

    $advice = 'Nothing was changed. To copy real data, add --raw.';

    if ($hooks === []) {
      throw new \RuntimeException(sprintf('Nothing would sanitize the copy, because the code in this environment has no "%s" hook. %s', $event, $advice));
    }

    if (($this->variables->get('VORTEX_PROVISION_ACQUIA_SKIP')->value ?? '') === '1') {
      throw new \RuntimeException(sprintf('Nothing would sanitize the copy, because VORTEX_PROVISION_ACQUIA_SKIP is 1 in this environment. %s', $advice));
    }

    foreach ($hooks as $hook) {
      if (preg_match('#/vortex-provision\b#', (string) file_get_contents($hook)) === 1) {
        throw new \RuntimeException(sprintf('Nothing would sanitize the copy, because the hook %s runs "vortex-provision", which keeps a copied database as it is. %s', $hook, $advice));
      }
    }
  }

}
