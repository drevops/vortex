<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\HostingCli;

use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Tool;
use DrevOps\VortexTooling\ToolDownloader;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs the Acquia CLI.
 */
class AcquiaCli extends HostingCli {

  /**
   * Seconds that a database backup can take.
   */
  const BACKUP_LIMIT = 600;

  /**
   * Seconds that a copy of a database between environments can take.
   */
  const DATABASE_COPY_LIMIT = 6000;

  /**
   * Seconds that a copy of files between environments can take.
   */
  const FILES_COPY_LIMIT = 3000;

  /**
   * Seconds that clearing caches can take.
   */
  const CLEAR_CACHES_LIMIT = 3000;

  /**
   * Seconds that putting a branch on an environment can take.
   */
  const CODE_SWITCH_LIMIT = 3000;

  /**
   * Domains to ask for at once.
   */
  const DOMAINS_PER_PAGE = 100;

  /**
   * Pages of domains to ask for before giving up.
   */
  const DOMAIN_PAGES_LIMIT = 100;

  /**
   * SHA-256 checksums of 'acli.phar', keyed by version.
   *
   * Other versions are checked against the digest that GitHub shows for the
   * release. Its API has a low limit for requests without a login.
   */
  const CHECKSUMS = [
    '2.61.3' => '31581325e76ecae715a1273ee4427d4610b9dcb6545cd6baaddbf04c34560550',
  ];

  /**
   * Constructs the CLI.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output to report progress to.
   * @param \DrevOps\VortexTooling\ToolDownloader $downloader
   *   Finds or downloads the executable.
   * @param \DrevOps\VortexTooling\Tool $tool
   *   The executable, from createTool().
   * @param string $key
   *   The API key.
   * @param string $secret
   *   The API secret.
   */
  public function __construct(
    OutputInterface $output,
    ToolDownloader $downloader,
    Tool $tool,
    protected string $key,
    #[\SensitiveParameter]
    protected string $secret,
  ) {
    parent::__construct($output, $downloader, $tool);
  }

  /**
   * Describes the executable.
   *
   * @param string $version
   *   The version to download, such as '2.61.3'.
   * @param string $directory
   *   Directory to download to.
   *
   * @return \DrevOps\VortexTooling\Tool
   *   The tool.
   */
  public static function createTool(string $version, string $directory): Tool {
    return new Tool(
      'acli',
      $version,
      sprintf('https://github.com/acquia/cli/releases/download/%s/acli.phar', $version),
      'https://api.github.com/repos/acquia/cli/releases/tags/' . $version,
      $directory,
      'VORTEX_ACLI_PATH',
      self::CHECKSUMS[$version] ?? NULL,
    );
  }

  /**
   * Runs a command that lists items.
   *
   * @param string ...$arguments
   *   The command and its arguments.
   *
   * @return list<array<mixed>>
   *   The items.
   */
  public function list(string ...$arguments): array {
    $response = $this->run(...$arguments);
    // Versions of the CLI differ in whether they unwrap the items.
    $items = is_array($response['_embedded'] ?? NULL) ? $response['_embedded']['items'] ?? [] : $response;

    return is_array($items) ? array_values(array_filter($items, is_array(...))) : [];
  }

