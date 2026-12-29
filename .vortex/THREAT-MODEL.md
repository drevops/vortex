# Threat model: Vortex
<!-- threat-model-format: 1 -->

Draft. Statements marked `(assumed)` are not stated in the repository.

## System

Vortex is a Drupal project template. This repository ships 3 things: the
template (every file outside `.vortex/`), the customizer that installs it
(`.vortex/customizer/`, a PHAR), and the `drevops/vortex-tooling` Composer package
(`.vortex/tooling/`). Developers run the customizer on their own computers. The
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
  response to the tooling or the customizer. Controls: the response. Trusted for: the
  content of the data, not for running code on the host (assumed).
- P4 Consumer developer: has write access to a project created from the
  template. Controls: the repository, `.env`, `.env.local` and command
  arguments. Trusted for: running code on their own computer and in CI.
- P5 Operator: sets CI and hosting variables. Trusted for: all settings,
  including approvals and credentials.
- P6 Vortex maintainer: merges to this repository and approves releases.
  Trusted for: publishing.
- P7 Package publisher: releases a Composer package that the tooling requires.
  Controls: the code of the release. Trusted for: running code on the host at
  the locked version (assumed).

## Assets

- A1 Production data: personal data in databases and files of consumer sites.
- A2 Credentials: hosting, registry, storage, notification and package tokens,
  and SSH keys, held in variables and files.
- A3 Production sites: their databases, files and deployments.
- A4 Release integrity: the customizer, the template and the tooling package that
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
  S1, S2, S3, S4. Why: the scripts build shell commands (assumed).
- W7 A template default that exposes a non-production site or private files.
  Where: S6. Why: consumers inherit the default (assumed).

## Not wanted

None stated by the owners.

## Validation

- V1 A finding names the principal, the input it controls, and the code path
  from that input to the operation that does harm (assumed).
- V2 Check the tooling with `ahoy test-tooling` and the customizer with
  `composer --working-dir .vortex/customizer test`.

## Surfaces

### S1 `vortex` application

