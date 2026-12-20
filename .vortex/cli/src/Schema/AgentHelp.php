<?php

declare(strict_types=1);

namespace DrevOps\VortexCli\Schema;

/**
 * Renders AI agent instructions for the CLI.
 *
 * @package DrevOps\VortexCli\Schema
 */
class AgentHelp {

  /**
   * Render agent help text.
   *
   * @return string
   *   The agent help text.
   */
  public static function render(): string {
    return <<<'AGENT_HELP'
# Vortex CLI - AI Agent Instructions

You are interacting with the Vortex CLI, a tool that sets up Drupal projects
from the Vortex template. This guide explains how to use it programmatically.

## Verbs

- `install`: download the template and write a new project.
- `update`: update an existing project to a template version, re-applying the
  answers discovered from it. `--to` names the target version.
- `configure`: reconfigure an existing project in place, without downloading a
  template. Collects answers; writes them only with `--apply`.
- `doctor`: report which local tools are installed and running.
- `build`: build the site with `ahoy build`.

Running the CLI with no verb resolves by the state of the target directory: an
existing Vortex project is reconfigured, anything else gets a fresh install.
`--schema`, `--validate` and `--agent-help` answer the same way whichever verb
applies, so a downloaded binary run with no arguments can always describe its
own questions.

## Workflow

1. **Discover prompts**: Run with `--schema` to get a JSON manifest of all
   available configuration prompts, their types, valid values, defaults, and
   dependencies.

2. **Build prompt answers**: Using the schema, construct a JSON object where
   keys are prompt IDs (the `id` field from the schema). Set values according
   to the prompt types and allowed options.

3. **Validate**: Run with `--validate --prompts='<json>'` to check your prompt
   answers without performing an installation. The output is a JSON object with
   `valid`, `errors`, `warnings`, and `resolved` fields.

4. **Install**: Run with `--no-interaction --prompts='<json>' --destination=<dir>`
   to perform the actual installation using your validated prompt answers.

## Commands

```bash
# Get the prompt schema
php vortex.phar --schema

# Validate prompt answers (JSON string)
php vortex.phar --validate --prompts='{"name":"My Project","hosting_provider":"lagoon"}'

# Validate prompt answers (JSON file)
php vortex.phar --validate --prompts=prompts.json

# Install non-interactively
php vortex.phar install --no-interaction --prompts='<json>' --destination=./my-project

# Update an existing project to a named template version
php vortex.phar update --no-interaction --to=1.2.3 --destination=./my-project

# Read the answers of an existing project without changing it
php vortex.phar configure --no-interaction --destination=./my-project

# Reconfigure an existing project in place
php vortex.phar configure --no-interaction --apply --prompts='<json>' --destination=./my-project

# Check the local tooling
php vortex.phar doctor
```

## Options

- `--prompts` (`-p`): JSON object of prompt answers, keyed by prompt ID.
  Accepts a JSON string or a path to a JSON file.
- `--config` (`-c`): JSON object of CLI configuration (repository, ref,
  and other internal settings). Not for prompt answers.
- `--destination`: Target directory for the operation.
- `--no-interaction` (`-n`): Non-interactive mode. Prompts without answers in
  `--prompts` use discovered or default values. Closing guidance is suppressed,
  so stdout carries only the command's own output.
- `--to`: `update` only. The template version to update to.
- `--apply` (`-a`): `configure` only. Write the collected answers to the
  project. Without it nothing on disk changes.

A non-interactive `configure` writes the collected answers to stdout as JSON,
which is the machine-readable form of the project's current configuration.

## Schema Format

The `--schema` output contains a `prompts` array. Each prompt has:

- `id`: The prompt identifier (use as key in `--prompts` JSON).
- `type`: One of `text`, `select`, `multiselect`, `confirm`, `suggest`.
- `label`: Human-readable label.
- `description`: Optional description text.
- `options`: For `select`/`multiselect`, an array of `{value, label}` objects
  representing the allowed values.
- `default`: The default value if not provided.
- `required`: Whether the prompt requires a value.
- `depends_on`: Dependency conditions. If set, this prompt only applies when
  the referenced prompt has one of the specified values. A `_system` key
  indicates a system-state dependency (not config-based).

## Value Types by Prompt Type

- `text` / `suggest`: string value.
- `select`: string value matching one of the option values.
- `multiselect`: JSON array of strings, each matching an option value.
- `confirm`: boolean (`true` or `false`).

## Dependencies

Some prompts depend on other prompts. For example, `hosting_project_name`
depends on `hosting_provider` being `lagoon` or `acquia`. If you set
`hosting_provider` to `none`, you do not need to provide `hosting_project_name`.

When a dependency is not met:
- Omitting the dependent value is OK (it will be skipped).
- Providing a value triggers a warning (it will be ignored).

When a dependency is met:
- Required prompts must have a value or they produce an error.

## Validation Output

The `--validate` output contains:

- `valid`: boolean - whether the config is valid.
- `errors`: array of `{prompt, message}` objects for invalid values.
- `warnings`: array of `{prompt, message}` objects for ignored values.
- `resolved`: object with the final merged config (your values + defaults).

## Template Verification

The CLI fetches the Vortex template with git as an exact commit, and git
checks that the content matches the commit ID. The download result line ends
with `commit <id> verified`, `local repository` or `not verified`.

- A release tag, including `stable`, is verified when it belongs to an
  immutable GitHub release, because GitHub locks its tag to 1 commit.
- A full 40-character commit ID in `--uri` is verified on any GitHub
  repository, including forks:
  `--uri=https://github.com/<owner>/<repo>.git#<commit>`.
- A local path installs without verification and needs no option.
- Anything else stops the operation: a branch, `HEAD`, a short commit ID,
  a tag without an immutable release, a major line with no release yet, or a
  repository outside GitHub without a full commit ID. Pass
  `--allow-unverified-template` or set
  `VORTEX_CLI_ALLOW_UNVERIFIED_TEMPLATE=1` to install it anyway. The CLI
  then prints a warning that names the option or variable.
- A fetched commit whose ID differs from the pinned one always stops the
  operation, with or without the option.

```bash
php vortex.phar install --no-interaction --destination=./my-project \
  --uri=https://github.com/drevops/vortex.git#<40-character-commit-id>
```

## Tips

- Start with `--schema` to understand what prompts exist.
- Provide values only for prompts you want to customize; defaults will be
  used for the rest.
- Use `--validate` to check your prompt answers before installing.
- The `resolved` field in validation output shows the complete config that
  would be used, including defaults.
- Run `configure` without `--apply` first to read a project's current answers,
  then re-run with `--apply` once the answer set is right.
AGENT_HELP;
  }

}
