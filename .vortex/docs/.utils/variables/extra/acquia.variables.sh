#!/usr/bin/env bash
##
# Additional environment variables used in this project in the Acquia environment.
# shellcheck disable=SC2034

# Skip purging of edge cache in Acquia environment.
VORTEX_PURGE_CACHE_ACQUIA_SKIP=

# Skip Drupal site provisioning in Acquia environment. A database and files that
# Acquia copies to the environment are then not sanitized.
VORTEX_PROVISION_ACQUIA_SKIP=

# Skip sending of deployment notifications in Acquia environment.
VORTEX_NOTIFY_ACQUIA_SKIP=

# NewRelic API key, usually of type 'USER'.
#
# @see https://www.vortextemplate.com/docs/deployment/notifications/newrelic
VORTEX_NOTIFY_NEWRELIC_USER_KEY=

# JIRA API token.
#
# @see https://www.vortextemplate.com/docs/deployment/notifications/jira
VORTEX_NOTIFY_JIRA_TOKEN=

# GitHub token.
#
# @see https://www.vortextemplate.com/docs/deployment/notifications/github
VORTEX_NOTIFY_GITHUB_TOKEN=

# Slack webhook URL.
# The incoming Webhook URL from your Slack app configuration.
# @see https://www.vortextemplate.com/docs/deployment/notifications/slack
VORTEX_NOTIFY_SLACK_WEBHOOK="${VORTEX_NOTIFY_SLACK_WEBHOOK:-}"

# Custom webhook URL.
#
# @see https://www.vortextemplate.com/docs/deployment/notifications/webhook
VORTEX_NOTIFY_WEBHOOK_URL=
