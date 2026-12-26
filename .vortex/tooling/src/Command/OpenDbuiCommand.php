<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Opens the local database in Sequel Ace, or prints the phpMyAdmin URL.
 *
 * It runs on the host, where Sequel Ace and Docker are.
 */
#[AsCommand('open dbui', 'Browse the database in a GUI client')]
class OpenDbuiCommand extends VortexCommand {

  /**
   * Number of each database in service and variable names.
   */
  const NUMBERS = ['db' => '', 'db2' => '2'];

  /**
   * The supported clients. Without one, the first available is used.
   */
  const CLIENTS = ['', 'sequelace', 'phpmyadmin'];

  #[Setting('VORTEX_DBUI_CLIENT', 'Client to use: sequelace or phpmyadmin. Empty for Sequel Ace when it is installed, otherwise phpMyAdmin', option: 'client')]
  protected string $client = '';

  #[Setting('VORTEX_HOST_SEQUELACE_PATH', 'Path to the Sequel Ace application', option: 'sequelace-path')]
  protected string $sequelAcePath = '/Applications/Sequel Ace.app';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('database', InputArgument::OPTIONAL, 'Database to open: db or db2', 'db');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    if (!isset(self::NUMBERS[$this->getDatabase()])) {
      $problems[] = sprintf('Unknown database "%s". Use db or db2.', $this->getDatabase());
    }

    if (!in_array($this->client, self::CLIENTS, TRUE)) {
      $problems[] = sprintf('VORTEX_DBUI_CLIENT must be sequelace or phpmyadmin, but it is "%s".', $this->client);
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $number = self::NUMBERS[$this->getDatabase()];

    $this->step('open-database', sprintf('Open the %s', $this->describeDatabase($number)), fn() => $this->openDatabase($number));
  }

  /**
   * Gets the database to open.
   *
   * @return string
   *   The argument of the command.
   */
  protected function getDatabase(): string {
    $database = $this->input->getArgument('database');

    return is_string($database) ? $database : '';
  }

  /**
   * Describes a database in messages.
   *
   * @param string $number
   *   Number of the database, or an empty string for the first one.
   *
   * @return string
   *   The description.
   */
  protected function describeDatabase(string $number): string {
    return trim('database ' . $number);
  }

  /**
   * Opens the database in the client.
   *
   * @param string $number
   *   Number of the database, or an empty string for the first one.
   */
  protected function openDatabase(string $number): void {
    $has_sequel_ace = is_dir($this->sequelAcePath);

    if ($this->client === 'sequelace' && !$has_sequel_ace) {
      throw new \RuntimeException('Sequel Ace is not installed.');
    }

    if ($this->client !== 'phpmyadmin' && $has_sequel_ace) {
      $this->openSequelAce($number);

      return;
    }

    $port = $this->findPort('dbui', 80);

    if ($port === '') {
      throw new \RuntimeException($this->client === 'phpmyadmin' ? 'The dbui container is not running.' : 'Sequel Ace is not installed and the dbui container is not running.');
    }

    $this->output->writeln(OutputFormatter::escape(sprintf('Open the %s in phpMyAdmin:', $this->describeDatabase($number))));
    $this->printNote(sprintf('http://127.0.0.1:%s/index.php?server=%s', $port, $number === '' ? '1' : $number));
  }

  /**
   * Opens the database in Sequel Ace.
   *
   * @param string $number
   *   Number of the database, or an empty string for the first one.
   */
  protected function openSequelAce(string $number): void {
    $port = $this->findPort('database' . $number, 3306);

    if ($port === '') {
      throw new \RuntimeException(sprintf('The database%s container is not running.', $number));
    }

    $url = sprintf('mysql://%s:%s@127.0.0.1:%s/drupal', $this->findCredential($number, 'USERNAME'), $this->findCredential($number, 'PASSWORD'), $port);

    if (!$this->runProcess(['open', $url, '-a', $this->sequelAcePath], $this->variables->all())->isSuccessful()) {
      throw new \RuntimeException(sprintf('Failed to open the %s in Sequel Ace.', $this->describeDatabase($number)));
    }

    $this->output->writeln(sprintf('Opened the %s in Sequel Ace.', $this->describeDatabase($number)));
  }

  /**
   * Finds a credential of the database.
   *
   * @param string $number
   *   Number of the database, or an empty string for the first one.
   * @param string $name
   *   The last word of the variable name.
   *
   * @return string
   *   The value, encoded for a URL.
   */
  protected function findCredential(string $number, string $name): string {
    $value = $this->variables->get(sprintf('DATABASE%s_%s', $number, $name))->value ?? '';

    return rawurlencode($value === '' ? 'drupal' : $value);
  }

  /**
   * Finds the port of the host that a container's port is published on.
   *
   * @param string $service
   *   The Compose service.
   * @param int $container_port
   *   The port inside the container.
   *
   * @return string
   *   The port, or an empty string if the container is not running.
   */
  protected function findPort(string $service, int $container_port): string {
    $output = trim($this->capture(['docker', 'compose', 'port', $service, (string) $container_port])->getOutput());

    // An IPv6 address has colons before the one of the port.
    return preg_match('/:(\d+)$/', $output, $matches) === 1 ? $matches[1] : '';
  }

}
