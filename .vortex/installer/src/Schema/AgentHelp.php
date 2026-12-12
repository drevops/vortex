<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Schema;

/**
 * Renders AI agent instructions for the installer.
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
# Vortex Installer - AI Agent Instructions

You are interacting with the Vortex installer, a CLI tool that sets up Drupal
projects from the Vortex template. This guide explains how to use the installer
programmatically.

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
php installer.php --schema

# Validate prompt answers (JSON string)
php installer.php --validate --prompts='{"name":"My Project","hosting_provider":"lagoon"}'

# Validate prompt answers (JSON file)
php installer.php --validate --prompts=prompts.json

# Install non-interactively
php installer.php --no-interaction --prompts='<json>' --destination=./my-project
```

## Options

- `--prompts` (`-p`): JSON object of prompt answers, keyed by prompt ID.
  Accepts a JSON string or a path to a JSON file.
- `--config` (`-c`): JSON object of installer configuration (repository, ref,
  and other internal settings). Not for prompt answers.
- `--destination`: Target directory for installation.
- `--no-interaction` (`-n`): Non-interactive mode. Prompts without answers in
  `--prompts` use discovered or default values.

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

The installer downloads the Vortex template and checks it before anything is
extracted. The download result line ends with `checksum verified` or
`checksum not verified`.

- A release installer installs the template of its own release and checks it
  against the checksum built into the installer. A mismatch stops the
  installation before any file is changed.
- A custom repository, reference or local path is checked against
  `VORTEX_INSTALLER_TEMPLATE_SHA256` when that variable is set, and the
  installation stops on a mismatch. Without it, the installer prints a
  warning that the template isn't verified and continues.
- Take the checksum of a release template from the signed `SHA256SUMS` file
  of that release, for example the `vortex-1.43.0.tar.gz` line of
  `https://github.com/drevops/vortex/releases/download/1.43.0/SHA256SUMS`.

```bash
VORTEX_INSTALLER_TEMPLATE_SHA256=<sha256> php installer.php --no-interaction \
  --uri=https://github.com/drevops/vortex.git#1.43.0 --destination=./my-project
```

## Tips

- Start with `--schema` to understand what prompts exist.
- Provide values only for prompts you want to customize; defaults will be
  used for the rest.
- Use `--validate` to check your prompt answers before installing.
- The `resolved` field in validation output shows the complete config that
  would be used, including defaults.
AGENT_HELP;
  }

}
