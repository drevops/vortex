# Vortex Template Maintenance Guide

> **⚠️ MAINTENANCE MODE**: For **maintaining the Vortex template itself**.
> For **Drupal projects**, see `../CLAUDE.md`

## Project Structure

```text
vortex/
├── .vortex/                    # Test harness (removed on install)
│   ├── docs/                   # Documentation website
│   ├── installer/              # Template installer
│   ├── skills/                 # AI agent skills ('vortex' plugin)
│   ├── tests/                  # Template tests (PHPUnit)
│   └── tooling/                # 'drevops/vortex-tooling' Composer package
│       ├── src/                # Shipped scripts
│       ├── tests/              # BATS unit tests
│       └── playground/         # Manual integration scripts
└── [root files]                # The actual Drupal template
```

**Key principle**: outside `.vortex/` = template for users. Inside
`.vortex/` = test harness.

## Subsystems

| System       | Technology               | Purpose                       |
|--------------|--------------------------|-------------------------------|
| `docs/`      | Docusaurus, Jest         | vortextemplate.com            |
| `installer/` | Symfony Console, PHPUnit | Template customization        |
| `tests/`     | PHPUnit                  | Template integration testing  |
| `tooling/`   | Bash, BATS, PHP, PHPUnit | 'drevops/vortex-tooling' pkg  |

Each subsystem has its own CLAUDE.md - read it when working there:

- `.vortex/docs/CLAUDE.md` - Documentation system, videos
- `.vortex/installer/CLAUDE.md` - Installer, fixtures, tokens
- `.vortex/tests/CLAUDE.md` - PHPUnit integration tests