- paths: `.vortex/tooling/src/vortex`, `.vortex/tooling/src/*.php`, `.vortex/tooling/src/Command/**`, `.vortex/tooling/src/Decision/**`, `.vortex/tooling/src/HostingCli/**`, `.vortex/tooling/src/Notify/**`, `.vortex/tooling/src/Registry/**`, `.vortex/tooling/src/Storage/**`, `.vortex/tooling/src/Remote/**`, `.vortex/tooling/src/Files/**`
- reached by: P3, P4, P5
- input: command line options, the shell environment, `.env.local` and `.env`.
  The `VORTEX_<dataset>_ORIGIN` and `VORTEX_<dataset>_DEPOT` variables, with or
  without a number, choose where data is pulled from and pushed to.
  Tools that are not installed, such as `sanitizer`, `lagoon`, `acli` and
  `git-artifact`, are downloaded from their GitHub releases. GitHub's API
  supplies the checksum of an `acli` or `git-artifact` version that the code
  does not list. The responses of
  `lagoon` come from the Lagoon SSH host and GraphQL endpoint, and the ones of
  `acli` from the Acquia Cloud API. They name the environments, their types and
  their branches, and P4 chooses the names of branches.
  `vortex list environments` runs the project's
  `<WEBROOT>/sites/default/includes/settings.environment.php` on the machine
  that runs the command. P4 writes that file, and `WEBROOT` chooses its
  directory. `VORTEX_HOSTING` and `VORTEX_HOSTING_ACQUIA_APP_NAME`, which the
  committed `.env` can set, choose the hosting and the Acquia application.
  `Places::findSharedLocations()` finds a depot at the location of another
  place, and `vortex push db` and `vortex push files` call it. The names of copies
  say what is in them. `vortex notify` reads deployment logs and the responses
  of the notification services. `vortex pull db` reads the names and the files
  in a depot on an FTP server or in an S3 bucket. It also pulls a database
  image from a registry, and P3 controls the image, its digest and its
  `vortex.copy` label. `vortex import db image` runs an image that its caller
  names, from any registry. From an environment, `vortex pull db` reads
  what `vortex serve copy` prints there over SSH, or downloads the dump or the
  backup at the URL that the hosting's CLI gives. Such a URL holds its own
  login. `vortex serve copy` takes the name of a copy from the command line of
  the connection, and whoever can send one has a shell there already. Its
  actions `find` and `send` do not check I1, and `export` does. P3 controls the
  names and the dump that an environment sends, and so does P2 when a pull
  request is deployed. The unpacked size of a dump has no limit.
  From an origin, `vortex pull db` downloads a file on FTP, in S3 or at a URL,
  the backup or dump of another project's site, or an image. P3 controls the
  data, the names in a zip file and the time of the file. A URL can use plain
  HTTP when P4 or P5 sets such an address, and then P3 is also anyone on the
  network. The approval details then say that the connection isn't encrypted.
  A sanitized pull loads the data into a spare database container, on the
  site's network and with the site's database login. When the origin is an
  image, that container runs the image itself. P3 then controls its code, the
  server that Drush and `sanitizer` connect to, and the database name, user and
  password that they connect with.
  `vortex pull files` reads an archive from a depot, an origin or an
  environment. P3 controls its paths and its contents, and the unpacked size
  has no limit. Most of its files go to a directory that a web server serves.
  An origin at a URL can hold a login in the URL.
  `vortex serve files` prints the real files of an environment. Whoever can run
  it has a shell there already, and it does not check I1.
  `vortex push files`, `vortex export files` and `vortex sanitize files` read
  the public and private files of the site, whose names and contents P1 and P2
  can control by uploading. They run `sanitizer` on this machine, and
  `vortex push files` sends its output to a depot while it arrives.
  `vortex push db` sends a file that its caller names, or the newest copy in
  `VORTEX_DB_DIR`. P3 controls the names that a depot lists, and the push
  chooses the copies to remove by them. `vortex export db image` commits the
  database container, with every layer of the image under it. The
  `vortex.copy` label of that image is a claim that nothing verifies.
  `vortex push db` sends an image whose tag is the name of a copy, and a
  person can create such a tag with `docker pull`. The APIs of GitHub and
  Docker Hub list and remove the tags. `vortex check setup` connects to
  every depot on FTP or S3 that the environment uses and has keys for,
  uploads a constant file under a random name and removes it, without an
  approval. `vortex setup` runs it in a step that declares no change.
  `vortex check sanitizer` runs `sanitizer` in the `cli` container against the
  database of the site, and is refused at an environment. The
  variables of the hosting and `GITHUB_JOB` or `CIRCLE_JOB` choose what it
  expects. Its result does not stop another command. `ConfigurationCheck`
  finds settings that weaken the data flow, and each command checks the ones
  about its own work. A warning never stops a command, and
  `VORTEX_CHECK_IGNORE`, which the committed `.env` can set, hides it.
  `Repository::isPublic()` trusts the file in `GITHUB_EVENT_PATH`, and
  otherwise requests the page of the repository on github.com without a
  login. A repository on another host counts as private.
  `vortex export db` reads the
  site's database, and writes to any path that its caller names. Only the
  owner can read a raw database, exported or pulled. A sanitized one gets the
  permissions of the process's umask. On the host, `sanitizer` is copied into
  the `cli` container and runs there with the variables the container receives.
  `vortex import db`, `vortex sanitize db` and `vortex provision` send a
  database dump to the database client. `vortex provision` also loads the
  project's exported configuration. `sanitizer` follows the rules in the
  project's `sanitizer.yml`, which P4 writes.
  `VORTEX_PROVISION_<step>_OPTIONS` adds options to the tool of a step.
  P4 and P5 set it, and the committed `.env` can hold it.
  `vortex deploy` takes the branch from the command line, `VORTEX_DEPLOY_BRANCH`
  or Git, and P2 chooses the name of a pull request's branch. It reads the
  responses of Lagoon's webhook handler, which can hold the project's private
  key, and prints only their error. `VORTEX_DEPLOY_ALLOW_LABEL` decides which
  pull requests are deployed, in `DeployCommand::findSkipReason()`.
  `GIT_SSH_COMMAND`, `GIT_SSH` and `core.sshCommand` choose the SSH command.
  `vortex @environment` connects over SSH to an address that the hosting's CLI
  gives, and reads the report that the environment prints. In the environment,
  `vortex run request` reads a request from the standard input. It trusts the
  approval in it, because whoever can send one has a shell there already.
  Between 2 environments on Acquia, the report also names the environment to
  copy from, and the local login of `acli` can read environments that the
  target cannot. The target writes a note that says whether the copy has to be
  sanitized, and its hooks do the sanitizing. A copy is real data until then.
  `vortex remove copy-note` and `vortex take copy-note` remove the note
  without an approval. `VORTEX_PROVISION_COPIED_FROM` makes `vortex provision`
  treat the database as a new copy, and only the hook sets it. The Acquia
  Cloud hooks in `hooks/` run the application with the site, environment,
  database and source names that Acquia passes. Whoever starts a copy in
  Acquia's own screens starts them too, and such a copy has no note.
  `drush` and `exec` run any command line that P5 writes, and take no approval
  without `@environment`.
  `check local` reads the output of local tools and `LOCALDEV_URL` from the CLI
  container.
  `pull`, `import`, `export` and `push` also take `db2`, the database that a
  migration reads. `pull`, `export` and `push` also take `files2`, its files.
  These commands use the `VORTEX_DB2_*` and `VORTEX_FILES2_*` settings, the
  `migrate` connection and the `migration` profile of `sanitizer.yml`. They
  accept only an origin or a depot, never an environment.
  The project's scripts, `scripts/vortex/<command>/*.sh` and `*.php`, run
  before, after or instead of a step. P4 writes them. `VORTEX_SCRIPTS_DIR`
  chooses their directory, and `StartupCheck::findRefused()` does not restrict
  it, so whoever sets it chooses the code that runs.
  A script can replace any step, a protective one included. Only a step with a
  `Contract` is checked afterwards, in `VortexCommand::runStep()`, so a
  protective step needs a contract that verifies its result.
  `checkLevel()` sees only the changes that a step declares, so a script of a
  command with the approval level `none` runs without an approval. The output
  of a script is printed as it is, without the redaction of I2.
  `vortex setup` and `vortex upgrade` download the customizer, a PHAR, and run
  it on the host. P3 controls the responses. `VORTEX_CUSTOMIZER_PATH`,
  `VORTEX_CUSTOMIZER_URL` and `VORTEX_CUSTOMIZER_CHECKSUMS_URL` are accepted
  from the committed `.env`, so whoever writes it chooses the customizer that
  runs. In a terminal, without `--prompts` and without project scripts, the
  customizer asks for the approval instead of `Approval::request()`.
  `vortex reset` deletes dependencies under the current directory, and with
  `--hard` also uncommitted and ignored files. It needs an approval, and
  `ahoy reset` passes `--yes` after its own question. `WEBROOT` chooses the web
  root it empties, and an empty name is refused.
  `vortex login`, and `vortex show info` with `VORTEX_SHOW_LOGIN=1`, unblock
  user 1 without an approval in every environment.
  `vortex push images` builds the project's Compose services and sends them to
  `VORTEX_CI_IMAGE_REPOSITORY`. P4 writes the Compose files and the Dockerfiles,
  and P2 chooses the name of a pull request's branch in `VORTEX_CI_IMAGE_TAG`.
  P3, and whoever can push to the repository, control the layers that the next
  build with the same tag reuses. The hash in a branch tag separates branches
  with different names, but not a fork's branch with the same name, so a job
  for a fork must not get the login. `vortex pull images` downloads what
  `VORTEX_CI_IMAGE_DIGESTS` names. `vortex prune images` sends the login to
  the API of GitHub or Docker Hub, and chooses the images to remove by the tags
  that the registry lists.
  `vortex purge cache` passes the domains that the Acquia Cloud API (P3) lists
  to `acli` as arguments. `AcquiaCli::listDomains()` refuses a name that is not
  a hostname. `vortex remove environment` reads the GitHub event in
  `GITHUB_EVENT_PATH` and sends it to Lagoon's webhook, signed with the
  webhook token. P4 chooses the name of the deleted branch, and P2 the content
  of a pull request's event. `VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_ENDPOINT`
  chooses the host that gets the event and its signature, but not the token.
  The command prints only the status and the error of the response.
  `vortex print ssh-known-hosts` reads the SSH host keys of remote hosts and
  prints them for CI to trust. `vortex convert audit` reads a report that holds
  the responses of the Composer and npm registries. `vortex test lighthouse`
  reads a sitemap and the Lighthouse reports.
  The audit and test workflows run `vortex` commands, so a pull request's
  `scripts/vortex/<command>/` scripts run there too. Those workflows already
  run code from the checked-out branch.
  `VortexCommand::WITHOUT_STARTUP` lists the commands, `setup` included, that
  continue after I1 finds a refused value. An approval in `.env` is still
  ignored there.
