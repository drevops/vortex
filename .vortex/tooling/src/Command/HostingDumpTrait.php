<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\GzipDecoder;
use DrevOps\VortexTooling\HostingCli\HostingDump;
use DrevOps\VortexTooling\HostingCli\LagoonCli;

/**
 * Downloads the dumps and backups that a hosting makes.
 *
 * @property \DrevOps\VortexTooling\HttpClient $http
 */
trait HostingDumpTrait {

  /**
   * Finds a dump that Lagoon has, with its file.
   *
   * @param \DrevOps\VortexTooling\HostingCli\LagoonCli $cli
   *   The CLI.
   * @param string $environment
   *   Name of the environment.
   * @param int $max_age
   *   Age in seconds of the oldest dump to accept.
   *
   * @return \DrevOps\VortexTooling\HostingCli\HostingDump|null
   *   The dump, or NULL if there is none.
   */
  protected function findLagoonDump(LagoonCli $cli, string $environment, int $max_age): ?HostingDump {
    $dump = $cli->findDump($environment, $max_age);

    // Lagoon lists a dump for longer than it keeps the file.
    return $dump instanceof HostingDump && $cli->hasDumpFile($dump->id) ? $dump : NULL;
  }

  /**
   * Asks Lagoon for a new dump and waits for it.
   *
   * @param \DrevOps\VortexTooling\HostingCli\LagoonCli $cli
   *   The CLI.
   * @param string $environment
   *   Name of the environment.
   * @param int $retries
   *   Number of checks.
   * @param int $interval
   *   Seconds between 2 checks.
   *
   * @return string
   *   The ID of the dump.
   */
  protected function createLagoonDump(LagoonCli $cli, string $environment, int $retries, int $interval): string {
    $id = $cli->startTask('drush-sqldump', $environment);
    $cli->waitForTask($id, $retries * $interval, $interval);

    return $id;
  }

  /**
   * Saves the dump that the hosting has, or else a new one.
   *
   * @param string $path
   *   Path to write to.
   * @param \DrevOps\VortexTooling\HostingCli\HostingDump|null $dump
   *   The dump that the hosting has, or NULL to ask for a new one.
   * @param \Closure $create
   *   Makes a new dump and returns its ID.
   * @param \Closure $find_url
   *   Receives the ID of a dump and returns its URL.
   * @param int $timeout
   *   Seconds that a download can take, or 0 for as long as data arrives.
   */
  protected function saveHostingDump(string $path, ?HostingDump $dump, \Closure $create, \Closure $find_url, int $timeout): void {
    if ($dump instanceof HostingDump) {
      try {
        $this->downloadDump($find_url($dump->id), $path, $timeout);

        return;
      }
      catch (\RuntimeException $exception) {
        // The copy keeps its approved name, so its data can be newer than that.
        $this->printNote('The dump that the hosting has cannot be used: ' . $exception->getMessage());
      }
    }

    $this->printNote('Asking the hosting for a new dump.');
    $this->downloadDump($find_url($create()), $path, $timeout);
  }

  /**
   * Downloads and unpacks a dump.
   *
   * @param string $url
   *   The URL, which is a secret.
   * @param string $path
   *   Path to write to.
   * @param int $timeout
   *   Seconds that the download can take, or 0 for as long as data arrives.
   */
  protected function downloadDump(#[\SensitiveParameter] string $url, string $path, int $timeout): void {
    $archive = $path . '.gz';

    try {
      CopyWriter::createPrivateFile($archive);
      $response = $this->http->downloadSigned($url, $archive, $timeout);

      if (!$response->isOk()) {
        throw new \RuntimeException(sprintf('The download of the dump failed: HTTP status %s.', $response->describe()));
      }

      GzipDecoder::decodeFile($archive, $path);
    }
    finally {
      if (is_file($archive)) {
        unlink($archive);
      }
    }
  }

}
