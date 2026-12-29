<?php

declare(strict_types=1);

namespace Drupal\ys_migrate\Plugin\DeployStep;

use DrevOps\EnvironmentDetector\Environment;
use Drupal\Core\Database\Database;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\deploy_steps\Attribute\DeployStep;
use Drupal\deploy_steps\DeployStepBase;
use Drupal\deploy_steps\DeployStepInterface;
use Drupal\deploy_steps\DrushTrait;
use Drupal\deploy_steps\EnvTrait;
use Drupal\deploy_steps\EnvironmentTrait;

/**
 * Imports migration content on non-production deploys.
 *
 * Models the deploy_steps `ImportMigrationsDeployStep` example - a thin
 * `migrate:import` shaped by DRUPAL_MIGRATION_* variables - plus a check that
 * the `migrate` connection has the source database. The step never loads that
 * database: `vortex import db2` does. Runs in the POST phase, after the deploy
 * hook body.
 *
 * `migrate:import` builds a Drupal batch that Drush processes across restarting
 * subprocesses (via the DrushTrait::drush() helper), so a large import stays
 * within memory bounds; it is idempotent on re-run.
 *
 * @codeCoverageIgnore
 */
#[DeployStep(
  id: 'ys_migrate_content',
  label: new TranslatableMarkup('Import migration content'),
  weight: 0,
  phase: DeployStepInterface::PHASE_POST,
)]
final class MigrateContentDeployStep extends DeployStepBase {

  use DrushTrait;
  use EnvTrait;
  use EnvironmentTrait;

  /**
   * Table probed in the source database to verify it is populated.
   */
  private const string PROBE_TABLE = 'categories';

  /**
   * {@inheritdoc}
   */
  public function skip(): ?string {
    if ($this->environment() === Environment::PRODUCTION) {
      return 'production environment';
    }

    if ($this->env('DRUPAL_MIGRATION_SKIP', '0') === '1') {
      return 'DRUPAL_MIGRATION_SKIP is set';
    }

    return $this->moduleHandler->moduleExists('migrate_tools') ? NULL : 'migrate_tools module is not enabled';
  }

  /**
   * {@inheritdoc}
   */
  public function run(): void {
    $this->checkSourceDatabase();

    $options = ['all' => TRUE];

    // A limit of 0 imports everything; any positive value caps the batch.
    $limit = (int) $this->env('DRUPAL_MIGRATION_IMPORT_LIMIT', '50');

    if ($limit > 0) {
      $options['limit'] = $limit;
    }

    if ($this->env('DRUPAL_MIGRATION_UPDATE', '0') === '1') {
      $options['update'] = TRUE;
    }

    // Indexing each migrated entity as it is saved makes the import slower and
    // leaves the index holding intermediate states, so the search server is
    // disabled for the duration of the run and the index is rebuilt after it.
    $disable_search = $this->searchDisabled();

    if ($disable_search) {
      $this->drush('search-api:server-disable', ['solr']);
    }

    $this->drush('migrate:import', [], $options);

    if ($disable_search) {
      $this->drush('search-api:server-enable', ['solr']);
      $this->drush('search-api:enable-all');
    }
  }

  /**
   * Checks whether the search server should be disabled during the import.
   *
   * @return bool
   *   TRUE when the Solr server is present and disabling it was not opted out.
   */
  protected function searchDisabled(): bool {
    if ($this->env('DRUPAL_MIGRATION_SEARCH_DISABLE', '1') !== '1') {
      return FALSE;
    }

    return $this->moduleHandler->moduleExists('search_api_solr');
  }

  /**
   * Checks that the source database is loaded.
   *
   * @throws \RuntimeException
   *   If the probe table cannot be read.
   */
  protected function checkSourceDatabase(): void {
    if (!$this->sourceDatabaseIntact()) {
      throw new \RuntimeException(sprintf('The migration database has no table "%s" that can be read. Load the database with "vortex import db2".', self::PROBE_TABLE));
    }
  }

  /**
   * Checks whether the source database contains the probe table.
   *
   * @return bool
   *   TRUE when the probe table is queryable.
   */
  protected function sourceDatabaseIntact(): bool {
    try {
      Database::getConnection('default', 'migrate')->select(self::PROBE_TABLE)->countQuery()->execute()->fetchField();

      return TRUE;
    }
    catch (\Exception) {
      return FALSE;
    }
  }

}