- invariants:
  - I1 A command stops when the committed `.env` holds an approval, a production
    source or a value that turns sanitization off. The exceptions are
    `VORTEX_DB_PUSH_SANITIZE`, see I31, `VORTEX_DB_PULL_SANITIZE` and
    `VORTEX_FILES_PULL_SANITIZE`. With the last 2, a pull brings real data to
    the machine that runs it. Pulled files stay real until somebody runs
    `vortex sanitize files`. `VORTEX_FILES_PUSH_SANITIZE` is not an exception,
    because `vortex push files` reads the site's files itself.
    Enforced: `.vortex/tooling/src/StartupCheck.php`
    `StartupCheck::findRefused()`.
  - I55 In CI, `vortex pull db` and `vortex provision --from` do not pull a raw
    dump when the GitHub repository is public, or when GitHub does not say. A
    raw image can be pulled, because the cache of CI never holds it.
    Enforced:
    `.vortex/tooling/src/ConfigurationCheck.php`
    `ConfigurationCheck::findPublicCache()`.
  - I56 `vortex provision` stops on Lagoon's Production when `VORTEX_DB_IMAGE`
    has a value. Enforced: `.vortex/tooling/src/ConfigurationCheck.php`
    `ConfigurationCheck::findProductionImage()`.
  - I2 Secret values and URL credentials are replaced before printing. Enforced:
    `.vortex/tooling/src/Redactor.php` `Redactor`, and
    `.vortex/tooling/src/Setting.php` `Setting::isSecret()`. A setting that
    declares `secret` is hidden by that value, not by its name.
  - I3 Child processes start from an argument list, without a shell. Enforced:
    `.vortex/tooling/src/Command/VortexCommand.php` `VortexCommand::runProcess()`,
    which `drush()` and `runScript()` use, `VortexCommand::streamProcess()`, and
    `.vortex/tooling/src/Container.php` `Container::wrap()` and
    `Container::getCopyCommand()`, which reach the `cli` container from the host.
    The exception is `.vortex/tooling/src/Command/DumpLoaderTrait.php`, whose 2
    constant shell scripts run the client command line that Drush prints. They
    take options from constant lists, and no file name. The options in
    `VORTEX_PROVISION_LOAD_DB_OPTIONS` pass through `escapeshellarg()`.
    `check local` starts its processes in
    `.vortex/tooling/src/Command/CheckLocalCommand.php`
    `CheckLocalCommand::createProcess()`, and passes only constant scripts to
    `bash -c` in the CLI container.
  - I23 A downloaded tool is saved under its final name only after its SHA-256
    checksum matches the one that its release publishes, or the one in
    `AcquiaCli::CHECKSUMS`. A published checksum does not detect a release whose
    file and checksum were both replaced. A copy that is installed or was
    downloaded earlier runs without another check. Enforced:
    `.vortex/tooling/src/ToolDownloader.php` `ToolDownloader::download()`.
  - I26 A database dump cannot run shell commands or read the client's files:
    the client loads it with `--binary-mode` and `--local-infile=0`, and a
    client without `--binary-mode` is refused before the tables are dropped.
    These options and the connection of the site come after the options of the
    project, so they win. Enforced:
    `.vortex/tooling/src/Command/DumpLoaderTrait.php`
    `DumpLoaderTrait::load()` and `DumpLoaderTrait::findClientOptions()`.
  - I29 `vortex provision` sanitizes a raw copy that it loads outside
    Production, unless `VORTEX_PROVISION_SANITIZE` is `0`, which I1 refuses in
    the committed `.env`. The contract of `sanitize-db` checks the
    name in `vortex_copy`, not the data, so a script that replaces the step is
    trusted to sanitize. The data is real until
    that step runs. A run that stops earlier leaves a record in the database,
    and the next run sanitizes a database that it keeps. A run that stops
    before the database accepts queries cannot leave a record. A database
    container that `ahoy up` started from an image has none either, and
    `--keep-db` keeps it as it is. An image counts as sanitized only when its
    `vortex.copy` label says so, and that label is a claim, not proof. In CI
    and on hosting, where the container already runs, its database always
    counts as real data. The scripts that commit a container to an image clear
    the label, which the container has from its base image. An image from an
    origin loses its label before it gets the name in `VORTEX_DB_IMAGE`, so
    later commands count it as raw. Enforced:
    `.vortex/tooling/src/DockerImages.php` `DockerImages::tagWithoutCopy()`,
    `.vortex/tooling/src/Command/ProvisionCommand.php`
    `ProvisionCommand::handle()`,
    `.vortex/tooling/src/Command/DatabaseSanitizerTrait.php`
    `DatabaseSanitizerTrait::runStep()`, and
    `.vortex/tooling/src/LoadedCopy.php` `LoadedCopy::setPending()`.
  - I33 Sanitizing in place is refused on Production, and drops the tables only
    after the sanitized dump is complete. The dump is in a directory with a
    random name that its owner alone can read, and is removed with the object.
    A dump that fails to load is kept in `VORTEX_DB_DIR`.
    `vortex import db` loads real data unless `--sanitized` is given or
    `VORTEX_DB_IMPORT_SANITIZE` is `1`. Enforced:
    `.vortex/tooling/src/Decision/Decider.php` `Decider::decide()`, and
    `.vortex/tooling/src/Command/DatabaseSanitizerTrait.php`
    `DatabaseSanitizerTrait::sanitizeDatabase()`.
  - I30 The provision log is created with access for its owner only, in a real
    directory of the current user, and replaces a planted symlink. Enforced:
    `.vortex/tooling/src/LogFile.php` `LogFile`.
  - I17 A file with any other name than a copy's counts as raw, and a file gets a
    copy's name only when it is complete. The `sanitized` mark is a claim in the
    name, not proof. Enforced: `.vortex/tooling/src/Copy.php` `Copy::parse()`,
    and `.vortex/tooling/src/CopyWriter.php` `CopyWriter`.
  - I18 Replacing Production's existing database or files needs a person to type
    the environment's name, and is refused with `--yes` or without a terminal.
    The exception is `provision` with `VORTEX_PROVISION_OVERRIDE_DB=1`.
    Enforced: `.vortex/tooling/src/Decision/Decider.php` `Decider::decide()`,
    and `.vortex/tooling/src/Decision/Approval.php`
    `Approval::requestStrict()`.
  - I19 A hosting environment is Production when `AH_SITE_ENVIRONMENT`,
    `LAGOON_ENVIRONMENT_TYPE` or `VORTEX_ENVIRONMENT_PROD` says so. Enforced:
    `.vortex/tooling/src/Decision/Location.php` `Location::detect()`.
  - I20 A command whose steps change something needs an approval level, unless
    `VortexCommand::CHANGES_WITHOUT_APPROVAL` lists it. Enforced:
    `.vortex/tooling/src/Command/VortexCommand.php`
    `VortexCommand::checkLevel()`.
  - I21 A request with credentials reaches only the configured host, because
    redirects are not followed. Enforced: `.vortex/tooling/src/HttpClient.php`
    `HttpClient::request()`, `HttpClient::download()` and
    `HttpClient::upload()`.
    `HttpClient::downloadPublic()` and `HttpClient::downloadSigned()` follow up
    to 5 redirects and send no custom headers. `HttpClient::downloadFile()`
    does the same, and so does `HttpClient::head()` when it gets no headers.
  - I22 The project's scripts run only after the decision and the approval, and
    never get the approval of `--yes`. `VORTEX_YES` from the shell,
    `.env.local`, CI or hosting still reaches them. Enforced:
    `.vortex/tooling/src/Command/VortexCommand.php` `VortexCommand::execute()`
    and `VortexCommand::runScript()`.
  - I24 An FTP login is sent only over an encrypted connection, unless the `TLS`
    setting of the place is `0`. Enforced:
    `.vortex/tooling/src/FtpClient.php` `FtpClient::getOptions()`, and
    `.vortex/tooling/src/Storage/FtpStorage.php`
    `FtpStorage::findProblems()`.
  - I25 A downloaded customizer runs only when its SHA-256 matches the published
    checksum, unless `--allow-unverified-customizer` or
    `VORTEX_CUSTOMIZER_ALLOW_UNVERIFIED` turns the check off. The variable has
    no effect in the committed `.env`. Enforced:
    `.vortex/tooling/src/Command/CustomizerCommand.php`
    `CustomizerCommand::download()` and `CustomizerCommand::startup()`.
  - I42 The login of `lagoon` and `acli` is written only to a directory with a
    random name that its owner alone can read, and is removed with the object.
    A killed process leaves it behind. The person's own configuration is not
    used, and variables that would replace the Acquia key or its host are
    unset. `lagoon` trusts the key of an SSH host that is not in
    `~/.ssh/known_hosts` and saves it there, creating the file if needed.
    Nothing pins the key. Enforced: `.vortex/tooling/src/TemporaryDirectory.php`
    `TemporaryDirectory`, `.vortex/tooling/src/HostingCli/LagoonCli.php`
    `LagoonCli::getGlobalArguments()`, and
    `.vortex/tooling/src/HostingCli/AcquiaCli.php`
    `AcquiaCli::getEnvironment()`.
  - I45 The login of a registry depot is written only to a directory with a
    random name that its owner alone can read, and exists for 1 Docker command.
    A killed process leaves it behind. The password of `vortex login registry`
    reaches Docker through its standard input, and Docker keeps it in the
    person's own configuration. Enforced: `.vortex/tooling/src/DockerLogin.php`
    `DockerLogin`, `.vortex/tooling/src/Command/PullDbRegistryCommand.php`
    `PullDbRegistryCommand::createLogin()`,
    `.vortex/tooling/src/Command/PushDbCommand.php`
    `PushDbCommand::createLogin()`,
    `.vortex/tooling/src/Command/ImportDbCommand.php`
    `ImportDbCommand::createLogin()`, and
    `.vortex/tooling/src/Command/LoginRegistryCommand.php`
    `LoginRegistryCommand::login()`.
  - I46 `vortex pull db`, `vortex import db image` and `vortex provision` accept
    `VORTEX_DB_IMAGE` only when it names the image of a registry depot. The
    label is read in the registry before a download, and the download is by the
    digest that was read. The database container is built with Docker's default
    builder, which uses the image on this machine and does not read its tag in
    the registry again. The name of an image cannot begin with `-`,
    so it cannot become an option of Docker. A depot's login is used only for
    the depot's own image. Enforced:
    `.vortex/tooling/src/Command/DatabaseImageTrait.php`
    `DatabaseImageTrait::recreateDatabase()`,
    `.vortex/tooling/src/DatabaseImage.php` `DatabaseImage::get()` and
    `DatabaseImage::findDepot()`, and `.vortex/tooling/src/ImageReference.php`
    `ImageReference::parse()`.
  - I47 `vortex push images` sends the image of the `database` service only when
    its `vortex.copy` label says that the data is sanitized, or when
    `VORTEX_DB_IMAGE` is empty and the image has no label. That image never
    gets a branch tag, so it is removed later. `vortex pull images` downloads by
    digest only. `vortex prune images` removes an image only when all its tags
    are run tags older than 24 hours. All 3 refuse the repository of a registry
    depot. The registry's login is sent only to the registry's own host and its
    API, and exists for 1 Docker command, as in I45. For a build, it also holds
    the logins in the person's own Docker configuration. Enforced:
    `.vortex/tooling/src/Command/PushImagesCommand.php`
    `PushImagesCommand::checkData()`, `.vortex/tooling/src/CodeImages.php`
    `CodeImages::isRemovable()` and `CodeImages::parseDigests()`, and
    `.vortex/tooling/src/Command/CodeImagesTrait.php`
    `CodeImagesTrait::findRepositoryProblems()`.
  - I60 `vortex export db image` marks an image as sanitized only when the
    database remembers a sanitized copy and has a record that its server
    only had such copies, and the container started from the depot's `BASE`
    image or from an image with a sanitized label. The record is made when a
    sanitized dump is loaded into an empty database. Before a step loads
    other data, runs the project's updates or deploy hooks, or drops tables
    with other data, a stored procedure records that data, and it outlives
    the drop. Data that is added another way, for example with `vortex
    drush` or in the site, is not noticed. The export refuses a container
    that keeps its data in a volume. It checks the data and the container
    again right before and right after the commit, and removes the image if
    they changed. The variables and labels that Compose gave the container
    are emptied, and the image is made from a second container, because
    Docker can also keep the container's own configuration. Enforced:
    `.vortex/tooling/src/DatabaseContainer.php`
    `DatabaseContainer::findProblem()` and `DatabaseContainer::findChanges()`,
    `.vortex/tooling/src/DockerImages.php` `DockerImages::commit()`,
    `.vortex/tooling/src/LoadedCopy.php` `LoadedCopy::isClean()` and
    `LoadedCopy::hasOtherData()`,
    `.vortex/tooling/src/Command/DatabaseSanitizerTrait.php`
    `DatabaseSanitizerTrait::recordOtherData()` and
    `DatabaseSanitizerTrait::isLoadClean()`, and
    `.vortex/tooling/src/Command/ExportDbCommand.php`
    `ExportDbCommand::findLoadedCopy()`, `ExportDbCommand::checkLoadedCopy()` and
    `ExportDbCommand::checkContainer()`.
  - I61 `vortex push db` sends an image only when its tag and its label name the
    same copy, and its repository is the one of a registry depot. It removes
    only tags with a copy's name, and never `latest`, the newest of each kind of
    data or the one it sent. GitHub removes an image with all its tags, so an
    image with any tag to keep stays. The login of a depot goes only to GitHub's
    or Docker Hub's API, chosen by the depot's host. Enforced:
    `.vortex/tooling/src/Command/PushDbCommand.php`
    `PushDbCommand::checkImage()` and `PushDbCommand::removeOldTags()`, and
    `.vortex/tooling/src/Registry/Registry.php` `Registry::create()`.
  - I27 The type of an environment comes from a separate process that gets no
    variable of the caller, credentials included, except the project's
    `VORTEX_ENVIRONMENT_*`. The lookup stops when Lagoon gives no type or the
    detection fails, so Production is not taken for a preview. Enforced:
    `.vortex/tooling/src/EnvironmentTypeDetector.php`
    `EnvironmentTypeDetector::detect()`, and
    `.vortex/tooling/src/HostingCli/LagoonCli.php`
    `LagoonCli::listEnvironments()`.
  - I43 `vortex remove environment` never asks Lagoon to remove the branch in
    `ENVIRONMENT_PRODUCTION_BRANCH` or an environment that
    `VORTEX_ENVIRONMENT_PROD` names, with any skip list. The name that is
    checked comes from the event that is sent. Only a deleted branch or a closed
    pull request is forwarded. Enforced:
    `.vortex/tooling/src/Decision/Decider.php` `Decider::decideRemove()`, and
    `.vortex/tooling/src/Command/RemoveEnvironmentCommand.php`
    `RemoveEnvironmentCommand::readEvent()` and
    `RemoveEnvironmentCommand::isProduction()`, which compares names as Lagoon
    does: in lower case, with a hyphen for every other character.
  - I28 `vortex export db` sanitizes unless `--raw` is given, or
    `VORTEX_DB_EXPORT_SANITIZE` is `0` or empty outside the committed `.env`. A
    sanitized export writes no raw data to disk, unless a project's script
    replaces the step. A failed export, a script's included, leaves no copy,
    and raw data never gets a `sanitized` name. Enforced:
    `.vortex/tooling/src/Command/ExportDbCommand.php`
    `ExportDbCommand::save()` and `ExportDbCommand::checkTarget()`, and
    `.vortex/tooling/src/CopyWriter.php` `CopyWriter::saveExport()`.
  - I57 `vortex export files` sanitizes unless `--raw` is given, or
    `VORTEX_FILES_EXPORT_SANITIZE` is `0` or empty outside the committed `.env`.
    It writes no real file to a sanitized export. A failed export leaves no
    copy, and real files never get a `sanitized` name. A copy never goes into
    the web root or the files directories, except into `VORTEX_DB_DIR`, and only
    its owner can open a raw one. Enforced:
    `.vortex/tooling/src/Command/ExportFilesCommand.php`
    `ExportFilesCommand::checkTarget()` and `ExportFilesCommand::save()`.
  - I58 `vortex push files` sends real files only with `--raw`, or when
    `VORTEX_FILES_PUSH_SANITIZE` is `0` or empty outside the committed `.env`.
    When `sanitizer` fails or its archive is not complete, the depot gets no
    file with the name of a copy. Enforced:
    `.vortex/tooling/src/StartupCheck.php` `StartupCheck::findRefused()`,
    `.vortex/tooling/src/Command/PushFilesCommand.php`
    `PushFilesCommand::findMark()` and `PushFilesCommand::writeArchive()`,
    `.vortex/tooling/src/Files/FilesSanitizer.php`
    `FilesSanitizer::writeArchive()`, `.vortex/tooling/src/S3Client.php`
    `S3Client::uploadParts()`, and `.vortex/tooling/src/FtpClient.php`
    `FtpClient::store()`.
  - I59 `vortex sanitize files` is refused on Production, and it never changes
    the copies in `VORTEX_DB_DIR` and in `private/copies`. The hard links that it
    can need are in a directory that only its owner can open. A killed process
    leaves them behind. The files behind a symbolic link stay real, and the
    command prints the number of links. It also sanitizes an unused `private`
    directory in the public files. Enforced:
    `.vortex/tooling/src/Decision/Decider.php`
    `Decider`, `.vortex/tooling/src/Files/FilesSanitizer.php`
    `FilesSanitizer::sanitizeInPlace()`, and
    `.vortex/tooling/src/Files/LinkedFiles.php` `LinkedFiles`.
  - I49 A sanitized pull from an origin leaves the site's database as it is.
    The dump is loaded into a separate container without a published port, and
    only after the host name that Drush reads from the database is the name of
    that container. The client has the options of I26. The container, its
    volumes and the raw file are removed when the pull ends, fails or gets
    SIGINT, SIGTERM or SIGHUP. A killed process leaves them behind. The
    container is on the network of the site, with the site's own database
    login. Without Docker, a sanitized pull is refused.
    An image from an origin runs as that container, by its digest, without a
    variable, a mount or the login of the site. It is on an internal network
    of its own that only the `cli` container joins, so it reaches no other
    container of the site and no outside address. The network has no address
    of the host with Docker 28 or later. The container has 5 capabilities, a
    limit on processes and no way to more privileges, but no limit on memory
    or disk. Its login is refused when it is not complete, or has a quote, a
    backslash or a control character, which could add an option to the
    client's configuration file. Drush's queries turn off `LOCAL INFILE`. For
    `sanitizer`, it is off by the default of PHP. What the server prints is
    cleaned as in I36. The image is removed at the end, unless it was already
    here, and a failed removal is printed. Enforced:
    `.vortex/tooling/src/Command/SpareDatabaseTrait.php`
    `SpareDatabaseTrait::sanitizeDump()`,
    `SpareDatabaseTrait::sanitizeImage()` and
    `SpareDatabaseTrait::waitForSpareDatabase()`,
    `.vortex/tooling/src/Command/PullDbOriginDumpCommand.php`
    `PullDbOriginDumpCommand::download()`,
    `.vortex/tooling/src/Command/PullDbOriginImageCommand.php`
    `PullDbOriginImageCommand::download()`,
    `PullDbOriginImageCommand::findImageLogin()` and
    `PullDbOriginImageCommand::printOutput()`, and
    `.vortex/tooling/src/SignalGuard.php` `SignalGuard::run()`.
  - I50 Data from an origin is saved to files that only their owner can read,
    and a name in a zip file is never used as a path. The address of a URL is
    not printed, and a redirect never goes from HTTPS to HTTP. Enforced:
    `.vortex/tooling/src/DumpUnpacker.php` `DumpUnpacker::unzip()`,
    `.vortex/tooling/src/Command/PullDbOriginFileCommand.php`
    `PullDbOriginFileCommand::downloadRaw()`, and
    `.vortex/tooling/src/HttpClient.php` `HttpClient::getRedirectOptions()`.
  - I31 `vortex push db` sends a file whose name does not say `sanitized` only
    with `--raw`, or when `VORTEX_DB_PUSH_SANITIZE` is `0` or empty, which the
    committed `.env` can set. Enforced:
    `.vortex/tooling/src/Decision/Decider.php` `Decider::decidePush()`, and
    `.vortex/tooling/src/Command/PushDbCommand.php`
    `PushDbCommand::findMark()`.
  - I32 A push removes only files with a copy's name for the same dataset, and
    never the newest sanitized or the newest raw one. A name with control
    characters cannot add an FTP command. Enforced:
    `.vortex/tooling/src/Copy.php` `Copy::findOld()`,
    `.vortex/tooling/src/Storage/Storage.php` `Storage::listCopies()`, and
    `.vortex/tooling/src/FtpClient.php` `FtpClient::buildPath()`.
  - I43 `vortex check setup` tries to remove its test file right after the
    upload, also when the upload reports a failure, and touches no other file in
    a depot. It names a file that it cannot remove after a successful upload.
    When the upload and the removal both fail, it reports only the upload. It
    prints the names of the variables with credentials, not their values.
    Enforced: `.vortex/tooling/src/Command/CheckSetupCommand.php`
    `CheckSetupCommand::testWriting()`, and
    `.vortex/tooling/src/Credentials.php` `Credentials`.
  - I40 The name of a deployed branch does not begin with `-` and has no
    whitespace or control characters, so it cannot become an option of a CLI.
    Enforced: `.vortex/tooling/src/Command/DeployCommand.php`
    `DeployCommand::startup()`.
  - I41 In CI, an artifact is pushed over SSH only to a host whose key is pinned
    in `VORTEX_SSH_KNOWN_HOSTS`, unless
    `VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING` turns the check off. A pinned
    key that the SSH command of Git would override is refused. Enforced:
    `.vortex/tooling/src/GitSsh.php` `GitSsh::findProblems()`.
  - I33 A command that was sent to an environment runs there only when the
    command line, the copy, the environment and the approval level that the
    environment works out are the ones that were approved. `--yes` is not sent,
    and `VORTEX_YES` in the environment does not count. A file that keeps its
    name but changes its content is not noticed. Enforced:
    `.vortex/tooling/src/Command/VortexCommand.php`
    `VortexCommand::runApproved()`, and `.vortex/tooling/src/Remote/Approved.php`
    `Approved::findDifferences()`.
  - I34 A command stops before the approval when the environment reports another
    name or type than the hosting's CLI. A sanitized `vortex pull db` does the
    same, and so does every `vortex pull files` from an environment. Enforced:
    `.vortex/tooling/src/Command/SshTrait.php` `SshTrait::checkIdentity()`.
  - I35 An SSH connection of `vortex @environment`, `vortex pull db` and
    `vortex pull files` needs a
    known host key and a post-quantum key exchange, unless
    `VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING` or
    `VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE` is set. It never reuses a shared
    connection, which would skip both checks. The person's SSH configuration
    cannot add host keys to the pinned ones. On Lagoon, the key has to be in
    `~/.ssh/known_hosts` before the `lagoon` CLI runs, because the CLI saves an
    unknown one (I42). A key that an earlier run of the CLI saved counts too.
    The request goes to the standard input, so no argument of the command is in
    a shell command line. A pull puts only constants and the name of a copy
    there, which `Copy::parse()` limits to safe characters. `vortex pull files`
    also puts quoted settings of the caller there. Enforced: `.vortex/tooling/src/SshClient.php`
    `SshClient::createOptions()`, `SshClient::checkHostIsKnown()` and
    `SshClient::getCommandLine()`, and
    `.vortex/tooling/src/Command/SshTrait.php`
    `SshTrait::getEnvironmentCommandLine()`.
  - I36 Control characters in the report of an environment, and in the error
    output of the connection that gets it, are removed before they are printed.
    The output of the approved command is printed as it is, but a pull has no
    approval and cleans everything. Enforced:
    `.vortex/tooling/src/Remote/Report.php` `Report::clean()`, and
    `.vortex/tooling/src/Command/SshTrait.php` `SshTrait::connectQuietly()`.
  - I37 `vortex @environment` prints the arguments of `drush` and `exec` only
    when the input and both outputs are a terminal, because they can hold
    secrets. Enforced: `.vortex/tooling/src/Command/RemoteCommand.php`
    `RemoteCommand::isHidingArguments()`, and
    `.vortex/tooling/src/Remote/Approved.php` `Approved::findDifferences()`.
  - I47 `vortex serve copy` exports and sends only a file in `VORTEX_DB_DIR`
    whose name says that it is a sanitized export of this environment's
    database or files. The pull accepts no other name either, and no time in the future,
    so a preview cannot pass for Production or an origin. Real data leaves
    Production only with `--raw`, `VORTEX_DB_PULL_SANITIZE=0` or
    `VORTEX_FILES_PULL_SANITIZE=0`. A script that
    replaces the export there is trusted to sanitize. Enforced:
    `.vortex/tooling/src/Command/ServeCopyCommand.php`
    `ServeCopyCommand::execute()` and `ServeCopyCommand::send()`, and
    `.vortex/tooling/src/Command/ServedCopyTrait.php`
    `ServedCopyTrait::findSanitizedCopy()`.
  - I48 Real data that is pulled from a hosting is downloaded only over HTTPS,
    redirects included, to files that only their owner can read. The packed
    file is removed. The URL is not printed, and an error of the hosting's CLI
    has no query of a URL. Enforced:
    `.vortex/tooling/src/HttpClient.php` `HttpClient::downloadSigned()`, and
    `.vortex/tooling/src/Command/PullDbEnvironmentCommand.php`
    `PullDbEnvironmentCommand::download()` and
    `PullDbEnvironmentCommand::downloadDump()`, and
    `.vortex/tooling/src/HostingCli/HostingCli.php` `HostingCli::redact()`.
  - I51 `vortex pull files` writes only inside the site's public and private
    files directories. A path that is absolute or has `..`, and a directory
    that is a link on the site, stop the command. Links in an archive are left
    out. The whole archive is checked before the first file changes, and no
    file is removed. Enforced: `.vortex/tooling/src/Files/FileSource.php`
    `FileSource::cleanPath()`, `.vortex/tooling/src/Files/FilesWriter.php`
    `FilesWriter::check()` and `FilesWriter::findDir()`, and
    `.vortex/tooling/src/Command/PullFilesPlaceCommand.php`
    `PullFilesPlaceCommand::pull()`.
  - I52 The copies in `VORTEX_DB_DIR` and in `private/copies` are never sent or
    replaced as files of the site, whatever is excluded. `vortex serve files`
    checks this in the environment, and the pull checks it again. An origin on
    a hosting leaves out only `private/copies`, because its own setting is not
    known. Enforced: `.vortex/tooling/src/Files/FilesLayout.php`
    `FilesLayout::isExcluded()` and `FilesLayout::isProtected()`.
  - I53 The files of an origin are sanitized before the site gets them, unless
    `--raw` or `VORTEX_FILES_PULL_SANITIZE=0` is set. Until then they are in a
    directory that only its owner can read, which is removed at the end. A URL
    has to use HTTPS and is not printed. Enforced:
    `.vortex/tooling/src/Command/PullFilesOriginCommand.php`
    `PullFilesOriginCommand::sanitizeFiles()` and
    `PullFilesOriginCommand::usePlace()`.
  - I54 `vortex pull files` never writes `.htaccess`, `.user.ini`,
    `web.config` or a file with a PHP extension, at any depth and whatever is
    excluded. Control characters in a path of an archive are removed from
    errors. Enforced: `.vortex/tooling/src/Files/FilesWriter.php`
    `FilesWriter::findTarget()` and `FilesWriter::walk()`.
  - I55 A copy between Acquia environments is requested only after the
    environment that gets it has written the note, and a failed request or
    copy removes the note. The source that the environment reports has to be
    the word that the person typed in `--from`. Without `--raw`, the copy is
    refused unless a hook there contains `VORTEX_PROVISION_COPIED_FROM` for a
    database, or `take copy-note files` for files. A raw
    copy is refused while a valid note in the environment says `sanitized`, and
    a failed request removes only a note with its own mark. Enforced:
    `.vortex/tooling/src/Command/RemoteCommand.php`
    `RemoteCommand::listCopySteps()` and `RemoteCommand::findSource()`, and
    `.vortex/tooling/src/Command/AcquiaCopyTrait.php`
    `AcquiaCopyTrait::checkHook()`.
  - I62 The shipped hooks sanitize the site's database and all files that
    Acquia copies to an environment. The exceptions are Production, a valid
    note that says `raw`, and `VORTEX_PROVISION_ACQUIA_SKIP=1`. For the
    database, `VORTEX_PROVISION_SKIP=1` is one too. A note that is missing,
    has expired or names another environment means sanitize, whatever
    `VORTEX_PROVISION_SANITIZE` says. The note is in the `nobackup/copies`
    directory of the environment, outside the site's files, and is removed
    before its copy is used. The hooks ignore the name of the database, so a
    copy of a second database is not sanitized. A hook for files that fails
    leaves real files. `StartupCheck` refuses `VORTEX_PROVISION_COPIED_FROM`
    in the committed `.env`. Enforced:
    `.vortex/tooling/src/StartupCheck.php` `StartupCheck::findRefused()`,
    `.vortex/tooling/src/CopyNote.php` `CopyNote::read()`,
    `.vortex/tooling/src/Command/ProvisionCommand.php`
    `ProvisionCommand::findAcquiaCopy()` and
    `ProvisionCommand::listCopiedSteps()`,
    `.vortex/tooling/src/Command/TakeCopyNoteCommand.php`,
    `hooks/library/provision-copied-db.sh` and
    `hooks/library/sanitize-copied-files.sh`.
  - I63 `vortex import db2` stops when the site has no `migrate` connection, or
    when that connection is the database of the site itself. Enforced:
    `.vortex/tooling/src/Command/MigrationConnectionTrait.php`
    `MigrationConnectionTrait::checkMigrationConnection()`.
