<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Remote\Report;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints the SSH host keys of the hosts that the project connects to.
 *
 * The entries are printed as 1 line with '\n' between them, which is the
 * format of VORTEX_SSH_KNOWN_HOSTS.
 */
#[AsCommand('print ssh-known-hosts', 'Print the SSH host keys to set as VORTEX_SSH_KNOWN_HOSTS in CI')]
class PrintSshKnownHostsCommand extends VortexCommand {

  #[Setting('VORTEX_HOSTING', "The project's hosting. The Lagoon hosts are scanned when it is lagoon")]
  protected string $hosting = '';

  #[Setting('VORTEX_HOSTING_LAGOON_SSH_HOST', 'SSH host of the environments on Lagoon')]
  protected string $lagoonHost = 'ssh.lagoon.amazeeio.cloud';

  #[Setting('VORTEX_HOSTING_LAGOON_SSH_PORT', 'SSH port of the environments on Lagoon')]
  protected string $lagoonPort = '32222';

  #[Setting('VORTEX_HOSTING_LAGOON_INSTANCE_HOSTNAME', 'SSH host that the Lagoon CLI logs in through')]
  protected string $lagoonLoginHost = 'token.amazeeio.cloud';

  #[Setting('VORTEX_HOSTING_LAGOON_INSTANCE_PORT', 'SSH port that the Lagoon CLI logs in through')]
  protected string $lagoonLoginPort = '22';

  #[Setting('VORTEX_DB_ORIGIN', 'Provider of the database origin. The Lagoon host is scanned when it is lagoon')]
  protected string $dbOrigin = '';

  #[Setting('VORTEX_DB_ORIGIN_LAGOON_SSH_HOST', 'SSH host of the Lagoon instance with the database origin')]
  protected string $dbOriginHost = 'ssh.lagoon.amazeeio.cloud';

  #[Setting('VORTEX_DB_ORIGIN_LAGOON_SSH_PORT', 'SSH port of the Lagoon instance with the database origin')]
  protected string $dbOriginPort = '32222';

  #[Setting('VORTEX_FILES_ORIGIN', 'Provider of the public files origin. The Lagoon host is scanned when it is lagoon')]
  protected string $filesOrigin = '';

  #[Setting('VORTEX_FILES_ORIGIN_LAGOON_SSH_HOST', 'SSH host of the Lagoon instance with the public files origin')]
  protected string $filesOriginHost = 'ssh.lagoon.amazeeio.cloud';

  #[Setting('VORTEX_FILES_ORIGIN_LAGOON_SSH_PORT', 'SSH port of the Lagoon instance with the public files origin')]
  protected string $filesOriginPort = '32222';

  #[Setting('VORTEX_DB2_ORIGIN', 'Provider of the migration database origin. The Lagoon host is scanned when it is lagoon')]
  protected string $db2Origin = '';

  #[Setting('VORTEX_DB2_ORIGIN_LAGOON_SSH_HOST', 'SSH host of the Lagoon instance with the migration database origin')]
  protected string $db2OriginHost = 'ssh.lagoon.amazeeio.cloud';

  #[Setting('VORTEX_DB2_ORIGIN_LAGOON_SSH_PORT', 'SSH port of the Lagoon instance with the migration database origin')]
  protected string $db2OriginPort = '32222';

  #[Setting('VORTEX_FILES2_ORIGIN', 'Provider of the migration files origin. The Lagoon host is scanned when it is lagoon')]
  protected string $files2Origin = '';

  #[Setting('VORTEX_FILES2_ORIGIN_LAGOON_SSH_HOST', 'SSH host of the Lagoon instance with the migration files origin')]
  protected string $files2OriginHost = 'ssh.lagoon.amazeeio.cloud';

  #[Setting('VORTEX_FILES2_ORIGIN_LAGOON_SSH_PORT', 'SSH port of the Lagoon instance with the migration files origin')]
  protected string $files2OriginPort = '32222';

