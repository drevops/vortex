# Documentation System Guide

## Overview

Docusaurus-based documentation website published to
https://www.vortextemplate.com

**Technology**: Docusaurus, React, MDX, Jest, cspell

## Commands

```bash
cd .vortex/docs

yarn install      # Install dependencies
yarn start        # Development server
yarn build        # Production build
yarn test         # Run Jest tests
yarn spellcheck   # American English validation
yarn lint         # Code quality checks
yarn lint-fix     # Auto-fix issues
yarn lint-prose   # Prose style checks (Vale)
```

## Key Directories

```
docs/
├── content/           # MDX documentation pages
├── src/components/    # React components
├── tests/unit/        # Jest tests
├── sidebars.js        # Sidebar configuration
└── docusaurus.config.js
```

## Writing Guidelines

- **American English** spelling throughout
- **Sentence case** for headings (capitalize only first letter + proper
  nouns)
- Proper nouns: Vortex, GitHub, Drupal, Docker Compose, CircleCI
- **`Vortex` must always be bold** (`**Vortex**`) when it appears in prose.
  Applies to every `.mdx` file under `content/`. Exception: headings, link
  labels, code fences, and inline code (`` `Vortex` ``) where Markdown
  emphasis is not appropriate.
- Acronyms: CI/CD, SSH, API, BDD, PHPUnit
- Contractions (`doesn't`, `it's`, `can't`), present tense, and `you` for
  the reader.
- Digits for every number (`1 file`, `2 majors`, `0 errors`), no serial
  comma (`install, configure and run`), and `for example` instead of
  `e.g.`. Ordinals in prose (`the first step`) and fixed expressions
  (`one-off`) stay words.
- Sentences of 30 words or fewer, with 1 idea each.
- Environment variables, file names, commands, and package names are inline
  code, in link labels too. Inside single-line JSX or HTML elements such as
  `<summary>`, use `<code>` tags instead of backticks.
- No `easy`, `simply`, `just`, `clearly`, marketing adjectives, or em and en
  dashes (use a spaced hyphen).
- Wrap lines at 76 characters; markdownlint (`MD013`) enforces it. Code
  blocks, tables, and headings are exempt, but code inside JSX such as a
  `<TabItem>` is not, so split a long command there with `\`.

## Features page

`content/features.mdx` lists what the template ships, 1 tab per area.

- Link every product the template ships or integrates with to its homepage
  or repository: tools, services, hosting platforms, Drupal modules, and
  DrevOps packages such as `drevops/vortex-tooling` or Behat Steps. Link a
  product once per tab, on its first mention. Languages and platforms named
  only as context, such as PHP or Drupal in passing, stay unlinked.
- End each tab with a `➡️ See` line linking the docs section that covers
  the area.
- Update the page in the same PR as a change that adds, removes, or
  replaces a shipped tool, service, module, or integration.
- Keep "planned" notes in sync with `content/contributing/roadmap.mdx`.

## Prose linting

`yarn lint-prose` runs [Vale](https://vale.sh) over `content/**/*.mdx`.
Errors fail the run and CI; warnings are advisory. Lint a single page with
`yarn lint-prose --glob='content/faqs.mdx'`.

- `.vale.ini` selects the rules. The `Google` and `write-good` packages are
  pinned there by release URL and downloaded into the git-ignored part of
  `.vale/` by `vale sync`, which runs on `yarn install`.
- `@vvago/vale` installs from a commit on the `AlexSkrypnyk/vale` fork. The
  npm release downloads the Vale binary through the GitHub API without a
  token and fails on the rate limit of shared CI runners; the fork sends
  `GITHUB_TOKEN`, which the docs workflows set. Return to the npm release
  as tracked in https://github.com/drevops/vortex/issues/3361.
- `.vale/Vortex/` is the committed house style. A rule that adjusts an
  upstream rule inherits it with `extends: Google.<Rule>` and edits its
  lists with `exceptions+`, `tokens-` or `swap-`; the upstream rule is then
  switched off in `.vale.ini`.
- `.vale/config/vocabularies/Vortex/accept.txt` holds product names with
  their exact casing. Add a new product name there; it is then enforced in
  prose and accepted in headings.
- A heading that fails sentence case because of a proper noun gets an entry
  in `.vale/Vortex/Headings.yml`.
- Fix the prose or fix the rule. Do not silence an alert with Vale control
  comments.
- Blockquotes are skipped because they quote upstream projects verbatim. The
  generated table in `content/development/variables.mdx` is skipped too; the
  hand-written prose above it is linted. MDX `import` statements and JSX
  `<li>` items are skipped (`BlockIgnores` in `.vale.ini`) so they don't
  merge into 1 long sentence.

## Diagrams

**Draw diagrams in draw.io, with icons.** Every flow, architecture or
sequence diagram is an editable `diagrams/<name>.drawio` source exported to
`static/img/diagrams/<name>-light.svg` and `<name>-dark.svg`. Directory
trees stay as text code blocks; do not use Mermaid.

- Keep the source uncompressed, with icons embedded as base64 SVG data
  URIs, so it opens offline in draw.io desktop or the VS Code extension.
- Use only the colors listed in `PALETTE` in `.utils/update-diagrams.php`
  (the site's light tokens plus decision, success and failure tints).
  Brand logos keep their own colors; tint monochrome icons with the accent
  `#1e4bb3`. Any other color does not switch to dark mode.