- sinks: commands in other environments over SSH, a copy of a database or files
  between Acquia environments, a Git push of the built
  code, which can also delete old remote branches, a deployment webhook, signed events that start a deployment on
  Lagoon, a code switch on an Acquia environment, a shell command line in
  `GIT_SSH_COMMAND`, the downloaded customizer, which runs with every
  variable, Docker and other local tools, an HTTP request to the local site, Drush
  commands, the project's scripts, which run with Bash or PHP and get every
  variable, credentials included, HTTP requests with credentials, FTP
  transfers, database copies written to disk, database images pushed to a
  registry, email, terminal and CI log
  output, which includes the typed command line when Docker is missing,
  deleted project files, a SARIF report that CI uploads. `vortex show info`
  prints the database password, an exception to I2. `vortex login` prints a
  one-time login link. `vortex open dbui` gives the database credentials to the
  client in its process arguments. The
  `cli` container receives every variable of `.env` and `.env.local`, and the
  shell's `VORTEX_*`, `DRUPAL_*`, `ENVIRONMENT_*` and `LOCALDEV_URL`, except
  `DATABASE*_*`, `HOME`, `PATH` and `TMPDIR`. Only the names are in the
  process arguments.

### S2 Tooling scripts

- paths: `sanitizer.yml`, `.vortex/tooling/src/vortex-*`, `.vortex/tooling/src/helpers.php`, `.vortex/tooling/src/Drush/**`, `.vortex/tooling/vendored/**`, `drush/**`, `scripts/**`
- reached by: P3, P4, P5, P7
- input: variables, database dumps, archives, API responses, downloaded binaries,
  the tooling and its libraries that `scripts/vortex-tooling.sh` installs into
  `vendor/`. `ScriptVariables::derive()` gives the scripts their variables from
  the `VORTEX_DB_*`, `VORTEX_FILES_*` and `VORTEX_HOSTING_*` settings. The
  scripts do not run the check of I1. `.lagoon.yml` runs `.env` as shell code
  in each deployment, and compares the branch with `VORTEX_ENVIRONMENT_PROD`
  as 1 literal name, not as a list or a pattern. Its tasks run the `vortex`
  application with `--yes`. A new environment pulls the data of the place in
  `VORTEX_DB_PULL_FROM` and `VORTEX_FILES_PULL_FROM`, with the project key
  that Lagoon puts in the container. The pulled dumps go to `/tmp/data` in the
  `cli` container, which the web containers do not mount. The backup of
  Production is real data, and stays in `private/copies`, on the volume that
  the web containers share, until someone deletes it. The nightly cron job of
  Production exports sanitized copies and pushes them with `--yes`, so
  Production holds a login that can write to the depots and delete there.
  With a migration, each deployment on Lagoon and Acquia loads the migration
  database. Production pulls real data from the origin. Another environment
  that pulls from an origin has real data until `import db2 --sanitized` ends.
  The migration files are in `private/files2` on Lagoon, under the web root,
  and in `nobackup/files2` on Acquia. On Production they are real.
