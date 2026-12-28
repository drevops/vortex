<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\VortexTooling\Decision\Mark;

/**
 * What Docker or a registry says about a database image.
 */
readonly class ImageDetails {

  /**
   * Constructs the details.
   *
   * @param string $id
   *   The ID on this machine, or the digest in a registry.
   * @param list<string> $digests
   *   The digests that registries know the image by.
   * @param \DrevOps\VortexTooling\Copy|null $copy
   *   The copy that the image was made from, or NULL if it does not say.
   * @param \DateTimeImmutable|null $time
   *   When a local image was last tagged, or when a remote one was created.
   *   NULL if it is not known.
   */
  public function __construct(
    public string $id,
    public array $digests,
    public ?Copy $copy,
    public ?\DateTimeImmutable $time,
  ) {}

  /**
   * Gets the mark of the data in the image.
   *
   * @return \DrevOps\VortexTooling\Decision\Mark
   *   The mark. An image that does not say what it holds counts as raw.
   */
  public function getMark(): Mark {
    return $this->copy?->sanitized ? Mark::Sanitized : Mark::Raw;
  }

}
