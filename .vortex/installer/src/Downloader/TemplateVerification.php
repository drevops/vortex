<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Downloader;

/**
 * The result of checking a downloaded template archive against a checksum.
 */
final readonly class TemplateVerification {

  /**
   * Constructor - use a factory method instead.
   *
   * @param bool $verified
   *   Whether the archive matched an expected checksum.
   * @param string $message
   *   A sentence that names the checksum or the reason there was none.
   */
  protected function __construct(
    public bool $verified,
    public string $message,
  ) {}

  /**
   * Create the result of an archive that matched its checksum.
   *
   * @param string $source
   *   What the checksum came from.
   */
  public static function verified(string $source): self {
    return new self(TRUE, sprintf('The template matches the checksum of %s.', $source));
  }

  /**
   * Create the result of an archive that had no checksum to match.
   *
   * @param string $reason
   *   Why no checksum was available.
   */
  public static function unverified(string $reason): self {
    return new self(FALSE, sprintf("The template isn't verified: %s. Set %s to the SHA-256 checksum of the archive to verify it.", $reason, RepositoryDownloader::ENV_TEMPLATE_SHA256));
  }

}
