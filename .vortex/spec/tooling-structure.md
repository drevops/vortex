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
| `vortex pull db s3` | The newest copy in a depot, or the file of an origin |
| `vortex pull db registry` | The database image |

Acquia, FTP and a URL would work the same way. What the places share, such as naming and saving a copy, is in 1 base class.

These commands are internal: people never type them. They name the place with `--from`, and its settings say which provider holds it:

- An environment of the project: `--from=prod`, `--from=stage`, `--from=pr-123`.
- A depot, the project's own storage: `--from=depot`, `--from=depot2`.
- An origin, a place outside the project: `--from=origin`. Mostly for `db2` and `files2`.

### Every command runs in the same order

1. Fill the settings, and report all the missing ones at once.
2. Check the access to the place it uses.
3. List the steps. Nothing has changed so far.
4. Show the preview. `--dry-run` stops here.
5. Ask, when a step changes something.
6. Run the steps.

A step says what it changes, so the approval comes from the steps and no command can forget to ask. A command that uses another one, such as `vortex provision --from=depot`, takes over its steps, so there's 1 preview for all of it.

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
| A person's machine | Read Production | Read the dump depot | Read both depots |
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

Drupal's settings already say which role an environment has, and they stay the only mapping. The tooling lists the hosting's environments, then runs the settings' role detection for each one in a separate PHP process, with the variables that the hosting would set there. For that, the role detection moves out of `settings.php` into its own file, which needs no database and no Composer packages. A trial gave the right role in 12 of 12 Lagoon and Acquia cases, with and without `vendor/`.

### Still to decide

- How to check that a key can write to a depot. Reading proves nothing about it, and a test upload may be needed.
- Whether `vortex @stage provision` asks Stage for its preview, or decides on the person's machine as the specification says now. Only Stage knows its own settings. Approving a change to Production also has to be passed on, because `--yes` is refused there.

### Not tried yet

- Real services, and a real site.
- Entering the container from the host.
- `@environment`, `push`, `deploy`, and pulling from Acquia, FTP or a URL.
