<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Reads and changes the files on an FTP server.
 */
class FtpClient {

  /**
   * Seconds that a list can take.
   */
  const LIST_TIMEOUT = 60;

  /**
   * End of the name that a file has until its upload is complete.
   */
  const TEMPORARY = '.uploading';

  /**
   * End of the name that a replaced file has until the new one has its name.
   */
  const REPLACED = '.replaced';

  /**
   * Constructs the client.
   *
   * @param string $host
   *   The host.
   * @param string $port
   *   The port.
   * @param string $user
   *   The user.
   * @param string $pass
   *   The password.
   * @param bool $isTls
   *   Whether the connection has to be encrypted. A server that cannot do it
   *   fails the connection before the login.
   */
  public function __construct(
    protected string $host,
    protected string $port,
    protected string $user,
    #[\SensitiveParameter]
    protected string $pass,
    protected bool $isTls,
  ) {}

  /**
   * Lists the names in a directory.
   *
   * @param string $dir
   *   The directory, from the login directory. Empty for the login directory.
   *
   * @return list<string>
   *   The names, without a path.
   */
  public function listNames(string $dir): array {
    $path = trim($dir, '/');
    $options = [CURLOPT_DIRLISTONLY => TRUE, CURLOPT_TIMEOUT => self::LIST_TIMEOUT] + $this->getOptions();
    $response = Curl::run($this->buildUrl($path === '' ? '' : $path . '/'), $options);

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to list the directory "%s" on %s: FTP status %s.', $path, $this->host, $response->describe()));
    }