  /**
   * Names of the deployment types.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_DEPLOY_TYPES', 'Deployment types. The Lagoon login host is scanned when they include lagoon')]
  protected array $deployTypes = [];

  #[Setting('VORTEX_DEPLOY_LAGOON_INSTANCE_HOSTNAME', 'SSH host that the Lagoon CLI logs in through to deploy')]
  protected string $deployLagoonHost = 'token.amazeeio.cloud';

  #[Setting('VORTEX_DEPLOY_LAGOON_INSTANCE_PORT', 'SSH port that the Lagoon CLI logs in through to deploy')]
  protected string $deployLagoonPort = '22';

  #[Setting('VORTEX_DEPLOY_ARTIFACT_GIT_REMOTE', 'Remote repository that artifacts are pushed to')]
  protected string $artifactRemote = '';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('hosts', InputArgument::IS_ARRAY, 'More hosts to scan, each as host or host:port');
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('print-known-hosts', 'Print the SSH host keys', $this->printKnownHosts(...));
  }

  /**
   * Scans every host and prints the keys that were read.
   *
   * It fails after the last host if any of them gave no keys.
   */
  protected function printKnownHosts(): void {
    $this->requireProgram('ssh-keyscan');
    $this->requireProgram('ssh-keygen');

    $hosts = $this->findHosts();

    if ($hosts === []) {
      throw new \RuntimeException('No SSH hosts to scan. Pass them as arguments: vortex print ssh-known-hosts host[:port] ...');
    }

    $known_hosts = [];
    $problems = [];

    foreach ($hosts as [$host, $port]) {
      try {
        $lines = $this->scan($host, $port);
      }
      catch (\RuntimeException $exception) {
        $problems[] = $exception->getMessage();

        continue;
      }

      foreach ($lines as $line) {
        $fingerprint = trim($this->capture(['ssh-keygen', '-l', '-f', '-'], $line . "\n")->getOutput());
        $this->printNote($fingerprint === '' ? 'Unable to read the fingerprint of: ' . $line : $fingerprint);
        $known_hosts[] = $line;
      }
    }

    if ($known_hosts === []) {
      throw new \RuntimeException(implode("\n", $problems));
    }

    $this->printNote('Check each fingerprint against the ones the hosting provider publishes.');
    $this->printNote($problems === [] ? 'Then set this value as VORTEX_SSH_KNOWN_HOSTS in CI:' : 'This value is incomplete. Add the keys of the missing hosts before you set it as VORTEX_SSH_KNOWN_HOSTS in CI:');
    $this->output->writeln('');
    $this->output->writeln(implode('\n', $known_hosts), OutputInterface::OUTPUT_RAW);
    $this->output->writeln('');

    if ($problems !== []) {
      $problems[] = 'The printed value of VORTEX_SSH_KNOWN_HOSTS is incomplete.';

      throw new \RuntimeException(implode("\n", $problems));
    }
  }

  /**
   * Finds the hosts to scan.
   *
   * @return array<string, array{string, string}>
   *   The host and the port of each, without repeats.
   */
  protected function findHosts(): array {
    $entries = [];

    if ($this->hosting === 'lagoon') {
      $entries[] = $this->lagoonHost . ':' . $this->lagoonPort;
      $entries[] = $this->lagoonLoginHost . ':' . $this->lagoonLoginPort;
    }

    if ($this->dbOrigin === 'lagoon') {
      $entries[] = $this->dbOriginHost . ':' . $this->dbOriginPort;
    }

    if ($this->filesOrigin === 'lagoon') {
      $entries[] = $this->filesOriginHost . ':' . $this->filesOriginPort;
    }

    if ($this->db2Origin === 'lagoon') {
      $entries[] = $this->db2OriginHost . ':' . $this->db2OriginPort;
    }

    if ($this->files2Origin === 'lagoon') {
      $entries[] = $this->files2OriginHost . ':' . $this->files2OriginPort;
    }

    if (in_array('lagoon', $this->deployTypes, TRUE)) {
      $entries[] = $this->deployLagoonHost . ':' . $this->deployLagoonPort;
    }

    // The remote is 'ssh://[user@]host[:port]/path' or '[user@]host:path'.
    // Other remotes do not connect over SSH.
    if (preg_match('#^ssh://(?:[^@/]+@)?([^/]+)#', $this->artifactRemote, $matches) === 1 || preg_match('#^(?:[^@/:]+@)?([^@/:]+):(?!//)#', $this->artifactRemote, $matches) === 1) {
      $entries[] = $matches[1];
    }

    $hosts = [];

    foreach ([...$entries, ...array_filter((array) $this->input->getArgument('hosts'), is_string(...))] as $entry) {
      [$host, $port] = explode(':', $entry, 2) + [1 => '22'];
      $hosts[$host . ':' . $port] = [$host, $port];
    }

    return $hosts;
  }

  /**
   * Reads the keys of a host.
   *
   * @param string $host
   *   The host.
   * @param string $port
   *   The port.
   *
   * @return list<string>
   *   The 'known_hosts' entries.
   */
  protected function scan(string $host, string $port): array {
    $this->output->writeln(sprintf('Scanning SSH host keys of %s on port %s.', $host, $port), OutputInterface::OUTPUT_RAW);

    $process = $this->capture(['ssh-keyscan', '-p', $port, $host]);
    $lines = $this->splitLines($process->getOutput());

    if ($lines === []) {
      // The same error is reported once for each type of key. A host that does
      // not answer in time causes no error.
      $errors = array_unique(array_map(Report::clean(...), $this->splitLines($process->getErrorOutput())));
      $reason = $errors === [] ? 'ssh-keyscan reported no error, so the host probably did not answer in time.' : implode('; ', $errors);

      throw new \RuntimeException(sprintf('Unable to read SSH host keys of %s on port %s: %s', $host, $port, $reason));
    }

    return $lines;
  }

  /**
   * Splits what 'ssh-keyscan' printed into lines, without its comments.
   *
   * @param string $output
   *   The output.
   *
   * @return list<string>
   *   The lines that are not empty.
   */
  protected function splitLines(string $output): array {
    return array_values(array_filter(array_map(trim(...), explode("\n", $output)), static fn(string $line): bool => $line !== '' && !str_starts_with($line, '#')));
  }

}