  /**
   * Finds an application that the login can reach.
   *
   * A UUID or a hosting ID comes before a name, which is free text.
   *
   * @param string $name
   *   Name, UUID or hosting ID of the application, such as 'prod:mysite', or
   *   the hosting ID without its realm. Upper and lower case are the same.
   * @param string $variable
   *   The variable that the name comes from, for the error message.
   *
   * @return string
   *   The UUID.
   */
  public function findApplication(string $name, string $variable = 'VORTEX_HOSTING_ACQUIA_APP_NAME'): string {
    $name = strtolower($name);
    $labels = [];
    $by_id = [];
    $by_name = [];

    foreach ($this->list('api:applications:list') as $application) {
      $hosting = is_array($application['hosting'] ?? NULL) ? $application['hosting']['id'] ?? '' : '';
      $hosting = is_string($hosting) ? $hosting : '';
      $uuid = is_string($application['uuid'] ?? NULL) ? $application['uuid'] : '';
      $label = is_string($application['name'] ?? NULL) ? $application['name'] : '';

      if ($uuid === '') {
        continue;
      }

      $labels[$uuid] = sprintf('%s (%s)', $label, $hosting === '' ? $uuid : $hosting);

      if (in_array($name, [strtolower($uuid), strtolower($hosting)], TRUE)) {
        $by_id[] = $uuid;
      }
      elseif (in_array($name, [strtolower($label), strtolower((string) preg_replace('/^.*:/', '', $hosting))], TRUE)) {
        $by_name[] = $uuid;
      }
    }

    $matches = $by_id === [] ? $by_name : $by_id;

    if ($matches === []) {
      throw new \RuntimeException(sprintf('Acquia has no application "%s" that this login can reach. It can reach: %s.', $name, $labels === [] ? 'none' : implode(', ', $labels)));
    }

    if (count($matches) > 1) {
      throw new \RuntimeException(sprintf('Several Acquia applications match "%s": %s. Set %s to the ID in brackets.', $name, implode(', ', array_intersect_key($labels, array_flip($matches))), $variable));
    }

    return $matches[0];
  }

  /**
   * Lists the environments of an application.
   *
   * @param string $application
   *   The UUID of the application.
   *
   * @return list<\DrevOps\VortexTooling\HostingEnvironment>
   *   The environments, without their types.
   */
  public function listEnvironments(string $application): array {
    $environments = [];

    foreach ($this->list('api:applications:environment-list', $application) as $item) {
      $id = $item['id'] ?? NULL;
      $name = $item['name'] ?? NULL;
      $branch = is_array($item['vcs'] ?? NULL) ? $item['vcs']['path'] ?? '' : '';

      if (!is_string($id) || !is_string($name)) {
        throw new \RuntimeException(sprintf('Acquia did not give the ID and the name of every environment of the application "%s".', $application));
      }

      $environments[] = new HostingEnvironment($id, $name, is_string($branch) ? $branch : '', ['AH_SITE_ENVIRONMENT' => $name], address: is_string($item['ssh_url'] ?? NULL) ? $item['ssh_url'] : '');
    }

    return $environments;
  }

  /**
   * Lists the domains of an environment whose caches can be cleared.
   *
   * @param string $environment_id
   *   The ID of the environment.
   *
   * @return list<string>
   *   The hostnames. Wildcard domains are left out, because Acquia clears
   *   caches only for hostnames.
   */
  public function listDomains(string $environment_id): array {
    $domains = [];
    $offset = 0;
    $previous = [];

    // A page can be shorter than the limit without being the last one. An API
    // that ignores the offset repeats the same page.
    for ($i = 0; $i < self::DOMAIN_PAGES_LIMIT; $i++) {
      $page = $this->list('api:environments:domain-list', $environment_id, '--limit=' . self::DOMAINS_PER_PAGE, '--offset=' . $offset);

      if ($page === [] || $page === $previous) {
        return array_values(array_unique($domains));
      }

      foreach ($page as $item) {
        $domain = $item['hostname'] ?? NULL;

        // A name that starts with a hyphen would become an option of the CLI.
        if (!is_string($domain) || preg_match('/^[\w*][\w.*-]*$/D', $domain) !== 1) {
          throw new \RuntimeException(sprintf('Acquia gave a domain without a valid name for the environment "%s".', $environment_id));
        }

        if (!str_contains($domain, '*')) {
          $domains[] = $domain;
        }
      }

      $previous = $page;
      $offset += count($page);
    }

    throw new \RuntimeException(sprintf('Acquia gave more than %d pages of domains for the environment "%s".', self::DOMAIN_PAGES_LIMIT, $environment_id));
  }

