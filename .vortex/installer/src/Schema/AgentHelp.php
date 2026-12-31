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
   `valid`, `errors`, `warnings`, `resolved` and `origins` fields. For an
   existing project, add `--destination=<dir>` to see the answers an update
   would use.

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

# Show every answer an update of an existing project would use
php installer.php --validate --prompts='{}' --destination=./my-project

# Install non-interactively
php installer.php --no-interaction --prompts='<json>' --destination=./my-project
```

## Options

- `--prompts` (`-p`): JSON object of prompt answers, keyed by prompt ID.
  Accepts a JSON string or a path to a JSON file.
- `--config` (`-c`): JSON object of installer configuration (repository, ref,
  and other internal settings). Not for prompt answers.
- `--destination`: Target directory for installation. `--validate` reads the
  existing project from it. Defaults to the current directory.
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
- A required prompt without an answer gets a discovered or default value. It
  produces an error only when there is no such value, or when you pass an
  empty one.

## Validation Output

The `--validate` output contains:

- `valid`: boolean - whether the config is valid.
- `errors`: array of `{prompt, message}` objects for invalid values.
- `warnings`: array of `{prompt, message}` objects for values that the
  installation ignores.
- `resolved`: object with every answer the installation would use, keyed by
  prompt ID. A prompt that does not apply is left out.
- `origins`: object with the origin of each answer in `resolved`, keyed by
  prompt ID:
  - `given`: your `--prompts` value.
  - `environment`: a `VORTEX_INSTALLER_PROMPT_*` environment variable.
  - `discovered`: the project in the destination directory. A discovered list
    can also include options that are newer than the project.
  - `default`: the installer. It can depend on other answers.

When `valid` is `false`, the installation would stop, so `resolved` and
`origins` are empty objects.

## Template Verification

The installer verifies the Vortex template before it uses it. The download
result line ends with `package signature verified`, `package checksum verified`,
`commit <id> verified`, `commit <id>, not signed`, `local repository` or
`not verified`.

- A Vortex release tag, including `stable`, installs the signed template
  package of its immutable GitHub release. The installer checks the package
  against the signed `SHA256SUMS` of the release. When `gpg` or `gpgv` is not
  available, it checks the checksum only and prints a warning.
- A release tag of a fork is verified when it belongs to an immutable GitHub
  release, because GitHub locks its tag to 1 commit.
- A commit ID in `--uri` installs with a warning that the template is not
  signed: `--uri=https://github.com/<owner>/<repo>.git#<commit>`. A short
  commit ID works for a GitHub repository, including forks. Any other host
  needs the full 40-character commit ID.
- A local path installs without verification and needs no option.
- Anything else stops the installation: a branch, `HEAD`, a tag without an
  immutable release, a Vortex release without a signed package, or a
  repository outside GitHub without a full commit ID.
  Pass `--allow-unverified-template` or set
  `VORTEX_INSTALLER_ALLOW_UNVERIFIED_TEMPLATE=1` to install it anyway. The
  installer then prints a warning that names the option or variable.
- A wrong checksum, a wrong signature or a fetched commit whose ID differs from
  the pinned one always stops the installation, with or without the option.
- An update also downloads the version the project runs, to compare it with the
  project's files. Its signed package is checked the same way. A version without
  a package, or a commit, is not verified and prints a warning.

```bash
php installer.php --no-interaction --destination=./my-project \
  --uri=https://github.com/drevops/vortex.git#<40-character-commit-id>
```

## Tips

- Start with `--schema` to understand what prompts exist.
- Provide values only for prompts you want to customize; defaults will be
  used for the rest.
- Use `--validate` to check your prompt answers before installing.
- Before an update, check `resolved` and `origins` in the validation output.
  They show every answer the update would use and where it comes from.
AGENT_HELP;
  }

}
