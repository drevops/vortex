## How the tooling's commands are written

The structure we settled on for `drevops/vortex-tooling` in 2.0. We tried it with a prototype of `vortex provision`, `vortex pull db` and `vortex check setup`. Drush, SSH, Docker, Lagoon and S3 were stand-ins, so nothing has run against a real site or service yet.

### 1 command is 1 file

A consumer should be able to open 1 file and see what a command does, as with the scripts today. The steps stay in that file, in order.

```php
#[AsCommand('provision', 'Load the database, then apply the code to it')]
class ProvisionCommand extends VortexCommand {

  #[Setting('VORTEX_PROVISION_OVERRIDE_DB', 'Replace the database of an existing site', flags: ['keep-db' => '0'])]
  protected bool $overrideDb = FALSE;

  #[Setting('VORTEX_PROVISION_USE_MAINTENANCE_MODE', 'Use maintenance mode while the code is applied')]
  protected bool $useMaintenance = TRUE;

  protected function handle(): void {
    // Find out what is there, then list the steps.

    if ($this->useMaintenance) {
      $this->step('enable-maintenance', 'Turn maintenance mode on', fn() => $this->drush('maint:set', '1'), changes: 'the site');
    }

    $this->step('update-db', 'Run the database updates', fn(array $options) => $this->drush('updatedb', '--no-cache-clear', ...$options), changes: 'the database');
  }

}
```

- **Settings are attributes at the top.** Each one gives the variable, the default, the description and the option. `--help` is made from them.
- **`handle()` reads from top to bottom.** It only looks at what's there and lists the steps.
- **A step's name is also its override.** `scripts/vortex/provision/update-db.sh` replaces the step, and `.before.sh` and `.after.sh` run around it.
- **Shared code is in `VortexCommand`**: finding values, the preview, approval, running steps, Drush.

### Pulling has a command for each place

`vortex pull db` only chooses the place. Each place is a command in its own file, with its own settings and steps:

| Command | Gets |
|---|---|
| `vortex pull db environment` | A sanitized copy, over SSH |
| `vortex pull db lagoon` | The real data, from Lagoon's own dump |
| `vortex pull db s3` | The newest copy in a depot |
| `vortex pull db origin file` | The file of an origin on FTP, in S3 or at a URL |
| `vortex pull db origin hosting` | The backup or dump of another project's site |
| `vortex pull db registry` | The database image |

Acquia and FTP would work the same way. What the places share, such as naming and saving a copy, is in 1 base class.

These commands are internal: people never type them. They name the place with `--from`, and its settings say which provider holds it:

- An environment of the project: `--from=prod`, `--from=stage`, `--from=pr-123`.
- A depot, the project's own storage: `--from=depot`, `--from=depot2`.
- An origin, a place outside the project: `--from=origin`. Mostly for `db2` and `files2`.

### Every command runs in the same order

The 5 stages of the specification, all in `VortexCommand`:

1. **Startup**: fill the settings, report all the missing ones at once, and refuse dangerous ones in `.env`.
2. **Facts**: find out what the decision needs, the access to the place included.
3. **Decision**: 1 function, tested by 1 truth table, answers run, correct, ask or refuse, with the approval level. `handle()` lists the steps. `--dry-run` shows the preview and stops here.
4. **Approval**: show the preview, and ask or wait when the level says so. Questions are drawn with `alexskrypnyk/prompty`.
5. **Run**: the steps, in order.

A step says what it changes, for the preview. The level comes from the decision, never from the steps. A test fails when a command with a changing step gets the level `none` without being on the list of those that may. A command that uses another one, such as `vortex provision --from=depot`, takes over its steps, so there's 1 preview for all of it.

```
$ vortex pull db --from=prod --raw
Runs on     local
From        production: the Production environment (prod), branch production
Access      ✓ Lagoon: can log in
Data        REAL DATA
Data flow   break glass: normally this can only read depot (s3)

  request-dump   Ask Lagoon for a new dump
  wait-for-dump  Wait for it
  download       Download it
```

### Access follows the data flow

1 table, in `DataFlow.php`, says what each environment should reach. The data flow is worked out from the project's settings in `.env`: `PULL_FROM`, `PULL_SANITIZE` and the provider of the depot that `PULL_FROM` names.

| Environment | *Latch*, *Lock* | *Safe* | *Vault* |
|---|---|---|---|
| A person's machine | Read Production | Read the dump depot | Read the image depot, and the files in the dump depot |
| CI, jobs with data | Read Production | Read the dump depot | Read both depots. The nightly also writes the image depot |
| CI, `Deploy` | Deploy | Deploy | Deploy |
| Development, Stage on Lagoon | Read Production | Read the dump depot | Read both depots |
| Development, Stage on Acquia | Nothing: Acquia copies the data | Nothing | Nothing |
| Production | Nothing | Write the dump depot | Write the dump depot |

- **`vortex check setup` compares both ways.** Something missing is an error. Something extra, such as a key to Production in CI, is a warning.
- **It needs no rules of its own for reading.** It gets `vortex pull db` ready, without running it.
- **The preview uses the same table.** A pull outside the data flow is called "break glass". It isn't refused, because maintainers need it, and the key they hold is what really allows it.

What it can't tell:

- *Latch* and *Lock* need the same login, so only the settings separate them.
- On a person's machine, a key to Production can be a maintainer's own. It's mentioned there, not warned about.

### Finding an environment by its role

Drupal's settings on the `2.x` branch already find an environment's role with the `drevops/environment-detector` package. The tooling requires the same package. It lists the hosting's environments, then runs the detection for each one in a separate PHP process, with the variables that the hosting would set there.

1 small file, `settings.environment.php`, applies the project's own names (`VORTEX_ENVIRONMENT_*`) first. `settings.php` and the tooling both load it, so they always agree. A trial with version 0.7.0 gave the right role in 17 of 17 Lagoon and Acquia cases, 5 of them with a project's own names.

### Running in another environment

`vortex @stage provision` decides and asks on the person's machine. The approval goes along with the command: which command, copy, environment and level. The CLI there works out its own decision, and runs only when the 2 are exactly the same.

### Whether a key can write

A push goes to every depot whose form fits and whose keys are set, and a read-only key fails at the upload. `vortex check setup` finds out earlier, by uploading a small test file and removing it.

### Not tried yet

- Real services, and a real site.
- Entering the container from the host.
- `@environment`, `push`, `deploy`, and pulling from Acquia, FTP or a URL.
