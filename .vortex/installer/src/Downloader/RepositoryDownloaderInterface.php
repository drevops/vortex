<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Downloader;

/**
 * Interface for downloading files from local or remote Git repositories.
 */
interface RepositoryDownloaderInterface {

  /**
   * Downloads a repository archive from a local or remote source.
   *
   * @param \DrevOps\VortexInstaller\Downloader\Artifact $artifact
   *   The artifact to download (contains repository and reference).
   * @param string|null $destination
   *   The destination directory. If NULL, a temporary directory will be used
   *   for local repositories.
   * @param string|null $release_prefix
   *   When the reference is "stable", restrict release discovery to tags
   *   starting with this prefix (for example "1." for the 1.x line). If no
   *   matching release exists, the "{major}.x" development branch is used.
   * @param bool $verify
   *   Whether to stop on a remote template that can't be verified. When
   *   FALSE, a signed package is still verified, and any other template is
   *   downloaded with a warning.
   *
   * @return string
   *   The version/reference that was downloaded.
   *
   * @throws \RuntimeException
   *   If the download fails, the repository is invalid or the template fails
   *   its check.
   * @throws \InvalidArgumentException
   *   If the destination is null for remote downloads.
   */
  public function download(Artifact $artifact, ?string $destination = NULL, ?string $release_prefix = NULL, bool $verify = TRUE): string;

}
