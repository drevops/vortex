# Threat model: Vortex
<!-- threat-model-format: 1 -->

Draft. Statements marked `(assumed)` are not stated in the repository.

## System

Vortex is a Drupal project template. This repository ships 3 things: the
template (every file outside `.vortex/`), the CLI that installs it
(`.vortex/cli/`, a PHAR), and the `drevops/vortex-tooling` Composer package
(`.vortex/tooling/`). Developers run the CLI on their own computers. The
tooling runs on developers' computers, in CI and in hosting environments. The
template's site is exposed to the internet after a consumer deploys it. Tests,
fixtures, playground scripts and the documentation site do not ship to
consumer projects.

## Principals

- P1 Site visitor: anyone who reaches a deployed site. Controls: HTTP requests.
  Trusted for: nothing.
- P2 External contributor: opens pull requests from a fork. Controls: the
  branch name, title and content of the pull request. Trusted for: nothing.
- P3 Remote source: serves a database dump, a file archive, a binary or an API
  response to the tooling or the CLI. Controls: the response. Trusted for: the
  content of the data, not for running code on the host (assumed).
- P4 Consumer developer: has write access to a project created from the
  template. Controls: the repository, `.env`, `.env.local` and command
  arguments. Trusted for: running code on their own computer and in CI.
- P5 Operator: sets CI and hosting variables. Trusted for: all settings,
  including approvals and credentials.
- P6 Vortex maintainer: merges to this repository and approves releases.
  Trusted for: publishing.

## Assets

- A1 Production data: personal data in databases and files of consumer sites.
- A2 Credentials: hosting, registry, storage, notification and package tokens,
  and SSH keys, held in variables and files.
- A3 Production sites: their databases, files and deployments.
- A4 Release integrity: the CLI, the template and the tooling package that
  every consumer project installs.
- A5 Developer computers and CI runners.

## Wanted

- W1 Unsanitized production data that reaches a non-production environment or
  an exported dump without an operator's decision. Where: S1, S2. Why: it
  exposes personal data (assumed).
- W2 A secret printed to a log, a terminal or an error message, or sent to a
  service it does not belong to. Where: S1, S2, S4. Why: CI logs are widely
  readable (assumed).
- W3 A way to publish or install a release that did not come from this
  repository. Where: S3, S5. Why: it reaches every consumer project (assumed).
- W4 A pull request from a fork that reads secrets or gets a write token.
  Where: S4, S5. Why: anyone can open one (assumed).
- W5 A command that changes or destroys production without the protection it
  documents. Where: S1, S2. Why: the loss can be permanent (assumed).
- W6 Remote data or a pull request value that runs as a shell command. Where:
  S2, S3, S4. Why: the scripts build shell commands (assumed).
- W7 A template default that exposes a non-production site or private files.
  Where: S6. Why: consumers inherit the default (assumed).

## Not wanted

None stated by the owners.

## Validation

- V1 A finding names the principal, the input it controls, and the code path
  from that input to the operation that does harm (assumed).
- V2 Check the tooling with `ahoy test-tooling` and the CLI with
  `composer --working-dir .vortex/cli test`.

## Surfaces

### S1 `vortex` application

- paths: `.vortex/tooling/src/vortex`, `.vortex/tooling/src/*.php`, `.vortex/tooling/src/Command/**`
- reached by: P4, P5
- input: command line options, the shell environment, `.env.local` and `.env`.
  The `VORTEX_<dataset>_ORIGIN` and `VORTEX_<dataset>_DEPOT` variables, with or
  without a number, choose where data is pulled from and pushed to.
  `Places::findSharedLocations()` finds a depot at the location of another
  place, but only a command that calls it stops the push.
- invariants:
  - I1 A command stops when the committed `.env` holds an approval, a production
    source or a value that turns sanitization off. Enforced:
    `.vortex/tooling/src/StartupCheck.php` `StartupCheck::findRefused()`.
  - I2 Secret values and URL credentials are replaced before printing. Enforced:
    `.vortex/tooling/src/Redactor.php` `Redactor`, and
    `.vortex/tooling/src/Setting.php` `Setting::isSecret()`.
  - I3 Child processes start from an argument list, without a shell. Enforced:
    `.vortex/tooling/src/Command/VortexCommand.php` `VortexCommand::drush()`.