- Prefer **vertical** flows and keep a diagram 520-900px wide, so its 13px
  text stays readable in the content column.
- Export with `ahoy update-diagrams [names]` from `.vortex/` (needs the
  draw.io desktop application; set `DRAWIO_BIN` if it is not on the PATH).
  The command writes the light SVG as drawn and swaps the palette for the
  dark one. It does not commit - review and commit the source and both
  SVGs together.
- Embed a diagram as a light and dark pair with descriptive `alt` text
  that states what the diagram shows:

  ```mdx
  <picture>
    <img src="/img/diagrams/<name>-light.svg#gh-light-mode-only" alt="..." />
    <img src="/img/diagrams/<name>-dark.svg#gh-dark-mode-only" alt="..." />
  </picture>
  ```

## `llms.txt`

`docusaurus-plugin-llms` writes `llms.txt` and `llms-full.txt` to `build/`
after each build. Its `docsDir` option repeats the docs preset's `path` and
`routeBasePath`, so change both together. In the combined build,
`llmsVersions` from `versions.js` turns on `versions: 'auto'`, so the root
files cover the current major and `/v{other}/` holds the other major's. Keep
the plugin's `description` in step with `content/README.mdx`.

## Sidebar Configuration

Categories defined in `sidebars.js`. For subdirectories:
- Category label from explicit definition or directory name
- Every category is a toggle: its label never links to a page. A
  subdirectory's `_category_.json` sets `"link": null`, and a category in
  `sidebars.js` has no `link`.
- Every category's first child is its overview page: `README.mdx` with
  `sidebar_label: Overview` and `sidebar_position: 1`
- The sidebar allows 3 levels (Section > Category > Page), so a page at the
  third level can't get sub-pages
- `tests/unit/sidebar-structure.test.js` enforces these rules

## Reading time

Every docs page shows an estimated reading time above its content.
`remark-reading-time` computes it at build time and exports it from each
MDX page. The wrapped `src/theme/DocItem` components render it with
`src/components/ReadingTime`.

- To hide the estimate on a page, add `hide_reading_time: true` to its
  front matter. The landing page `content/README.mdx` sets it.
- Code blocks count toward the estimate.

## Documentation videos

