<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Remote;

/**
 * What an environment says about itself and about the copies it can send.
 */
readonly class CopyOffer {

  /**
   * Key that tells the offer from other output of the environment.
   */
  const KEY = 'vortex-copies';

  /**
   * Constructs the offer.
   *
   * @param string $name
   *   Name of the environment.
   * @param string $type
   *   Type of the environment, such as 'production'.
   * @param string $found
   *   Name of its newest sanitized export, or of the one that was asked for. An
   *   empty string if it does not have it.
   * @param string $new
   *   The name that an export made now would have.
   */
  public function __construct(public string $name, public string $type, public string $found, public string $new) {}

  /**
   * Finds the offer in the output of an environment.
   *
   * @param string $output
   *   The output. The environment's shell can print other lines too.
   *
   * @return self|null
   *   The offer, or NULL if there is none.
   */
  public static function find(string $output): ?self {
    foreach (explode("\n", $output) as $line) {
      $data = str_starts_with($line, '{') ? json_decode($line, TRUE) : NULL;
      $offer = is_array($data) ? $data[self::KEY] ?? NULL : NULL;

      if (!is_array($offer)) {
        continue;
      }

      $read = static fn(string $key): string => is_string($offer[$key] ?? NULL) ? $offer[$key] : '';

      return new self($read('name'), $read('type'), $read('found'), $read('new'));
    }

    return NULL;
  }

  /**
   * Encodes the offer.
   *
   * @return string
   *   JSON in 1 line.
   */
  public function encode(): string {
    return json_encode([self::KEY => get_object_vars($this)], JSON_THROW_ON_ERROR);
  }

  /**
   * Gets the line that goes before the data of a copy.
   *
   * @param string $name
   *   Name of the copy.
   *
   * @return string
   *   The line, with a line break at the end.
   */
  public static function createHeader(string $name): string {
    return json_encode(['vortex-copy' => $name], JSON_THROW_ON_ERROR) . "\n";
  }

}