    // Some servers list names with their path.
    return array_map(basename(...), preg_split('/\R/', $response->body, flags: PREG_SPLIT_NO_EMPTY) ?: []);
  }

  /**
   * Downloads a file.
   *
   * @param string $dir
   *   The directory, from the login directory. Empty for the login directory.
   * @param string $name
   *   The name of the file.
   * @param string $path
   *   Path to save it to.
   */
  public function download(string $dir, string $name, string $path): void {
    $response = Curl::run($this->buildUrl(ltrim(trim($dir, '/') . '/' . $name, '/')), $this->getOptions(), $path);

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to download %s from %s: FTP status %s.', $name, $this->host, $response->describe()));
    }
  }

  /**
   * Finds out when a file was changed.
   *
   * @param string $dir
   *   The directory, from the login directory. Empty for the login directory.
   * @param string $name
   *   The name of the file.
   *
   * @return \DateTimeImmutable|null
   *   The time, or NULL if the server does not say.
   */
  public function findTime(string $dir, string $name): ?\DateTimeImmutable {
    $options = [CURLOPT_FILETIME => TRUE, CURLOPT_NOBODY => TRUE, CURLOPT_TIMEOUT => self::LIST_TIMEOUT];
    $response = Curl::run($this->buildUrl(ltrim(trim($dir, '/') . '/' . $name, '/')), $options + $this->getOptions());

    // The last answer of a server without a transfer is not always a 2xx.
    if ($response->error !== '') {
      throw new \RuntimeException(sprintf('Unable to find %s on %s: FTP status %s.', $name, $this->host, $response->describe()));
    }

    return $response->time;
  }

  /**
   * Uploads a file under a temporary name, and renames it when it is complete.
   *
   * @param string $path
   *   Path of the file.
   * @param string $dir
   *   The directory, from the login directory. It is created if needed. Empty
   *   for the login directory.
   * @param string $name
   *   The name of the uploaded file. A file that has it already is replaced.
   */
  public function upload(string $path, string $dir, string $name): void {
    $this->store(static fn(string $url, array $options): HttpResponse => Curl::upload($url, $options, $path), $dir, $name);
  }

  /**
   * Uploads data while it arrives, in the same way as upload().
   *
   * @param \Generator<int, string> $parts
   *   The data. An exception it throws stops the upload, and is thrown again.
   * @param string $dir
   *   The directory, as for upload().
   * @param string $name
   *   The name of the uploaded file. A file that has it already is replaced.
   */
  public function uploadParts(\Generator $parts, string $dir, string $name): void {
    $this->store(static fn(string $url, array $options): HttpResponse => Curl::uploadParts($url, $options, $parts), $dir, $name);
  }

  /**
   * Stores a file under a temporary name, and renames it when it is complete.
   *
   * @param \Closure $upload
   *   Uploads the data. Receives the URL and the curl options, and returns the
   *   response.
   * @param string $dir
   *   The directory, from the login directory.
   * @param string $name
   *   The name of the uploaded file.
   */
  protected function store(\Closure $upload, string $dir, string $name): void {
    $target = $this->buildPath($dir, $name);
    // Uploads of the same file at the same time each need their own name.
    $unique = $target . '.' . bin2hex(random_bytes(4));
    $temporary = $unique . self::TEMPORARY;

    try {
      $response = $upload($this->buildUrl($temporary), [CURLOPT_FTP_CREATE_MISSING_DIRS => TRUE] + $this->getOptions());
    }
    catch (\Throwable $throwable) {
      $this->send('DELE ' . $temporary);

      throw $throwable;
    }

    if (!$response->isOk()) {
      // Without a connection or a login, there is nothing to remove.
      if ($response->status !== 0 && $response->status !== 530) {
        $this->send('DELE ' . $temporary);
      }

      throw new \RuntimeException(sprintf('Unable to upload %s to %s: FTP status %s.', $name, $this->host, $response->describe()));
    }

    $response = $this->rename($temporary, $target);

    if ($response->isOk()) {
      return;
    }

    // Some servers do not rename a file over another one.
    $replaced = $unique . self::REPLACED;
    $is_moved = $this->rename($target, $replaced)->isOk();

    if ($is_moved) {
      $response = $this->rename($temporary, $target);

      if ($response->isOk()) {
        $this->send('DELE ' . $replaced);

        return;
      }
    }

    $is_lost = $is_moved && !$this->rename($replaced, $target)->isOk();
    $this->send('DELE ' . $temporary);

    throw new \RuntimeException(sprintf('Unable to rename the uploaded file to %s on %s: FTP status %s.', $name, $this->host, $response->describe()) . ($is_lost ? sprintf(' The file that had this name is now %s.', basename($replaced)) : ''));
  }

  /**
   * Renames a file.
   *
   * @param string $from
   *   The path, from the login directory.
   * @param string $to
   *   The new path, from the login directory.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when the server refused.
   */
  protected function rename(string $from, string $to): HttpResponse {
    return $this->send('RNFR ' . $from, 'RNTO ' . $to);
  }

  /**
   * Removes a file.
   *
   * @param string $dir
   *   The directory, from the login directory. Empty for the login directory.
   * @param string $name
   *   The name of the file.
   */
  public function remove(string $dir, string $name): void {
    $response = $this->send('DELE ' . $this->buildPath($dir, $name));

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to remove %s from %s: FTP status %s.', $name, $this->host, $response->describe()));
    }
  }

  /**
   * Sends commands to the server, without a transfer.
   *
   * @param string ...$commands
   *   The commands, with paths from the login directory.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response, also when a command failed.
   */
  protected function send(string ...$commands): HttpResponse {
    $options = [CURLOPT_NOBODY => TRUE, CURLOPT_QUOTE => $commands, CURLOPT_TIMEOUT => self::LIST_TIMEOUT];

    return Curl::run($this->buildUrl(''), $options + $this->getOptions());
  }

  /**
   * Builds the path of a file to change.
   *
   * @param string $dir
   *   The directory, from the login directory. Empty for the login directory.
   * @param string $name
   *   The name of the file.
   *
   * @return string
   *   The path, from the login directory.
   */
  protected function buildPath(string $dir, string $name): string {
    $path = ltrim(trim($dir, '/') . '/' . $name, '/');

    // A line break would start another FTP command.
    if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
      throw new \RuntimeException('The name of a file on an FTP server cannot have control characters.');
    }

    return $path;
  }

  /**
   * Builds the URL of a file or a directory.
   *
   * @param string $path
   *   The path, from the login directory. A directory ends with a slash.
   *
   * @return string
   *   The URL, without the login.
   */
  protected function buildUrl(string $path): string {
    return sprintf('ftp://%s:%s/%s', $this->host, $this->port, implode('/', array_map(rawurlencode(...), explode('/', $path))));
  }

  /**
   * Gets the curl options of every transfer.
   *
   * @return array<int, mixed>
   *   The options.
   */
  protected function getOptions(): array {
    return [
      CURLOPT_USERNAME => $this->user,
      CURLOPT_PASSWORD => $this->pass,
      CURLOPT_USE_SSL => $this->isTls ? CURLUSESSL_ALL : CURLUSESSL_NONE,
    ] + Curl::LONG_TRANSFER;
  }

}