- sinks: Drush commands, terminal and CI log output

### S2 Tooling scripts

- paths: `.vortex/tooling/src/vortex-*`, `.vortex/tooling/src/helpers.php`, `.vortex/tooling/src/Drush/**`, `.vortex/tooling/vendored/**`, `drush/**`, `scripts/**`
- reached by: P3, P4, P5
- input: variables, database dumps, archives, API responses, downloaded binaries
- invariants:
  - I4 Values placed in a shell command pass through `escapeshellarg()`.
    Enforced: at each call in `.vortex/tooling/src/`.
  - I5 The Lagoon CLI and `git-artifact` binaries run only after their SHA-256
    checksum matches. Enforced: `.vortex/tooling/src/helpers.php`
    `lagoon_cli_verify_checksum()`, and
    `.vortex/tooling/src/vortex-deploy-artifact`.
  - I6 Provisioning sanitizes the database unless
    `VORTEX_PROVISION_SANITIZE_DB_SKIP` is `1` or the script sets it for a
    database it keeps. Enforced: `.vortex/tooling/src/vortex-provision`
    `sanitize_db()`.
  - I7 The Drush guard checks commands that target a production alias. Enforced:
    `.vortex/tooling/src/Drush/ProductionGuardListener.php`
    `ProductionGuardListener::__invoke()`.
- sinks: shell commands, database imports, file writes, deployments, uploads,
  notifications

### S3 CLI

- paths: `.vortex/cli/src/**`
- reached by: P3, P4
- input: the template repository or archive, prompt answers, the existing project
- invariants:
  - I8 The CLI records whether the template it downloaded was verified, local or
    bypassed. Enforced: `.vortex/cli/src/Downloader/RepositoryDownloader.php`
    and `.vortex/cli/src/Downloader/TemplateVerification.php`.
- sinks: archive extraction, file writes and removals, child processes

### S4 Consumer CI pipelines

- paths: `.github/workflows/*.yml`, `.circleci/**`
- reached by: P2, P4, P5
- input: pull request content and metadata, repository secrets
- invariants:
  - I9 Each workflow declares its token permissions at the top level. Enforced:
    `permissions` in `.github/workflows/*.yml`.
  - I10 Workflow definitions are scanned by zizmor, and files by Gitleaks.
    Enforced: `.github/workflows/audit.yml`.
- sinks: deployments, registry pushes, pull request comments

### S5 Vortex release pipelines

- paths: `.github/workflows/vortex-*.yml`
- reached by: P2, P6
- input: pushes, manual run inputs, the publisher App key
- invariants:
  - I11 The publisher App key is read only in jobs that name a GitHub
    environment. Enforced: `.github/workflows/vortex-mirror-tooling.yml`
    `environment`.
  - I12 The default token has no permissions, and each job adds what it needs.
    Enforced: `permissions: {}` in `.github/workflows/vortex-*.yml`.
- sinks: writes to `drevops/vortex-tooling`, releases, the documentation site

### S6 Site runtime

- paths: `web/sites/default/**`, `web/.htaccess`, `.docker/**`, `docker-compose.yml`
- reached by: P1, P4, P5
- input: HTTP requests, hosting variables
- invariants:
  - I13 Shield is on outside production, local and CI environments unless
    `DRUPAL_SHIELD_DISABLED` is `1`. Enforced:
    `web/sites/default/includes/modules/settings.shield.php`.
  - I14 Email is rerouted outside production, local and CI environments unless
    `DRUPAL_REROUTE_EMAIL_DISABLED` is `1`. Enforced:
    `web/sites/default/includes/modules/settings.reroute_email.php`.
  - I15 Nginx answers requests for private backups with a 404. Enforced:
    `.docker/config/nginx/private-backups.conf`.
  - I16 Custom trusted hosts are matched as literal names. Enforced:
    `web/sites/default/includes/modules/settings.trusted_hosts.php`.
- sinks: the public site, outgoing email, private files

## Global invariants

- G1 `.vortex/` is not part of an installed project. Enforced:
  `.vortex/cli/src/Prompts/Handlers/Internal.php`.
