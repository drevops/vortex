<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Hosting;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Remote\Report;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\SshClient;
use DrevOps\VortexTooling\SshKey;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/**
 * Connects a command to the project's environments over SSH.
 *
 * The command has to use EnvironmentsTrait too, which declares the login of
 * Lagoon.
 */
trait SshTrait {

  #[Setting('VORTEX_HOSTING_ACQUIA_SSH_FILE', 'SSH key file for Acquia. Unset, the first of ~/.ssh/id_ed25519, id_ecdsa and id_rsa that exists. Empty, the keys in the SSH agent')]
  protected ?string $acquiaSshFile = NULL;

  #[Setting('VORTEX_HOSTING_ACQUIA_SSH_FINGERPRINT', 'Fingerprint of an SSH key for Acquia that the CI provider installed')]
  protected string $acquiaSshFingerprint = '';

  #[Setting('VORTEX_SSH_KNOWN_HOSTS', 'SSH host keys to pin, as lines of a known_hosts file. Empty to use ~/.ssh/known_hosts')]
  protected string $sshKnownHosts = '';

  #[Setting('VORTEX_SSH_REMOVE_ALL_KEYS', 'Remove every key from the SSH agent before the key file is used', secret: FALSE)]
  protected bool $sshRemoveAllKeys = FALSE;

  #[Setting('VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE', 'Accept an SSH server without a post-quantum key exchange')]
  protected bool $sshAllowClassicalHandshake = FALSE;

  #[Setting('VORTEX_SSH_ALLOW_LEGACY_KEY', 'Accept an RSA or DSA key, and a key whose type cannot be read', secret: FALSE)]
  protected bool $sshAllowLegacyKey = FALSE;

  #[Setting('VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING', 'Accept every SSH host key when none are pinned', secret: FALSE)]
  protected bool $sshDisableHostKeyChecking = FALSE;

  /**
   * The SSH client, or NULL before the first connection.
   */
  protected ?SshClient $ssh = NULL;

  /**
   * Creates the SSH client.
   *
   * @param string|null $key_file
   *   The configured key file.
   * @param string $fingerprint
   *   The configured fingerprint.
   * @param string $temporary_path
   *   Writable directory for temporary files.
   *
   * @return \DrevOps\VortexTooling\SshClient
   *   The client.
   */
  protected function createSshClient(?string $key_file, string $fingerprint, string $temporary_path): SshClient {
    return new SshClient(
      $this->output,
      SshKey::find($key_file, $fingerprint, (string) getenv('HOME')),
      $this->sshKnownHosts,
      $temporary_path,
      canAsk: $this->hasTerminal(),
      isCi: Location::detect($this->variables->all()) === Location::Ci,
      allowsClassicalHandshake: $this->sshAllowClassicalHandshake,
      allowsLegacyKey: $this->sshAllowLegacyKey,
      skipsHostKeyCheck: $this->sshDisableHostKeyChecking,
      removesAgentKeys: $this->sshRemoveAllKeys,
    );
  }

  /**
   * Gets the SSH client for the project's hosting.
   *
   * @return \DrevOps\VortexTooling\SshClient
   *   The client, which is the same for every connection.
   */
  protected function getSshClient(): SshClient {
    return $this->ssh ??= $this->getHosting() === Hosting::Lagoon
      ? $this->createSshClient($this->lagoonSshFile, $this->lagoonSshFingerprint, $this->lagoonCliPath)
      : $this->createSshClient($this->acquiaSshFile, $this->acquiaSshFingerprint, $this->acquiaCliPath);
  }

  /**
   * Checks the keys of Lagoon's SSH hosts before the Lagoon CLI runs.
   *
   * The CLI saves an unknown key of the host that it logs in through, which can
   * be the host of the environments too.
   */
  protected function checkHostBeforeCli(): void {
    if ($this->getHosting() === Hosting::Lagoon) {
      $this->getSshClient()->checkHostIsKnown($this->lagoonSshHost, $this->lagoonSshPort);
      $this->getSshClient()->checkHostIsKnown($this->lagoonInstanceHostname, $this->lagoonInstancePort);
    }
  }

  /**
   * Gets the command line that runs 'vortex' in an environment.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param string $command
   *   The command and its arguments. A shell reads them, so they must not have
   *   any characters that it changes.
   *
   * @return list<string>
   *   The SSH client and its arguments.
   */
  protected function getEnvironmentCommandLine(HostingEnvironment $environment, string $command): array {
    $is_lagoon = $this->getHosting() === Hosting::Lagoon;

    // The client checks the address, so the user is safe in a shell command.
    $dir = $is_lagoon ? '/app' : '/var/www/html/' . strstr($environment->address, '@', TRUE);

    return $this->getSshClient()->getCommandLine($environment->address, sprintf('cd %s && ./vendor/bin/vortex %s', $dir, $command), $is_lagoon ? $this->lagoonSshPort : '');
  }

  /**
   * Runs the SSH client and prints only its errors.
   *
   * @param list<string> $command_line
   *   The SSH client and its arguments.
   * @param string|null $input
   *   The standard input, or NULL for none.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function connectQuietly(array $command_line, ?string $input = NULL): Process {
    $process = new Process($command_line, input: $input, timeout: NULL);
    $process->run();

    foreach (array_filter(explode("\n", $process->getErrorOutput())) as $line) {
      $this->output->writeln(Report::clean($line), OutputInterface::OUTPUT_RAW);
    }

    return $process;
  }

  /**
   * Checks that an environment is the one that the hosting's CLI described.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param string $name
   *   The name that the environment gives itself.
   * @param string $type
   *   The type that the environment gives itself.
   */
  protected function checkIdentity(HostingEnvironment $environment, string $name, string $type): void {
    if ($name !== $environment->name || $type !== $environment->type) {
      throw new \RuntimeException(sprintf('From here, "%s" is a %s environment, but the environment itself says that it is "%s" and of the type %s. Nothing was changed.', $environment->name, $environment->type, Report::clean($name), Report::clean($type)));
    }
  }

  /**
   * Explains why the SSH client did not reach an environment.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param \Symfony\Component\Process\Process $process
   *   The finished SSH client.
   *
   * @return string|null
   *   The explanation, or NULL if the connection itself did not fail.
   */
  protected function explainFailedConnection(HostingEnvironment $environment, Process $process): ?string {
    if ($process->getExitCode() !== SshClient::EXIT_CONNECTION) {
      return NULL;
    }

    $hint = !$process->isOutputDisabled() && str_contains($process->getErrorOutput(), 'no matching key exchange method') ? ' The server has no post-quantum key exchange. Set VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE=1 to accept a classical one.' : '';

    return sprintf('The SSH connection to "%s" (%s) failed.%s', $environment->name, $environment->address, $hint);
  }

}
