<?php

/**
 * @file
 * Reroute email settings.
 */

declare(strict_types=1);

$settings['config_exclude_modules'][] = 'reroute_email';

$config['reroute_email.settings']['address'] = getenv('DRUPAL_REROUTE_EMAIL_ADDRESS') ?: 'webmaster@your-site-domain.example';
$config['reroute_email.settings']['allowed'] = getenv('DRUPAL_REROUTE_EMAIL_ALLOWED') ?: '*@your-site-domain.example';

$reroute_email_disabled_environments = [
  ENVIRONMENT_LOCAL,
  ENVIRONMENT_CI,
  // phpcs:ignore #;< RELEASE_FLOW_PROMOTED
  ENVIRONMENT_UAT,
  // phpcs:ignore #;> RELEASE_FLOW_PROMOTED
  ENVIRONMENT_PROD,
];

if (in_array($settings['environment'], $reroute_email_disabled_environments, TRUE)) {
  // Deliver every message to its intended recipient. Local and CI capture
  // outgoing mail by other means, and the other listed environments send to
  // real recipients.
  $config['reroute_email.settings']['enable'] = FALSE;
}
else {
  // Send every outgoing message to the address above instead of to its
  // intended recipient, unless that recipient matches the allowed list.
  $config['reroute_email.settings']['enable'] = TRUE;
}

// Allow an environment to opt out of the rerouting set above.
if (getenv('DRUPAL_REROUTE_EMAIL_DISABLED') === '1') {
  // Deliver every message to its intended recipient.
  $config['reroute_email.settings']['enable'] = FALSE;
}
