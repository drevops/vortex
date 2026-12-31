<?php

/**
 * @file
 * System module settings.
 */

declare(strict_types=1);

// Expiration of cached pages.
$config['system.performance']['cache']['page']['max_age'] = (int) (getenv('DRUPAL_CACHE_PAGE_MAX_AGE') ?: 900);

if ($settings['environment'] === ENVIRONMENT_PROD) {
  // Always aggregate CSS and JS files in production.
  $config['system.performance']['css']['preprocess'] = TRUE;
  $config['system.performance']['js']['preprocess'] = TRUE;
}

// phpcs:ignore #;< RELEASE_FLOW_PROMOTED
if ($settings['environment'] === ENVIRONMENT_UAT) {
  // Always aggregate CSS and JS files in UAT.
  $config['system.performance']['css']['preprocess'] = TRUE;
  $config['system.performance']['js']['preprocess'] = TRUE;
}

// phpcs:ignore #;> RELEASE_FLOW_PROMOTED
if ($settings['environment'] === ENVIRONMENT_LOCAL || $settings['environment'] === ENVIRONMENT_CI) {
  // Never harden permissions on sites/default/files.
  $settings['skip_permissions_hardening'] = TRUE;
  // Show all error messages on the site.
  $config['system.logging']['error_level'] = 'all';
}

if ($settings['environment'] === ENVIRONMENT_CI) {
  // Delivery fails in CI because the transport points at a closed port, and a
  // failed delivery makes Drupal log an error and show a message to the user.
  // Storing messages in the state system reports success instead, and leaves
  // them readable by tests that assert on what was sent.
  $config['system.mail']['interface']['default'] = 'test_mail_collector';
}
