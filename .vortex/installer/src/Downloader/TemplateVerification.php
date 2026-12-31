<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Downloader;

/**
 * The result of checking where a downloaded template came from.
 */
final readonly class TemplateVerification {

  /**
   * The template is a checked release package or a pinned commit.
   */
  const string VERIFIED = 'verified';

  /**
   * The template is a commit named in the URI, which no release signs.
   */
  const string UNSIGNED = 'unsigned';

  /**
   * The template comes from a repository on the local disk.
   */
  const string LOCAL = 'local';

  /**
   * The template had nothing to verify it against and a bypass allowed it.
   */
  const string BYPASSED = 'bypassed';

  /**
   * Constructor - use a factory method instead.
   *
   * @param string $status
   *   One of the VERIFIED, UNSIGNED, LOCAL or BYPASSED constants.
   * @param string $message
   *   A sentence that names the anchor, or the reason there was none.
   * @param string $label
   *   The result in a few words, for the download line.
   */
  protected function __construct(
    public string $status,
    public string $message,
    protected string $label,
  ) {}

  /**
   * Create the result of a template that matches its pinned commit.
   *
   * @param string $commit
   *   The full commit ID.
   * @param string $anchor
   *   What pinned the commit, such as 'immutable release 1.43.0'.
   */
  public static function verified(string $commit, string $anchor): self {
    return new self(self::VERIFIED, sprintf('The template is commit %s, pinned by %s.', $commit, $anchor), sprintf('commit %s verified', substr($commit, 0, 7)));
  }

  /**
   * Create the result of a template from a checked release package.
   *
   * @param string $version
   *   The release tag.
   * @param bool $is_signature_checked
   *   Whether the signature was checked, or the checksum only.
   */
  public static function package(string $version, bool $is_signature_checked): self {
    $checked = $is_signature_checked ? 'signature' : 'checksum';

    return new self(self::VERIFIED, sprintf('The template is the package of release %s, verified by its %s.', $version, $checked), sprintf('package %s verified', $checked));
  }

  /**
   * Create the result of a template from a commit named in the URI.
   *
   * @param string $commit
   *   The full commit ID.
   */
  public static function unsigned(string $commit): self {
    return new self(self::UNSIGNED, sprintf('The template is not signed: it comes from commit %s, not from a published release.', $commit), sprintf('commit %s, not signed', substr($commit, 0, 7)));
  }

  /**
   * Create the result of a template from a local repository.
   *
   * @param string $repo
   *   The local repository path.
   */
  public static function local(string $repo): self {
    return new self(self::LOCAL, sprintf('The template comes from the local repository "%s", so it is not verified.', $repo), 'local repository');
  }

  /**
   * Create the result of an unverifiable template that a bypass allowed.
   *
   * @param string $reason
   *   Why the template could not be verified.
   * @param string $bypass
   *   The option or variable that allowed it.
   */
  public static function bypassed(string $reason, string $bypass): self {
    return new self(self::BYPASSED, sprintf('Installing an unverified template because %s is set: %s.', $bypass, $reason), 'not verified');
  }

  /**
   * Check whether the message must be shown as a warning.
   */
  public function needsWarning(): bool {
    return $this->status === self::UNSIGNED || $this->status === self::BYPASSED;
  }

  /**
   * Describe the result for the download line.
   */
  public function label(): string {
    return $this->label;
  }

}