Nine terminal demo videos live in `static/img/` (`installer.*`, `build.*`,
`provision.*`, `lint.*`, `test.*`, `test-bdd.*`, `info.*`, `doctor.*`,
`doctor-info.*`), each as a `.json` asciicast + `.svg` + `.png` poster. They
are generated by a single PHP script (`.utils/update-videos.php`) driven by
the shared `VideoRecorder` class. Run `ahoy update-videos [names]` from
`.vortex/`. See `.vortex/CLAUDE.md` for the staleness triggers (which code
change invalidates which video).

| Command                                | Regenerates                                    |
|----------------------------------------|------------------------------------------------|
| `ahoy update-videos`                   | Wipe workspace + bootstrap + record all        |
| `ahoy update-videos lint provision`    | Wipe + bootstrap + record only lint, provision |
| `ahoy update-videos lint,test`         | Comma-separated list also accepted             |
| `ahoy update-videos --keep lint`       | Skip bootstrap, re-record lint only            |
| `ahoy update-videos --keep lint test`  | Skip bootstrap, re-record lint and test        |

**Workspace**: the orchestrator uses a single fixed workspace at
`.artifacts/tmp/videos-workspace/` (gitignored, Docker compose project name
`vortex_videos`). Default invocation tears it down via `ahoy reset` + `rm`
and bootstraps from scratch; `--keep` reuses the existing workspace and
exits cleanly if the Docker stack is not running.

**Config**: per-video settings (command, speed, terminal cols/rows, poster
timestamp, typer on/off) live in the `VIDEOS` array at the top of
`update-videos.php`.

**Pipeline**:

1. Runs the installer non-interactively (or via `expect` when `installer` is
   in the requested set) using `--uri=<project_root>`, producing
   `$workspace/star_wars`.
2. If any of `build`, `provision`, `lint`, `test`, `test-bdd`, `info`,
   `doctor`, `doctor-info` is requested, `ahoy build` runs **once** in
   `$workspace/star_wars` (either as the recorded `build` video or
   silently).
3. Remaining requested commands (`info`, `doctor`, `doctor-info`,
   `provision`, `lint`, `test`, `test-bdd`) are recorded in that same
   `star_wars` directory, in fixed order.
4. Each cast is decoded to plain text at `.artifacts/videos/<name>.txt` and
   checked before it is rendered; a recording whose output reports an error,
   a warning or a failure is not turned into an SVG.
5. The workspace and Docker stack are preserved at exit so the next `--keep`
   invocation can reuse them; a stale workspace from a previous run is torn
   down at the **start** of the next non-`--keep` run.

**Output check**: a published demo is a claim that the command it records
runs clean, so the decoded transcript is matched against
`VideoRecorder::ISSUE_PATTERNS`, with `VideoRecorder::ISSUE_EXEMPT_PATTERNS`
removing the fragments that carry a marker word without reporting anything
(paths, URLs, package names, command line options, and zero counts such as
`0 errors` or `warnings: 0`). The report names every offending line with the
line number it holds in the transcript, and groups repeated identical lines.
There is no override flag - output that cannot be fixed here is fixed at the
command that emits it. The transcript is working material rather than a
published artifact, so `.artifacts/` is gitignored and nothing under it is
committed.

**Iterating on one video** - use `--keep` so the install + build happens
only once, then replay the recording against the preserved project:

```bash
cd .vortex
ahoy update-videos --keep lint     # full bootstrap + record lint, keep workspace
# tweak the lint command or the recorder
ahoy update-videos --keep lint     # reuse the kept workspace, record lint only
ahoy update-videos lint            # fresh bootstrap, no --keep, cleans up at end
# (or manually) rm -rf .artifacts/tmp/videos-workspace
```

`update-videos` does not auto-commit - review the diff under `static/img/`
and commit manually. The `prepare-vortex-release` skill regenerates every
video as part of the release checklist.

## Troubleshooting

```bash
# Build failures
yarn build --verbose

# Spellcheck failures
yarn spellcheck
npx cspell "content/**/*.md"

# Test failures
yarn test --verbose
yarn test --updateSnapshot
```
