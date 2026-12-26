<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * A body of data that is configured and moved on its own.
 *
 * The value is the dataset's word in variable names.
 */
enum Dataset: string {

  case Db = 'DB';
  case Db2 = 'DB2';
  case Files = 'FILES';
  case Files2 = 'FILES2';

  /**
   * Checks whether the dataset is a database.
   *
   * @return bool
   *   TRUE for a database, FALSE for files.
   */
  public function isDatabase(): bool {
    return in_array($this, [self::Db, self::Db2], TRUE);
  }

  /**
   * Gets the unnumbered dataset of a numbered one.
   *
   * @return self|null
   *   The dataset, or NULL if this one has no number.
   */
  public function getUnnumbered(): ?self {
    return match ($this) {
      self::Db2 => self::Db,
      self::Files2 => self::Files,
      default => NULL,
    };
  }

  /**
   * Builds the name of one of the dataset's variables.
   *
   * @param string $suffix
   *   The part after the dataset, such as 'PULL_FROM'.
   *
   * @return string
   *   The variable name.
   */
  public function variable(string $suffix): string {
    return sprintf('VORTEX_%s_%s', $this->value, $suffix);
  }

}