`tooling/` has no CLAUDE.md - it is published to consumer projects, so any
notes shipped with it would leak to those sites. Its guidance is the
[Tooling package](#tooling-package) section below.

## Tooling package

`tooling/` is published as the standalone `drevops/vortex-tooling` Composer
package - a read-only mirror split from `.vortex/tooling/`. Consumer
projects install it and run the shipped scripts from `vendor/bin/vortex-*`.
`tests/` and `playground/` are stripped from the published archive via
`.gitattributes` `export-ignore`; `src/` and `vendored/` ship.

**Vendored files**: `tooling/vendored/` holds byte-identical copies of
upstream release assets, listed in `tooling/vendored/manifest.json`.
Never edit them; update them with `ahoy update-vendored` and check them
with `ahoy verify-vendored`.

**Tests**:

- **Unit** - BATS tests in `tooling/tests/unit/` cover the shipped scripts
  with external commands mocked. Run with `ahoy test-bats` from `.vortex/`.
- **Integration** - the scripts are exercised end-to-end by the template's
  PHPUnit functional tests in `.vortex/tests/`.
- **Manual** - `tooling/playground/` holds scripts that hit live services
  (Slack, JIRA, New Relic). Not automated; see
  `tooling/playground/README.md`.
- **PHP unit** - PHPUnit tests in `tooling/tests/Drush/` cover the PHP
  classes in `tooling/src/Drush/`. Run with `ahoy test-tooling`, lint with
  `ahoy lint-tooling` from `.vortex/`.

**Drush listeners**: Drush discovers listeners only in a project's
`drush/Listeners/` directory, never in `vendor/`. A listener's logic lives
in `tooling/src/Drush/` (all methods `protected`, no static `create()`),
and the template's `drush/Listeners/` holds a class that extends it and
declares `#[AsEventListener]`, which PHP does not inherit.

**Script pattern**: the structure, the variable block and the five output
helpers live in the boilerplate at
`.vortex/docs/content/contributing/maintenance/script-boilerplate.sh`. Copy
them from there - the five helper definitions are byte-identical in the
boilerplate and in every script in `tooling/src/`.

**Secrets and xtrace**: a script that handles a secret defines
`xtrace_off` and `xtrace_on` in a `# @formatter` block directly under its
`set -x` line, so they exist before the variable block. Wrap every command
that expands a secret in `xtrace_off` / `xtrace_on`, keep a variable's
comment inside the fence so Shellvar still reads it, and test that a
secret is set with `"${VAR:+1}"`. Never move the `set -x` line down
instead: a line added after it later would leak again.

The boilerplate leaves out two things the repository's scripts carry:

- Scripts in `tooling/src/` begin with an `.env` loading line placed above
  `set -eu`. Copy it verbatim from any script in that directory.
- The `scripts/provision-*.sh` subscripts define the same five helpers with
  indented arrow prefixes instead of the boilerplate's `[INFO]`, `[TASK]`,
  `[ OK ]` and `[FAIL]` labels. Copy them from an existing subscript such as
  `scripts/provision-30-search-index.sh`; converting them to the boilerplate
  form changes stdout that the tests assert on.

**Output helpers** - every `task` MUST be closed by exactly one `pass` or
`fail`, on every path through the script. A task announces work that is
starting, so it always reports its outcome; a `task` with no closing line
leaves the reader unable to tell whether the step succeeded. This holds even
when the work itself cannot fail (e.g. a command suffixed with `|| true`) -
close it with `pass`.

A `task` MUST NOT open while another is open. A step that runs inside an
open task is a `note`, and a loop body that repeats work under one task
reports each iteration with `note`.

The rule is one-directional: a closing line does not need an opening `task`.
A check reports `pass` when it holds and `fail` when it does not, and an
operation that is skipped or finished reports `pass` on its own.

Use the other helpers for what they are: `info` for the banners that open
and close an operation, `note` for a standalone remark that starts no task,
and `fail` to abort.

```bash
task "Disabling Search API Solr server."
drush search-api:server-disable solr || true
pass "Disabled Search API Solr server."
```

**Publishing**: the `Vortex - Mirror tooling` workflow
(`.github/workflows/vortex-mirror-tooling.yml`) mirrors `tooling/` to the
same branch of `drevops/vortex-tooling` on every push to `main`, a `{N}.x`
branch or a branch whose name contains `vortex-tooling`, through the
`DrevOps Vortex Publisher` GitHub App. A manual run on `main` with a
`version` input (and optional `notes`) releases the mirror commit as an
attested archive, after approval of the `tooling-release` environment:

```bash
gh workflow run vortex-mirror-tooling.yml --repo drevops/vortex --ref main -f version=1.6.0 -f sha=SHA -F notes=@.artifacts/release-notes-tooling-1.6.0.md
```

Release the tooling before the Vortex tag that needs it - `Vortex - Release`
checks it. The `create-vortex-tooling-release-notes` skill writes the notes.

Packagist reads the version from the mirror's tags - never hardcode
`version` in the package `composer.json`. The path repository in the
template's root `composer.json` declares
`"versions": {"drevops/vortex-tooling": "1.6.0"}` so the in-repo copy
resolves during development; the installer strips that entry from consumer
sites so they resolve from Packagist.

## Quick Commands

```bash
cd .vortex
ahoy install          # Install all dependencies
ahoy update-snapshots # Update fixtures (see Snapshots below)
ahoy lint-scripts     # Lint scripts
ahoy lint-ci          # Lint CI configuration: names, key order, generated files
ahoy test-bats        # Run BATS unit tests
ahoy test-tooling     # Run tooling PHPUnit tests
ahoy lint-tooling     # Lint tooling PHP code
ahoy update-docs      # Regenerate docs variables from scripts
ahoy update-diagrams  # Export docs diagrams to light and dark SVGs
ahoy lint-markdown    # Lint markdown files
ahoy eval-update-skill # Evaluate the update skill with an agent (costs money)
```

## Snapshots

`ahoy update-snapshots` (run from `.vortex/`) is the **only** way to
regenerate fixtures. It wraps the `tests/` and `installer/` snapshot runs
together with the required `XDEBUG_MODE=off` and parallel jobs. Never call
`composer update-snapshots` directly and never set `UPDATE_SNAPSHOTS` by
hand - both bypass part of the workflow and produce partial, inconsistent
fixtures.

**HARD RULES** - every snapshot run, no exceptions:

- **Commit first.** Snapshots regenerate from the *committed* baseline; any
  uncommitted template change (root or `.vortex/`) is not picked up.
- **Foreground only.** It regenerates ~130 scenarios and auto-commits as it
  runs. Never background it (`run_in_background`, trailing `&`) - that fires
  async commits, can leave a partial state, and hides failures.
- **No wrappers.** Never wrap it in a helper script, heredoc, or temp file
  to dodge a `cd` or one-command-per-call constraint. If `cd` does not
  persist, use the pointer flag:
  `ahoy --file .vortex/.ahoy.yml update-snapshots`.

## Cross-System Workflow

When updating template scripts:

1. Modify the script in `.vortex/tooling/src/` (shipped) or `scripts/`
   (provision subscripts).
2. Run `ahoy lint-scripts`.
3. Run `ahoy update-docs`.
4. Update BATS tests in `.vortex/tooling/tests/unit/`.
5. Run `ahoy test-bats`.
6. **Commit.**
7. Run `ahoy update-snapshots` and commit the regenerated fixtures.

When updating template files (settings, configs, Dockerfiles, etc.):

1. Make the change.
2. **Commit.**
3. Run `ahoy update-snapshots` and commit the regenerated fixtures.

When the installer prompt flow changes (any change under
`.vortex/installer/src/Prompts/` - new or removed handler, reordered or
reworded prompt), also run `ahoy update-videos installer` to re-record the
demo, since the video records the live prompt flow. `update-snapshots`
commits automatically; `update-videos` does not - stage and commit its
output manually. Run both after the code change is committed.

## Documentation videos

Nine terminal demo videos live in `.vortex/docs/static/img/` (`installer.*`,
`build.*`, `provision.*`, `lint.*`, `test.*`, `test-bdd.*`, `info.*`,
`doctor.*`, `doctor-info.*`). Regenerate from `.vortex/` with
`ahoy update-videos [names]`. A video goes stale when the command it records
changes behavior:

- `installer` - any prompt flow change.
- `build`, `provision` - changes to `.ahoy.yml` build/provision targets or
  `scripts/vortex/provision*`.
- `lint`, `test`, `test-bdd` - changes to the linter or test-runner setup.
- `info`, `doctor`, `doctor-info` - changes to the reported environment.

A published video is a claim that the command it records runs clean, so each
recording is decoded to plain text at `.artifacts/videos/<name>.txt` and is
not rendered when that text reports an error, a warning or a failure. There
is no override flag: fix the output at the command that emits it and record
again.

`update-videos` does not commit - review the diff under
`.vortex/docs/static/img/` and commit manually. See `.vortex/docs/CLAUDE.md`
for the pipeline internals (orchestrator, workspace, `--keep` iteration, the
`VIDEOS` config array).

## Environment Variables

| Variable              | Purpose               |
|-----------------------|-----------------------|
| `VORTEX_DEBUG=1`      | Debug mode in scripts |
| `TEST_VORTEX_DEBUG=1` | Debug output in tests |

## AI Assistant Guidelines

- **NEVER** modify `.vortex/installer/tests/Fixtures/` directly - change the
  root template files, then run `ahoy update-snapshots`.
- American English spelling in documentation; sentence case for headings
  (capitalize proper nouns only).
- **Code**: single lines preferred, no character limit. Multi-line only for
  many parameters, arrays, chained methods, or complex conditionals.
- **Comments**: wrap at 80-120 characters.
- **Template comments**: files outside `.vortex/` are installed under every
  combination of installer choices, so a comment in them must hold for
  every combination. Describe what a setting does and how to override it,
  never which CI provider, hosting platform or service sets it. In a file
  that every install keeps, a comment that is true for only 1 choice goes
  inside that choice's `#;<` / `#;>` token block, so the installer removes
  it from the other installs. A file the installer deletes whole for the
  other choices takes no fences (see `.vortex/installer/CLAUDE.md`).
  - Bad: `# Registry is set to 'ghcr.io' in GitHub Actions.`
  - Good: `# Set 'VORTEX_DREVOPS_IMAGE_REGISTRY' to pull the image from a
    different registry.`
- **Markdown**: wrap `.md` and `.mdx` files at 76 characters. markdownlint
  (`MD013`) enforces it in `ahoy lint-markdown` and `ahoy lint-docs`.
