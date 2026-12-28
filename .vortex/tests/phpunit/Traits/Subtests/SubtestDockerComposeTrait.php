<?php

declare(strict_types=1);

namespace DrevOps\Vortex\Tests\Traits\Subtests;

use AlexSkrypnyk\File\File;

/**
 * Steps and assertions for Docker Compose-based workflows.
 */
trait SubtestDockerComposeTrait {

  protected function subtestDockerComposeBuild(string $webroot = 'web', array $env = [], bool $build_theme = TRUE): void {
    $this->logStepStart();

    $this->logSubstep('Assert lock files presence/absence before build');
    $this->assertFileDoesNotExist('composer.lock', 'Composer lock file should not exist before build');
    $this->assertFileExists('package-lock.json', 'npm lock file should exist before build');

    if ($build_theme) {
      $this->assertThemeFilesPresent($webroot);

      $this->logSubstep('Create test fixture files for images and fonts');
      File::dump($webroot . '/themes/custom/star_wars/images/test.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"><rect width="16" height="16" fill="#ccc"/></svg>');
      File::dump($webroot . '/themes/custom/star_wars/fonts/test.woff2', 'wOFF2test');
    }
    else {
      $this->assertThemeFilesAbsent($webroot);
    }

    $db_file_present = !empty(glob('.data/db.*.*.*.sql'));
    $this->logNote('Database file exists before build: ' . ($db_file_present ? 'Yes' : 'No'));

    $this->logSubstep('Starting Docker Compose build');
    $this->cmd('docker compose up -d --force-recreate --build --renew-anon-volumes', env: $env, tio: 15 * 60, txt: 'Stack images should be built and stack should start successfully');
    $this->syncToHost();

    $this->logSubstep('Assert lock files presence/absence after build');
    $this->assertFileExists('composer.lock', 'Composer lock file should exist after build');
    $this->assertFileExists('package-lock.json', 'npm lock file should exist after build');
    if ($build_theme) {
      $this->assertThemeFilesPresent($webroot);
    }
    else {
      $this->assertThemeFilesAbsent($webroot);
    }

    $this->logSubstep('Assert common files are present after build');
    $this->assertCommonFilesPresent($webroot);

    if ($build_theme) {
      $this->logSubstep('Assert only minified compiled CSS exists');
      $this->assertFileExists($webroot . '/themes/custom/star_wars/build/css/star_wars.min.css', 'Minified CSS file should exist');
      $this->assertFileNotContainsString($webroot . '/themes/custom/star_wars/build/css/star_wars.min.css', 'background: #7e57e2', 'CSS should not contain development colors');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/css/star_wars.css', 'Non-minified CSS should not exist');

      $this->logSubstep('Assert only minified compiled JS exists');
      $this->assertFileExists($webroot . '/themes/custom/star_wars/build/js/star_wars.min.js', 'Minified JS file should exist');
      $this->assertFileContainsString($webroot . '/themes/custom/star_wars/build/js/star_wars.min.js', '!function(', 'JS should contain expected minified content');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/js/star_wars.js', 'Non-minified JS should not exist');

      $this->logSubstep('Assert images are copied to build directory');
      $this->assertFileExists($webroot . '/themes/custom/star_wars/build/images/test.svg', 'Test image should be copied to build directory');

      $this->logSubstep('Assert fonts are copied to build directory');
      $this->assertFileExists($webroot . '/themes/custom/star_wars/build/fonts/test.woff2', 'Test font should be copied to build directory');
    }
    else {
      $this->logSubstep('Assert no compiled CSS or JS exists when theme build is skipped');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/css/star_wars.min.css', 'Minified CSS file should not exist when theme build is skipped');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/css/star_wars.css', 'Non-minified CSS should not exist when theme build is skipped');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/js/star_wars.min.js', 'Minified JS file should not exist when theme build is skipped');
      $this->assertFileDoesNotExist($webroot . '/themes/custom/star_wars/build/js/star_wars.js', 'Non-minified JS should not exist when theme build is skipped');
    }

