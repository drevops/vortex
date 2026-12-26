<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Name of a container image, such as 'ghcr.io/myorg/mysite-database:latest'.
 *
 * Docker Hub's short names get their full form, so 2 names of the same image
 * are equal.
 */
class ImageReference implements \Stringable {

  /**
   * Host of Docker Hub, which a name can leave out.
   */
  const DOCKER_HUB = 'docker.io';

  /**
   * Tag of a name that has neither a tag nor a digest.
   */
  const LATEST = 'latest';

  /**
   * Pattern of a name.
   */
  const PATTERN = '/^(?<name>[a-zA-Z0-9][a-zA-Z0-9._-]*(?::\d+(?=\/))?(?:\/[a-z0-9]+(?:(?:\.|_{1,2}|-+)[a-z0-9]+)*)*)(?::(?<tag>\w[\w.-]{0,127}))?(?:@(?<digest>sha256:[a-f0-9]{64}))?$/D';

  /**
   * Pattern of an image name without its host.
   */
  const REPOSITORY = '/^[a-z0-9]+(?:(?:\.|_{1,2}|-+)[a-z0-9]+)*(?:\/[a-z0-9]+(?:(?:\.|_{1,2}|-+)[a-z0-9]+)*)*$/D';

  /**
   * Constructs a reference.
   *
   * @param string $host
   *   The registry, such as 'ghcr.io'.
   * @param string $repository
   *   The image name without the host.
   * @param string|null $tag
   *   The tag, or NULL if the name has none.
   * @param string|null $digest
   *   The digest, or NULL if the name has none.
   */
  protected function __construct(
    public readonly string $host,
    public readonly string $repository,
    public readonly ?string $tag,
    public readonly ?string $digest,
  ) {}

  /**
   * Reads a name.
   *
   * @param string $value
   *   The name, optionally with a host, a tag and a digest.
   *
   * @return self|null
   *   The reference, or NULL if an image cannot have this name.
   */
  public static function parse(string $value): ?self {
    if (preg_match(self::PATTERN, $value, $matches, PREG_UNMATCHED_AS_NULL) !== 1) {
      return NULL;
    }

    [$first, $rest] = explode('/', (string) $matches['name'], 2) + [1 => ''];
    // Docker tells a host from an organization in the same way.
    $has_host = $rest !== '' && (strpbrk($first, '.:') !== FALSE || $first === 'localhost');
    $host = $has_host ? strtolower($first) : self::DOCKER_HUB;
    $repository = $has_host ? $rest : (string) $matches['name'];

    if (in_array($host, ['index.docker.io', 'registry-1.docker.io'], TRUE)) {
      $host = self::DOCKER_HUB;
    }

    if ($host === self::DOCKER_HUB && !str_contains($repository, '/')) {
      $repository = 'library/' . $repository;
    }

    return preg_match(self::REPOSITORY, $repository) === 1 ? new self($host, $repository, $matches['tag'], $matches['digest']) : NULL;
  }

  /**
   * Gets the name without a tag and a digest.
   *
   * @return string
   *   The host and the repository.
   */
  public function getName(): string {
    return $this->host . '/' . $this->repository;
  }

  /**
   * Gets the same image with another tag.
   *
   * @param string $tag
   *   The tag.
   *
   * @return self
   *   The reference, without a digest.
   */
  public function withTag(string $tag): self {
    return new self($this->host, $this->repository, $tag, NULL);
  }

  /**
   * Gets the same image by its digest.
   *
   * @param string $digest
   *   The digest.
   *
   * @return self
   *   The reference, without a tag.
   */
  public function withDigest(string $digest): self {
    return new self($this->host, $this->repository, NULL, $digest);
  }

  /**
   * Gets the full name.
   */
  public function __toString(): string {
    if ($this->digest !== NULL) {
      return $this->getName() . '@' . $this->digest;
    }

    return $this->getName() . ':' . ($this->tag ?? self::LATEST);
  }

}
