<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\HostingCli;

/**
 * A database dump or backup that the hosting made and keeps.
 */
readonly class HostingDump {

  /**
   * Constructs the dump.
   *
   * @param string $id
   *   The ID of the backup, or of the task that made the dump.
   * @param \DateTimeImmutable $time
   *   The time when it was made.
   */
  public function __construct(public string $id, public \DateTimeImmutable $time) {}

  /**
   * Reads a time that a hosting gives.
   *
   * @param mixed $time
   *   The time. Without a time zone, it is in UTC.
   *
   * @return \DateTimeImmutable|null
   *   The time, or NULL if it is not one.
   */
  public static function parseTime(mixed $time): ?\DateTimeImmutable {
    if (!is_string($time) || preg_match('/^\d{4}-\d{2}-\d{2}/', $time) !== 1) {
      return NULL;
    }

    try {
      return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }
    catch (\Exception) {
      return NULL;
    }
  }

}
