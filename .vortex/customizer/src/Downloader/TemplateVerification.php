<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Downloader;

/**
 * The result of checking where a downloaded template came from.
 */
final readonly class TemplateVerification {

  /**
   * The template is a commit pinned by an immutable release or a commit ID.
   */
  const string VERIFIED = 'verified';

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
   *   One of the VERIFIED, LOCAL or BYPASSED constants.
   * @param string $message
   *   A sentence that names the anchor, or the reason there was none.
   * @param string|null $commit
   *   The full ID of the verified commit.
   */
  protected function __construct(
    public string $status,
    public string $message,
    public ?string $commit = NULL,
  ) {}

  /**
   * Create the result of a template that matches its pinned commit.
   *
   * @param string $commit
   *   The full commit ID.
   * @param string $anchor
   *   What pinned the commit, such as 'the immutable release 2.0.0'.
   */
  public static function verified(string $commit, string $anchor): self {
    return new self(self::VERIFIED, sprintf('The template is commit %s, pinned by %s.', $commit, $anchor), $commit);
  }

  /**
   * Create the result of a template from a local repository.
   *
   * @param string $repo
   *   The local repository path.
   */
  public static function local(string $repo): self {
    return new self(self::LOCAL, sprintf('The template comes from the local repository "%s", so it is not verified.', $repo));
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
    return new self(self::BYPASSED, sprintf('Installing an unverified template because %s is set: %s.', $bypass, $reason));
  }

  /**
   * Describe the result for the download line.
   */
  public function label(): string {
    return match ($this->status) {
      self::VERIFIED => sprintf('commit %s verified', substr((string) $this->commit, 0, 7)),
      self::LOCAL => 'local repository',
      default => 'not verified',
    };
  }

}
