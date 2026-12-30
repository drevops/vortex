<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/**
 * Prepares SSH connections to the hosting.
 *
 * The options of the command line come before the person's own SSH
 * configuration, which is never changed.
 */
class SshClient {

  /**
   * Post-quantum key exchange algorithms, in the order of preference.
   */
  const POST_QUANTUM = ['mlkem768x25519-sha256', 'sntrup761x25519-sha512', 'sntrup761x25519-sha512@openssh.com'];

  /**
   * Exit code of the SSH client when the connection itself failed.
   */
  const EXIT_CONNECTION = 255;

  /**
   * Options of every connection, or NULL before the first one.
   *
   * @var list<string>|null
   */
  protected ?array $options = NULL;

  /**
   * Directory with the pinned host keys, or NULL if none are pinned.
   */
  protected ?TemporaryDirectory $directory = NULL;

  /**
   * Constructs the client.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output for warnings.
   * @param string $keyFile
   *   The key file, or an empty string to use the keys in the SSH agent.
   * @param string $knownHosts
   *   Lines of a 'known_hosts' file to pin. A line break can be written as
   *   '\n'. Empty to use the person's own file.
   * @param string $temporaryPath
   *   Writable directory for the pinned host keys.
   * @param bool $canAsk
   *   Whether a person can answer the SSH client's questions.
   * @param bool $isCi
   *   Whether this runs in CI, where no host key is known yet.
   * @param bool $allowsClassicalHandshake
   *   Whether a key exchange that is not post-quantum is accepted.
   * @param bool $allowsLegacyKey
   *   Whether RSA and DSA keys, and keys of an unknown type, are accepted.
   * @param bool $skipsHostKeyCheck
   *   Whether every host key is accepted. Pinned host keys come before this.
   * @param bool $removesAgentKeys
   *   Whether the SSH agent is emptied before the key file is used.
   */
  public function __construct(
    protected OutputInterface $output,
    protected string $keyFile,
    protected string $knownHosts,
    protected string $temporaryPath,
    protected bool $canAsk = FALSE,
    protected bool $isCi = FALSE,
    protected bool $allowsClassicalHandshake = FALSE,
    protected bool $allowsLegacyKey = FALSE,
    protected bool $skipsHostKeyCheck = FALSE,
    protected bool $removesAgentKeys = FALSE,
  ) {}

  /**
   * Gets the command line that runs a command on a host.
   *
   * @param string $address
   *   The user and the host, such as 'user@example.com'.
   * @param string $command
   *   The command, which a shell on the host reads.
   * @param string $port
   *   The port, or an empty string for the usual one.
   *
   * @return list<string>
   *   The program and its arguments.
   */
  public function getCommandLine(string $address, string $command, string $port = ''): array {
    if (preg_match('/^\w[\w.-]*@\w[\w.-]*$/D', $address) !== 1) {
      throw new \RuntimeException(sprintf('"%s" is not an SSH address.', $address));
    }

    $this->options ??= $this->createOptions();

    return ['ssh', ...$this->options, ...($port === '' ? [] : ['-p', $port]), $address, $command];
  }

  /**
   * Checks that the person already has a key of a host.
   *
   * Another program can save an unknown key without asking. The check of the
   * connection accepts a saved key, so this has to run before that program.
   * Only the person's own file counts, because that program can ignore the
   * keys of the machine.
   *
   * @param string $host
   *   The host.
   * @param string $port
   *   The port.
   */
  public function checkHostIsKnown(string $host, string $port): void {
    // The connection uses other keys, or stops by itself in CI.
    if ($this->knownHosts !== '' || $this->skipsHostKeyCheck || $this->isCi) {
      return;
    }

    $name = $port === '22' ? $host : sprintf('[%s]:%s', $host, $port);

    if ($this->run('ssh-keygen', '-F', $name) !== '') {
      return;
    }

    throw new \RuntimeException(sprintf("The SSH host key of %s is not in ~/.ssh/known_hosts. Run 'ssh -p %s %s', compare the fingerprint with the one that your hosting publishes, and accept it. Or set VORTEX_SSH_KNOWN_HOSTS to the host keys.", $name, $port, $host));
  }

  /**
   * Creates the options of every connection.
   *
   * @return list<string>
   *   The options.
   */
  protected function createOptions(): array {
    $settings = [
      'BatchMode=' . ($this->canAsk ? 'no' : 'yes'),
      'ClearAllForwardings=yes',
      'ConnectTimeout=30',
      // A shared connection skips the checks of the key exchange and the host.
      'ControlPath=none',
      'ForwardAgent=no',
      'LogLevel=ERROR',
      // A long step can print nothing for minutes.
      'ServerAliveInterval=30',
      ...$this->getKeyExchange(),
      ...$this->getHostKeys(),
    ];

    $options = ['-T'];

    foreach ($settings as $setting) {
      array_push($options, '-o', $setting);
    }

    return [...$options, ...$this->getKey()];
  }

