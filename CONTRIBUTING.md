# Contributing

**Vortex** is an open source project. You can contribute whether you're a
developer or a non-technical user.

## What forms of contribution are we looking for?

Every contribution helps: a bug fix, a new feature proposal, or an
improvement to the documentation.

## I've discovered a problem

Check the [issue queue](https://github.com/drevops/vortex/issues) first to
see whether someone has already reported the problem. If not, open a new
issue there.

## I want to suggest a feature or an idea

[Submit your idea](https://github.com/drevops/vortex/issues) and we'll
review it. We can't promise to implement every suggestion, but we read all
of them.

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

You can also discuss your idea with us in the `#vortex-project-template`
channel in Drupal Slack.

<div align="center">
  <a href="https://drupal.slack.com/archives/CRE86HQTW"><img
    src="https://img.shields.io/badge/drupal.slack.com-%23DrevOps-blue.svg?logo=slack&style=for-the-badge"
    alt="Join the conversation in Drupal Slack"
  /></a>
</div>

## Roadmap

We maintain the project roadmap in the
[Roadmap](https://github.com/drevops/vortex/blob/develop/.vortex/docs/content/contributing/roadmap.mdx)
page.
