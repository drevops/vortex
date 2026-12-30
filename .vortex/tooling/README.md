# Vortex Tooling

The `vortex` command line application that ships with
[Vortex](https://github.com/drevops/vortex), the Drupal project template by
[DrevOps](https://www.drevops.com). It runs the host-side and in-container
operations your project relies on.

Composer distributes this package as `drevops/vortex-tooling`. Add it to
your Drupal consumer project.

## Installation

```bash
composer require drevops/vortex-tooling:~2.0.0
```

Always install with a `~` constraint. It accepts patch releases but holds
the minor version, so a new minor release can't reach your deployments
until you raise the constraint yourself:

```json
"drevops/vortex-tooling": "~2.0.0",
```

The package needs PHP 8.3 or later.

## The `vortex` application

Composer installs the application as `vendor/bin/vortex`, together with the
libraries it uses. Run it from your project's root directory:

```bash
vendor/bin/vortex list                 # List the commands
vendor/bin/vortex check local          # Check your machine and the local stack
vendor/bin/vortex show variables       # Print every value and its source
vendor/bin/vortex show steps show variables  # Print a command's steps
vendor/bin/vortex help show variables  # Show a command's help
vendor/bin/vortex list environments    # Print the hosting's environments
vendor/bin/vortex deploy               # Put a branch on an environment
vendor/bin/vortex check setup          # Check keys against the data flow
vendor/bin/vortex notify slack,email   # Tell people about a deployment
vendor/bin/vortex purge cache          # Clear an Acquia environment's caches
vendor/bin/vortex remove environment   # Remove a Lagoon environment in CI
vendor/bin/vortex push images          # Build and send the stack's images
vendor/bin/vortex pull images          # Download the images of another job
vendor/bin/vortex prune images         # Remove old images from the registry
vendor/bin/vortex pull db              # Bring a copy of the database here
vendor/bin/vortex pull files           # Bring the site's files here
vendor/bin/vortex import db client.sql # Load a database dump
vendor/bin/vortex export db            # Save the site's database as a copy
vendor/bin/vortex export files         # Save the site's files as a copy
vendor/bin/vortex push db              # Send a copy to the depots
vendor/bin/vortex push files           # Send the site's files to the depots
vendor/bin/vortex sanitize db          # Sanitize the site's database
vendor/bin/vortex sanitize files       # Sanitize the site's files
vendor/bin/vortex provision            # Load the database, apply the code
vendor/bin/vortex drush status         # Run Drush
vendor/bin/vortex exec php -v          # Run a program where the site runs
vendor/bin/vortex @stage drush status  # Run a command in an environment
vendor/bin/vortex setup                # Change how the project works
vendor/bin/vortex upgrade --to=2.1.0   # Move to another version of Vortex
vendor/bin/vortex reset                # Remove dependencies and built files
vendor/bin/vortex show info            # Print addresses and access details
vendor/bin/vortex login                # Print a one-time login link
vendor/bin/vortex login registry       # Log Docker in to a registry
vendor/bin/vortex open dbui            # Open the database in a client
vendor/bin/vortex test lighthouse      # Audit pages with Lighthouse
vendor/bin/vortex run storybook dev    # Start Storybook
vendor/bin/vortex print ssh-known-hosts  # Print SSH host keys to set in CI
vendor/bin/vortex check sanitizer      # Check the sanitizer rules
vendor/bin/vortex check worktree       # Fail when the build changed files
vendor/bin/vortex convert audit        # Convert an audit report to SARIF
```

Type command names in full. An abbreviation such as `vortex show` stops with
an error that suggests the full name.

### Where a value comes from

A command takes each of its settings from the first place that has it:

1. The command line
2. The shell, which includes CI and hosting variables
3. `.env.local`
4. `.env`
5. The default that ships with the command

An empty value counts as a value. `VORTEX_EXAMPLE=` in `.env.local` hides
the value in `.env` and turns the setting off. A setting whose help says
"Also read from" takes the first variable that isn't empty instead.

`vortex show variables` prints the variables that start with `VORTEX_` and
hides secrets.

### Where a command runs

Type the same command on your machine, in CI, in the `cli` container, and on
hosting:

- On your machine and in CI, start it on the host. It asks for approval
  there, and enters the `cli` container by itself for work such as Drush, so
  the containers have to be running. The container uses the host's values.
- Inside the `cli` container and on hosting, the command runs in place. There
  is no Docker, so a command that needs a database image stops. In the
  container, it prints the command to run on the host.

### Options for every command

Every command accepts these options:

| Option | What it does |
|--------|--------------|
| `--dry-run` | Prints what the command would do, and changes nothing |
| `--yes`, `-y` | Approves the command without asking, the same as `VORTEX_YES=1` |
| `--correction-delay` | Sets the seconds to wait before a corrected command runs, the same as `VORTEX_CORRECTION_DELAY`. The default is `3`. |

### Approve a command

A command that changes something prints its steps first. What happens next
depends on the change:

- When a command can't run as you typed it, but another form is as safe, it
  shows the corrected command and waits. Press <kbd>Ctrl+C</kbd> to stop it.
- Most other changes need a yes or no. `--yes` answers yes. Without a
  terminal, as in CI, the command runs without asking.
- A command that replaces Production's database or files asks you to type
  the environment's name. It refuses to run with `--yes` or without a
  terminal. The exception is `VORTEX_PROVISION_OVERRIDE_DB=1`, which lets
  every deployment replace Production's database. Set it on Production only
  when you want that.

### How the application gets `sanitizer`

Commands that sanitize data run
[`sanitizer`](https://github.com/drevops/sanitizer), which needs PHP 8.4 or
later. A command uses the `sanitizer` on your `PATH`. When there is none, it
downloads a release from GitHub, verifies its SHA-256 checksum, and uses the
same file on the next run. When the checksum is wrong, the command discards
the download and stops.

| Variable | Default | Description |
|----------|---------|-------------|
| `VORTEX_SANITIZER_VERSION` | `0.1.0` | Version to download |
| `VORTEX_SANITIZER_PATH` | `.artifacts/tmp` | Directory to download to |

The directory has to be writable. Where the deployed code is read-only, as on
Acquia, set `VORTEX_SANITIZER_PATH` to a writable directory in the
environment's variables. Choose one that only the site's own user can write to,
because the command runs the file it finds there.

### How the application gets the hosting's CLI

Commands that reach Lagoon or Acquia run the hosting's own CLI: `lagoon` or
`acli`. Each one is found or downloaded in the same way as `sanitizer`, with
these variables:

| Variable | Default | Description |
|----------|---------|-------------|
| `VORTEX_LAGOONCLI_VERSION` | `v0.33.0` | Lagoon CLI version to download |
| `VORTEX_LAGOONCLI_PATH` | `.artifacts/tmp` | Directory for the download and the temporary login |
| `VORTEX_ACLI_VERSION` | `2.61.3` | Acquia CLI version to download |
| `VORTEX_ACLI_PATH` | `.artifacts/tmp` | Directory for the download and the temporary login |

The login comes from your project's variables. For Lagoon, set
`VORTEX_HOSTING_LAGOON_PROJECT`. For Acquia, set `VORTEX_HOSTING_ACQUIA_KEY`
and `VORTEX_HOSTING_ACQUIA_SECRET` in `.env.local`, because they're secrets.

To use a Lagoon instance other than amazee.io's, set these variables:

| Variable | Default | Description |
|----------|---------|-------------|
| `VORTEX_HOSTING_LAGOON_INSTANCE` | `amazeeio` | Name of the instance |
| `VORTEX_HOSTING_LAGOON_INSTANCE_GRAPHQL` | `https://api.amazeeio.cloud/graphql` | URL of the GraphQL endpoint |
| `VORTEX_HOSTING_LAGOON_INSTANCE_HOSTNAME` | `token.amazeeio.cloud` | SSH host for the Lagoon CLI login |
| `VORTEX_HOSTING_LAGOON_INSTANCE_PORT` | `22` | SSH port for the Lagoon CLI login |
| `VORTEX_HOSTING_LAGOON_SSH_HOST` | `ssh.lagoon.amazeeio.cloud` | SSH host of the environments |
| `VORTEX_HOSTING_LAGOON_SSH_PORT` | `32222` | SSH port of the environments |

Each command logs in with a temporary configuration and removes it when it
ends. Your own `lagoon` and `acli` configuration stays unchanged.

### See your hosting's environments

`vortex list environments` prints which environment each of the names `prod`,
`stage`, `uat`, and `dev` finds on Lagoon or Acquia. It also prints the branch
or tag that each environment runs:

```text
Name  Environment Type        Branch
prod  main        production  main
stage release/1.2 stage       release/1.2
uat   -           -           -
dev   develop     development develop
-     pr-123      preview     -
```

A pull request environment on Lagoon has no branch in the list.

Set `VORTEX_HOSTING` to `lagoon` or `acquia`, and set the login from the
previous section. For Acquia, also set `VORTEX_HOSTING_ACQUIA_APP_NAME` to
the name of your application.

The environments get their types in the same way as your site does. To use
your own names, set these variables:

| Variable | Name |
|----------|------|
| `VORTEX_ENVIRONMENT_PROD` | `prod` |
| `VORTEX_ENVIRONMENT_STAGE` | `stage` |
| `VORTEX_ENVIRONMENT_UAT` | `uat` |
| `VORTEX_ENVIRONMENT_DEV` | `dev` |

Each variable holds comma-separated names or patterns, such as
`uat,release/*`. When it's set, its name finds only the environments in it.
No environment is `uat` until you set `VORTEX_ENVIRONMENT_UAT`.

### Deploy a branch

`vortex deploy` puts a branch on an environment. It moves code, and the
environment keeps its database and files. In a terminal, it asks before it
deploys. In CI, it runs without asking.

```bash
# The current branch, in the ways that VORTEX_DEPLOY_TYPES names
vendor/bin/vortex deploy

# Put a branch on the Stage environment on Acquia
vendor/bin/vortex deploy release/1.2 --to=stage
```

Set `VORTEX_DEPLOY_TYPES`, or pass `--type`, with 1 or more of these types:

| Type | What it does | Required variables |
|------|--------------|--------------------|
| `artifact` | Pushes the built code to the hosting with [Git Artifact](https://github.com/drevops/git-artifact) | `VORTEX_DEPLOY_ARTIFACT_SRC`, `VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE`, `VORTEX_DEPLOY_ARTIFACT_GIT_USER_EMAIL` |
| `webhook` | Calls a URL | `VORTEX_DEPLOY_WEBHOOK_URL` |
| `lagoon` | Starts a deployment on Lagoon | `VORTEX_DEPLOY_LAGOON_WEBHOOK_TOKEN`, or the login of the Lagoon CLI |

`vortex help deploy` lists every variable.

#### Deploy an artifact

An artifact holds the code that is checked out and built, so you can only
name the checked-out branch. Set `VORTEX_DEPLOY_ARTIFACT_SRC` to a copy of
the built code outside the project, because Git Artifact deletes files in it.

A remote that uses SSH needs a key and, in CI, the host keys of the Git
server:

| Variable | Description |
|----------|-------------|
| `VORTEX_DEPLOY_SSH_FILE` | SSH key file. Set it to `false` to use the SSH agent. |
| `VORTEX_SSH_KNOWN_HOSTS` | Lines of `known_hosts`, with `\n` between them |

#### Choose the environment on Acquia

Without `--to`, the command only pushes the code, and needs no Acquia CLI
login. An environment that runs the pushed branch then gets the new code
from Acquia.

With `--to`, the command also puts the branch on that environment and waits
until Acquia finishes. It shows the branch that it replaces before it asks.
When the environment runs the branch already, Acquia deploys the pushed code
by itself, and the command doesn't wait for it. Set `VORTEX_HOSTING=acquia`
and the variables from
[See your hosting's environments](#see-your-hostings-environments).

On Lagoon, every branch has an environment of its own, so `--to` can only
name that one.

#### Deploy to Lagoon without a login

A Lagoon login that can deploy can also read data. Set
`VORTEX_DEPLOY_LAGOON_WEBHOOK_TOKEN` in CI instead. The command then sends
Lagoon a signed Git event, and Lagoon builds the newest commit of the branch.

| Variable | Default | Description |
|----------|---------|-------------|
| `VORTEX_DEPLOY_LAGOON_WEBHOOK_ENDPOINT` | `https://webhook.amazeeio.cloud/` | URL of the webhook handler of Lagoon |
| `VORTEX_DEPLOY_LAGOON_WEBHOOK_GIT_URL` | The URL of `origin`, as `git@host:org/repo.git` | Git URL of the Lagoon project |

Lagoon gives the webhook the same error for a project that reached its limit
of environments as for other refusals, so each one fails the command. With
the Lagoon CLI, reaching the limit prints a warning instead. Set
`VORTEX_DEPLOY_LAGOON_FAIL_ENV_LIMIT_EXCEEDED=1` to make it fail.

#### Skip a deployment

The command deploys nothing and succeeds in these cases:

| Variable | Deploys nothing when |
|----------|----------------------|
| `VORTEX_DEPLOY_TYPES` | It is `none` |
| `VORTEX_DEPLOY_SKIP` | It is `1` |
| `VORTEX_DEPLOY_SKIP_BRANCHES` | It lists the branch, and `VORTEX_DEPLOY_ALLOW_SKIP` is `1` |
| `VORTEX_DEPLOY_SKIP_PRS` | It lists the number of the pull request, and `VORTEX_DEPLOY_ALLOW_SKIP` is `1` |
| `VORTEX_DEPLOY_ALLOW_LABEL` | The pull request doesn't have this label |

Set `VORTEX_DEPLOY_PR` to the number of the pull request, and
`VORTEX_DEPLOY_PR_LABELS` to its labels.

### Run a command in another environment

Put `@` and the name of an environment before a command to run it there over
SSH:

```bash
vendor/bin/vortex @stage show variables
vendor/bin/vortex @stage provision --keep-db
vendor/bin/vortex @stage login
vendor/bin/vortex @pr-123 drush status
vendor/bin/vortex @prod import db db.prod.raw.20261225-091500.sql
```

The name is `prod`, `stage`, `uat`, `dev`, a branch, or a pull request such
as `pr-123`. [List your hosting's environments](#see-your-hostings-environments)
to see what each name finds, and set the same variables for this command. The
environment needs a deployed version of the tooling that has this feature.

The command runs in 2 connections:

1. The environment reports its name, its type, and what the command would do
   there. You see the details on your machine and approve them there.
2. The environment works out the command again and compares it with your
   approval. It runs the command only when the command line, the copy, the
   environment, and the approval level are all the same. Otherwise, it stops
   and prints what differs.

Commands for your machine or CI, such as `setup`, `reset`, and `show info`,
stop with an error when you name an environment.

Paths and file names are the environment's own. A command also stops when the
environment reports a different name or type from the one your hosting's CLI
gives.

`drush` and `exec` pass everything after their name to the other program, so
put the options of `vortex` first:

```bash
vendor/bin/vortex --yes @stage drush cache:rebuild
```

With `@`, both commands need a yes or no. In CI, and when you redirect the
output, `vortex` leaves out the other program's arguments, because they can
hold secrets.

On Lagoon, the command stops when `~/.ssh/known_hosts` doesn't have the keys
of 2 SSH hosts yet: the host of the environments and the host for the Lagoon
CLI login. Connect to each host once with `ssh`, compare the fingerprint, and
accept the key.

The connection uses these variables:

| Variable | Default | Description |
|----------|---------|-------------|
| `VORTEX_HOSTING_LAGOON_SSH_FILE` | The first of `~/.ssh/id_ed25519`, `id_ecdsa`, and `id_rsa` that exists | Key file for Lagoon. Set it to an empty value to use the keys in your SSH agent. |
| `VORTEX_HOSTING_LAGOON_SSH_FINGERPRINT` | Empty | Fingerprint of a key for Lagoon that your CI provider installed |
| `VORTEX_HOSTING_ACQUIA_SSH_FILE` | The same as for Lagoon | Key file for Acquia |
| `VORTEX_HOSTING_ACQUIA_SSH_FINGERPRINT` | Empty | Fingerprint of a key for Acquia that your CI provider installed |
| `VORTEX_SSH_KNOWN_HOSTS` | Empty | Host keys to accept, as lines of a `known_hosts` file. When it's empty, the connection uses `~/.ssh/known_hosts`. CI requires a value. |
| `VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING` | `0` | Accepts every host key when `VORTEX_SSH_KNOWN_HOSTS` is empty |
| `VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE` | `0` | Accepts a server without a post-quantum key exchange |
| `VORTEX_SSH_ALLOW_LEGACY_KEY` | `0` | Accepts an RSA or DSA key file, and one whose type can't be read |
| `VORTEX_SSH_REMOVE_ALL_KEYS` | `0` | Removes every key from the SSH agent before a key file is used |

### Check an environment's setup

A project's data flow is the way that data leaves Production and reaches
everyone else. `vortex check setup` checks that the environment it runs in
has the settings and keys for its part of the data flow, and no others:

```text
Environment: ci, job test
Data flow: sanitized push
  ✓ read depot (s3)
  ! read prod (lagoon): not needed here. Remove VORTEX_HOSTING_LAGOON_SSH_KEY [access-too-wide]
Warnings
  copy-stale         The newest copy in depot (s3) is 5 days old. Check that the nightly job which fills the depot still works.
```

| Sign | Meaning |
|------|---------|
| `✓` | The access is there. |
| `✗` | Something is missing or can't work. The command fails, and names the variable. |
| `!` | A key gives access that this environment doesn't need. The command still passes. |
| `-` | A login on your own machine that only a maintainer needs. The command still passes. |

To check another environment from your machine, name it, as in
`vendor/bin/vortex @stage check setup`.

The command works out the data flow from `.env`:

| `VORTEX_DB_PULL_FROM` | Data flow |
|-----------------------|-----------|
| An environment or an origin | `sanitized pull`, or `raw pull` when `VORTEX_DB_PULL_SANITIZE` is `0` |
| A depot on FTP or S3 | `sanitized push` |
| A depot on a registry | `sanitized push with an image` |

Each environment has to reach the following places, and nothing more:

| Environment | Pull | Push | Push with an image |
|-------------|------|------|--------------------|
| Your machine | Read the place in `VORTEX_DB_PULL_FROM` | Read the dump depot | Read the image depot |
| CI jobs that use data | Read the place in `VORTEX_DB_PULL_FROM` | Read the dump depot | Read both depots. The nightly job also writes to the image depot. |
| CI jobs that deploy | Deploy | Deploy | Deploy |
| Lagoon, except Production | Read the place in `VORTEX_DB_PULL_FROM` | Read the dump depot | Read the dump depot. Lagoon itself logs in to the registry. |
| Acquia, except Production | Nothing | Nothing | Nothing |
| Production | Nothing | Write to the dump depot | Write to the dump depot |

`files` follows the same table with `VORTEX_FILES_PULL_FROM`. CI jobs don't
pull `files`, so its keys are optional there. For `db2` and `files2`, the CI
nightly job reads the origin and writes to the depot, and Production reads
the origin. Every other environment in the table that reads data reads the
place in `VORTEX_DB2_PULL_FROM` or `VORTEX_FILES2_PULL_FROM`.

In CI, the job comes from `GITHUB_JOB` or `CIRCLE_JOB`. The jobs `deploy` and
`deploy-tags` deploy, and `lint` and `cleanup` use no data. Every other job
counts as one that uses data.

To test a key, the command lists the files in an FTP or S3 depot. It then
uploads a small file named `vortex-check-setup-<random>.txt` and removes it.
When it can't remove the file, it prints the file's name. For hosting logins,
origins, and registries, it only checks that the login is set.

### Clear the caches of an Acquia environment

`vortex purge cache` clears the caches of every domain of an Acquia
environment, and waits until Acquia has finished:

```bash
vendor/bin/vortex purge cache --environment=stage
```

Set `VORTEX_HOSTING=acquia`, the login, and
`VORTEX_HOSTING_ACQUIA_APP_NAME` first, as in
[See your hosting's environments](#see-your-hostings-environments).

The value of `--environment` is `prod`, `stage`, `uat`, `dev`, a branch, or
the name of an environment. You can also set it in
`VORTEX_PURGE_CACHE_ENVIRONMENT`. In an Acquia environment, leave both out to
clear the caches of that environment.

The command skips wildcard domains, such as `*.example.com`. When a domain
fails, the command continues with the next one, names the failed domains at
the end, and exits with an error.

### Copy between Acquia environments

Acquia copies databases and files between its own environments. Ask for a
copy from your machine, and name the environment that gets it after `@`:

```bash
# Replace the database of Stage with the one of Production
vendor/bin/vortex @stage provision --from=prod

# Copy the files of Production to Stage
vendor/bin/vortex @stage pull files --from=prod
```

Before you run them:

- Set `VORTEX_HOSTING=acquia`, the login and
  `VORTEX_HOSTING_ACQUIA_APP_NAME`, as in
  [See your hosting's environments](#see-your-hostings-environments).
- To copy a database, set `VORTEX_HOSTING_ACQUIA_DB_NAME` to its name on
  Acquia.
- Set up [the SSH connection](#run-a-command-in-another-environment) to the
  environment that gets the copy.

After you approve the copy, the command does the following:

1. It leaves a note in `/mnt/gfs/<site>.<environment>/nobackup/copies` of the
   environment that gets the copy. The note says whether the copy has to be
   sanitized, and expires after 3 hours.
2. It asks Acquia for the copy through `acli`. When the request or the copy
   fails, it removes the note.
3. It waits until Acquia finishes. You can stop the command during this
   step, and Acquia continues.

The data arrives as real data, and an
[Acquia Cloud hook](https://docs.acquia.com/cloud-platform/develop/api/cloud-hooks/)
in the environment has to sanitize it. The command refuses a sanitized copy
in these cases:

- For a database, the deployed code has no `post-db-copy` hook that sets
  `VORTEX_PROVISION_COPIED_FROM`.
- For files, the deployed code has no `post-files-copy` hook that runs
  `vortex take copy-note files`.
- `VORTEX_PROVISION_ACQUIA_SKIP` is `1` in the environment. For a database,
  `VORTEX_PROVISION_SKIP=1` counts too.

The hooks that Vortex ships do both. They also sanitize a copy that has no
valid note, such as one that a person starts in the Acquia Cloud UI. They
never sanitize Production.

To copy real data, add `--raw`. The command refuses it while another copy to
the same environment still has to be sanitized.

To copy files to Production, type `prod` in a terminal. The command refuses
a database for a Production that already has a site. Acquia copies every
file, so `--exclude` stops the command.

### Remove a Lagoon environment

`vortex remove environment` removes the Lagoon environment of a deleted
branch or a closed pull request. It runs in GitHub Actions on the `delete`
and `pull_request` events. The command signs the event with a token and
sends it to Lagoon's webhook, so CI needs no Lagoon login.

| Variable | Default | Description |
|----------|---------|-------------|
| `VORTEX_HOSTING` | Empty | Set to `lagoon` |
| `VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN` | Empty | Webhook token of the Lagoon project |
| `VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_ENDPOINT` | `https://webhook.amazeeio.cloud/` | URL of Lagoon's webhook |
| `VORTEX_REMOVE_ENVIRONMENT_LAGOON_EVENT` | `GITHUB_EVENT_NAME` | Name of the event |
| `VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE` | `GITHUB_EVENT_PATH` | File with the event |
| `VORTEX_REMOVE_ENVIRONMENT_LAGOON_DELIVERY_ID` | ID of the runner | ID of the request |
| `VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES` | `production,main,master,develop` | Branches whose environments stay |
| `VORTEX_DEPLOY_SKIP_BRANCHES` | Empty | More branches whose environments stay |
| `VORTEX_DEPLOY_SKIP` | `0` | Set to `1` to keep the environment of every branch |

When an environment stays, the command prints the reason and succeeds.

The command refuses to remove Production: the environment of the branch in
`ENVIRONMENT_PRODUCTION_BRANCH`, `main` by default, and every environment that
`VORTEX_ENVIRONMENT_PROD` names.

The command compares branch names as Lagoon does: `Main` and `main` are the
same environment, and so are `feature/a` and `feature-a`.

### Fix a warning about the configuration

Vortex checks your settings against 11 rules. `vortex check setup` reports
every rule. Another command reports only the rules about what it's going to
do, next to the approval details.

A warning never stops a command. The following rules give a warning:

| Rule | What it finds | How to fix it |
|------|---------------|---------------|
| `depot-raw` | Real data can be sent to a depot that developers read. | Set the dataset's `PUSH_SANITIZE` variable, such as `VORTEX_DB_PUSH_SANITIZE`, to `1`. |
| `presets-mixed` | The settings belong to different data flows, such as a depot that nothing pushes to. | Change the variable that the warning names. |
| `pull-production` | A depot exists, but a pull without `--from` reads Production. | Set the dataset's `PULL_FROM` variable, such as `VORTEX_DB_PULL_FROM`, to the depot. |
| `copy-stale` | The newest copy in a depot is older than 2 days. | Check the last runs of the nightly job that fills the depot. |
| `key-too-wide` | A key can write to a depot from an environment that only reads it. | Replace it with a key that can only read. |
| `access-too-wide` | An environment other than your own machine has a login that its data flow doesn't give it. | Remove the variables that the warning names from that environment. |
| `production-unclear` | The hosting and `VORTEX_ENVIRONMENT_PROD` disagree on which environment is Production. | Correct the variable, or the environment's type in the hosting. |

An error stops the command. The following rules give an error:

| Rule | What it finds | How to fix it |
|------|---------------|---------------|
| `cache-public` | The CI cache would hold real data, and everyone can read the repository. | Set `VORTEX_DB_PULL_SANITIZE` to `1` and remove `--raw`, or make the repository private. |
| `image-production` | `VORTEX_DB_IMAGE` has a value on Production, so its database would come from a depot. Acquia ignores the variable, so the rule skips it. | Set `VORTEX_DB_IMAGE` to an empty value in Production's hosting variables. |
| `image-no-registry` | `VORTEX_DB_STORAGE` is `image`, and no depot is a registry. | Set `VORTEX_DB_DEPOT`, or a numbered one, to `registry`. |
| `env-dangerous` | `.env` has a variable that isn't allowed there, such as `VORTEX_YES`. | Set it in the shell, `.env.local`, CI, or the hosting. |

For `cache-public`, the command reads the GitHub Actions event. When the event
doesn't say if the repository is private, it requests the repository's page on
github.com. When GitHub doesn't answer, the command stops. The rule doesn't
check repositories on other hosts, or a pull of a database image, which the CI
cache never holds.

To turn warnings off, list their names in `VORTEX_CHECK_IGNORE`:

```bash
VORTEX_CHECK_IGNORE=copy-stale,key-too-wide
```

A command stops when the list has the name of an error or an unknown name.

### Pull a database

`vortex pull db` downloads a copy of the database from an environment, from a
depot, or from an origin. A depot keeps your project's copies, and an origin
is a place outside the project. The site keeps its database.

| Option | Variable | What it does |
|--------|----------|--------------|
| `--from` | `VORTEX_DB_PULL_FROM` | Names the place: a depot, such as `depot2`, an environment, such as `prod` or `pr-123`, or an origin, such as `origin`. Required. |
| `--sanitized`, `--raw` | `VORTEX_DB_PULL_SANITIZE` | Pulls a sanitized copy (`1`) or real data (`0`). The default is `1`. |
| `--new` | `VORTEX_DB_PULL_NEW` | Makes a new copy in the environment, even when it has one. |
| `--max-age-hours` | `VORTEX_DB_PULL_MAX_AGE_HOURS` | Stops when the newest copy is older. Empty by default, for no check. |

The command prints the path of the copy.

With `--dry-run`, the details show `Break glass` when the pull isn't part of
the [data flow](#check-an-environments-setup), such as `--raw` in a project
that shares sanitized copies. The pull still works. `vortex provision --from`
shows the same line.

#### Pull from a depot

The depot can be on an FTP server or in an S3 bucket. It can also be a
container registry, which keeps [database images](#use-a-database-image). Set
the depot in `.env`. The following example uses an S3 bucket:

```bash
VORTEX_DB_PULL_FROM=depot
VORTEX_DB_DEPOT=s3
VORTEX_DB_DEPOT_S3_BUCKET=my-bucket
VORTEX_DB_DEPOT_S3_REGION=ap-southeast-2
```

Set `VORTEX_DB_DEPOT_S3_KEY` and `VORTEX_DB_DEPOT_S3_SECRET` in `.env.local`,
because they're secrets.

The command pulls the newest copy. When the depot has only copies of the
other kind, the command stops and says so.

#### Pull from an environment

Name an environment on Lagoon or Acquia:

```bash
# The newest sanitized copy that Production exported
vendor/bin/vortex pull db --from=prod

# A sanitized copy that a pull request's environment exports now
vendor/bin/vortex pull db --from=pr-123

# Real data
vendor/bin/vortex pull db --from=prod --raw
```

[List your hosting's environments](#see-your-hostings-environments) to see
what each name finds, and set the same variables for this command.

The command uses the
[connection settings](#run-a-command-in-another-environment) of
`vortex @environment`. On Lagoon, real data needs the known SSH host key too.

A sanitized copy comes over SSH. The environment exports the copy itself, so real data
never leaves it. When Production has no export yet, it makes one first. Every
other environment always makes a new one. The environment needs a deployed
version of the tooling that has this feature.

Real data comes from the dump that Lagoon makes or the backup that Acquia
keeps. The command asks for a new one when there is none, or when Lagoon's is
too old. Only you can read the downloaded file. These variables apply to
`--raw`:

| Variable | Default | Description |
|----------|---------|-------------|
| `VORTEX_HOSTING_ACQUIA_DB_NAME` | None | Name of the database on Acquia. Required there. |
| `VORTEX_HOSTING_ACQUIA_BACKUP_MAX_WAIT` | `600` | Seconds to wait for a new backup |
| `VORTEX_HOSTING_ACQUIA_BACKUP_WAIT_INTERVAL` | `10` | Seconds between 2 checks of the backup |
| `VORTEX_HOSTING_LAGOON_REUSE_MAX_AGE` | `86400` | Age in seconds of the oldest dump to use |
| `VORTEX_HOSTING_LAGOON_STATUS_RETRIES` | `600` | Number of checks of a new dump |
| `VORTEX_HOSTING_LAGOON_STATUS_INTERVAL` | `10` | Seconds between 2 checks of the dump |
| `VORTEX_HOSTING_LAGOON_DOWNLOAD_TIMEOUT` | `600` | Seconds that the download can take |

To bring a database to an environment on Acquia, see
[Copy between Acquia environments](#copy-between-acquia-environments).

#### Pull from an origin

An origin is a place outside the project, such as a client's server. Set its
provider and its settings in `.env`:

```bash
VORTEX_DB_ORIGIN=url
VORTEX_DB_ORIGIN_URL_ADDRESS=https://example.com/dump.sql.gz
```

Then name it:

```bash
# Real data, sanitized on your machine
vendor/bin/vortex pull db --from=origin

# Real data as it is
vendor/bin/vortex pull db --from=origin --raw
```

`VORTEX_DB_ORIGIN` takes 1 of these providers. The settings of each one begin
with `VORTEX_DB_ORIGIN_<PROVIDER>_`:

| Provider | What it is | Required settings | Other settings |
|----------|------------|-------------------|----------------|
| `acquia` | Another project's site on Acquia | `KEY`, `SECRET`, `APP_NAME`, `ENVIRONMENT`, `DB_NAME` | `BACKUP_MAX_WAIT`, `BACKUP_WAIT_INTERVAL` |
| `lagoon` | Another project's site on Lagoon | `PROJECT`, `ENVIRONMENT` | `INSTANCE`, `INSTANCE_GRAPHQL`, `SSH_HOST`, `SSH_PORT`, `SSH_FILE`, `SSH_FINGERPRINT`, `REUSE_MAX_AGE`, `STATUS_RETRIES`, `STATUS_INTERVAL`, `DOWNLOAD_TIMEOUT` |
| `ftp` | A file on an FTP server | `HOST`, `USER`, `PASS`, `FILE` | `DIR`, `PORT`, `TLS` |
| `s3` | A file in an S3 bucket | `KEY`, `SECRET`, `BUCKET`, `REGION`, `FILE` | `PREFIX` |
| `url` | A file at a URL | `ADDRESS` | `UNZIP_PASSWORD` |
| `registry` | A database image | `HOST`, `REPOSITORY` | `USER`, `PASS` |

Set keys and passwords in `.env.local`, because they're secrets. An address
with a login or a token in it is a secret too.

The other settings have the same defaults as the
[hosting's](#pull-from-an-environment). From Acquia and Lagoon, the command
takes the hosting's own backup or dump, so the other site doesn't need Vortex.

The file can be plain SQL, or compressed with gzip or zip. A zip file has to
hold 1 dump.

Use an `https://` address. With `http://`, others on the network can read and
change the data, and the details of the pull say so.

**The time of a copy.** A file gets the time that the server says it changed,
so the same file isn't downloaded again. When the server doesn't say, the file
gets the time of the download and is downloaded every time.

**How a copy is sanitized.** The command starts a spare database container
from the image of the site's `database` container, and loads the data there.
It then exports a sanitized copy with the rules in `sanitizer.yml`. The spare
database and the real data are removed at the end, also when the command
fails or you stop it. The site's own database never changes.

Sanitizing has these requirements:

- Docker, and the site's containers. Start them with `ahoy up`. On hosting,
  an origin works only with `--raw`.
- Database settings in `settings.php` that read the host from
  `DATABASE_HOST`, as the template's do. The command stops when they don't.

If the computer turns off meanwhile, look for a container whose name begins
with `vortex-spare-`, and for a hidden directory in `VORTEX_DB_DIR`. When the
origin is an image, look for that image too, and for a network with the same
beginning. Remove them all, because they can hold real data.

**An image as the origin.** The command starts the image itself as the spare
database, and saves the sanitized copy as a dump. Then it removes the image,
unless the image was already on your machine. The image has to meet these
requirements:

- It starts a MySQL or MariaDB server.
- It holds the data in its own layers. Data in a volume isn't part of an
  image, and the command stops when the database has no tables.
- It sets its database, user, and password in `MARIADB_DATABASE`,
  `MARIADB_USER`, and `MARIADB_PASSWORD`, or in the same variables with
  `MYSQL_`. The values can't have quotes, backslashes, or line breaks.

The image runs its own code on your machine, so pull only from a registry that
you trust. Its container is on a temporary network that only the `cli`
container joins, so it can't reach your site's database or the internet.

With `--raw`, you get the image itself, and it always counts as real data.
It's tagged here as `VORTEX_DB_IMAGE`, without its `vortex.copy` label. The
project needs a [registry depot](#use-a-database-image) as well.

### Pull files

`vortex pull files` brings the public and private files to the site from an
environment, a depot, or an origin. It changes the site at once: it adds and
replaces files. Files that exist only on your site stay.

| Option | Variable | What it does |
|--------|----------|--------------|
| `--from` | `VORTEX_FILES_PULL_FROM` | Names the place, such as `prod`, `depot`, or `origin`. Required. |
| `--sanitized`, `--raw` | `VORTEX_FILES_PULL_SANITIZE` | Pulls sanitized files (`1`) or the real ones (`0`). The default is `1`. |
| `--exclude` | `VORTEX_FILES_PULL_EXCLUDE` | Lists the paths in the files directory to leave out. The default is `css,js,php,styles`. |
| `--new` | `VORTEX_FILES_PULL_NEW` | Makes a new sanitized export in the environment, even when it has one. |
| `--max-age-hours` | `VORTEX_FILES_PULL_MAX_AGE_HOURS` | Stops when the name of the copy says that it's older. Empty by default, for no check. |

`*` in `--exclude` stands for any characters except a slash.

The public files are in `VORTEX_FILES_DIR`, by default
`sites/default/files` in the web root. The private files go to
`DRUPAL_PRIVATE_FILES`, or to `private` in the public ones when it's empty.
The command never reads, sends, or replaces the copies in `VORTEX_DB_DIR`,
whatever `--exclude` says.

The command checks the whole archive before it changes a file. It leaves out
links and files that a web server could run, such as `.htaccess` and `.php`.
It stops at a path outside the files directory.

On Production with existing files, you have to give `--from` and type `prod`
in a terminal.

#### Pull files from a depot

The command takes the newest archive on the FTP server or in the S3 bucket:

```bash
VORTEX_FILES_PULL_FROM=depot
VORTEX_FILES_DEPOT=s3
VORTEX_FILES_DEPOT_S3_BUCKET=my-bucket
VORTEX_FILES_DEPOT_S3_REGION=ap-southeast-2
```

#### Pull files from an environment

The files come over SSH, with the same settings as for
[a database](#pull-from-an-environment). The environment needs a deployed
version of the tooling that has this feature.

With `--raw`, the environment sends the files that it has now. Sanitized
files come from an export that the environment makes with
`vortex export files`. When its version of the tooling doesn't have that
command yet, only an existing export can be pulled.

To bring files to an environment on Acquia, see
[Copy between Acquia environments](#copy-between-acquia-environments).

#### Pull files from an origin

An origin is outside your project, such as the client's current site. It can
be a `.tar`, `.tar.gz`, or `.zip` archive on an FTP server, in an S3 bucket,
or at a URL. It can also be another site on Lagoon or Acquia:

```bash
VORTEX_FILES_ORIGIN=url
VORTEX_FILES_ORIGIN_URL_ADDRESS=https://example.com/files.tar.gz
```

The URL has to begin with `https://`. Only a URL can give a `.zip` archive.
Set its password in `VORTEX_FILES_ORIGIN_URL_UNZIP_PASSWORD`.

Your machine sanitizes the files with `sanitizer` before the site gets them,
unless you add `--raw`.

### Use a database image

A database image is a container image with the database already in it. The
site starts from the image, so there's nothing to import. Images need Docker.

Set the depot and the image in `.env`:

```bash
VORTEX_DB_STORAGE=image
VORTEX_DB_IMAGE=ghcr.io/myorg/mysite-database
VORTEX_DB_PULL_SANITIZE=1
VORTEX_DB_PULL_FROM=depot
VORTEX_DB_DEPOT=registry
VORTEX_DB_DEPOT_REGISTRY_HOST=ghcr.io
VORTEX_DB_DEPOT_REGISTRY_REPOSITORY=myorg/mysite-database
VORTEX_DB_DEPOT_REGISTRY_BASE=ghcr.io/drevops/db-data-mysql-8.4:26.12.1
```

`VORTEX_DB_IMAGE` has to name the image of a registry depot. Leave the tag
out, or use `latest`. In CI, you can add a digest instead. For Docker Hub, set
the host to `docker.io`. The image name can leave that host out.

Then pull the image and start the site from it:

```bash
vendor/bin/vortex login registry --host=ghcr.io --user=my-user
vendor/bin/vortex pull db
vendor/bin/vortex provision
```

`vortex pull db` downloads the image that has the `latest` tag in the depot,
and tags it here as `VORTEX_DB_IMAGE`. The label `vortex.copy` on an image
holds the name of its copy. An image without the label counts as real data,
so it needs `--raw`.

On your machine, `vortex provision` replaces the database container with a
new one from the image. When you pulled a dump after the image, the command
loads the dump instead. Add `--keep-db` to keep the database that's there. In
CI, the container already runs the image, so the command only applies the
code. It also sanitizes the data there, whatever the label says, unless you
add `--raw`.

To run an earlier image, name it with its tag:

```bash
vendor/bin/vortex import db image \
  ghcr.io/myorg/mysite-database:prod.sanitized.20261201-020000
```

When the image isn't here, the command reads its label in the registry and
downloads it. Then it tags the image as `VORTEX_DB_IMAGE`, and replaces the
database container and its volume. Add `--sanitized` to also sanitize an image
with real data.

Hosting can't use database images. When the usual depot is a registry,
`vortex pull db` takes a dump there from the first FTP or S3 depot whose
settings are complete.

#### Make a database image

A nightly job in CI can turn a sanitized dump into an image and send it to a
registry. These settings name an FTP or S3 depot for the dump and a registry
for the image:

```bash
VORTEX_DB_DEPOT=s3
VORTEX_DB_DEPOT2=registry
VORTEX_DB_DEPOT2_REGISTRY_HOST=ghcr.io
VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY=myorg/mysite-database
VORTEX_DB_DEPOT2_REGISTRY_BASE=ghcr.io/drevops/db-data-mysql-8.4:26.12.1
VORTEX_DB_IMAGE=ghcr.io/myorg/mysite-database
VORTEX_DB_PULL_SANITIZE=1
```

Start the containers, and then run 5 commands:

```bash
vendor/bin/vortex import db image "$VORTEX_DB_DEPOT2_REGISTRY_BASE" --yes
vendor/bin/vortex pull db --from=depot --max-age-hours=24
vendor/bin/vortex import db dump --yes
vendor/bin/vortex export db image
vendor/bin/vortex push db --to=depot2 --yes
```

The first command starts the database from the empty `BASE` image. An image
gets only the data that its container keeps outside a volume, and `BASE`
does that. `vortex export db image` stops when the data is in a volume.

The export can't sanitize an image, so the image keeps the kind of data that
the database was loaded with. A database without the name of a sanitized
copy counts as real data and needs `--raw`.

An image also keeps every layer of the image it started from. So a sanitized
export stops when the container started from an image that can have real
data. It also stops when the database server has had real data, even when you
sanitized it there, because the server can leave traces of removed data in
its files. Load a sanitized dump into `BASE`, as above.

The commands remember in the database that its server has had real data, also
after you drop the tables. `vortex provision` counts as real data once it runs
the updates and the deploy hooks, because they can migrate content. The
commands don't notice data that you add another way, for example with Drush or
in the site. After you work with real data, start again from `BASE`.

The variables that Docker Compose gives the database container, such as
passwords, are emptied in the image.

#### Let a login remove old tags

`vortex push db` sends an image with the name of its copy as the tag, and
moves the `latest` tag to it. Then it removes old tags through the
registry's own API, with the user and password of the depot. That login
needs more than the permission to push:

| Registry | What the login needs |
|----------|----------------------|
| GitHub, `ghcr.io` | A classic personal access token with the scopes `write:packages`, `read:packages`, and `delete:packages`. Its owner needs the `Admin` role for the package. |
| GitHub, from GitHub Actions | `GITHUB_TOKEN` with `packages: write`, and the `Admin` role for the repository in the settings of the package. |
| Docker Hub, `docker.io` | A personal access token with `Read, Write, Delete`. An organization access token needs `Image Push` and `Tag Admin`. |

The push fails when the login can't remove tags, but the new image is in the
registry by then. To push without that permission, set
`VORTEX_DB_DEPOT2_KEEP_DAYS` to an empty value and remove old tags yourself.
In other registries, the command can't remove tags, so old ones stay.

GitHub removes an image with all of its tags. The command keeps an old image
that has any other tag, such as `latest`. GitHub also refuses to remove a
public image with more than 5,000 downloads.

#### Log in to a registry

`vortex login registry` logs Docker in on this machine. Set the password in
`.env.local`, because it's a secret.

| Option | Variable | What it does |
|--------|----------|--------------|
| `--host` | `VORTEX_LOGIN_REGISTRY_HOST` | Names the registry. The default is `docker.io`. |
| `--user` | `VORTEX_LOGIN_REGISTRY_USER` | Sets the user name. Required. |
| | `VORTEX_LOGIN_REGISTRY_PASS` | Sets the password or access token. Required. |
| `--docker-config` | `VORTEX_LOGIN_REGISTRY_DOCKER_CONFIG` | Sets the directory that Docker keeps the login in. The default is the one that Docker uses. |

In CI, set `VORTEX_DB_DEPOT_REGISTRY_USER` and
`VORTEX_DB_DEPOT_REGISTRY_PASS` instead. A command then uses them for its own
downloads and uploads, and Docker's logins stay unchanged. `vortex push db`
always needs both.

#### Scripts for images

A [script that replaces a step](#change-a-commands-steps) has to do what the
last column says:

| Step | Variable | Must be true after it |
|------|----------|-----------------------|
| `pull-image` | `VORTEX_STEP_IMAGE`: the image to download, and `VORTEX_STEP_TAG`: the name to give it | The image has that name. An image from an origin has no `vortex.copy` label. |
| `recreate-db` | | The database accepts queries. In `vortex provision`, the site starts. |
| `export-image` | `VORTEX_STEP_IMAGE`: the image to make, and `VORTEX_STEP_COPY`: the name of its copy | The image is here, and its label `vortex.copy` has the name of the copy |
| `upload-to-depot2` | `VORTEX_STEP_IMAGE`: the image to send, `VORTEX_STEP_TAG`: its name in the registry, and `VORTEX_STEP_DEPOT`: the depot | The registry has the image with that name and label, and `latest` is the same image |

### Share images between CI jobs

A CI job can build the images of your Compose services once and send them to a
container registry. Other jobs then start the same images. Set these variables
in CI:

| Variable | Option | What it does |
|----------|--------|--------------|
| `VORTEX_CI_IMAGE_REPOSITORY` | `--ci-image-repository` | Names the repository, starting with the registry's host, such as `ghcr.io/myorg/mysite`. Required. |
| `VORTEX_CI_IMAGE_TAG` | `--ci-image-tag` | Sets the tag of the newest images, such as the branch. `push images` requires it. |
| `VORTEX_CI_IMAGE_REGISTRY_USER` | | Sets the user name. `prune images` requires it. The other commands use Docker's own login without it. |
| `VORTEX_CI_IMAGE_REGISTRY_PASS` | | Sets the password or access token. Set it together with the user name. |
| `VORTEX_CI_IMAGE_DIGESTS_FILE` | `--ci-image-digests-file` | Names a file that `push images` writes the digests to. |
| `VORTEX_CI_IMAGE_DIGESTS` | `--ci-image-digests` | Lists the images to download, by service and digest. `pull images` requires it. |

Use a repository that holds only code images. The commands refuse the
repository of a database image depot. On Docker Hub, create the repository as
private before the first push, because the images hold your code.

Give the login only to jobs that build code you trust, so leave out pull
requests from forks. Whoever can push to the repository can change the layers
that the next build reuses.

In the job that builds, run:

```bash
vendor/bin/vortex push images --yes --ci-image-digests-file=digests.txt
```

The command builds every service that has a `build` in the Compose files, and
sends the images. Layers of the last images with the same tag are reused. The
command prints the digest of each image, and writes all of them to
`digests.txt` as 1 line.

Set `VORTEX_CI_IMAGE_DIGESTS` to that line in each job that needs the images.
Then run:

```bash
vendor/bin/vortex pull images
docker compose up --detach --no-build
```

The image of the `database` service can hold the site's data. When
`VORTEX_DB_IMAGE` is set, `push images` sends that image only if its
`vortex.copy` label says that the data is sanitized. Otherwise, the command
stops before it sends anything.

To remove old images, run this command on a schedule:

```bash
vendor/bin/vortex prune images --yes
```

It works with `ghcr.io` and `docker.io`, and removes images that were sent
more than 24 hours ago. An image with any other tag stays, such as `latest` or
the newest image of a branch. The database image never gets a branch tag, so
it's removed too. After you delete a branch, remove its last images yourself.

On GitHub, the token needs the `read:packages` and `delete:packages`
scopes.

A [script that replaces a step](#change-a-commands-steps) can use these
steps:

| Step | Variable | Must be true after it |
|------|----------|-----------------------|
| `build-images` | | Every service has its image on this machine |
| `push-images` | | The registry has the images, and the script printed their digests |
| `pull-images` | `VORTEX_STEP_REPOSITORY`: the repository, and `VORTEX_STEP_DIGESTS`: the services and digests | Every service has the image with its digest. The command checks it. |
| `remove-old-images` | | The registry has no old images |

### Load a database dump

`vortex import db` drops the tables of the site's database and loads a dump.
It doesn't apply your code to the loaded database. Name the dump in 1 of
these ways:

```bash
# The copy that was pulled last
vendor/bin/vortex import db

# A file in VORTEX_DB_DIR
vendor/bin/vortex import db db.prod.raw.20261225-091500.sql

# A path, which has a slash in it
vendor/bin/vortex import db ./client.sql
```

You can write `dump` before the name, as in
`vortex import db dump ./client.sql`. To run a database image instead, see
[Use a database image](#use-a-database-image).

The command checks the file before it drops anything. It stops when the
file:

- Is missing, unreadable, or empty.
- Isn't plain SQL, such as an error page in HTML. Unpack a compressed dump
  first.
- Has `sanitized` in its copy name but is incomplete. A dump with another
  name has no sign that it's complete, so the command can't check that.

A dump can't run shell commands or read the client's files: the database
client runs with `--binary-mode` and `--local-infile=0`. It also gets
`--sandbox` or `--system-command=OFF` when it has that option. The command
stops before it drops anything when the client has no `--binary-mode`.

The name of the loaded file is kept in the `vortex_copy` table.

The command loads the data as it is. To sanitize it after the load, add
`--sanitized` or set `VORTEX_DB_IMPORT_SANITIZE=1`. The command then also
runs the steps of [`vortex sanitize db`](#sanitize-the-database). For a copy
that's already sanitized, it runs only `set-accounts`. `--raw` overrides the
variable. Production refuses `--sanitized`.

On Production, when there's a database already, name the dump and type
`prod` to approve the import.

A [script that replaces a step](#change-a-commands-steps) gets these
variables:

| Step | Variable | Must be true after it |
|------|----------|-----------------------|
| `load-db` | `VORTEX_STEP_FILE`: the path of the dump | The database has tables |
| `remember-copy` | `VORTEX_STEP_COPY`: the name of the dump | `vortex_copy` has the name |

### Sanitize the database

`vortex sanitize db` removes real data from the site's database, following
the rules in your `sanitizer.yml`. Production refuses it.

```bash
vendor/bin/vortex sanitize db
```

`vortex provision` and `vortex import db --sanitized` run the same 2 steps:

| Step | What it does | Must be true after it |
|------|--------------|-----------------------|
| `sanitize-db` | Replaces the database with a sanitized dump of itself | The database has tables, and `vortex_copy` has the name of the sanitized copy |
| `set-accounts` | Clears the name and email address of user 0, and sets the email address of user 1 to `DRUPAL_ADMIN_EMAIL` | User 0 has no name and no email address, and user 1 has `DRUPAL_ADMIN_EMAIL` when it's set |

`sanitize-db` writes the dump to a private temporary directory in
`VORTEX_DB_DIR`, and removes it at the end. It drops the tables only when
the dump is complete, so a failed export leaves the database unchanged. When
loading the dump fails, the command keeps it in `VORTEX_DB_DIR` and prints
the command that loads it. The tables in `VORTEX_DB_EXPORT_STRUCTURE_TABLES`
come back empty.

To run your own commands around the sanitization, add
`sanitize-db.before.sh` or `sanitize-db.after.sh`. Put it in the
[directory of the command](#change-a-commands-steps) that you run, such as
`scripts/vortex/provision/`. For example, block user 1 in
`sanitize-db.after.sh`:

```bash
#!/usr/bin/env bash
set -eu

./vendor/bin/drush -y sql:query \
  "UPDATE users_field_data SET status = 0 WHERE uid = 1"
```

A script that replaces `sanitize-db` has to sanitize the data itself, then
write the name in `VORTEX_STEP_COPY` to `vortex_copy`. The command checks
the name and doesn't check the data.

### Sanitize files

`vortex sanitize files` replaces the sensitive files of the site it runs in,
following the rules in your `sanitizer.yml`. Every replaced file keeps its
name, so pages still render. Production refuses the command.

```bash
vendor/bin/vortex sanitize files
```

The command covers the public files, the private files, and image styles. It
deletes the files that your rules leave out, such as built CSS. It never
touches the copies in `VORTEX_DB_DIR`.

If the command stops with an error, some files can still be real. Run it
again. Symbolic links stay as they are, and the command prints how many there
are. Sanitize the files behind them yourself.

When the private files are outside the public ones, or a copy is inside
them, the command makes temporary hard links to the files. The filesystem has
to support hard links. `sanitizer` can then warn about files with more than 1
name.

A script that replaces the `sanitize-files` step gets the public files
directory in `VORTEX_STEP_DIR`.

### Export a database

`vortex export db` saves the site's database as a copy, a dump file on the
machine that runs the command. The copy is sanitized by default, and no real
data is written to disk on the way. To save an image instead, see
[Make a database image](#make-a-database-image).

```bash
vendor/bin/vortex export db                          # Sanitized copy
vendor/bin/vortex export db --raw                    # Real data
vendor/bin/vortex export db dump ./before.sql --raw  # Choose the file
vendor/bin/vortex export db image                    # Database image
```

The command names the copy after the environment, the kind of data and the
time in UTC, such as `db.local.sanitized.20261225-020000.sql`. It saves the
copy in `VORTEX_DB_DIR`. At the end, it prints the path of the copy and the
command that restores it. An export that fails leaves no copy. Only the
owner of the file can read a raw copy.

| Option | Variable | What it does |
|--------|----------|--------------|
| `--sanitized`, `--raw` | `VORTEX_DB_EXPORT_SANITIZE` | Exports sanitized (`1`) or real data (`0`). The default is `1`. |
| | `VORTEX_DB_EXPORT_STRUCTURE_TABLES` | Lists the tables to export without their data, separated with commas. The default is `cache*`. |
| | `VORTEX_DB_EXPORT_KEEP_DAYS` | Removes sanitized exports older than this number of days after each export. Empty by default, to keep them all. |
| | `VORTEX_DB_STORAGE` | Sets the form of the copy when you don't type one: `dump` or `image`. The default is `dump`. |

An image belongs to the first registry depot, and its tag is the name of the
copy, such as `prod.sanitized.20261225-020000`. To choose another name, add
it after `image`. `vortex push db` sends only an image whose tag is the name
of its copy. On hosting, the command always exports a dump.

`VORTEX_DB_EXPORT_KEEP_DAYS` always keeps the newest sanitized export. It
never removes a raw export or a copy that you pulled. After an image export,
it removes the old sanitized images of the same repository on this machine.

A script that replaces the `export-db` step has to write the dump to the path
in `VORTEX_STEP_FILE`. That path is temporary. The command checks the dump
and gives it its final name.

### Export files

`vortex export files` saves the public and private files as a copy, a
directory on the machine that runs the command. The files are sanitized by
default, and no real file is written to the copy on the way.

```bash
vendor/bin/vortex export files                 # Sanitized copy
vendor/bin/vortex export files --raw           # Real files
vendor/bin/vortex export files ./before --raw  # Choose the directory
```

The command names the directory after the environment, the kind of data, and
the time in UTC, such as `files.local.sanitized.20261225-020000`. It saves
the directory in `VORTEX_DB_DIR` and prints its path. An export that fails
leaves no copy. Only the owner can open a raw copy.

| Option | Variable | What it does |
|--------|----------|--------------|
| `--sanitized`, `--raw` | `VORTEX_FILES_EXPORT_SANITIZE` | Exports sanitized (`1`) or real files (`0`). The default is `1`. |
| | `VORTEX_FILES_EXPORT_KEEP_DAYS` | Removes sanitized exports older than this number of days after each export. Empty by default, to keep them all. |

The copy leaves out `css`, `js`, `php`, and `styles`, because Drupal makes
those files again.

Name a directory that doesn't exist yet. The command refuses a directory in
the web root or in the files directories, where the web server could serve
it. `VORTEX_DB_DIR` is the exception, because the web server denies it.

`VORTEX_FILES_EXPORT_KEEP_DAYS` always keeps the newest sanitized export. It
never removes a raw export.

A script that replaces the `export-files` step has to write the files to the
directory in `VORTEX_STEP_DIR`. That directory is temporary. The command
gives it its final name.

### Push a database

`vortex push db` sends a copy that's already on this machine to your depots,
the FTP servers, S3 buckets, and registries that `vortex pull db` reads. An
FTP or S3 depot gets a dump, and a registry gets an image. A nightly job on
Production can run both commands, so everyone else gets sanitized data from
the depot:

```bash
vendor/bin/vortex export db
vendor/bin/vortex push db
```

Set the depot as for [a pull](#pull-a-database). Its key has to be allowed to
list, write, and delete. For a registry, see
[Let a login remove old tags](#let-a-login-remove-old-tags).

To send a copy that you choose, name a file in `VORTEX_DB_DIR` or give a path
with a slash in it:

```bash
vendor/bin/vortex push db ./db.prod.sanitized.20261225-020000.sql
```

Without a name, the command sends the newest copy that you exported on this
machine or pulled from an origin. Name a copy that you pulled from an
environment.

A registry gets the newest image that you exported on this machine. The
command never sends an image that you only pulled. To choose an image, give
its full name:

```bash
vendor/bin/vortex push db \
  ghcr.io/myorg/mysite-database:prod.sanitized.20261225-020000
```

When 1 of the depots can't get its copy, the command sends nothing. Name the
other depots with `--to`.

| Option | Variable | What it does |
|--------|----------|--------------|
| `--to` | `VORTEX_DB_PUSH_TO` | Names the depots, such as `depot,depot2`. Repeat the option for each depot. When it isn't set, the command uses every depot whose keys are set. On hosting, it leaves out registries. |
| `--sanitized`, `--raw` | `VORTEX_DB_PUSH_SANITIZE` | Sends a sanitized copy (`1`) or real data (`0`). The default is `1`. |
| | `VORTEX_DB_DEPOT_KEEP_DAYS` | Sets the days that the depot keeps copies. The default is `3`. Empty keeps them all. The second depot has `VORTEX_DB_DEPOT2_KEEP_DAYS`. |

The command stops when the name of the copy doesn't match the kind of data
you asked for. A file with any other name, such as `client.sql`, counts as
real data, so it needs `--raw`. `vortex pull db` picks only copies with the
names that Vortex gives, so download any other file yourself.

After the uploads, the command removes the copies whose names are older than
`VORTEX_DB_DEPOT_KEEP_DAYS`. It always keeps the newest sanitized copy, the
newest raw copy, the copy it sent, and every file with another kind of name.

On FTP, a file has a name that ends with `.uploading` until its upload is
complete. Remove such a file if a lost connection leaves it there. An upload
to S3 can have up to 5 GB.

A script that replaces the `upload-to-depot` step gets the path of the copy
in `VORTEX_STEP_FILE` and the name of the depot in `VORTEX_STEP_DEPOT`. After
it, the depot has to list a file with the same name. The step for `depot2` is
`upload-to-depot2`.

### Push files

`vortex push files` sends the public and private files to your depots as 1
archive, which `vortex pull files` reads. It sanitizes the files while it
sends them. The archive is never saved on the machine, so the command works
with less free disk space than the files take.

```bash
vendor/bin/vortex push files
```

Set the depot as for [a pull](#pull-files-from-a-depot). Its key has to be
allowed to list, write, and delete.

To send a directory that `vortex export files` made, name it. The command
sends everything in it as it is:

```bash
vendor/bin/vortex push files files.prod.sanitized.20261225-020000
```

| Option | Variable | What it does |
|--------|----------|--------------|
| `--to` | `VORTEX_FILES_PUSH_TO` | Names the depots, such as `depot,depot2`. Repeat the option for each depot. When it isn't set, the command uses every depot whose keys are set. |
| `--sanitized`, `--raw` | `VORTEX_FILES_PUSH_SANITIZE` | Sends sanitized files (`1`) or the real ones (`0`). The default is `1`. |
| | `VORTEX_FILES_DEPOT_KEEP_DAYS` | Sets the days that the depot keeps archives. The default is `3`. Empty keeps them all. The second depot has `VORTEX_FILES_DEPOT2_KEEP_DAYS`. |

The archive leaves out `css`, `js`, `php`, and `styles`, because Drupal makes
those files again. A directory with a name that Vortex didn't give counts as
real data, so it needs `--raw`.

After the uploads, the command removes the archives whose names are older
than `VORTEX_FILES_DEPOT_KEEP_DAYS`. It always keeps the newest sanitized
archive, the newest raw archive, and the archive it sent.

A failed push leaves no archive with a usable name. On FTP, remove a file
that ends with `.uploading` if a lost connection leaves it there. On S3, the
key also has to be allowed to abort an upload in parts, and an archive can
have up to 160 GB. When the machine stops during an upload, S3 keeps the
parts it has. Add a lifecycle rule to the bucket that removes incomplete
multipart uploads.

A script that replaces the `upload-to-depot` step gets the name of the
archive in `VORTEX_STEP_COPY`, the directory with the files in
`VORTEX_STEP_DIR`, and the name of the depot in `VORTEX_STEP_DEPOT`. After
it, the depot has to list a file with the same name. With `--sanitized`, the
script has to sanitize the site's files itself.

### Provision a site

`vortex provision` loads the database and applies your code to it. It keeps
the database of a site that's already there, unless you ask to replace it.

```bash
# Load the copy that was pulled last, or keep the site's database
vendor/bin/vortex provision

# Pull the newest copy from the depot first, then load it
vendor/bin/vortex provision --from=depot

# Keep the database and only apply the code
vendor/bin/vortex provision --keep-db
```

| Option | Variable | What it does |
|--------|----------|--------------|
| `--from` | `VORTEX_PROVISION_FROM` | Pulls a copy as [`vortex pull db`](#pull-a-database) does, and replaces the database with it. On Production, it works only when there's no site yet. Between Acquia environments, [Acquia makes the copy](#copy-between-acquia-environments). |
| `--keep-db` | `VORTEX_PROVISION_OVERRIDE_DB` | Keeps the site's database (`0`) or replaces it (`1`). The default is `0`. |
| `--sanitized`, `--raw` | `VORTEX_PROVISION_SANITIZE` | Sanitizes a raw copy after loading it (`1`) or keeps real data (`0`). The default is `1`. Production is never sanitized. |
| `--new` | `VORTEX_DB_PULL_NEW` | With `--from` and an environment, makes a new copy there first. |
| `--max-age-hours` | `VORTEX_DB_PULL_MAX_AGE_HOURS` | With `--from`, stops when the newest copy is older. |

These variables change what the command does:

| Variable | Default | Description |
|----------|---------|-------------|
| `VORTEX_PROVISION_TYPE` | `database` | Set to `profile` to install the site from `DRUPAL_PROFILE` |
| `VORTEX_PROVISION_FALLBACK_TO_PROFILE` | `0` | Installs from the profile when there's no copy, and stops there |
| `VORTEX_PROVISION_COPIED_FROM` | Empty | Environment that Acquia has just copied the database from. Keeps that database, and treats it as newly loaded. Set it only in the `post-db-copy` hook. |
| `VORTEX_PROVISION_POST_OPERATIONS_SKIP` | `0` | Stops after the database is loaded, and sanitized when the copy is raw |
| `VORTEX_PROVISION_LOG` | `0` | Writes the output to `provision.log` in `VORTEX_NOTIFY_LOG_DIR` |

`vortex help provision` lists every variable.

The steps run in this order. A step that your settings don't need is left
out. A [script that replaces a step](#change-a-commands-steps) has to do what
the last column says:

| Step | Must be true after it |
|------|-----------------------|
| `remove-note` | The note about Acquia's copy doesn't exist |
| `remember-copy` | `vortex_copy` has the name of Acquia's copy |
| `recreate-db` | The site starts with the database in the image |
| `load-db` | The database has tables, and `vortex_copy` has the name of the copy |
| `install-profile` | The site starts |
| `enable-maintenance` | Maintenance mode is on |
| `set-site-uuid` | The site has the UUID of the exported configuration |
| `update-db` | No database update is left. With `VORTEX_PROVISION_VERIFY_CONFIG_UNCHANGED_AFTER_UPDATE=1`, the updates also didn't change configuration. |
| `clear-cache-after-update` | The site starts |
| `import-config` | The site has every configuration item of the code |
| `clear-cache-after-config` | The site starts |
| `enable-modules` | The modules are enabled |
| `run-deploy-hooks` | No deploy hook is left |
| `sanitize-db` | See [Sanitize the database](#sanitize-the-database) |
| `set-accounts` | See [Sanitize the database](#sanitize-the-database) |
| `disable-maintenance` | Maintenance mode is off |
| `check-config` | No configuration item differs from the exported one |
| `check-status` | Drupal's status report has no errors |

With `--from`, the steps of `vortex pull db` run first.

When a run stops before `sanitize-db`, the next run sanitizes the database,
even when it keeps it.

Scripts get these variables:

| Step | Variable |
|------|----------|
| `load-db` | `VORTEX_STEP_FILE`: the path of the copy, and `VORTEX_STEP_COPY`: its name |
| `set-site-uuid` | `VORTEX_STEP_UUID`: the UUID |
| `enable-modules` | `VORTEX_STEP_MODULES`: the modules, separated by spaces |
| `sanitize-db` | `VORTEX_STEP_COPY`: the name of the sanitized copy |

To pass more options to the tool of a step, set
`VORTEX_PROVISION_<step>_OPTIONS`. The following example shows the
differences during the configuration import:

```bash
VORTEX_PROVISION_IMPORT_CONFIG_OPTIONS=--diff
```

The steps `sanitize-db`, `set-accounts`, `check-config`, and `check-status`
take no options.

### Set up and upgrade a project

`vortex setup` asks how the project should work and changes its files in
place. `vortex upgrade` downloads a newer version of the template and
reapplies the project's answers. Both show the answers and ask before they
write.

Both commands download the Vortex customizer and compare its SHA-256 with
the checksum published in the latest GitHub release. A customizer without a
matching checksum doesn't run, unless you pass
`--allow-unverified-customizer`.

To run them without a terminal, give the answers up front:

```bash
vendor/bin/vortex setup --schema                   # Print every question
vendor/bin/vortex setup --dry-run                  # Print the answers in use
vendor/bin/vortex setup --prompts=answers.json     # Write other answers
vendor/bin/vortex upgrade --prompts=answers.json   # Upgrade with them
```

`vortex setup` also starts a local Git repository when the directory has
none. In a new project whose packages are installed, it runs
`composer update`, so that the packages match the answers.

`vortex setup --fresh` also pulls the database and starts the site. It needs
an `ahoy fresh` command in the project.

### Settings that `.env` can't contain

Every developer, CI, and every hosting environment shares `.env`. A command
stops and names the variable when `.env` contains any of the following:

| Variable | Refused value |
|----------|---------------|
| `VORTEX_YES` | Any |
| `VORTEX_PROVISION_FROM` | Any |
| `VORTEX_PROVISION_SANITIZE` | Any value except `1` |
| `VORTEX_DB_EXPORT_SANITIZE`, and the same for `DB2`, `FILES`, and `FILES2` | Any value except `1` |
| `VORTEX_FILES_PUSH_SANITIZE`, and the same for `FILES2` | Any value except `1` |

Set them in the shell, `.env.local`, CI, or hosting instead.

### Change a command's steps

A command runs a list of named steps. Your project can add a script before
or after a step, or replace the step with a script. The command finds each
script by its name, so there's no list to keep.

Put the scripts of a command in `scripts/vortex/<command>/`. For a command
of several words, join the words with hyphens: the scripts of
`vortex show steps` go in `scripts/vortex/show-steps/`. To use another
directory than `scripts/vortex`, set `VORTEX_SCRIPTS_DIR`. An empty value
turns the scripts off.

The following examples change the `import-config` step of
`vortex provision`:

| Script in `scripts/vortex/provision/` | Runs |
|---------------------------------------|------|
| `before.sh` | Before the whole command |
| `import-config.before.sh` | Before the step |
| `import-config.sh` | Instead of the step |
| `import-config.after.sh` | After the step |
| `after.sh` | After the whole command, when every step passed |

Each script is a `.sh` file, which runs with Bash, or a `.php` file. A
command stops when it finds the same script as both.

Stop early when the disk is almost full, in `before.sh`:

```bash
#!/usr/bin/env bash
set -eu

free=$(df -Pk . | awk 'NR == 2 { print $4 }')

if [ "$free" -lt 1048576 ]; then
  echo "Less than 1 GB is free."
  exit 1
fi
```

Keep a copy of the active configuration, in `import-config.before.sh`:

```bash
#!/usr/bin/env bash
set -eu

./vendor/bin/drush -y config:export --destination=../.data/config-before
```

Import the configuration twice, because the first import can turn on more of
it, in `import-config.sh`:

```bash
#!/usr/bin/env bash
set -eu

./vendor/bin/drush -y config:import
./vendor/bin/drush -y config:import
```

Rebuild a search index, in `import-config.after.php`:

```php
<?php

passthru('./vendor/bin/drush -y search-api:index', $exit_code);
exit($exit_code);
```

Print a message at the end, in `after.sh`:

```bash
#!/usr/bin/env bash

echo "The site is ready."
```

A script runs from the project's root directory and can't ask questions. It
gets every variable, with the values that the command uses, including the
ones from the command line. A script that exits with an error stops the
command. In `vortex notify`, a script that fails for 1 channel doesn't stop
the other channels, and the command fails at the end. `--yes` approves only
the command that you give it to, so a `vortex` command in a script needs its
own approval.

#### What a replaced step has to do

A step can have a contract: the variables that its scripts get, and what
must be true after the step. The command checks the second part after your
script too. When it isn't true, the command stops and names the script:

```text
The script scripts/vortex/provision/import-config.sh replaced the step
"import-config" and broke its contract. Expected after the step: the site
has every configuration item of the code.
```

Scripts run only after the command has checked its settings and got its
approval, so a script can't get around them.

#### See what the project changed

`vortex show steps <command>` prints the steps and their contracts, and
runs none of them. It marks the changed steps with `[changed]`:

```text
$ vendor/bin/vortex show steps provision
provision [changed]
  before it scripts/vortex/provision/before.sh
...
import-config: Import the configuration [changed]
  changes the database
  must be true after it: the site has every configuration item of the code
  replaced by scripts/vortex/provision/import-config.sh
...
Scripts that match no step
  scripts/vortex/provision/import-confg.sh
```

The command has to be able to run here. When its settings have a problem,
`vortex show steps` prints the problem instead.

The last part lists the scripts that don't run, such as one with a typing
error in its name. The steps depend on the command's settings, so a script
for a step that's turned off is listed there too.

## Host requirements

The application is PHP and uses PHP internals wherever possible:

- HTTP requests go through the PHP `curl` extension.
- The `zlib` stream wrapper decompresses gzip archives.
- File discovery, comparison, and removal are native PHP.

The remaining external commands are the tools whose job can't run
in-process:

- `docker` (with the `compose` plugin) - all container operations.
- `git` - `vortex reset --hard`, `vortex check worktree`, and artifact
  deployment.
- `ssh-keygen`, `ssh-agent`, `ssh-add` - SSH key loading for deployments
  and database downloads.
- The `zip` PHP extension - only when `vortex pull db` or `vortex pull files`
  pulls from a `.zip` URL.
- `pygmy`, `ahoy`, `lsof`, `ssh` - local development stack checks in
  `vortex check local` (`lsof` is used only for the port check on macOS).
- Hosting provider CLIs (`lagoon`, `acli`) - downloaded automatically when
  not already installed on the host.

Commands that work with the site, such as `vortex provision` and
`vortex export db`, also rely on the project's `vendor/bin/drush` and the
database client in the container image.

## Read-only mirror

> [!IMPORTANT]
> This repository is a **read-only mirror** of the
> [`.vortex/tooling/`](https://github.com/drevops/vortex/tree/main/.vortex/tooling)
> directory in the [`drevops/vortex`](https://github.com/drevops/vortex)
> monorepo. **Do not open issues or pull requests here.** All development
> happens in the parent repository.

| You want to                          | Go to                                                                       |
|--------------------------------------|-----------------------------------------------------------------------------|
| Report a bug                         | [drevops/vortex/issues](https://github.com/drevops/vortex/issues)           |
| Propose a change                     | [drevops/vortex/pulls](https://github.com/drevops/vortex/pulls)             |
| Browse the source of truth           | [drevops/vortex/.vortex/tooling](https://github.com/drevops/vortex/tree/main/.vortex/tooling) |
| Read the documentation               | [www.vortextemplate.com](https://www.vortextemplate.com)                    |

Each commit in this repository corresponds to a commit in the parent
repository. The commit message body records the source commit SHA.

## Extending provisioning

Logic that must run on every deploy, such as enabling modules, running
migrations, or seeding content, is a `DeployStep` plugin. The
[`deploy_steps`](https://www.drupal.org/project/deploy_steps) module
discovers these plugins. `vortex provision` runs `drush deploy:hook`
after the core provisioning steps: database import or profile install,
database updates, configuration import, and cache rebuild. The plugins run
around `deploy:hook`, grouped by phase and ordered by weight.

Add a plugin in any enabled module's `src/Plugin/DeployStep/` namespace.
See the
[provisioning documentation](https://www.vortextemplate.com/docs/drupal/provision)
and the
[deployment documentation](https://www.vortextemplate.com/docs/deployment)
for the full reference.

## Customization

To change what a `vortex` command does, [add a script for its
step](#change-a-commands-steps).

Patch the application only when neither that nor
[extending provisioning](#extending-provisioning) is enough, such as to fix
a defect before a release has the fix.

Composer installs the application into `vendor/`, and the next
`composer update` overwrites any edit made there. Don't fork it or edit it
in place. Apply a patch with
[`cweagans/composer-patches`](https://github.com/cweagans/composer-patches)
instead, declared in your project's `composer.json`. Composer re-applies
the patch whenever it installs or updates the package, so your
customization survives dependency updates and stays in version control
with the rest of your project.

## Testing

The application is tested at 2 levels:

- **Unit tests** - [PHPUnit](https://phpunit.de/) tests provide full unit
  coverage of the commands, with external commands mocked. They live in
  [`tests/`](https://github.com/drevops/vortex/tree/main/.vortex/tooling/tests)
  in the source repository.
- **Integration tests** - the
  [functional tests](https://github.com/drevops/vortex/tree/main/.vortex/tests)
  of the parent project, [Vortex](https://github.com/drevops/vortex),
  provision a real project and run the commands to check that they work
  together.

## License

[GPL-3.0-or-later](https://www.gnu.org/licenses/gpl-3.0.html)
