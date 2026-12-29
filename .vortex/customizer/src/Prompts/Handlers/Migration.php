<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts\Handlers;

use DrevOps\VortexCustomizer\Prompts\DataSettingsTrait;
use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\JsonManipulator;
use DrevOps\VortexCustomizer\Utils\Yaml;

class Migration extends AbstractHandler {

  use DataSettingsTrait;

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Use a second database for migrations?';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Adds a second database service for Drupal migrations.';
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    if (!$this->isInstalled()) {
      return NULL;
    }

    try {
      $dc = Yaml::parseFile($this->dstDir . '/docker-compose.yml');
    }
    catch (\Exception) {
      return NULL;
    }

    return isset($dc['services']['database2']);
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    $v = $this->getResponseAsBool();
    $t = $this->tmpDir;
    $w = $this->webroot;

    if ($v) {
      File::removeTokenAsync('!MIGRATION');
      $this->processSettings();
    }
    else {
      File::removeTokenAsync('MIGRATION');
      File::remove($t . '/' . $w . '/sites/default/settings.migration.php');
      File::remove($t . '/' . $w . '/modules/custom/ys_migrate');
      File::replaceContentInFile($t . '/docker-compose.yml', 'PMA_HOSTS: database,database2', 'PMA_HOSTS: database');

      $cj = JsonManipulator::fromFile($t . '/composer.json');
      if ($cj instanceof JsonManipulator) {
        $cj->removeSubNode('require', 'drupal/migrate_plus');
        $cj->removeSubNode('require', 'drupal/migrate_tools');
        file_put_contents($t . '/composer.json', $cj->getContents());
      }
    }
  }

  /**
   * Write the settings of the migration database.
   *
   * The migrated site is another project, so its database always comes from an
   * origin. It has a depot whenever the site's own database has one.
   */
  protected function processSettings(): void {
    $flow = $this->responses[DataFlow::id()] ?? NULL;
    $has_depot = in_array($flow, DataFlow::PUSH_FLOWS, TRUE);
    $is_image = $this->isMigrationInImage();
    $origin = $this->getMigrationOrigin();
    $depot = $has_depot ? $this->getDepotProvider('DB2') : '';

    $this->writeSetting('VORTEX_DB2_STORAGE', $is_image ? 'image' : 'dump');
    $this->writeSetting('VORTEX_DB2_ORIGIN', $origin);
    $this->writeSetting('VORTEX_DB2_PULL_FROM', $is_image ? 'depot2' : ($has_depot ? 'depot' : 'origin'));

    if ($has_depot) {
      $this->writeSetting('VORTEX_DB2_DEPOT', $depot);
    }
    else {
      $this->writeSettingIfPresent('VORTEX_DB2_DEPOT', '');
    }

    // Both databases share a bucket, so the second one has its own prefix.
    if ($depot === 's3' && ($this->getSettings()['VORTEX_DB2_DEPOT_S3_BUCKET'] ?? '') === '') {
      $bucket = $this->getExisting('VORTEX_DB_DEPOT_S3_BUCKET');
      $this->writeSetting('VORTEX_DB2_DEPOT_S3_BUCKET', $bucket !== '' ? $bucket : $this->getBucketName('database'));
      $this->writeSetting('VORTEX_DB2_DEPOT_S3_PREFIX', 'db2/');
    }

    if ($flow === DataFlow::RAW_PULL) {
      $this->writeSetting('VORTEX_DB2_PULL_SANITIZE', '0');
    }
    else {
      $this->writeSettingIfPresent('VORTEX_DB2_PULL_SANITIZE', '1');
    }

    $this->removeUnusedProviders('DB2_ORIGIN', static::ORIGIN_PROVIDERS, $origin);
    $this->removeUnusedProviders('DB2_DEPOT', static::DEPOT_PROVIDERS, $depot);

    File::removeTokenAsync($is_image ? '!DB2_DEPOT_REGISTRY' : 'DB2_DEPOT_REGISTRY');
  }

}
