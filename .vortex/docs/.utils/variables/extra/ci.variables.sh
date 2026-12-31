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

# Proceed with container image push after it was exported.
VORTEX_EXPORT_DB_CONTAINER_REGISTRY_PUSH_PROCEED=

# Base container image to import the fetched database dump into when refreshing the database container image ($VORTEX_DB_IMAGE). Set in the scheduled database job; not used with the `container_registry` fetch source.
VORTEX_DB_IMAGE_BASE=

# Set to `1` to remove preinstalled toolchains from the GitHub Actions runner and free disk space.
VORTEX_CI_FREE_DISK_SPACE=

# Comma-separated branch prefixes, `hotfix/` and `release/`, whose same-repository pull requests skip every job, because pushes to those branches already build. Pull requests from `project/` branches always skip. GitHub Actions only.
VORTEX_CI_PR_SKIP_BRANCH_PREFIXES=

# Comma-separated Docker Compose services that CI does not start, for example `solr,clamav`.
VORTEX_CI_EXCLUDED_SERVICES=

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

# Skip the CodeQL scan on any repository. Takes precedence over `VORTEX_CI_CODE_SCANNING_ENABLED`. GitHub Actions only.
VORTEX_CI_CODEQL_SKIP=0

# Use code scanning on a private repository, which needs a GitHub Code Security license: upload the audit findings to code scanning and run the CodeQL scan. Public repositories do both without this variable. GitHub Actions only.
VORTEX_CI_CODE_SCANNING_ENABLED=0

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

# GitHub token to post the code coverage report as a PR comment from CircleCI.
#
# A fine-grained personal access token with access to the site's repository and
# the 'Pull requests: read and write' permission.
VORTEX_CI_CODE_COVERAGE_PR_COMMENT_GITHUB_TOKEN=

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

# Self-hosted Renovate bot token.
#
# A fine-grained personal access token with access to the site's repository.
#
# @see https://www.vortextemplate.com/docs/development/dependency-updates/continuous-integration
RENOVATE_TOKEN=

# Whether to allow self-hosted Renovate bot make changes to the repository.
RENOVATE_DRY_RUN=false

# Commit author for self-hosted Renovate bot.
RENOVATE_GIT_AUTHOR='Renovate Self Hosted <renovatebot@your-site-domain.example>'

# Renovate repositories to manage.
# Set as "organization/repository".
RENOVATE_REPOSITORIES=
