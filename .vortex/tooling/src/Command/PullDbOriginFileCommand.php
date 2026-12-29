<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\DumpUnpacker;
use DrevOps\VortexTooling\Provider;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls a database from a file on an FTP server, in an S3 bucket or at a URL.
 */
#[AsCommand('pull db origin file', 'Pull a database from a file outside the project')]
class PullDbOriginFileCommand extends PullDbOriginDumpCommand {

  /**
   * {@inheritdoc}
   */
  protected function findPlaceProblems(): array {
    $storage = $this->findStorage();

    if ($storage instanceof Storage) {
      return $storage->findProblems();
    }

    $problems = $this->place->findMissing(TRUE);

    // The address can hold a login, so it is not printed.
    if ($problems === [] && preg_match('#^https?://[^/]#i', $this->place->get('ADDRESS')) !== 1) {
      $problems[] = sprintf('%s must start with "https://" or "http://".', $this->place->settingVariable('ADDRESS'));
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  public function describePlace(): array {
    $details = parent::describePlace();

    if ($this->place->provider === Provider::Url && preg_match('#^http:#i', $this->place->get('ADDRESS')) === 1) {
      $details['Connection'] = 'not encrypted, so others on the network can read and change the data';
    }

    return $details;
  }

  /**
   * {@inheritdoc}
   */
  protected function findTime(): ?\DateTimeImmutable {
    $storage = $this->findStorage();

    if ($storage instanceof Storage) {
      return $storage->findTime($this->place->get('FILE'));
    }

    // Some servers refuse the question and still give the file.
    $response = $this->http->head($this->place->get('ADDRESS'));

    return $response->isOk() ? $response->time : NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function downloadRaw(string $path): void {
    $storage = $this->findStorage();
    $file = $path . '.download';

    try {
      CopyWriter::createPrivateFile($file);
      $storage instanceof Storage ? $storage->download($this->place->get('FILE'), $file) : $this->downloadFromUrl($file);
      DumpUnpacker::unpack($file, $path, $this->place->provider === Provider::Url ? $this->place->get('UNZIP_PASSWORD') : '');
    }
    finally {
      if (is_file($file)) {
        unlink($file);
      }
    }
  }

  /**
   * Downloads the file at the URL.
   *
   * @param string $path
   *   Path to save it to.
   */
  protected function downloadFromUrl(string $path): void {
    $response = $this->http->downloadFile($this->place->get('ADDRESS'), $path);

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to download the file at %s: HTTP status %s.', $this->place->settingVariable('ADDRESS'), $response->describe()));
    }
  }

  /**
   * Finds the object that reads the files of the origin.
   *
   * @return \DrevOps\VortexTooling\Storage\Storage|null
   *   The files, or NULL for a URL.
   */
  protected function findStorage(): ?Storage {
    return Storage::create($this->place, $this->http);
  }

}
