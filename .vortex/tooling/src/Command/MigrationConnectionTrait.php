<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Dataset;

/**
 * Reads the connection to the database that a migration reads.
 */
trait MigrationConnectionTrait {

  /**
   * Query that identifies the server and the database of a connection.
   */
  const IDENTIFY_QUERY = "SELECT CONCAT_WS('/', @@hostname, @@port, DATABASE())";

  /**
   * Values of a connection, keyed by the variable of 'sanitizer' for each.
   */
  const SANITIZER_LOGIN = [
    'SANITIZER_DB_DATABASE' => 'database',
    'SANITIZER_DB_USER' => 'username',
    'SANITIZER_DB_PASSWORD' => 'password',
    'SANITIZER_DB_HOST' => 'host',
    'SANITIZER_DB_PORT' => 'port',
    'SANITIZER_DB_SOCKET' => 'unix_socket',
  ];

  /**
   * Checks that the migration has a database of its own.
   *
   * @param bool $is_running
   *   Whether both databases have to accept queries. Settings can name the same
   *   server in 2 ways, and only the server shows that.
   *
   * @throws \RuntimeException
   *   If loading data could replace the database of the site.
   */
  protected function checkMigrationConnection(bool $is_running): void {
    $key = Dataset::Db2->getConnection();
    $connections = $this->findConnections();

    if (!isset($connections[$key]['database'])) {
      throw new \RuntimeException(sprintf('The site has no database connection "%s", so there is no place for the migration database. Add it to the database settings.', $key));
    }

    $identities = array_map(static fn(array $values): array => [
      strtolower($values['unix_socket'] ?? $values['host'] ?? ''),
      isset($values['unix_socket']) ? '' : ($values['port'] ?? '3306'),
      $values['database'] ?? '',
    ], $connections);

    $is_same = $identities[$key] === ($identities['default'] ?? NULL);

    if (!$is_same && $is_running) {
      $is_same = $this->identifyDatabase($key) === $this->identifyDatabase('default');
    }

    if ($is_same) {
      throw new \RuntimeException(sprintf('The database connection "%s" is the database of the site itself, so loading the migration database would replace the site. Correct the database settings.', $key));
    }
  }

  /**
   * Finds the login of the migration database for 'sanitizer'.
   *
   * Without it, 'sanitizer' reads the database of the site.
   *
   * @return array<string, string>
   *   Values keyed by variable name.
   */
  protected function findSanitizerLogin(): array {
    $values = $this->findConnections()[Dataset::Db2->getConnection()] ?? [];

    if (!isset($values['database'])) {
      throw new \RuntimeException(sprintf('The site has no database connection "%s".', Dataset::Db2->getConnection()));
    }

    // Drupal ignores the host and the port when the connection has a socket.
    if (isset($values['unix_socket'])) {
      unset($values['host'], $values['port']);
    }

    return array_filter(array_map(static fn(string $name): string => $values[$name] ?? '', self::SANITIZER_LOGIN), static fn(string $value): bool => $value !== '');
  }

  /**
   * Reads the database connections in Drupal's settings.
   *
   * The output of Drush has the passwords, so no message has any part of it.
   *
   * @return array<string, array<string, string>>
   *   The values of the main server of each connection, without empty ones,
   *   keyed by connection.
   */
  protected function findConnections(): array {
    $process = $this->captureDrush('sql:conf', '--all', '--show-passwords', '--format=json');
    $output = $process->getOutput();
    // PHP can print warnings before the data.
    $start = strrpos("\n" . $output, "\n{");
    $data = $process->isSuccessful() && $start !== FALSE ? json_decode(substr($output, $start), TRUE) : NULL;

    if (!is_array($data)) {
      throw new \RuntimeException(sprintf('Drush did not return the database connections of the site: it stopped with exit code %d.', $process->getExitCode()));
    }

    $connections = [];

    foreach ($data as $key => $targets) {
      $values = is_array($targets) && is_array($targets['default'] ?? NULL) ? $targets['default'] : [];
      $connections[(string) $key] = array_map(strval(...), array_filter($values, static fn(mixed $value): bool => is_int($value) || (is_string($value) && $value !== '')));
    }

    return $connections;
  }

  /**
   * Asks a server which one it is, and which database the connection uses.
   *
   * @param string $connection
   *   The connection.
   *
   * @return string
   *   The name and the port of the server, and the name of the database.
   */
  protected function identifyDatabase(string $connection): string {
    $command = ['./vendor/bin/drush', '-y', 'sql:query', self::IDENTIFY_QUERY, '--database=' . $connection];
    $process = $this->capture($this->container->wrap($command));
    $identity = trim($process->getOutput());

    if (!$process->isSuccessful() || $identity === '') {
      throw new \RuntimeException(sprintf('The database connection "%s" does not work: Drush stopped with exit code %d. Start the database, or correct the database settings.', $connection, $process->getExitCode()));
    }

    return $identity;
  }

}
