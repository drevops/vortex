<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Names of the code images that CI jobs hand to each other.
 *
 * 1 repository holds the images of every service. A run tag names an image of
 * 1 push and says when it was sent. A branch tag names the newest image of a
 * branch, which the next build uses as its layer cache.
 */
class CodeImages {

  /**
   * Hours that an image without a branch tag is kept.
   */
  const KEEP_HOURS = 24;

  /**
   * Pattern of a run tag: the time, a part of the image's ID and the service.
   */
  const RUN_TAG = '/^run\.(?<time>\d{8}-\d{6})\.[a-f0-9]{12}\.[\w.-]+$/D';

  /**
   * Format of the time in a run tag, in UTC.
   */
  const TIME_FORMAT = 'Ymd-His';

  /**
   * Longest tag that a registry accepts.
   */
  const MAX_TAG_LENGTH = 128;

  /**
   * Constructs the names.
   *
   * @param \DrevOps\VortexTooling\ImageReference $repository
   *   The repository. Its tag and digest are not used.
   */
  protected function __construct(public readonly ImageReference $repository) {}

  /**
   * Reads the repository.
   *
   * @param string $value
   *   The repository, starting with the registry's host.
   *
   * @return self
   *   The names.
   *
   * @throws \UnexpectedValueException
   *   If the value is not a repository.
   */
  public static function create(string $value): self {
    $repository = ImageReference::parse($value);

    if (!$repository instanceof ImageReference || $repository->tag !== NULL || $repository->digest !== NULL) {
      throw new \UnexpectedValueException(sprintf('VORTEX_CI_IMAGE_REPOSITORY has to name a repository without a tag, such as ghcr.io/myorg/mysite, but it is "%s".', Redactor::redactUrls($value)));
    }

    return new self($repository);
  }

  /**
   * Gets the image of a service that has the branch tag.
   *
   * @param string $service
   *   The Compose service.
   * @param string $tag
   *   The value of 'VORTEX_CI_IMAGE_TAG', such as a branch.
   *
   * @return \DrevOps\VortexTooling\ImageReference
   *   The image.
   */
  public function getBranchImage(string $service, string $tag): ImageReference {
    // A branch can have a slash, which a tag cannot. The hash keeps 'a/b' and
    // 'a-b' apart, so a branch cannot replace the layer cache of another one.
    $hash = '-' . substr(hash('sha256', $service . "\0" . $tag), 0, 12);
    $name = $service . '-' . preg_replace('/[^A-Za-z0-9_.-]+/', '-', $tag);

    return $this->repository->withTag(substr($name, 0, self::MAX_TAG_LENGTH - strlen($hash)) . $hash);
  }

  /**
   * Gets the image of a service that has the tag of 1 push.
   *
   * @param string $service
   *   The Compose service.
   * @param string $id
   *   The ID of the image on this machine.
   * @param int $time
   *   The time of the push.
   *
   * @return \DrevOps\VortexTooling\ImageReference
   *   The image.
   */
  public function getRunImage(string $service, string $id, int $time): ImageReference {
    $tag = sprintf('run.%s.%s.%s', gmdate(self::TIME_FORMAT, $time), substr((string) preg_replace('/^sha256:/', '', $id), 0, 12), $service);

    return $this->repository->withTag(substr($tag, 0, self::MAX_TAG_LENGTH));
  }

  /**
   * Checks whether an image can be removed from the registry.
   *
   * @param list<string> $tags
   *   Every tag of the image.
   * @param int $now
   *   The current time.
   *
   * @return bool
   *   TRUE if it has only run tags and all of them are too old. FALSE for an
   *   image without tags, because it can be a part of another one.
   */
  public static function isRemovable(array $tags, int $now): bool {
    foreach ($tags as $tag) {
      $time = preg_match(self::RUN_TAG, $tag, $matches) === 1 ? \DateTimeImmutable::createFromFormat('!' . self::TIME_FORMAT, $matches['time'], new \DateTimeZone('UTC')) : FALSE;

      if (!$time instanceof \DateTimeImmutable || $time->getTimestamp() >= $now - self::KEEP_HOURS * 3600) {
        return FALSE;
      }
    }

    return $tags !== [];
  }

  /**
   * Formats the digests for the jobs that pull the images.
   *
   * @param array<string, string> $digests
   *   The digests, keyed by service.
   *
   * @return string
   *   1 line, such as 'cli=sha256:...,webserver=sha256:...'.
   */
  public static function formatDigests(array $digests): string {
    return implode(',', array_map(static fn(string $service, string $digest): string => $service . '=' . $digest, array_keys($digests), $digests));
  }

  /**
   * Reads the digests that a push formatted.
   *
   * @param list<string> $items
   *   The items, such as 'cli=sha256:...'.
   *
   * @return array<string, string>
   *   The digests, keyed by service.
   *
   * @throws \UnexpectedValueException
   *   If an item has another form, or a service has 2 digests.
   */
  public static function parseDigests(array $items): array {
    $digests = [];

    foreach ($items as $item) {
      if (preg_match('/^(?<service>[A-Za-z0-9._-]+)=(?<digest>sha256:[a-f0-9]{64})$/D', $item, $matches) !== 1) {
        throw new \UnexpectedValueException(sprintf('VORTEX_CI_IMAGE_DIGESTS has to list a service and a digest, such as cli=sha256:..., but it has "%s".', $item));
      }

      if (isset($digests[$matches['service']])) {
        throw new \UnexpectedValueException(sprintf('VORTEX_CI_IMAGE_DIGESTS has 2 digests for "%s".', $matches['service']));
      }

      $digests[$matches['service']] = $matches['digest'];
    }

    return $digests;
  }

}