    $this->logStepFinish();
  }

  protected function subtestDockerComposeVortexDrush(): void {
    $this->logStepStart();

    File::dump('run-drush.php', <<<'PHP'
<?php

declare(strict_types=1);

use DrevOps\VortexTooling\Application;
use DrevOps\VortexTooling\Command\VortexCommand;

require_once getcwd() . '/vendor/autoload.php';

$command = new class('example') extends VortexCommand {

  protected function handle(): void {
    $this->step('run-drush', 'Run Drush', function (): void {
      $this->drush('php:eval', 'echo json_encode([getenv("DRUPAL_EXAMPLE"), getenv("DATABASE_HOST"), \Drupal::config("system.site")->get("name")]) . PHP_EOL;');
    });
  }

};

$application = new Application();
$application->addCommands([$command]);
$application->run();

PHP);
    $this->syncToContainer('run-drush.php');

    $host = $this->cmd('php run-drush.php example', '* ["from-host","database","', env: ['DRUPAL_EXAMPLE' => 'from-host', 'DATABASE_HOST' => 'localhost', 'SHELL_VERBOSITY' => FALSE], txt: 'Command started on the host should run Drush in the container')->getOutput();
    $container = $this->cmd('docker compose exec -T -e DRUPAL_EXAMPLE=from-host cli php run-drush.php example', txt: 'Command started in the container should run Drush in place')->getOutput();
    $this->assertSame($host, $container, 'The result should be the same from the host and from the container');

    File::remove('run-drush.php');

    $this->logStepFinish();
  }

  protected function subtestDockerComposeDotEnv(): void {
    $this->logStepStart();

    // Lagoon images have a ~/.bashrc that loads changes made to .env file on
    // every new shell session like `docker compose exec bash -c "..."`.
    // This is a bit different from the usual Docker behaviour where env
    // variables are loaded only by Docker Compose and only on container start.
    //
    // The order of variables loading is:
    // - Docker (re-)start: variables defined in docker-compose.yml file are
    //   loaded on container (re-)start and are available to all processes in
    //   the container. If any variables are defined in the .env file, they
    //   override the values defined in the docker-compose.yml file.
    // - Process start:
    //   - if the process is started via bash (like
    //     `docker compose exec -T cli bash -c "..."`), then the ~/.bashrc is
    //     loaded on every new shell session like `docker compose exec bash -c`
    //     This reads the .env file and loads any variables defined there.
    //     This allows to avoid container restart to pick up changes
    //     to the .env file for processes started via bash.
    //   - if the process is started directly by Docker Compose (like
    //     `docker compose exec -T cli php -r "..."`), then the
    //     ~/.bashrc is NOT loaded as the entrypoint in the container is bash
    //     and not php. This means that only variables loaded by Docker Compose
    //     (defined in the docker-compose.yml and .env) are available to the
    //     process.
    //
    // We need to test a matrix of:
    // - variable type: docker-compose-mapped vs custom
    //   - docker-compose-mapped variable is set in the docker-compose.yml
    //     file and is automatically populated from the .env file on container
    //     (re-)start. If the variable is changed in the .env file, the
    //     container needs to be restarted to pick up the change for the
    //     *running* processes to see the change (they will be restarted).
    //   - custom variable is not mentioned in the docker-compose.yml file
    //     and is only available if the .env file is read by the shell.
    // - shell type: interactive vs non-interactive
    //   - interactive shell is started with `docker compose exec -T cli bash`
    //     and loads ~/.bashrc which reads the .env file on every new shell
    //     session.
    //   - non-interactive shell is started with `docker compose exec -T cli
    //     bash -c "..."` and also loads ~/.bashrc which reads the .env file
    //     on every new shell session as the entrypoint in container is bash.
    // - container restart: before vs after
    //   - before: asserting that changes to .env file are visible without
    //     container restart (they should be visible in both interactive and
    //     non-interactive shells as they load ~/.bashrc on every new shell
    //     session).
    //   - after: asserting that changes to .env file are visible after
    //     container restart (they should be visible in both interactive and
    //     non-interactive shells as they load ~/.bashrc on every new shell
    //     session, and docker-compose-mapped variables should also be
    //     visible as container has been restarted).
    //
    // Phase 1.
    //
    $this->logSubstep('Asserting variables values in non-interactive shells before container restarts.');

    $this->logNote('Asserting preconditions.');
    $this->assertFileNotContainsString('.env', 'DRUPAL_SHIELD_USER', '.env does not contain docker-compose-mapped variable');
    $this->assertFileNotContainsString('.env', 'my_custom_shield_user1', '.env does not contain docker-compose-mapped variable value');
    $this->assertFileNotContainsString('.env', 'MY_CUSTOM_VAR1', '.env does not contain custom variable');
    $this->assertFileNotContainsString('.env', 'my_custom_var_value1', '.env does not contain custom variable value');

    $this->logNote('Asserting initial variable values.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', 'DRUPAL_SHIELD_PASS', 'Docker-compose-mapped variable exists.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $DRUPAL_SHIELD_USER\'', '! my_custom_shield_user1', 'Docker-compose-mapped variable has no value.');
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'DRUPAL_SHIELD_USER\') ?: \'Not set\';"', ['! my_custom_shield_user1', '* Not set'], 'Docker-compose-mapped variable does not exist and has no value in PHP script.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', '! MY_CUSTOM_VAR1', 'Custom variable does not exist.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $MY_CUSTOM_VAR1\'', '! my_custom_var_value1', 'Custom variable does not exist and has no value.');
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'MY_CUSTOM_VAR1\') ?: \'Not set\';"', ['! my_custom_var_value1', '* Not set'], 'Custom variable does not exist and has no value in PHP script.');

    $this->logNote('Adding variables to the .env file.');
    $this->fileAddVar('.env', 'DRUPAL_SHIELD_USER', 'my_custom_shield_user1');
    $this->assertFileContainsString('.env', 'DRUPAL_SHIELD_USER', '.env contains docker-compose-mapped variable');
    $this->assertFileContainsString('.env', 'my_custom_shield_user1', '.env contains docker-compose-mapped variable value');
    $this->fileAddVar('.env', 'MY_CUSTOM_VAR1', 'my_custom_var_value1');
    $this->assertFileContainsString('.env', 'MY_CUSTOM_VAR1', '.env contains test variable');
    $this->assertFileContainsString('.env', 'my_custom_var_value1', '.env contains test variable value');

    $this->syncToContainer('.env');

    $this->logNote('Asserting variables before container restarts.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', 'DRUPAL_SHIELD_PASS', 'Docker-compose-mapped variable exists before container restarts.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $DRUPAL_SHIELD_USER\'', '! my_custom_shield_user1', 'Docker-compose-mapped variable has no value before container restarts.');
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'DRUPAL_SHIELD_USER\') ?: \'Not set\';"', ['! my_custom_shield_user1', '* Not set'], 'Docker-compose-mapped variable does not exist and has no value in PHP script before container restarts.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', 'my_custom_var_value1', 'Custom variable exists inside of container before container restarts.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $MY_CUSTOM_VAR1\'', 'my_custom_var_value1', 'Custom variable exists and has a value inside of container before container restarts.');
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'MY_CUSTOM_VAR1\') ?: \'Not set\';"', ['! my_custom_var_value1', '* Not set'], 'Custom variable does not exist and has no value in PHP script before container restarts.');

    $this->logSubstep('Asserting .env file is read by non-interactive shells after container restarts.');

    $this->cmd('docker compose up -d cli', txt: 'Restarting CLI container to pick up changes to .env file.');

    $this->logNote('Asserting variables after container restarts.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', 'DRUPAL_SHIELD_PASS', 'Docker-compose-mapped variable exists after container restarts.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $DRUPAL_SHIELD_USER\'', 'my_custom_shield_user1', 'Docker-compose-mapped variable has value after container restarts.');
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'DRUPAL_SHIELD_USER\') ?: \'Not set\';"', ['* my_custom_shield_user1', '! Not set'], 'Docker-compose-mapped variable has value in PHP script after container restarts.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', 'my_custom_var_value1', 'Custom variable exists inside of container after container restarts.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $MY_CUSTOM_VAR1\'', 'my_custom_var_value1', 'Custom variable exists and has a value inside of container after container restarts.');
    // Important: getenv() uses variables available in the environments when the
    // PHP process starts. Using `docker compose exec -T cli php` rather than
    // `docker compose exec -T cli bash -c "php"` means that PHP is
    // started directly by Docker Compose and not via bash, so the ~/.bashrc
    // is not loaded and the custom variable is not available in the PHP
    // process environment.
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'MY_CUSTOM_VAR1\') ?: \'Not set\';"', ['! my_custom_var_value1', '* Not set'], 'Custom variable does not exist and has no value in PHP script after container restarts.');

    $this->fileRestore('.env');

    //
    // Phase 2.
    //
    $this->logSubstep('Asserting variables values in interactive shells before container restarts.');

    $this->logNote('Asserting preconditions.');
    $this->assertFileNotContainsString('.env', 'DRUPAL_SHIELD_PASS', '.env does not contain docker-compose-mapped variable');
    $this->assertFileNotContainsString('.env', 'my_custom_shield_pass1', '.env does not contain docker-compose-mapped variable value');
    $this->assertFileNotContainsString('.env', 'MY_CUSTOM_VAR2', '.env does not contain custom variable');
    $this->assertFileNotContainsString('.env', 'my_custom_var_value2', '.env does not contain custom variable value');

    $this->logNote('Asserting initial variable values.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', 'DRUPAL_SHIELD_PASS', 'Docker-compose-mapped variable exists.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $DRUPAL_SHIELD_PASS\'', '! my_custom_shield_pass1', 'Docker-compose-mapped variable has no value.');
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'DRUPAL_SHIELD_PASS\') ?: \'Not set\';"', ['! my_custom_shield_pass1', '* Not set'], 'Docker-compose-mapped variable does not exist and has no value in PHP script.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', '! MY_CUSTOM_VAR2', 'Custom variable does not exist.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $MY_CUSTOM_VAR2\'', '! my_custom_var_value2', 'Custom variable does not exist and has no value.');
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'MY_CUSTOM_VAR2\') ?: \'Not set\';"', ['! my_custom_var_value2', '* Not set'], 'Custom variable does not exist and has no value in PHP script.');

    $this->logNote('Adding variables to the .env file.');
    $this->fileAddVar('.env', 'DRUPAL_SHIELD_PASS', 'my_custom_shield_pass1');
    $this->assertFileContainsString('.env', 'DRUPAL_SHIELD_PASS', '.env contains docker-compose-mapped variable');
    $this->assertFileContainsString('.env', 'my_custom_shield_pass1', '.env contains docker-compose-mapped variable value');
    $this->fileAddVar('.env', 'MY_CUSTOM_VAR2', 'my_custom_var_value2');
    $this->assertFileContainsString('.env', 'MY_CUSTOM_VAR2', '.env contains test variable');
    $this->assertFileContainsString('.env', 'my_custom_var_value2', '.env contains test variable value');

    $this->syncToContainer('.env');

    $this->logNote('Asserting variables before container restarts.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', 'DRUPAL_SHIELD_PASS', 'Docker-compose-mapped variable exists before container restarts.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $DRUPAL_SHIELD_PASS\'', '! my_custom_shield_pass1', 'Docker-compose-mapped variable has no value before container restarts.');
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'DRUPAL_SHIELD_PASS\') ?: \'Not set\';"', ['! my_custom_shield_pass1', '* Not set'], 'Docker-compose-mapped variable does not exist and has no value in PHP script before container restarts.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', 'my_custom_var_value2', 'Custom variable exists inside of container before container restarts.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $MY_CUSTOM_VAR2\'', 'my_custom_var_value2', 'Custom variable exists and has a value inside of container before container restarts.');
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'MY_CUSTOM_VAR2\') ?: \'Not set\';"', ['! my_custom_var_value2', '* Not set'], 'Custom variable does not exist and has no value in PHP script before container restarts.');

    $this->logSubstep('Asserting .env file is read by interactive shells after container restarts.');

    $this->cmd('docker compose up -d cli', txt: 'Restarting CLI container to pick up changes to .env file.');

    $this->logNote('Asserting variables after container restarts.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', 'DRUPAL_SHIELD_PASS', 'Docker-compose-mapped variable exists after container restarts.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $DRUPAL_SHIELD_PASS\'', 'my_custom_shield_pass1', 'Docker-compose-mapped variable has value after container restarts.');
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'DRUPAL_SHIELD_PASS\') ?: \'Not set\';"', ['* my_custom_shield_pass1', '! Not set'], 'Docker-compose-mapped variable has value in PHP script after container restarts.');
    $this->cmd('docker compose exec -T cli bash -c "printenv|sort"', 'my_custom_var_value2', 'Custom variable exists inside of container after container restarts.');
    $this->cmd('docker compose exec -T cli bash -c \'echo $MY_CUSTOM_VAR2\'', 'my_custom_var_value2', 'Custom variable exists and has a value inside of container after container restarts.');
    // Important: getenv() uses variables available in the environments when the
    // PHP process starts. Using `docker compose exec -T cli php` rather than
    // `docker compose exec -T cli bash -c "php"` means that PHP is
    // started directly by Docker Compose and not via bash, so the ~/.bashrc
    // is not loaded and the custom variable is not available in the PHP
    // process environment.
    $this->cmd('docker compose exec -T cli php -r "echo getenv(\'MY_CUSTOM_VAR2\') ?: \'Not set\';"', ['! my_custom_var_value2', '* Not set'], 'Custom variable does not exist and has no value in PHP script after container restarts.');

    $this->fileRestore('.env');
    $this->cmd('docker compose up -d');

    $this->logStepFinish();
  }

  protected function subtestDockerComposeTimezone(): void {
    $this->logStepStart();

    $this->logSubstep('Assert default timezone values.');
    $this->assertFileContainsString('.env', 'TZ=UTC', '.env contains a default value.');
    $this->cmd('docker compose exec -T cli date', 'UTC', 'Date is in default timezone inside CLI container by default');
    $this->cmd('docker compose exec -T appserver date', 'UTC', 'Date is in default timezone inside appserver container by default');
    $this->cmd('docker compose exec -T webserver date', 'UTC', 'Date is in default timezone inside webserver container by default');
    $this->cmd('docker compose exec -T database date', 'UTC', 'Date is in default timezone inside Database container by default');

    $this->logSubstep('Add variable to the .env file and apply the change to container.');
    $this->fileAddVar('.env', 'TZ', '"Australia/Perth"');
    $this->cmd('docker compose up -d');

    $this->logSubstep('Assert custom timezone values.');
    $this->cmd('docker compose exec -T cli date', 'AWST', 'Date is in custom timezone inside CLI container');
    $this->cmd('docker compose exec -T appserver date', 'AWST', 'Date is in custom timezone inside appserver container');
    $this->cmd('docker compose exec -T webserver date', 'AWST', 'Date is in custom timezone inside webserver container');
    $this->cmd('docker compose exec -T database date', 'AWST', 'Date is in custom timezone inside Database container');

    $this->logSubstep('Restore file, apply changes and assert that original behaviour has been restored.');
    $this->fileRestore('.env');
    $this->cmd('docker compose up -d');

    $this->logStepFinish();
  }

  protected function subtestDockerComposeDrushPhpIni(): void {
    $this->logStepStart();

    $ini_file = 'drush/php-ini/drush.ini';

    $this->logSubstep('Assert default PHP ini values from drush.ini are applied.');
    $this->assertFileExists($ini_file, 'Drush PHP ini file should exist');
    $this->assertFileContainsString($ini_file, 'memory_limit = 1G', 'Drush PHP ini file should contain default memory_limit');
    $this->cmd(
      'docker compose exec -T cli php -r "echo ini_get(\'memory_limit\');"',
      '1G',
      'PHP memory_limit should be 1G from drush.ini'
    );

    $this->logSubstep('Assert PHP ini values are updated when drush.ini is changed.');
    $this->fileBackup($ini_file);
    File::dump($ini_file, "memory_limit = 256M\n");
    $this->syncToContainer($ini_file);
    $this->cmd(
      'docker compose exec -T cli php -r "echo ini_get(\'memory_limit\');"',
      '256M',
      'PHP memory_limit should be 256M after changing drush.ini'
    );

    $this->logSubstep('Assert multiple PHP ini directives are applied.');
    File::dump($ini_file, "memory_limit = 2048M\nerror_reporting = E_ALL\n");
    $this->syncToContainer($ini_file);
    $this->cmd(
      'docker compose exec -T cli php -r "echo ini_get(\'memory_limit\');"',
      '2048M',
      'PHP memory_limit should be 2048M after second change'
    );
    $this->processRun('docker compose exec -T cli php -r "echo E_ALL;"');
    $e_all = trim($this->processGet()->getOutput());
    $this->cmd(
      'docker compose exec -T cli php -r "echo ini_get(\'error_reporting\');"',
      $e_all,
      'PHP error_reporting should be E_ALL from drush.ini'
    );

    $this->logSubstep('Restore drush.ini to original state.');
    $this->fileRestore($ini_file);
    $this->syncToContainer($ini_file);

    $this->logStepFinish();
  }

  protected function subtestDockerComposeDatabaseConfig(): void {
    $this->logStepStart();

    // Asserting the effective value rather than the file contents: the config
    // file is copied to a path the database image reads only if the copy
    // destination in the Dockerfile matches the engine's include directory.
    $this->cmd(
      'docker compose exec -T database mysql -udrupal -pdrupal -e "SHOW VARIABLES LIKE \'innodb_redo_log_capacity\';"',
      '1073741824',
      'Database applies the InnoDB redo log capacity from the shipped my.cnf'
    );

    $this->logStepFinish();
  }

  protected function subtestDockerComposePhpConfig(): void {
    $this->logStepStart();

    $this->cmd(
      'docker compose exec -T cli php --ini',
      '/usr/local/etc/php/conf.d/custom.ini',
      'CLI parses the shipped custom.ini'
    );

    $this->cmd(
      'docker compose exec -T appserver php-fpm -i',
      [
        '* Server API => FPM/FastCGI',
        '* /usr/local/etc/php/conf.d/custom.ini',
        '* session.upload_progress.enabled => Off => Off',
      ],
      'PHP-FPM parses the shipped custom.ini and turns off session upload progress'
    );

    $this->logStepFinish();
  }

  protected function subtestSolr(): void {
    $this->logStepStart();

    $this->cmd(
      'docker compose exec -T cli bash -c "curl -s \"http://search:8983/solr/drupal/select?q=*:*&rows=0&wt=json\""',
      'response',
      'Solr is running and responding to queries'
    );

    $this->logStepFinish();
  }

}
