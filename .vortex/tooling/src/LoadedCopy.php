<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Name of the copy that a database was loaded from, kept in the database.
 *
 * The table has 1 row. Exports leave the table out.
 */
class LoadedCopy {

  /**
   * The table with the name.
   */
  const TABLE = 'vortex_copy';

  /**
   * Comment of the table while the database still has to be sanitized.
   */
  const PENDING = 'not sanitized yet';

  /**
   * Constructs a loaded copy.
   *
   * @param \Closure $drush
   *   Runs a Drush command with the arguments that it receives, and returns
   *   its standard output.
   */
  public function __construct(protected \Closure $drush) {}

  /**
   * Remembers the name of the copy that was loaded.
   *
   * @param string $name
   *   The name. A file that is not a copy can have any name.
   */
  public function remember(string $name): void {
    // The hexadecimal form needs no escaping in SQL or in a shell.
    $this->query(sprintf('DROP TABLE IF EXISTS %1$s; CREATE TABLE %1$s (name VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL); INSERT INTO %1$s (name) VALUES (CONVERT(0x%2$s USING utf8mb4));', self::TABLE, bin2hex($name)));
  }

  /**
   * Gets the name of the copy that was loaded.
   *
   * @return string|null
   *   The name, or NULL if the database does not remember one.
   */
  public function recall(): ?string {
    if (!str_contains($this->query(sprintf("SHOW TABLES LIKE '%s'", self::TABLE)), self::TABLE)) {
      return NULL;
    }

    $name = trim($this->query(sprintf('SELECT HEX(name) FROM %s', self::TABLE)));

    return $name === '' ? NULL : (string) hex2bin($name);
  }

  /**
   * Marks the remembered copy as sanitized.
   *
   * @param \DrevOps\VortexTooling\Copy $fallback
   *   The copy to remember when the database was not loaded from a copy.
   */
  public function markSanitized(Copy $fallback): void {
    $copy = Copy::parse($this->recall() ?? '') ?? $fallback;

    $this->remember((string) $copy->asSanitized());
  }

  /**
   * Records whether the database still has to be sanitized.
   *
   * The name of the copy has to be remembered first.
   *
   * @param bool $is_pending
   *   Whether it has to be.
   */
  public function setPending(bool $is_pending): void {
    $this->query(sprintf("ALTER TABLE %s COMMENT = '%s'", self::TABLE, $is_pending ? self::PENDING : ''));
  }

  /**
   * Checks whether the database still has to be sanitized.
   *
   * @return bool
   *   TRUE if a command recorded it and did not finish.
   */
  public function isPending(): bool {
    return trim($this->query(sprintf("SELECT table_comment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '%s'", self::TABLE))) === self::PENDING;
  }

  /**
   * Runs a query.
   *
   * @param string $query
   *   The query.
   *
   * @return string
   *   The output.
   */
  protected function query(string $query): string {
    return ($this->drush)('sql:query', $query);
  }

}
