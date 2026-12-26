<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;

/**
 * Checks a database dump and loads it into the site.
 */
trait DumpLoaderTrait {

  /**
   * Option that turns off the client commands in a dump.
   *
   * It covers '\!', which runs a shell command, and '\e', which starts an
   * editor. Only '\C' and 'DELIMITER' keep working.
   */
  const CLIENT_OPTION = '--binary-mode';

  /**
   * Option that stops 'LOAD DATA LOCAL' from reading files of the client.
   */
  const CLIENT_FILE_OPTION = '--local-infile=0';

  /**
   * Options that turn off shell commands, by the name in the client's help.
   *
   * The first is of the MariaDB client, and the second of the MySQL client.
   * Older clients have neither, and stop on an option that they do not know.
   */
  const CLIENT_EXTRA_OPTIONS = ['--sandbox' => '--sandbox', '--system-command' => '--system-command=OFF'];

  /**
   * Shell script that prints the help of the database client.
   *
   * Drush prints the client's command line with the password, so the command
   * line is used where it is made and never reaches the output.
   */
  const CLIENT_HELP = 'set -e; connect=$(./vendor/bin/drush -y sql:connect </dev/null); "${connect%% *}" --help';

  /**
   * Shell script that loads the standard input with the database client.
   *
   * It takes 2 arguments: the options before and after the ones of Drush, each
   * separated by spaces. The client uses the last value of an option.
   */
  const CLIENT_LOAD = 'set -e; connect=$(./vendor/bin/drush -y sql:connect </dev/null); eval "exec ${connect%% *} $1 ${connect#* } $2"';

  /**
   * Path of the dump, or an empty string if there is none to load.
   */
  protected string $path = '';

  /**
   * Checks that the dump can be loaded.
   */
  protected function checkDump(): void {
    if (!file_exists($this->path)) {
      throw new \RuntimeException(sprintf('%s does not exist.', $this->path));
    }

    if (!is_file($this->path)) {
      throw new \RuntimeException(sprintf('%s is not a file.', $this->path));
    }

    $copy = Copy::parse(basename($this->path));

    if ($copy instanceof Copy && $copy->dataset !== Dataset::Db) {
      throw new \RuntimeException(sprintf('%s is a copy of "%s", not of "db".', $this->path, strtolower($copy->dataset->value)));
    }

    CopyWriter::check($this->path);

    // Compressed files and UTF-16 text have null bytes, and SQL text has none.
    $start = (string) file_get_contents($this->path, length: 512);

    if (str_contains($start, "\0")) {
      throw new \RuntimeException(sprintf('%s is not plain SQL. If it is compressed, unpack it first.', $this->path));
    }

    // A failed download can leave an error page in HTML, XML or JSON.
    if (preg_match('/^(?:\xEF\xBB\xBF)?\s*[<{\[]/', $start)) {
      throw new \RuntimeException(sprintf('%s is not plain SQL. It looks like HTML, XML or JSON.', $this->path));
    }
  }

  /**
   * Drops the tables and loads the dump.
   *
   * @param list<string> $more_options
   *   More options for the database client. They cannot replace the connection
   *   or the options that protect the client.
   */
  protected function load(array $more_options = []): void {
    foreach ($more_options as $option) {
      // The client takes any other argument as the database to use.
      if (!str_starts_with($option, '-')) {
        throw new \RuntimeException(sprintf('"%s" is not an option of the database client. Write a value as --option=value. Nothing was changed.', $option));
      }
    }

    $first_options = implode(' ', array_map(escapeshellarg(...), $more_options));
    $options = $this->findClientOptions();

    // A project's script can change the file after the first check.
    $this->checkDump();
    $file = fopen($this->path, 'rb');

    if ($file === FALSE) {
      throw new \RuntimeException(sprintf('%s cannot be read.', $this->path));
    }

    try {
      $this->drush('sql:drop');

      // The container does not have every file of the host, so the host reads
      // the dump.
      $process = $this->runSiteProcess(['/bin/sh', '-c', self::CLIENT_LOAD, 'sh', $first_options, $options], $file);
    }
    finally {
      fclose($file);
    }

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('Loading %s failed with exit code %d. The database is not complete: load a copy again.', $this->path, $process->getExitCode()));
    }
  }

  /**
   * Finds the options that keep a dump from shell commands and files.
   *
   * @return string
   *   The options, separated by spaces.
   */
  protected function findClientOptions(): string {
    $process = $this->runSiteProcess(['/bin/sh', '-c', self::CLIENT_HELP], is_quiet: TRUE);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('The database client cannot be used: it failed with exit code %d. Nothing was changed.', $process->getExitCode()));
    }

    $help = $process->getOutput();

    if (!str_contains($help, self::CLIENT_OPTION)) {
      throw new \RuntimeException(sprintf('The database client has no option %s, so a dump could run shell commands. Update the client. Nothing was changed.', self::CLIENT_OPTION));
    }

    $extra = array_filter(self::CLIENT_EXTRA_OPTIONS, fn(string $name): bool => str_contains($help, $name), ARRAY_FILTER_USE_KEY);
    $options = implode(' ', [self::CLIENT_OPTION, self::CLIENT_FILE_OPTION, ...array_values($extra)]);
    $this->output->writeln(sprintf('The database client runs with %s, so the dump cannot run shell commands or read files.', $options));

    return $options;
  }

  /**
   * Checks whether the site's database has tables.
   *
   * @return bool
   *   TRUE if it has at least 1.
   */
  protected function hasTables(): bool {
    return trim($this->drushQuietly('sql:query', 'SHOW TABLES')) !== '';
  }

}
