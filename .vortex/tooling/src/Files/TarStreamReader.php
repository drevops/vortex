<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Files;

/**
 * Reads the files in a tar archive while it arrives.
 */
class TarStreamReader extends TarReader {

  /**
   * The parts of the archive that were not read yet.
   */
  protected \Generator $parts;

  /**
   * Constructs the reader.
   *
   * @param \Closure $open
   *   Returns a generator with the parts of the archive, not compressed.
   */
  public function __construct(protected \Closure $open) {
    parent::__construct('');
  }

  /**
   * {@inheritdoc}
   */
  protected function open(): void {
    $this->parts = ($this->open)();
  }

  /**
   * {@inheritdoc}
   */
  protected function close(): void {
    unset($this->parts);
  }

  /**
   * {@inheritdoc}
   */
  protected function readPart(): string {
    while ($this->parts->valid()) {
      $data = $this->parts->current();
      $this->parts->next();

      if (is_string($data) && $data !== '') {
        return $data;
      }
    }

    return '';
  }

}
