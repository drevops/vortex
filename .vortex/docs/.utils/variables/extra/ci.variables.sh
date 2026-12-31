#!/usr/bin/env bash
##
# Additional environment variables used in this project in CI.
# shellcheck disable=SC2034

# Skip all deployments.
VORTEX_DEPLOY_SKIP=

# Flag to allow skipping of a deployment using additional flags.
VORTEX_DEPLOY_ALLOW_SKIP=

# Pull request numbers to skip deployment for (single value or comma-separated list).
VORTEX_DEPLOY_SKIP_PRS=

# Branch names to skip deployment for (single value or comma-separated list).
VORTEX_DEPLOY_SKIP_BRANCHES=

# Label that authorizes a pull request deployment. When set, a PR is deployed only if it carries this label.
VORTEX_DEPLOY_ALLOW_LABEL=

# GitHub environment that the `deploy` job runs in, so the deployment secrets can be environment secrets. When empty, the job runs outside any environment and reads the repository secrets. GitHub Actions only.
VORTEX_DEPLOY_ENVIRONMENT=

# Set to `1` to remove preinstalled toolchains from the GitHub Actions runner and free disk space.
VORTEX_CI_FREE_DISK_SPACE=

# Ignore Hadolint failures.
VORTEX_CI_HADOLINT_IGNORE_FAILURE=0

# Ignore DCLint failures.
VORTEX_CI_DCLINT_IGNORE_FAILURE=0

# Ignore `composer validate` failures.
VORTEX_CI_COMPOSER_VALIDATE_IGNORE_FAILURE=0

# Ignore `composer normalize` failures.
VORTEX_CI_COMPOSER_NORMALIZE_IGNORE_FAILURE=0

# Ignore `composer audit` failures.
VORTEX_CI_COMPOSER_AUDIT_IGNORE_FAILURE=0

# Ignore `npm audit` failures.
VORTEX_CI_NPM_AUDIT_IGNORE_FAILURE=0

# Ignore Semgrep failures.
VORTEX_CI_SEMGREP_IGNORE_FAILURE=0

# Skip the CodeQL scan on any repository. Takes precedence over `VORTEX_CI_CODEQL_ENABLED`. GitHub Actions only.
VORTEX_CI_CODEQL_SKIP=0

# Run the CodeQL scan on a private repository, which needs a GitHub Code Security license. Public repositories run it without this variable. GitHub Actions only.
VORTEX_CI_CODEQL_ENABLED=0

# Ignore actionlint failures. GitHub Actions only.
VORTEX_CI_ACTIONLINT_IGNORE_FAILURE=0

# Ignore zizmor failures. GitHub Actions only.
VORTEX_CI_ZIZMOR_IGNORE_FAILURE=0

# Ignore PHPCS failures.
VORTEX_CI_PHPCS_IGNORE_FAILURE=0

# Ignore PHPStan failures.
VORTEX_CI_PHPSTAN_IGNORE_FAILURE=0

# Ignore Rector failures.
VORTEX_CI_RECTOR_IGNORE_FAILURE=0

# Ignore Twig CS Fixer failures.
VORTEX_CI_TWIG_CS_FIXER_IGNORE_FAILURE=0

# Ignore NodeJS linters failures.
VORTEX_CI_NODEJS_LINT_IGNORE_FAILURE=0

# Ignore Gherkin Lint failures.
VORTEX_CI_GHERKIN_LINT_IGNORE_FAILURE=0

# Ignore PHPUnit test failures.
VORTEX_CI_PHPUNIT_IGNORE_FAILURE=0

# Code coverage threshold percentage. Build fails if coverage is below this value.
VORTEX_CI_CODE_COVERAGE_THRESHOLD=90

# Skip posting code coverage report as a PR comment.
VORTEX_CI_CODE_COVERAGE_PR_COMMENT_SKIP=0

# Ignore Behat test failures.
VORTEX_CI_BEHAT_IGNORE_FAILURE=0

# Test Behat profile to use in CI. If not set, the `default` profile will be used.
VORTEX_CI_BEHAT_PROFILE=

# Ignore Jest test failures.
VORTEX_CI_JEST_IGNORE_FAILURE=0

# Ignore Lighthouse audit failures. Set to 0 to fail the build when a score is below its budget.
VORTEX_CI_LIGHTHOUSE_IGNORE_FAILURE=1

# Skip the Lighthouse audit.
VORTEX_CI_LIGHTHOUSE_SKIP=0

# Ignore working tree check failures.
VORTEX_CI_WORKTREE_CHANGES_IGNORE_FAILURE=0

# Directory to store test results in CI.
VORTEX_CI_TEST_RESULTS=/tmp/tests

# Directory to store test artifacts in CI.
VORTEX_CI_ARTIFACTS=/tmp/artifacts

# Ignore Gitleaks failures.
VORTEX_CI_GITLEAKS_IGNORE_FAILURE=0

# Ignore failures of the Single Directory Components validation.
VORTEX_CI_SDC_DEVEL_IGNORE_FAILURE=0

# Skip publishing the test results on the pull request. GitHub Actions only.
VORTEX_CI_TEST_RESULTS_SKIP=0

# Private SSH key that the `deploy` job deploys with. Secret. GitHub Actions only.
VORTEX_DEPLOY_SSH_PRIVATE_KEY=

# SSH host keys that the `deploy` job trusts, in the `known_hosts` format. GitHub Actions only.
VORTEX_DEPLOY_SSH_KNOWN_HOSTS=

# Private SSH key that CI pulls data from Lagoon with. Secret. GitHub Actions only.
VORTEX_HOSTING_LAGOON_SSH_KEY=

# Private SSH key that CI pulls data from Acquia with. Secret. GitHub Actions only.
VORTEX_HOSTING_ACQUIA_SSH_KEY=

# Host of the container registry that CI pulls the private images of the stack from.
VORTEX_STACK_REGISTRY_HOST=docker.io

# User name for the container registry that CI pulls the private images of the stack from.
VORTEX_STACK_REGISTRY_USER=

# Password or access token for the container registry that CI pulls the private images of the stack from. Secret.
VORTEX_STACK_REGISTRY_PASS=

# Self-hosted Renovate bot token.
# Create a GitHub token with a permission to write to a repository.
RENOVATE_TOKEN=

# Whether to allow self-hosted Renovate bot make changes to the repository.
RENOVATE_DRY_RUN=false

# Commit author for self-hosted Renovate bot.
RENOVATE_GIT_AUTHOR='Renovate Self Hosted <renovatebot@your-site-domain.example>'

# Renovate repositories to manage.
# Set as "organization/repository".
RENOVATE_REPOSITORIES=
