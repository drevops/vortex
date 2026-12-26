<?php

/**
 * @file
 * Backup and Migrate settings.
 */

declare(strict_types=1);

use DrevOps\EnvironmentDetector\Environment;

$backup_s3_bucket = getenv('DRUPAL_BACKUP_S3_BUCKET');
$backup_s3_region = getenv('DRUPAL_BACKUP_S3_REGION');

$backup_s3_enabled = $settings['environment'] === Environment::PRODUCTION
  && !empty($backup_s3_bucket)
  && !empty($backup_s3_region)
  && !empty(getenv('DRUPAL_BACKUP_S3_ACCESS_KEY'))
  && !empty(getenv('DRUPAL_BACKUP_S3_SECRET_KEY'));

foreach (['offsite_database', 'offsite_files'] as $backup_s3_id) {
  // Set in every environment, so that a schedule enabled in the production
  // database stays disabled in a copy of it.
  $config['backup_migrate.backup_migrate_schedule.' . $backup_s3_id]['enabled'] = $backup_s3_enabled;

  if ($backup_s3_enabled) {
    $config['backup_migrate.backup_migrate_destination.' . $backup_s3_id]['config']['s3_bucket'] = $backup_s3_bucket;
    $config['backup_migrate.backup_migrate_destination.' . $backup_s3_id]['config']['s3_region'] = $backup_s3_region;
  }
}
