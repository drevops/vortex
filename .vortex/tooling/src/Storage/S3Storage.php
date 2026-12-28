<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Storage;

use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\S3Client;

/**
 * A depot or an origin in an S3 bucket.
 */
class S3Storage extends Storage {

  /**
   * Constructs the storage.
   *
   * @param \DrevOps\VortexTooling\Place $place
   *   The depot.
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(Place $place, protected HttpClient $http) {
    parent::__construct($place);
  }

  /**
   * {@inheritdoc}
   */
  public function listNames(string $prefix = ''): array {
    $root = $this->getPrefix();

    return array_map(static fn(string $key): string => substr($key, strlen($root)), $this->createClient()->listKeys($root . $prefix));
  }

  /**
   * {@inheritdoc}
   */
  public function download(string $name, string $path): void {
    $this->createClient()->download($this->getPrefix() . $name, $path);
  }

  /**
   * {@inheritdoc}
   */
  public function findTime(string $name): ?\DateTimeImmutable {
    return $this->createClient()->findTime($this->getPrefix() . $name);
  }

  /**
   * {@inheritdoc}
   *
   * S3 itself shows an object only when its upload is complete.
   */
  public function upload(string $path, string $name): void {
    $this->createClient()->upload($path, $this->getPrefix() . $name, $this->place->get('STORAGE_CLASS'));
  }

  /**
   * {@inheritdoc}
   */
  public function uploadParts(\Generator $parts, string $name): void {
    $this->createClient()->uploadParts($parts, $this->getPrefix() . $name, $this->place->get('STORAGE_CLASS'));
  }

  /**
   * {@inheritdoc}
   */
  public function remove(string $name): void {
    $this->createClient()->remove($this->getPrefix() . $name);
  }

  /**
   * Gets the beginning of every key in the depot.
   *
   * @return string
   *   The prefix with a slash at the end, or an empty string without one.
   */
  protected function getPrefix(): string {
    $prefix = $this->place->get('PREFIX');

    return $prefix === '' ? '' : rtrim($prefix, '/') . '/';
  }

  /**
   * Creates a client for the depot's bucket.
   *
   * @return \DrevOps\VortexTooling\S3Client
   *   The client.
   */
  protected function createClient(): S3Client {
    return new S3Client($this->http, $this->place->get('BUCKET'), $this->place->get('REGION'), $this->place->get('KEY'), $this->place->get('SECRET'));
  }

}