  /**
   * Clears the caches of a domain and waits until that is done.
   *
   * @param string $environment_id
   *   The ID of the environment.
   * @param string $domain
   *   The hostname.
   */
  public function clearCaches(string $environment_id, string $domain): void {
    $this->waitForTask($this->startTask('api:environments:clear-caches', $environment_id, $domain), self::CLEAR_CACHES_LIMIT);
  }

  /**
   * Runs a command that starts a task.
   *
   * @param string ...$arguments
   *   The command and its arguments.
   *
   * @return string
   *   The ID of the task's notification.
   */
  public function startTask(string ...$arguments): string {
    $response = $this->run(...$arguments);
    $links = $response['_links'] ?? NULL;
    $notification = is_array($links) ? $links['notification'] ?? NULL : NULL;
    $url = is_array($notification) ? $notification['href'] ?? '' : '';

    if (!is_string($url) || preg_match('#/notifications/([\w-]+)$#D', $url, $matches) !== 1) {
      throw new \RuntimeException(sprintf('Acquia did not say which task "%s" started.', $this->describe($arguments)));
    }

    return $matches[1];
  }

  /**
   * {@inheritdoc}
   */
  public function waitForTask(string $id, int $limit, int $interval = self::INTERVAL): void {
    $this->poll(sprintf('The Acquia task "%s"', $id), fn(): ?string => $this->checkTask($id), $limit, $interval);
  }

  /**
   * Puts a branch on an environment and waits until it runs there.
   *
   * @param string $environment_id
   *   The ID of the environment.
   * @param string $branch
   *   The branch, as it is named in the Git repository of Acquia.
   */
  public function switchCode(string $environment_id, string $branch): void {
    $this->waitForTask($this->startTask('api:environments:code-switch', $environment_id, $branch), self::CODE_SWITCH_LIMIT);
  }

  /**
   * Starts a copy of a database, which replaces the one in the target.
   *
   * @param string $target_id
   *   The ID of the environment that gets the copy.
   * @param string $source_id
   *   The ID of the environment to copy from.
   * @param string $database
   *   Name of the database.
   *
   * @return string
   *   The ID of the task's notification.
   */
  public function startDatabaseCopy(string $target_id, string $source_id, string $database): string {
    return $this->startTask('api:environments:database-copy', $target_id, $database, $source_id);
  }

  /**
   * Starts a copy of the files.
   *
   * @param string $target_id
   *   The ID of the environment that gets the copy.
   * @param string $source_id
   *   The ID of the environment to copy from.
   *
   * @return string
   *   The ID of the task's notification.
   */
  public function startFilesCopy(string $target_id, string $source_id): string {
    // The API does not require the source, so the CLI takes it as an option.
    return $this->startTask('api:environments:file-copy', $target_id, '--source=' . $source_id);
  }

  /**
   * Creates a backup of a database and waits until it can be downloaded.
   *
   * @param string $environment_id
   *   The ID of the environment.
   * @param string $database
   *   Name of the database.
   * @param int $limit
   *   Seconds to wait at most.
   * @param int $interval
   *   Seconds between 2 checks.
   *
   * @return string
   *   The ID of the backup.
   */
  public function createBackup(string $environment_id, string $database, int $limit = self::BACKUP_LIMIT, int $interval = self::INTERVAL): string {
    $existing = array_keys($this->findBackups($environment_id, $database));
    $id = $this->startTask('api:environments:database-backup-create', $environment_id, $database);

    return $this->poll(sprintf('The backup of the database "%s"', $database), function () use ($environment_id, $database, $existing, $id): ?string {
      $completed = array_keys(array_filter($this->findBackups($environment_id, $database)));
      $created = array_values(array_diff($completed, $existing));

      if ($created !== []) {
        return (string) $created[0];
      }

      // The list has no failed backups. A finished task can come before its
      // backup is in the list.
      $this->checkTask($id);

      return NULL;
    }, $limit, $interval);
  }

