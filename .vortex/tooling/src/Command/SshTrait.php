<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\SshClient;
use DrevOps\VortexTooling\SshKey;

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

}