  /**
   * Gets the settings that require a post-quantum key exchange.
   *
   * A recorded session with a classical key exchange can be decrypted later by
   * a quantum computer.
   *
   * @return list<string>
   *   The settings.
   */
  protected function getKeyExchange(): array {
    if ($this->allowsClassicalHandshake) {
      $this->warn('A classical SSH handshake is accepted, because VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE is set. A recorded session can be decrypted later by a quantum computer.');

      return [];
    }

    $algorithms = $this->findPostQuantum();

    if ($algorithms === []) {
      throw new \RuntimeException('The local SSH client does not support a post-quantum key exchange. Upgrade OpenSSH to 8.5 or later, or set VORTEX_SSH_ALLOW_CLASSICAL_HANDSHAKE=1 to accept a classical handshake.');
    }

    return ['KexAlgorithms=' . implode(',', $algorithms)];
  }

  /**
   * Finds the post-quantum algorithms that the local SSH client supports.
   *
   * @return array<string>
   *   The algorithms, in the order of preference.
   */
  protected function findPostQuantum(): array {
    return array_intersect(self::POST_QUANTUM, array_map(trim(...), explode("\n", $this->run('ssh', '-Q', 'kex'))));
  }

  /**
   * Gets the settings that check the key of the host.
   *
   * @return list<string>
   *   The settings.
   */
  protected function getHostKeys(): array {
    if ($this->knownHosts !== '') {
      $this->directory = new TemporaryDirectory($this->temporaryPath, 'ssh');
      $file = $this->directory->path . '/known_hosts';
      file_put_contents($file, stripcslashes($this->knownHosts) . "\n");

      return [
        'StrictHostKeyChecking=yes',
        sprintf('UserKnownHostsFile="%s"', $file),
        'GlobalKnownHostsFile=/dev/null',
        'VerifyHostKeyDNS=no',
        'NoHostAuthenticationForLocalhost=no',
        // OpenSSH 8.5 added this option together with a post-quantum algorithm.
        // Older clients stop at an unknown option.
        ...($this->findPostQuantum() === [] ? [] : ['KnownHostsCommand=none']),
      ];
    }

    if ($this->skipsHostKeyCheck) {
      $this->warn('Every SSH host key is accepted, because VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING is set.');

      return ['StrictHostKeyChecking=no', 'UserKnownHostsFile=/dev/null'];
    }

    if ($this->isCi) {
      throw new \RuntimeException("SSH host keys are not pinned. Set VORTEX_SSH_KNOWN_HOSTS to the output of 'ahoy print-ssh-known-hosts', or set VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1 to connect without checking host keys.");
    }

    return ['StrictHostKeyChecking=' . ($this->canAsk ? 'ask' : 'yes'), 'UserKnownHostsFile=~/.ssh/known_hosts'];
  }

  /**
   * Gets the options that log in with the key file.
   *
   * @return list<string>
   *   The options.
   */
  protected function getKey(): array {
    if ($this->keyFile === '') {
      return [];
    }

    $this->checkKeyType();

    if ($this->removesAgentKeys) {
      $this->run('ssh-add', '-D');
    }

    // The agent keeps the key, so a passphrase is asked for only once.
    return ['-o', 'IdentitiesOnly=yes', '-o', 'AddKeysToAgent=yes', '-i', $this->keyFile];
  }

  /**
   * Checks that the key has a type that is still safe to use.
   */
  protected function checkKeyType(): void {
    $type = preg_match('/\(([^()]+)\)$/', trim($this->run('ssh-keygen', '-l', '-f', $this->keyFile)), $matches) === 1 ? $matches[1] : '';

    if (in_array($type, ['ED25519', 'ED25519-SK', 'MLDSA44-ED25519'], TRUE)) {
      return;
    }

    if (in_array($type, ['ECDSA', 'ECDSA-SK'], TRUE)) {
      $this->warn(sprintf('The SSH key %s is an %s key. Replace it with an Ed25519 key.', $this->keyFile, $type));

      return;
    }

    $problem = $type === '' ? sprintf('The type of the SSH key %s cannot be read. Add its public key file next to it.', $this->keyFile) : sprintf('The SSH key %s is a %s key. Replace it with an Ed25519 key.', $this->keyFile, $type);

    if (!$this->allowsLegacyKey) {
      throw new \RuntimeException($problem . ' To use it until then, set VORTEX_SSH_ALLOW_LEGACY_KEY=1.');
    }

    $this->warn($problem . ' It is used because VORTEX_SSH_ALLOW_LEGACY_KEY is set.');
  }

  /**
   * Runs a program of the SSH client.
   *
   * @param string ...$command_line
   *   The program and its arguments.
   *
   * @return string
   *   The standard output. Empty if the program failed.
   */
  protected function run(string ...$command_line): string {
    $process = new Process(array_values($command_line));
    $process->run();

    return $process->isSuccessful() ? $process->getOutput() : '';
  }

  /**
   * Prints a warning.
   *
   * @param string $text
   *   The text.
   */
  protected function warn(string $text): void {
    $this->output->writeln(sprintf('<fg=yellow>[WARN] %s</>', OutputFormatter::escape($text)));
  }

}
