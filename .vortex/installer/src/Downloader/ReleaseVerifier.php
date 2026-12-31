<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Downloader;

/**
 * Verify the signed checksums of the files of a Vortex release.
 *
 * 'verify-release.php' loads this class without Composer, so it must not use
 * any other class of the installer or of a package.
 */
class ReleaseVerifier {

  /**
   * The fingerprint of the primary key of the Vortex signing key.
   *
   * 'gpg --verify' accepts a signature by any key in the keyring, so the
   * signature must come from this key.
   */
  const SIGNING_KEY_FINGERPRINT = 'BE1972E4A3147C3DC47CA41910EA19916EE32196';

  /**
   * The keys.openpgp.org URL of a public key, by its fingerprint.
   */
  const KEY_URL_TEMPLATE = 'https://keys.openpgp.org/vks/v1/by-fingerprint/%s';

  const CHECKSUMS_FILE = 'SHA256SUMS';

  const SIGNATURE_FILE = 'SHA256SUMS.asc';

  /**
   * Constructs a new ReleaseVerifier instance.
   *
   * @param string $fingerprint
   *   The fingerprint of the primary key that must have made the signature.
   */
  public function __construct(
    protected string $fingerprint = self::SIGNING_KEY_FINGERPRINT,
  ) {
  }

  /**
   * Get the fingerprint of the key that must have made the signature.
   */
  public function getFingerprint(): string {
    return $this->fingerprint;
  }

  /**
   * Get the URL of the armored public key.
   */
  public function getKeyUrl(): string {
    return sprintf(self::KEY_URL_TEMPLATE, $this->fingerprint);
  }

  /**
   * Verify the signature of 'SHA256SUMS'.
   *
   * @param string $dir
   *   The directory that holds 'SHA256SUMS' and 'SHA256SUMS.asc'.
   * @param string $public_key
   *   The URL or the path of the armored public key of the signing key.
   *
   * @throws \RuntimeException
   *   When a file is missing, the key can't be read or the signature is not by
   *   the key.
   */
  public function verifySignature(string $dir, string $public_key): void {
    foreach ([self::CHECKSUMS_FILE, self::SIGNATURE_FILE] as $file) {
      if (!is_file($dir . '/' . $file)) {
        throw new \RuntimeException(sprintf('%s/%s does not exist.', $dir, $file));
      }
    }

    $armored = @file_get_contents($public_key, FALSE, stream_context_create(['http' => ['timeout' => 30]]));

    if ($armored === FALSE || $armored === '') {
      throw new \RuntimeException(sprintf('Could not fetch the Vortex signing key %s from %s.', $this->fingerprint, $public_key));
    }

    // 'gpgv' checks the signature against a keyring that holds only the public
    // key, with no keyring of the user and no 'gpg-agent'. It looks for a
    // keyring named without a slash in its home and reads a drive letter as the
    // scheme of a URL, so it runs in the directory and reads './<keyring>'.
    $key = realpath($dir) . '/.verify-release-key.asc';
    $keyring = realpath($dir) . '/.verify-release-keyring.gpg';

    try {
      file_put_contents($key, $armored);

      $dearmor = ['gpg', '--batch', '--yes', '--output', $keyring, '--dearmor', $key];
      [$dearmor_code, , $dearmor_error] = $this->run($dearmor);

      if ($dearmor_code !== 0) {
        throw new \RuntimeException(sprintf('gpg could not read the public key from %s: %s', $public_key, trim($dearmor_error)));
      }

      // Only the status lines on the standard output are parsed, because the
      // standard error holds text that the keys supply, such as user IDs.
      $files = [self::SIGNATURE_FILE, self::CHECKSUMS_FILE];
      $gpgv = ['gpgv', '--status-fd', '1', '--keyring', './' . basename($keyring), ...$files];
      [$verify_code, $status, $verify_error] = $this->run($gpgv, $dir);
    }
    finally {
      foreach ([$key, $keyring] as $file) {
        if (is_file($file)) {
          unlink($file);
        }
      }
    }

    if (!$this->isSigned($status)) {
      throw new \RuntimeException(sprintf('%s/SHA256SUMS is not signed by the Vortex signing key %s. gpgv exited with %d: %s', $dir, $this->fingerprint, $verify_code, trim($verify_error)));
    }
  }

