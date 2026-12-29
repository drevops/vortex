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
   * Gets the word for the dataset in command names and in names of copies.
   *
   * @return string
   *   The word, such as 'db2'.
   */
  public function getName(): string {
    return strtolower($this->value);
  }

  /**
   * Describes the dataset for a person.
   *
   * @return string
   *   The description, such as 'migration database'.
   */
  public function describe(): string {
    return match ($this) {
      self::Db => 'database',
      self::Db2 => 'migration database',
      self::Files => 'files',
      self::Files2 => 'migration files',
    };
  }

  /**
   * Gets the variable with the directory for the copies of the dataset.
   *
   * @return string
   *   The variable name. Copies of files are kept with those of their database.
   */
  public function getCopiesVariable(): string {
    return ($this->getUnnumbered() instanceof self ? self::Db2 : self::Db)->variable('DIR');
  }

  /**
   * Gets the profile that 'sanitizer' uses for the dataset.
   *
   * @return string
   *   The name of the profile in 'sanitizer.yml'.
   */
  public function getProfile(): string {
    return $this->getUnnumbered() instanceof self ? 'migration' : 'site';
  }

  /**
   * Gets the key of the database's connection in Drupal's settings.
   *
   * @return string
   *   The key.
   */
  public function getConnection(): string {
    return $this === self::Db2 ? 'migrate' : 'default';
  }

  /**
   * Gets the Compose service that runs the database.
   *
   * @return string
   *   The service.
   */
  public function getService(): string {
    return $this === self::Db2 ? 'database2' : 'database';
  }

  /**
   * Builds the name of a variable that the site reads the login from.
   *
   * @param string $suffix
   *   The part after the database, such as 'HOST'.
   *
   * @return string
   *   The variable name.
   */
  public function loginVariable(string $suffix): string {
    return strtoupper($this->getService()) . '_' . $suffix;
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
