<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\LoadedCopy;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Step;
use DrevOps\VortexTooling\TemporaryDirectory;

/**
 * Lists the steps that sanitize the site's database in place.
 */
trait DatabaseSanitizerTrait {

  use DumpLoaderTrait;
  use SanitizedDumpTrait;

  #[Setting('DRUPAL_ADMIN_EMAIL', 'Email address of user 1. Empty to leave it as it is')]
  protected string $adminEmail = '';

  /**
   * Whether the database has real data that has to be sanitized.
   */
  protected bool $isUnsanitized = FALSE;

  /**
   * The copy that is in the database before it is sanitized.
   */
  protected ?Copy $copyToSanitize = NULL;

  /**
   * Lists the steps that remove personal data.
   */
  protected function listSanitizeSteps(): void {
    if ($this->isUnsanitized) {
      $this->step('sanitize-db', 'Sanitize the database', $this->sanitizeDatabase(...), changes: 'the database', contract: new Contract(
        sprintf('the database has tables, and the table %s has the name of the sanitized copy', LoadedCopy::TABLE),
        fn(): bool => $this->hasTables() && $this->createLoadedCopy()->recall() === $this->getSanitizedName(),
        ['VORTEX_STEP_COPY' => $this->getSanitizedName(...)],
      ));
    }

    $this->step('set-accounts', 'Clear the name and the email address of user 0' . ($this->adminEmail === '' ? '' : ', and set the email address of user 1'), $this->setAccounts(...), changes: 'the database', contract: new Contract(
      'user 0 has no name and no email address' . ($this->adminEmail === '' ? '' : ', and the email address of user 1 is ' . $this->adminEmail),
      $this->hasSetAccounts(...),
    ));
  }

  /**
   * {@inheritdoc}
   */
  protected function runStep(Step $step, ?string $script): void {
    $is_load = $this->isUnsanitized && in_array($step->name, ['load-db', 'recreate-db', 'remember-copy'], TRUE);

    try {
      parent::runStep($step, $script);
    }
    catch (\RuntimeException $exception) {
      // A load that stops before the drop leaves the earlier data and its name.
      if ($is_load && ($this->hasDroppedTables || $script !== NULL || $step->name === 'remember-copy')) {
        $this->recordFailedLoad();
      }

      throw $exception;
    }

    if ($is_load) {
      $this->recordUnsanitized();
    }

    if ($step->name === 'sanitize-db' && $this->createLoadedCopy()->isPending()) {
      $this->createLoadedCopy()->setPending(FALSE);
    }
  }

  /**
   * Records that the loaded database still has to be sanitized.
   */
  protected function recordUnsanitized(): void {
    $loaded = $this->createLoadedCopy();
    $loaded->remember($this->getLoadedName());
    $loaded->setPending(TRUE);
  }

  /**
   * Gets the name of the copy that the steps load.
   *
   * @return string
   *   The name of the copy, or of the file or the image without one.
   */
  protected function getLoadedName(): string {
    return basename($this->path);
  }

  /**
   * Records that a load that failed can have left real data.
   */
  protected function recordFailedLoad(): void {
    try {
      $this->recordUnsanitized();
    }
    catch (\RuntimeException) {
      // The error of the load is the one to report.
    }
  }

  /**
   * Creates the object that remembers the loaded copy in the database.
   *
   * @return \DrevOps\VortexTooling\LoadedCopy
   *   The loaded copy.
   */
  protected function createLoadedCopy(): LoadedCopy {
    return new LoadedCopy($this->drushQuietly(...));
  }

  /**
   * Finds the copy that is in the database before it is sanitized.
   *
   * @return \DrevOps\VortexTooling\Copy
   *   The remembered copy, or one named after this environment without it.
   */
  protected function findCopyToSanitize(): Copy {
    // Loading the sanitized dump removes the remembered name.
    return $this->copyToSanitize ??= Copy::parse($this->createLoadedCopy()->recall() ?? '') ?? $this->createSiteCopy();
  }

  /**
   * Gets the name that the database remembers after it is sanitized.
   *
   * @return string
   *   The name.
   */
  protected function getSanitizedName(): string {
    return (string) $this->findCopyToSanitize()->asSanitized();
  }

  /**
   * Describes a sanitized dump that is taken from the site now.
   *
   * @return \DrevOps\VortexTooling\Copy
   *   The copy.
   */
  protected function createSiteCopy(): Copy {
    return new Copy(Dataset::Db, EnvironmentName::detect($this->variables->all())->name, TRUE, new \DateTimeImmutable(), 'sql');
  }

  /**
   * Replaces the database with a sanitized dump of itself.
   *
   * The tables are dropped only after the dump is complete. When loading it
   * fails, the dump is kept, because no other copy of the data may exist.
   */
  protected function sanitizeDatabase(): void {
    $copy = $this->findCopyToSanitize();

    try {
      $directory = new TemporaryDirectory(Copy::getDir($this->variables), '.sanitize');
      $path = $directory->path . '/' . $this->createSiteCopy();
      $this->writeSanitizedDump($path);
      CopyWriter::check($path);
    }
    catch (\RuntimeException $exception) {
      throw new \RuntimeException($exception->getMessage() . ' The database was not changed.', 0, $exception);
    }

    try {
      $this->load(path: $path);
    }
    catch (\RuntimeException $exception) {
      if (!$this->hasDroppedTables) {
        throw $exception;
      }

      $kept = Copy::getDir($this->variables) . '/' . basename($path);
      CopyWriter::saveExport($kept, static fn(string $temporary): bool => rename($path, $temporary));

      throw new \RuntimeException(sprintf('Loading the sanitized data failed, and the database is not complete. To load the data again, run "vortex import db %s".', $kept), 0, $exception);
    }

    $this->createLoadedCopy()->markSanitized($copy);
  }

  /**
   * Sets the accounts that sanitizing can change and the project needs.
   */
  protected function setAccounts(): void {
    $this->drush('sql:query', "UPDATE users_field_data SET name = '', mail = '' WHERE uid = 0");

    if ($this->adminEmail !== '') {
      $this->drush('sql:query', sprintf('UPDATE users_field_data SET mail = %s WHERE uid = 1', $this->quote($this->adminEmail)));
    }
  }

  /**
   * Checks whether the accounts are as setAccounts() leaves them.
   *
   * @return bool
   *   TRUE if they are.
   */
  protected function hasSetAccounts(): bool {
    $condition = "(uid = 0 AND (name <> '' OR mail <> ''))";

    if ($this->adminEmail !== '') {
      $condition .= sprintf(' OR (uid = 1 AND mail <> %s)', $this->quote($this->adminEmail));
    }

    return trim($this->drushQuietly('sql:query', 'SELECT COUNT(*) FROM users_field_data WHERE ' . $condition)) === '0';
  }

  /**
   * Quotes a value for a query.
   *
   * @param string $value
   *   The value.
   *
   * @return string
   *   The quoted value.
   */
  protected function quote(string $value): string {
    return "'" . strtr($value, ['\\' => '\\\\', "'" => "''"]) . "'";
  }

}
