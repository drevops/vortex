<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Utils;

use AlexSkrypnyk\Str2Name\Str2Name;

class Converter extends Str2Name {

  public static function machineExtended(string $value): string {
    $string = static::strict($value);

    return mb_strtolower(str_replace([' '], '_', $string));
  }

  /**
   * Split the name of a container image into its registry and repository.
   *
   * @param string $image
   *   The name, such as "ghcr.io/org/site-data:latest".
   *
   * @return array{string, string}
   *   The host of the registry and the repository, without a tag.
   */
  public static function containerImageParts(string $image): array {
    $repository = (string) preg_replace('/:[^:\/]*$/', '', $image);
    $host = strstr($repository, '/', TRUE);

    // The first part is a host only if it looks like one. Docker does the same.
    if ($host === FALSE || ($host !== 'localhost' && strpbrk($host, '.:') === FALSE)) {
      return ['docker.io', $repository];
    }

    return [$host, substr($repository, strlen($host) + 1)];
  }

}