- invariants:
  - I4 Values placed in a shell command pass through `escapeshellarg()`.
    Enforced: at each call in `.vortex/tooling/src/`.
  - I5 The Lagoon CLI and `git-artifact` binaries run only after their SHA-256
    checksum matches. Enforced: `.vortex/tooling/src/helpers.php`
    `lagoon_cli_verify_checksum()`, and
    `.vortex/tooling/src/vortex-deploy-artifact`.
  - I6 Provisioning sanitizes the database unless
    `VORTEX_PROVISION_SANITIZE_DB_SKIP` is `1` or the script sets it for a
    database it keeps. `VORTEX_PROVISION_SANITIZE=0` sets it too, but not from
    the committed `.env`. Enforced: `.vortex/tooling/src/vortex-provision`
    `sanitize_db()`, and `.vortex/tooling/src/ScriptVariables.php`
    `ScriptVariables::derive()`.
  - I70 `vortex-push-db` does not push an indexed database, such as the one of
    a migration, unless its `VORTEX_DB<index>_PULL_SANITIZE` is `0`. The
    scripts cannot sanitize it. Enforced: `.vortex/tooling/src/vortex-push-db`.
  - I38 The derived settings of a provider all come from 1 place, and an FTP
    server gets TLS unless its own setting is `0`. A push still uses the
    credentials of the fetch when its depot has none. Enforced:
    `.vortex/tooling/src/ScriptVariables.php` `ScriptVariables::derive()`.
  - I7 The Drush guard checks commands that target a production alias. Enforced:
    `.vortex/tooling/src/Drush/ProductionGuardListener.php`
    `ProductionGuardListener::__invoke()`.
