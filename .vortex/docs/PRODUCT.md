# Product

<!-- impeccable:product-schema 1 -->

This record comes from the repository alone, without an interview. Facts
marked _(inferred)_ come from repository evidence and wait for maintainer
confirmation.

## Platform

web

## Users

- **Drupal developers on a Vortex project** look up how a command, a
  variable, a CI job or a hosting integration works in the middle of a
  task. They arrive from search or from a link in a project `README.md`,
  and they usually land deep in the sidebar. _(inferred)_
- **Technical leads and agencies evaluating Vortex** read the home page,
  Introduction, Features and Architecture to decide whether to start a
  project on the template. _(inferred)_
- **Vortex contributors and maintainers** read the Contributing and
  Maintenance sections to change the template, the installer and the
  tooling package.
- **Coding agents** in a Vortex project fetch pages from this site. The
  project `AGENTS.md` points them to `https://www.vortextemplate.com/docs`
  and its sitemap.

## Product Purpose

The site is the central documentation for **Vortex**, a Drupal project
template. The documentation is 1 of the template's 3 parts, next to the
template and the installer. A **Vortex** project keeps its own decisions in
its `docs/` directory and links here for how to perform operations.

Success means a developer finds the exact command, variable or procedure in
seconds, and an evaluator understands what the template ships and how the
parts fit together. _(inferred)_

## Positioning

**Vortex** is 1 continuously tested Drupal template. Every change runs
against more than 130 installer scenarios, and the installer updates an
existing project to a newer template version. The documentation is
versioned with the template, and the variables reference is generated from
the template's own files.

## Operating Context

- Readers switch between the docs and a terminal, and copy commands such as
  `ahoy fresh`, `ahoy doctor` and the installer one-liner.
- Pages are long reference documents with code blocks, tables,
  admonitions, tabs and ASCII diagrams.
- Terminal recordings (asciicast, SVG and PNG poster) show the installer
  and the main `ahoy` commands.
- The site has light and dark color modes and follows the operating system
  preference.
- Release tags publish versioned docs, and the navbar carries the version
  switcher.

## Capabilities and Constraints

- Docusaurus 3, React 18 and MDX. Content lives in `content/`, React
  components in `src/components/` and site-wide styles in
  `src/css/custom.css`.
- Local search runs on `@easyops-cn/docusaurus-search-local`.
- Tooling enforces the prose rules: markdownlint (76-character wrap),
  cspell (American English) and Vale with the house `Vortex` style.
- Diagrams are ASCII. Mermaid is reserved for diagrams that need
  interaction.
- The home page (`src/pages/index.js`) has its own design layer scoped to
  `.vtx-home`. Doc pages share its fonts and brand colors.
- The site deploys as static files to `https://www.vortextemplate.com`.

## Brand Commitments

- The name is **Vortex**, bold in prose.
- Logo files: `static/img/logo-vortex-dark.svg` and
  `static/img/logo-vortex-light.svg`.
- Voice: direct, second person, contractions, present tense, sentence-case
  headings and digits for numbers. Marketing adjectives stay out.
- DrevOps maintains **Vortex** under the GPL-3.0-or-later license. Drupal
  is a registered trademark of Dries Buytaert, and the footer says so.

## Evidence on Hand

- The home page states these facts: in production since 2017, monthly
  releases, 130+ scenarios tested per change and the GPL-3.0 license.
- 9 terminal recordings live in `static/img/`.
- The Introduction links the DrupalSouth 2025 presentation.
- The repository holds no customer logos, testimonials or usage
  statistics. Never invent them.

## Product Principles

1. The reader is mid-task, so the answer comes before the decoration.
2. Every command on a page is copyable and correct for the version shown.
3. The home page and the doc pages share 1 visual language.
4. Long reference pages stay scannable through structure.
5. Light and dark modes get equal care.

## Accessibility & Inclusion

The project has set no standard of its own. The working target is WCAG 2.2
AA contrast and full keyboard access in both color modes. _(inferred)_
