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

use DrevOps\VortexInstaller\Downloader\ReleaseVerifier;

// The release workflow runs this script without Composer dependencies.
require_once __DIR__ . '/src/Downloader/ReleaseVerifier.php';

/**
 * Verify the release assets in the directory passed as the first argument.
 *
 * @param array<int, string> $argv
 *   The command line arguments.
 * @param \DrevOps\VortexInstaller\Downloader\ReleaseVerifier $verifier
 *   The verifier, which holds the fingerprint of the signing key.
 * @param string|null $public_key
 *   The URL or the path of the armored public key of the signing key, or NULL
 *   for its keys.openpgp.org URL.
 *
 * @return int
 *   The exit code.
 */
function main(array $argv, ReleaseVerifier $verifier = new ReleaseVerifier(), ?string $public_key = NULL): int {
  try {
    verify_release($argv[1] ?? '', $verifier, $public_key ?? $verifier->getKeyUrl());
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
 * @param \DrevOps\VortexInstaller\Downloader\ReleaseVerifier $verifier
 *   The verifier, which holds the fingerprint of the signing key.
 * @param string $public_key
 *   The URL or the path of the armored public key of the signing key.
 *
 * @throws \RuntimeException
 *   When a file is missing, the key can't be fetched, the signature is not by
 *   the key, or a file does not match its checksum.
 */
function verify_release(string $dir, ReleaseVerifier $verifier, string $public_key): void {
  if ($dir === '' || !is_dir($dir)) {
    throw new \RuntimeException('Pass the directory that holds SHA256SUMS and SHA256SUMS.asc.');
  }

  $verifier->verifySignature($dir, $public_key);
  echo sprintf('SHA256SUMS is signed by the Vortex signing key %s.', $verifier->getFingerprint()) . "\n";

  foreach ($verifier->readChecksums($dir) as $file => $checksum) {
    $verifier->verifyChecksum($dir, $file, $checksum);
    echo sprintf('%s: OK', $file) . "\n";
  }
}

// PHPUnit loads this file to call main() directly, so it runs only outside it.
// @codeCoverageIgnoreStart
if (!class_exists('PHPUnit\Framework\TestCase')) {
  exit(main(array_values(array_map(strval(...), (array) ($_SERVER['argv'] ?? [])))));
}
// @codeCoverageIgnoreEnd
