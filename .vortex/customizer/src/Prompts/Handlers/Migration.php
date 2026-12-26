<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts\Handlers;

use DrevOps\VortexCustomizer\Utils\File;
use DrevOps\VortexCustomizer\Utils\JsonManipulator;
use DrevOps\VortexCustomizer\Utils\Yaml;

class Migration extends AbstractHandler {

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

}
