# Contributing

**Vortex** is an open source project, and it welcomes contributions from
developers and non-developers alike. Follow this page to report a problem,
suggest an idea, send a change, or reach the maintainers.

## I've discovered a problem

To report a problem:

1. Search the [issue queue](https://github.com/drevops/vortex/issues) for
   an existing report.
2. If there's no report yet, open a new issue and describe what you saw.

## I want to suggest a feature or an idea

Open a new issue in the
[issue queue](https://github.com/drevops/vortex/issues) and describe your
idea. The maintainers review every idea, though they can't accept every
suggestion.

## I want to submit a change

To send a change:

1. Read the
   [Maintenance](https://www.vortextemplate.com/docs/contributing/maintenance)
   page for the part you want to change. It shows how to develop and test
   the template, the CLI, the tooling package, and the documentation.
2. Add tests with every new feature and every bug fix.
3. Run the linters and tests for the part you changed. From `.vortex/`,
   `ahoy lint` runs the linters, and `ahoy test` runs the tooling and
   documentation tests. The Maintenance page for each part lists the
   commands for the rest, such as the CLI tests.
4. Open a pull request against `main` for the current major version, or
   against `2.x` for the upcoming major version.
5. If the change resolves an issue, add the issue number to the `Closes #`
   line of the pull request template. GitHub closes the issue when the pull
   request merges into `main`, the default branch. After a merge into
   `2.x`, close the linked issue by hand.

A pull request merges after its required checks pass. These checks cover:

- Builds and tests of the template on GitHub Actions and CircleCI
- Linting of the GitHub Actions workflows
- Tests of the CLI, the tooling package, and the documentation
- Code scanning with CodeQL, Semgrep, zizmor, and Gitleaks
- Audits of the npm and Composer packages
- Test coverage reports from Codecov

## I want to submit a change

To send a change:

1. Read the
   [Maintenance](https://www.vortextemplate.com/docs/v2/contributing/maintenance)
   page for the part you want to change. It shows how to develop and test
   the template, the CLI, the tooling package, and the documentation.
2. Add tests with every new feature and every bug fix.
3. Run the linters and tests for the part you changed. From `.vortex/`,
   `ahoy lint` runs most linters and `ahoy test` runs the tooling and
   documentation tests. The Maintenance page for each part lists the
   commands for the rest, such as `composer test` for the CLI.
4. Open a pull request against `main` for the current major version, or
   against `2.x` for the upcoming major version.
5. If the change resolves an issue, add the issue number to the `Closes #`
   line of the pull request template. GitHub closes the issue when the pull
   request merges into `main`, the default branch. After a merge into
   `2.x`, close the linked issue by hand.

A pull request merges after every check that its target branch's ruleset
requires has passed. These checks cover:

- Builds and tests of the template on GitHub Actions and CircleCI
- Linting of the GitHub Actions workflows
- Tests of the CLI, the tooling package, and the documentation
- Code scanning with Semgrep, zizmor, and gitleaks
- Audits of the npm and Composer packages
- Test coverage reports from Codecov

## Talk to us on Slack

To discuss an idea with the maintainers, join the
[`#vortex-project-template`](https://drupal.slack.com/archives/CRE86HQTW)
channel on the Drupal Slack.

<div align="center">
  <a href="https://drupal.slack.com/archives/CRE86HQTW"><img
    src="https://img.shields.io/badge/drupal.slack.com-%23DrevOps-blue.svg?logo=slack&style=for-the-badge"
    alt="Join the conversation in Drupal Slack"
  /></a>
</div>

## Roadmap

The maintainers track planned work in a public GitHub project. See the
[Roadmap](https://www.vortextemplate.com/docs/contributing/roadmap) for its
views and goals.
