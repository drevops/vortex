<?php

/**
 * @file
 * Stubs of the New Relic PHP agent functions.
 */

declare(strict_types=1);

/**
 * Records that the automatic injection was turned off.
 */
function newrelic_disable_autorum(): bool {
  $GLOBALS['newrelic_autorum_disabled'] = TRUE;

  return TRUE;
}

/**
 * Returns a header script that shows whether tags were requested.
 */
function newrelic_get_browser_timing_header(bool $include_tags = TRUE): string {
  return $include_tags ? '<script>HEADER</script>' : 'HEADER';
}

/**
 * Returns a footer script that shows whether tags were requested.
 */
function newrelic_get_browser_timing_footer(bool $include_tags = TRUE): string {
  return $include_tags ? '<script>FOOTER</script>' : 'FOOTER';
}