- sinks: shell commands, database imports, file writes, deployments, uploads,
  notifications

### S3 Customizer

- paths: `.vortex/customizer/src/**`
- reached by: P3, P4
- input: the template repository or archive, prompt answers, the existing project.
  The answer about the data flow decides the `VORTEX_*_PULL_SANITIZE` settings.
  A raw pull writes `0` to them, and an update finds that answer again. With a
  push, the migration database gets a depot too, by default in the bucket of
  the primary database.
- invariants:
  - I8 The customizer records whether the template it downloaded was verified, local or
    bypassed. Enforced: `.vortex/customizer/src/Downloader/RepositoryDownloader.php`
    and `.vortex/customizer/src/Downloader/TemplateVerification.php`.
- sinks: archive extraction, file writes and removals, child processes

### S4 Consumer CI pipelines

- paths: `.github/workflows/*.yml`, `.circleci/**`
- reached by: P2, P4, P5
- input: pull request content and metadata, repository secrets.
  In `build-test-deploy.combined.yml`, only the `refresh-database` job saves
  the database cache, and the `test` jobs restore it. A `test` job gets the
  credentials of the place that the database is pulled from, or that the
  migration database comes from, in the environment of only the steps that
  check the setup and pull or fetch a database. Its SSH keys are files on the
  runner until the job ends. `vortex` passes every `VORTEX_*` variable of a
  step to the `cli` container. The `deploy` job gets no credentials that read
  data.
  `.circleci/config.yml` has the same jobs and cache rules. CircleCI passes
  every project environment variable to every job, so its `deploy` jobs can
  read the credentials of the data too. The SSH key that pulls the database is
  added only in the `test` and `refresh-database` jobs, and the deployment key
  only in the `deploy` and `deploy-tags` jobs.
  In both pipelines, the cache holds the whole `.data` directory. The copy of
  the migration database in it is sanitized, unless `VORTEX_DB2_PULL_SANITIZE`
  is `0`. The refresh pulls the migration files after the save, so the cache
  never has them. The refresh jobs also hold the credentials of the origin and
  the depot in the `VORTEX_FILES2_*` settings.
  In `build-test-deploy.split.yml`, the `build` job sends every image to the
  registry, the one with the database included, and the other jobs download
  them by digest. The `build` and `cleanup` jobs have a token that can write
  packages, and the `lint` and `test` jobs have one that can read them. The
  token goes only to `ghcr.io`. The `latest` tag of the database image moves
  only in a refresh run on the default branch. Whoever can push a branch to the
  repository (P4) can change the workflow and use the token to write any package
  that the repository can write. In the Vortex repository, a fork's pull request
  skips every job. A project that chooses the database image gets this pipeline
  without that check, so there a fork's pull request runs the jobs without
  secrets.
  `.circleci/config.split.yml` is the same pipeline on CircleCI. Its digests go
  to the next jobs through the workspace. Every job, `lint` and `test` included,
  can read the registry login, which can write and delete images. Only a refresh
  run on the default branch pushes the database image. The Vortex repository
  runs its jobs from `.circleci/vortex-test-common.yml`, where a job of a fork's
  pull request stops at its first step. A fork can change that step, so it only
  avoids failed jobs. The CircleCI project setting that doesn't pass secrets to
  builds from forks keeps the login from them.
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
  - I15 Nginx answers requests for private backups, copies and migration files
    with a 404. Enforced:
    `.docker/config/nginx/private-backups.conf`.
  - I16 Custom trusted hosts are matched as literal names. Enforced:
    `web/sites/default/includes/modules/settings.trusted_hosts.php`.
- sinks: the public site, outgoing email, private files

## Global invariants

- G1 `.vortex/` is not part of an installed project. Enforced:
  `.vortex/customizer/src/Prompts/Handlers/Internal.php`.
