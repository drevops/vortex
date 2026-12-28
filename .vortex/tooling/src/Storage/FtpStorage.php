<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Storage;

use DrevOps\VortexTooling\FtpClient;

/**
 * A depot or an origin on an FTP server.
 */
class FtpStorage extends Storage {

  /**
   * {@inheritdoc}
   */
  public function findProblems(): array {
    $problems = parent::findProblems();
    $tls = $this->place->get('TLS');

    // Any other value, an empty one included, would turn encryption off.
    if (!in_array($tls, ['0', '1'], TRUE)) {
      $problems[] = sprintf('%s must be 0 or 1, but it is "%s".', $this->place->settingVariable('TLS'), $tls);
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  public function listNames(string $prefix = ''): array {
    return $this->createClient()->listNames($this->place->get('DIR'));
  }

  /**
   * {@inheritdoc}
   */
  public function download(string $name, string $path): void {
    $this->createClient()->download($this->place->get('DIR'), $name, $path);
  }

  /**
   * {@inheritdoc}
   */
  public function findTime(string $name): ?\DateTimeImmutable {
    return $this->createClient()->findTime($this->place->get('DIR'), $name);
  }

  /**
   * {@inheritdoc}
   */
  public function upload(string $path, string $name): void {
    $this->createClient()->upload($path, $this->place->get('DIR'), $name);
  }

  /**
   * {@inheritdoc}
   */
  public function uploadParts(\Generator $parts, string $name): void {
    $this->createClient()->uploadParts($parts, $this->place->get('DIR'), $name);
  }

  /**
   * {@inheritdoc}
   */
  public function remove(string $name): void {
    $this->createClient()->remove($this->place->get('DIR'), $name);
  }

  /**
   * Creates a client for the depot's server.
   *
   * @return \DrevOps\VortexTooling\FtpClient
   *   The client.
   */
  protected function createClient(): FtpClient {
    return new FtpClient($this->place->get('HOST'), $this->place->get('PORT'), $this->place->get('USER'), $this->place->get('PASS'), $this->place->get('TLS') === '1');
  }

}
