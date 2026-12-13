#!/usr/bin/env php
<?php

/**
 * @file
 * Verify the signed checksums of the Vortex release assets in a directory.
 *
 * Passes when 'SHA256SUMS.asc' is a valid signature of 'SHA256SUMS' by the
 * Vortex signing key, and every file that 'SHA256SUMS' lists is in the
 * directory and matches its checksum. The key comes from keys.openpgp.org.
 *
 * Dependencies: gpg, gpgv
 *
 * Usage:
 * @code
 * php .vortex/installer/verify-release.php <directory>
 * @endcode
 */

declare(strict_types=1);

namespace DrevOps\VortexInstaller\VerifyRelease;

/**
 * The fingerprint of the primary key of the Vortex signing key.
 *
 * 'gpg --verify' accepts a signature by any key in the keyring, so the
 * signature must come from this key.
 */
const SIGNING_KEY_FINGERPRINT = 'BE1972E4A3147C3DC47CA41910EA19916EE32196';

/**
 * The keys.openpgp.org URL of the public half of the Vortex signing key.
 */
const SIGNING_KEY_URL = 'https://keys.openpgp.org/vks/v1/by-fingerprint/' . SIGNING_KEY_FINGERPRINT;

/**
 * Verify the release assets in the directory passed as the first argument.
 *
 * @param array<int, string> $argv
 *   The command line arguments.
 * @param string $public_key
 *   The URL or the path of the armored public key of the signing key.
 * @param string $fingerprint
 *   The fingerprint of the primary key that must have made the signature.
 *
 * @return int
 *   The exit code.
 */
function main(array $argv, string $public_key = SIGNING_KEY_URL, string $fingerprint = SIGNING_KEY_FINGERPRINT): int {
  try {
    verify_release($argv[1] ?? '', $public_key, $fingerprint);
  }
  catch (\RuntimeException $runtime_exception) {
    echo 'Error: ' . $runtime_exception->getMessage() . "\n";

    return 1;
  }

  return 0;
}

/**
 * Verify the signature of 'SHA256SUMS' and the files it lists.
 *
 * @param string $dir
 *   The directory that holds 'SHA256SUMS', 'SHA256SUMS.asc' and the files.
 * @param string $public_key
 *   The URL or the path of the armored public key of the signing key.
 * @param string $fingerprint
 *   The fingerprint of the primary key that must have made the signature.
 *
 * @throws \RuntimeException
 *   When a file is missing, the key can't be fetched, the signature is not by
 *   the key, or a file does not match its checksum.
 */
function verify_release(string $dir, string $public_key, string $fingerprint): void {
  if ($dir === '' || !is_dir($dir)) {
    throw new \RuntimeException('Pass the directory that holds SHA256SUMS and SHA256SUMS.asc.');
  }

  foreach (['SHA256SUMS', 'SHA256SUMS.asc'] as $file) {
    if (!is_file($dir . '/' . $file)) {
      throw new \RuntimeException(sprintf('%s/%s does not exist.', $dir, $file));
    }
  }

  $armored = @file_get_contents($public_key, FALSE, stream_context_create(['http' => ['timeout' => 30]]));

  if ($armored === FALSE || $armored === '') {
    throw new \RuntimeException(sprintf('Could not fetch the Vortex signing key %s from %s.', $fingerprint, $public_key));
  }

  // 'gpgv' checks the signature against a keyring that holds only the public
  // key, with no keyring of the user and no 'gpg-agent'. It looks for a
  // keyring named without a slash in its home and reads a drive letter as the
  // scheme of a URL, so it runs in the directory and reads './<keyring>'.
  $key = realpath($dir) . '/.verify-release-key.asc';
  $keyring = realpath($dir) . '/.verify-release-keyring.gpg';

  try {
    file_put_contents($key, $armored);

    [$dearmor_code, , $dearmor_error] = run(['gpg', '--batch', '--yes', '--output', $keyring, '--dearmor', $key]);

    if ($dearmor_code !== 0) {
      throw new \RuntimeException(sprintf('gpg could not read the public key from %s: %s', $public_key, trim($dearmor_error)));
    }

    // Only the status lines on the standard output are parsed, because the
    // standard error holds text that the keys supply, such as user IDs.
    $gpgv = ['gpgv', '--status-fd', '1', '--keyring', './' . basename($keyring), 'SHA256SUMS.asc', 'SHA256SUMS'];
    [$verify_code, $status, $verify_error] = run($gpgv, $dir);
  }
  finally {
    foreach ([$key, $keyring] as $file) {
      if (is_file($file)) {
        unlink($file);
      }
    }
  }

  if (!is_signed_by($status, $fingerprint)) {
    throw new \RuntimeException(sprintf('%s/SHA256SUMS is not signed by the Vortex signing key %s. gpgv exited with %d: %s', $dir, $fingerprint, $verify_code, trim($verify_error)));
  }

  echo sprintf('SHA256SUMS is signed by the Vortex signing key %s.', $fingerprint) . "\n";

  foreach (verify_checksums($dir) as $file) {
    echo sprintf('%s: OK', $file) . "\n";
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
 * @param string $fingerprint
 *   The fingerprint of the primary key.
 *
 * @return bool
 *   TRUE when a valid signature names the fingerprint.
 */
function is_signed_by(string $status, string $fingerprint): bool {
  $signed = FALSE;

  foreach (explode("\n", $status) as $line) {
    $fields = explode(' ', trim($line));

    if (count($fields) < 2 || $fields[0] !== '[GNUPG:]') {
      continue;
    }

    if ($fields[1] === 'REVKEYSIG' || $fields[1] === 'PLAINTEXT') {
      return FALSE;
    }

    if ($fields[1] === 'VALIDSIG' && count($fields) >= 3 && ($fields[2] === $fingerprint || end($fields) === $fingerprint)) {
      $signed = TRUE;
    }
  }

  return $signed;
}

/**
 * Verify every file that 'SHA256SUMS' in a directory lists.
 *
 * @param string $dir
 *   The directory that holds 'SHA256SUMS' and the files.
 *
 * @return array<int, string>
 *   The names of the verified files.
 *
 * @throws \RuntimeException
 *   When a line is malformed, a file is missing or does not match.
 */
function verify_checksums(string $dir): array {
  $verified = [];

  foreach (explode("\n", trim((string) file_get_contents($dir . '/SHA256SUMS'))) as $line) {
    // A name with a slash could point outside the directory.
    if (!preg_match('/^([0-9a-f]{64}) [ *]([^\/]+)$/', $line, $matches) || in_array($matches[2], ['.', '..'], TRUE)) {
      throw new \RuntimeException(sprintf('SHA256SUMS holds a line that is not a checksum of a file in the directory: "%s".', $line));
    }

    [, $checksum, $file] = $matches;

    if (!is_file($dir . '/' . $file)) {
      throw new \RuntimeException(sprintf('%s/%s, listed in SHA256SUMS, does not exist.', $dir, $file));
    }

    if (hash_file('sha256', $dir . '/' . $file) !== $checksum) {
      throw new \RuntimeException(sprintf('%s/%s does not match its checksum in SHA256SUMS.', $dir, $file));
    }

    $verified[] = $file;
  }

  return $verified;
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
function run(array $command, ?string $cwd = NULL): array {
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

// PHPUnit loads this file to call main() directly, so it runs only outside it.
// @codeCoverageIgnoreStart
if (!class_exists('PHPUnit\Framework\TestCase')) {
  exit(main(array_values(array_map(strval(...), (array) ($_SERVER['argv'] ?? [])))));
}
// @codeCoverageIgnoreEnd
