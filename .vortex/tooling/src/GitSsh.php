<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Symfony\Component\Process\Process;

/**
 * The SSH connection of 1 Git command.
 *
 * The user's own SSH configuration, known hosts and agent stay unchanged.
 */
class GitSsh {

  /**
   * Key types that are accepted without a remark.
   */
  const MODERN_KEYS = ['ED25519', 'ED25519-SK', 'MLDSA44-ED25519'];

  /**
   * Key types that are accepted, but should be replaced.
   */
  const OLDER_KEYS = ['ECDSA', 'ECDSA-SK'];

  /**
   * The key's type, or NULL before it is read.
   */
  protected ?string $keyType = NULL;

  /**
   * Constructs the connection.
   *
   * @param string $command
   *   The SSH command to add the options to, such as 'ssh'.
   * @param string $keyFile
   *   The key file, or an empty string to use the keys in the SSH agent.
   * @param bool $isKeyNamed
   *   Whether the settings name the key. No other key is then offered.
   * @param string $knownHosts
   *   Pinned host keys, as lines of 'known_hosts' or with '\n' between them.
   * @param bool $isHostCheckOff
   *   Whether to connect without verifying the host. Pinned keys come first.
   * @param bool $isLegacyKeyAllowed
   *   Whether to accept RSA and DSA keys, and keys of an unknown type.
   */
  public function __construct(
    protected string $command,
    protected string $keyFile,
    protected bool $isKeyNamed,
    protected string $knownHosts,
    protected bool $isHostCheckOff,
    protected bool $isLegacyKeyAllowed,
  ) {}

  /**
   * Checks whether Git reaches a remote with SSH.
   *
   * @param string $remote
   *   The address of the remote.
   *
   * @return bool
   *   TRUE for 'ssh://host/path' and 'user@host:path'.
   */
  public static function isSshRemote(string $remote): bool {
    return preg_match('#^((git\+)?ssh(\+git)?://|[^/:]+:(?!//))#i', $remote) === 1;
  }

  /**
   * Finds what makes the connection unsafe.
   *
   * @param bool $is_ci
   *   Whether this is CI, where no host is known in advance.
   *
   * @return list<string>
   *   The problems, each naming its variable.
   */
  public function findProblems(bool $is_ci): array {
    $problems = [];
    $is_accepted = $this->keyFile === '' || in_array($this->getKeyType(), [...self::MODERN_KEYS, ...self::OLDER_KEYS], TRUE);

    if (!$is_accepted && !$this->isLegacyKeyAllowed) {
      $problems[] = $this->getKeyType() === ''
        ? sprintf('The type of the SSH key "%s" cannot be read. Add its public key file, or set VORTEX_SSH_ALLOW_LEGACY_KEY=1.', $this->keyFile)
        : sprintf('The SSH key "%s" is a %s key. Replace it with an Ed25519 key, or set VORTEX_SSH_ALLOW_LEGACY_KEY=1 until then.', $this->keyFile, $this->getKeyType());
    }

    // Trusting an unknown host on its first use verifies nothing.
    if ($is_ci && $this->knownHosts === '' && !$this->isHostCheckOff) {
      $problems[] = 'The SSH host keys are not pinned. Set VORTEX_SSH_KNOWN_HOSTS to the known_hosts lines of the Git host, or set VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING=1 to connect without verifying it.';
    }

    // SSH uses the first value of an option, so the pinned keys would be ignored.
    if ($this->knownHosts !== '' && preg_match('/StrictHostKeyChecking|UserKnownHostsFile/i', $this->command) === 1) {
      $problems[] = 'VORTEX_SSH_KNOWN_HOSTS has no effect, because the SSH command of Git sets StrictHostKeyChecking or UserKnownHostsFile. Remove them from GIT_SSH_COMMAND, or from core.sshCommand in the Git configuration.';
    }

    return $problems;
  }

  /**
   * Finds what is accepted, but should be changed.
   *
   * @return list<string>
   *   The warnings.
   */
  public function findWarnings(): array {
    $warnings = [];

    if ($this->keyFile !== '' && !in_array($this->getKeyType(), self::MODERN_KEYS, TRUE)) {
      $warnings[] = sprintf('The SSH key "%s" is %s. Replace it with an Ed25519 key.', $this->keyFile, $this->getKeyType() === '' ? 'of an unknown type' : sprintf('a %s key', $this->getKeyType()));
    }

    if ($this->knownHosts === '' && $this->isHostCheckOff) {
      $warnings[] = 'The SSH host is not verified, because VORTEX_SSH_DISABLE_STRICT_HOST_KEY_CHECKING is set.';
    }

    return $warnings;
  }

  /**
   * Creates the value of GIT_SSH_COMMAND.
   *
   * @param string $directory
   *   A temporary directory for the pinned host keys. It has to exist until
   *   the Git command ends.
   *
   * @return string
   *   The command line, for a shell.
   */
  public function createCommand(string $directory): string {
    $options = [];

    if ($this->keyFile !== '') {
      $options[] = '-i ' . escapeshellarg((string) realpath($this->keyFile));
    }

    if ($this->keyFile !== '' && $this->isKeyNamed) {
      $options[] = '-o IdentitiesOnly=yes';
    }

    if ($this->knownHosts !== '') {
      $file = $directory . '/known_hosts';

      if (file_put_contents($file, stripcslashes($this->knownHosts) . "\n") === FALSE) {
        // @codeCoverageIgnoreStart
        throw new \RuntimeException(sprintf('Cannot write the SSH host keys to "%s".', $file));
        // @codeCoverageIgnoreEnd
      }

      $options[] = '-o StrictHostKeyChecking=yes';
      // SSH splits the value at spaces, unless it has its own quotes.
      $options[] = '-o ' . escapeshellarg(sprintf('UserKnownHostsFile="%s"', $file));
    }
    elseif ($this->isHostCheckOff) {
      $options[] = '-o StrictHostKeyChecking=no';
      $options[] = '-o UserKnownHostsFile=/dev/null';
    }

    return implode(' ', [$this->command, ...$options]);
  }

  /**
   * Reads the type of the key.
   *
   * @return string
   *   The type, such as 'ED25519', or an empty string if it is unknown.
   */
  protected function getKeyType(): string {
    if ($this->keyType === NULL) {
      $process = new Process(['ssh-keygen', '-l', '-f', $this->keyFile]);
      $process->run();

      $this->keyType = preg_match('/\(([^()]+)\)$/', trim($process->getOutput()), $matches) === 1 ? $matches[1] : '';
    }

    return $this->keyType;
  }

}