  /**
   * Check whether the status output of 'gpgv' holds a valid signature.
   *
   * A 'VALIDSIG' line names the key that made the signature, then the primary
   * key of that key last, so a signature by a subkey passes too.
   *
   * gpg prints 'VALIDSIG' for a signature by a revoked key too, after a
   * 'REVKEYSIG' line, so any 'REVKEYSIG' line fails the check. A signature by
   * an expired key passes, so the releases signed before the expiry still
   * verify.
   *
   * A 'PLAINTEXT' line means the signature file carried its own signed data
   * instead of a detached signature, so 'SHA256SUMS' on disk was not the file
   * checked, and the check fails.
   *
   * @param string $status
   *   The output of 'gpgv --status-fd 1'.
   *
   * @return bool
   *   TRUE when a valid signature names the fingerprint.
   */
  public function isSigned(string $status): bool {
    $signed = FALSE;

    foreach (explode("\n", $status) as $line) {
      $fields = explode(' ', trim($line));

      if (count($fields) < 2 || $fields[0] !== '[GNUPG:]') {
        continue;
      }

      if ($fields[1] === 'REVKEYSIG' || $fields[1] === 'PLAINTEXT') {
        return FALSE;
      }

      if ($fields[1] === 'VALIDSIG' && count($fields) >= 3 && ($fields[2] === $this->fingerprint || end($fields) === $this->fingerprint)) {
        $signed = TRUE;
      }
    }

    return $signed;
  }

  /**
   * Read the checksums that 'SHA256SUMS' in a directory lists.
   *
   * @param string $dir
   *   The directory that holds 'SHA256SUMS'.
   *
   * @return array<string, string>
   *   The checksums, keyed by file name.
   *
   * @throws \RuntimeException
   *   When a line is malformed or a file is listed twice.
   */
  public function readChecksums(string $dir): array {
    $checksums = [];

    foreach (explode("\n", trim((string) file_get_contents($dir . '/' . self::CHECKSUMS_FILE))) as $line) {
      // A name with a slash could point outside the directory.
      if (!preg_match('/^([0-9a-f]{64}) [ *]([^\/]+)$/', $line, $matches) || in_array($matches[2], ['.', '..'], TRUE)) {
        throw new \RuntimeException(sprintf('SHA256SUMS holds a line that is not a checksum of a file in the directory: "%s".', $line));
      }

      if (isset($checksums[$matches[2]])) {
        throw new \RuntimeException(sprintf('SHA256SUMS lists %s more than once.', $matches[2]));
      }

      $checksums[$matches[2]] = $matches[1];
    }

    return $checksums;
  }

  /**
   * Verify a file against its checksum.
   *
   * @param string $dir
   *   The directory that holds the file.
   * @param string $file
   *   The file name.
   * @param string $checksum
   *   The expected SHA-256 checksum.
   *
   * @throws \RuntimeException
   *   When the file is missing or does not match.
   */
  public function verifyChecksum(string $dir, string $file, string $checksum): void {
    if (!is_file($dir . '/' . $file)) {
      throw new \RuntimeException(sprintf('%s/%s, listed in SHA256SUMS, does not exist.', $dir, $file));
    }

    if (hash_file('sha256', $dir . '/' . $file) !== $checksum) {
      throw new \RuntimeException(sprintf('%s/%s does not match its checksum in SHA256SUMS.', $dir, $file));
    }
  }

  /**
   * Run a command.
   *
   * @param list<string> $command
   *   The command and its arguments.
   * @param string|null $cwd
   *   The working directory of the command, or NULL for the current one.
   *
   * @return array{0: int, 1: string, 2: string}
   *   The exit code, the standard output and the standard error.
   */
  protected function run(array $command, ?string $cwd = NULL): array {
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);

    // @codeCoverageIgnoreStart
    if (!is_resource($process)) {
      return [1, '', sprintf('%s could not be started.', $command[0])];
    }
    // @codeCoverageIgnoreEnd
    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $stdout, $stderr];
  }

}
