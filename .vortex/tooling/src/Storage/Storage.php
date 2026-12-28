<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Storage;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Provider;

/**
 * Reads the files in a depot or an origin, and changes the ones in a depot.
 */
abstract class Storage {

  /**
   * Constructs the storage.
   *
   * @param \DrevOps\VortexTooling\Place $place
   *   The depot.
   */
  public function __construct(public readonly Place $place) {}

  /**
   * Creates the storage of a depot.
   *
   * @param \DrevOps\VortexTooling\Place $place
   *   The depot.
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   *
   * @return self|null
   *   The storage, or NULL if the depot's provider does not hold files.
   */
  public static function create(Place $place, HttpClient $http): ?self {
    return match ($place->provider) {
      Provider::Ftp => new FtpStorage($place),
      Provider::S3 => new S3Storage($place, $http),
      default => NULL,
    };
  }

  /**
   * Finds the settings that stop the depot from being used.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  public function findProblems(): array {
    return $this->place->findMissing(TRUE);
  }

  /**
   * Lists the names in the depot.
   *
   * @param string $prefix
   *   The beginning of the names to find. Other names can be included.
   *
   * @return list<string>
   *   The names, without a path.
   */
  abstract public function listNames(string $prefix = ''): array;

  /**
   * Lists the copies of the depot's dataset.
   *
   * @return list<string>
   *   The names. Databases are dumps, and files are archives.
   */
  public function listCopies(): array {
    $dataset = $this->place->dataset;
    $extension = $dataset->isDatabase() ? 'sql' : 'tar.gz';

    return array_values(array_filter($this->listNames(strtolower($dataset->value) . '.'), static function (string $name) use ($dataset, $extension): bool {
      $copy = Copy::parse($name);

      return $copy?->dataset === $dataset && $copy->extension === $extension;
    }));
  }

  /**
   * Downloads a file.
   *
   * @param string $name
   *   The name, as listNames() returned it.
   * @param string $path
   *   Path to save it to.
   */
  abstract public function download(string $name, string $path): void;

  /**
   * Finds out when a file was changed.
   *
   * @param string $name
   *   The name.
   *
   * @return \DateTimeImmutable|null
   *   The time, or NULL if the server does not say. A file that cannot be found
   *   throws, when the server tells.
   */
  abstract public function findTime(string $name): ?\DateTimeImmutable;

  /**
   * Uploads a file, which gets its name only when it is complete.
   *
   * @param string $path
   *   Path of the file.
   * @param string $name
   *   The name in the depot. A file that has it already is replaced.
   */
  abstract public function upload(string $path, string $name): void;

  /**
   * Uploads data while it arrives, without saving it on this machine.
   *
   * The file gets its name only when all of the data has arrived.
   *
   * @param \Generator<int, string> $parts
   *   The data. An exception it throws stops the upload, and is thrown again.
   * @param string $name
   *   The name in the depot. A file that has it already is replaced.
   */
  abstract public function uploadParts(\Generator $parts, string $name): void;

  /**
   * Removes a file.
   *
   * @param string $name
   *   The name, as listNames() returned it.
   */
  abstract public function remove(string $name): void;

}