  /**
   * Finds the newest backup of a database that is complete.
   *
   * @param string $environment_id
   *   The ID of the environment.
   * @param string $database
   *   Name of the database.
   *
   * @return \DrevOps\VortexTooling\HostingCli\HostingDump|null
   *   The backup, or NULL if there is none.
   */
  public function findNewestBackup(string $environment_id, string $database): ?HostingDump {
    $newest = NULL;

    foreach ($this->list('api:environments:database-backup-list', $environment_id, $database) as $backup) {
      $time = HostingDump::parseTime($backup['completed_at'] ?? NULL);

      if (is_scalar($backup['id'] ?? NULL) && $time instanceof \DateTimeImmutable && $time > $newest?->time) {
        $newest = new HostingDump((string) $backup['id'], $time);
      }
    }

    return $newest;
  }

  /**
   * Gets the URL of a backup.
   *
   * @param string $environment_id
   *   The ID of the environment.
   * @param string $database
   *   Name of the database.
   * @param string $backup_id
   *   The ID of the backup.
   *
   * @return string
   *   The URL, which is a secret and works only for a short time.
   */
  public function getBackupUrl(string $environment_id, string $database, string $backup_id): string {
    $response = $this->run('api:environments:database-backup-download', $environment_id, $database, $backup_id);
    $links = $response['_links'] ?? NULL;
    $download = is_array($links) ? $links['download'] ?? NULL : NULL;
    $url = ($response['url'] ?? '') ?: (is_array($download) ? $download['href'] ?? '' : '');

    return is_string($url) && $url !== '' ? $url : throw new \RuntimeException(sprintf('Acquia gave no URL for the backup "%s".', $backup_id));
  }

  /**
   * Finds the backups of a database.
   *
   * @param string $environment_id
   *   The ID of the environment.
   * @param string $database
   *   Name of the database.
   *
   * @return array<array-key, bool>
   *   Whether each backup is complete, keyed by its ID.
   */
  protected function findBackups(string $environment_id, string $database): array {
    $backups = [];

    foreach ($this->list('api:environments:database-backup-list', $environment_id, $database) as $backup) {
      if (is_scalar($backup['id'] ?? NULL)) {
        $backups[(string) $backup['id']] = ($backup['completed_at'] ?? '') !== '';
      }
    }

    return $backups;
  }

  /**
   * Checks whether a task has finished.
   *
   * @param string $id
   *   The ID of the task's notification.
   *
   * @return string|null
   *   The status, or NULL while the task runs.
   */
  protected function checkTask(string $id): ?string {
    $status = $this->run('api:notifications:find', $id)['status'] ?? '';

    if ($status === 'failed') {
      throw new FailedTaskException(sprintf('The Acquia task "%s" failed.', $id));
    }

    return $status === 'completed' ? $status : NULL;
  }

  /**
   * {@inheritdoc}
   *
   * The CLI reads the login from its environment.
   */
  protected function logIn(): void {}

  /**
   * {@inheritdoc}
   */
  protected function getGlobalArguments(): array {
    return ['--no-interaction', '--no-ansi'];
  }

  /**
   * {@inheritdoc}
   */
  protected function getEnvironment(): array {
    $path = (string) $this->configuration?->path;

    return [
      'ACLI_HOME' => $path,
      'ACLI_KEY' => $this->key,
      'ACLI_NO_TELEMETRY' => 'true',
      'ACLI_SECRET' => $this->secret,
      // The CLI caches the token of the login here.
      'XDG_CACHE_HOME' => $path . '/cache',
      // A token comes before the key, and a URI sends the key to another host.
      'ACLI_ACCESS_TOKEN' => FALSE,
      'ACLI_ACCESS_TOKEN_EXPIRY' => FALSE,
      'ACLI_ACCESS_TOKEN_EXPIRY_FILE' => FALSE,
      'ACLI_ACCESS_TOKEN_FILE' => FALSE,
      'ACLI_CLOUD_API_ACCOUNTS_URI' => FALSE,
      'ACLI_CLOUD_API_BASE_URI' => FALSE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function getSecrets(): array {
    return [$this->secret, $this->key];
  }

}
