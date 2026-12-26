<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Prompts\Handlers;

use DrevOps\VortexCli\Utils\File;
use DrevOps\VortexCli\Utils\JsonManipulator;

/**
 * Copy production backups to storage outside the hosting provider.
 *
 * Ships the Backup and Migrate module with an Amazon S3 destination, a recipe
 * with the schedules, a deploy step that applies it and a settings file that
 * enables the schedules in production.
 */
class OffsiteBackups extends AbstractHandler {

  const NONE = 'none';

  const S3 = 's3';

  /**
   * Packages required only by the off-site backups.
   *
   * @var string[]
   */
  protected const PACKAGES = ['drupal/backup_migrate', 'drupal/backup_migrate_aws_s3'];

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Off-site backups';
  }

  /**
   * {@inheritdoc}
   */
  public static function description(array $responses): ?string {
    return <<<DOC
Copies of the production database and public files in a bucket that you control, separate from the hosting provider's own backups.

Backs up the database every day and the public files every week when cron runs. Only production uploads backups, and only when the bucket variables are set.
DOC;
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Where to keep backups outside the hosting provider.';
  }

  /**
   * {@inheritdoc}
   */
  public function options(array $responses): ?array {
    return [
      self::NONE => 'None',
      self::S3 => 'Amazon S3 with Backup and Migrate',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    return self::NONE;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    if (!$this->isInstalled()) {
      return NULL;
    }

    return File::exists($this->dstDir . '/' . $this->webroot . '/sites/default/includes/modules/settings.backup_migrate.php') ? self::S3 : self::NONE;
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    if ($this->getResponseAsString() === self::S3) {
      return;
    }

    $t = $this->tmpDir;
    $w = $this->webroot;

    File::remove([
      $t . '/recipes/backup_migrate',
      $t . '/' . $w . '/sites/default/includes/modules/settings.backup_migrate.php',
      $t . '/' . $w . '/modules/custom/ys_base/src/Plugin/DeployStep/SetUpOffsiteBackupsDeployStep.php',
    ]);

    $cj = JsonManipulator::fromFile($t . '/composer.json');
    if ($cj instanceof JsonManipulator) {
      foreach (self::PACKAGES as $package) {
        $cj->removeSubNode('require', $package);
      }

      File::dump($t . '/composer.json', $cj->getContents());
    }

    File::removeLineInFile($t . '/tests/phpunit/Drupal/EnvironmentSettingsTest.php', '/\s*\$config\[\'backup_migrate\..*;(\r?\n)?/');

    File::removeTokenAsync('OFFSITE_BACKUPS');
  }

}
