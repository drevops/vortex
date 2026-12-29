<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\CopyNote;
use DrevOps\VortexTooling\Dataset;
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
   * Describes what the copy is in the end, for the person who approves it.
   *
   * @return string
   *   The description.
   */
  protected function describeAcquiaData(): string {
    return CopyNote::findMark($this->decision, $this->decidedFacts) === Mark::Raw ? 'real data' : 'real data at first, then sanitized by the hook there';
  }

  /**
   * Lists the step that leaves the note.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The data that is copied.
   */
  protected function listNoteStep(Dataset $dataset): void {
    $mark = CopyNote::findMark($this->decision, $this->decidedFacts);

    // The data is not here yet, so the project's scripts cannot work on it.
    $this->scripts = new StepScripts('', (string) $this->getName());

    $note = new CopyNote($dataset, $this->variables);

    if ($mark === Mark::Sanitized) {
      $this->checkHook($dataset);
    }
    elseif ($note->read($this->here->name) === Mark::Sanitized) {
      // The hook of the earlier copy would read the new note.
      throw new \RuntimeException(sprintf('Another copy to "%s" still has to be sanitized. Try again after its hook has finished, or after %d minutes.', $this->here->name, intdiv(CopyNote::LIFETIME, 60)));
    }

    $contract = new Contract($note->path . ' exists', $note->exists(...));
    $this->step('leave-note', sprintf('Leave a note that the copy has to be %s', $mark === Mark::Raw ? 'real data' : 'sanitized'), fn() => $note->write($mark, $this->here->name), changes: 'the note', contract: $contract);
  }

  /**
   * Checks that a hook of the deployed code reads the note.
   *
   * @param \DrevOps\VortexTooling\Dataset $dataset
   *   The data that is copied.
   */
  protected function checkHook(Dataset $dataset): void {
    // The first one makes 'provision' read the note.
    $event = $dataset->isDatabase() ? 'post-db-copy' : 'post-files-copy';
    $code = $dataset->isDatabase() ? 'VORTEX_PROVISION_COPIED_FROM' : TakeCopyNoteCommand::NAME . ' files';
    $hooks = [];

    foreach (['common', $this->here->name] as $dir) {
      array_push($hooks, ...array_filter(glob(sprintf('hooks/%s/%s/*', $dir, $event)) ?: [], is_file(...)));
    }

    $readers = array_filter($hooks, static fn(string $hook): bool => str_contains((string) file_get_contents($hook), $code));
    $advice = 'Nothing was changed. To copy real data, add --raw.';

    if ($readers === []) {
      throw new \RuntimeException(sprintf('Nothing would sanitize the copy, because the code in this environment has no "%s" hook that contains "%s". %s', $event, $code, $advice));
    }

    // The hook for files does not provision the site.
    foreach ($dataset->isDatabase() ? ['VORTEX_PROVISION_ACQUIA_SKIP', 'VORTEX_PROVISION_SKIP'] : ['VORTEX_PROVISION_ACQUIA_SKIP'] as $switch) {
      if (($this->variables->get($switch)->value ?? '') === '1') {
        throw new \RuntimeException(sprintf('Nothing would sanitize the copy, because %s is 1 in this environment. %s', $switch, $advice));
      }
    }
  }

}
