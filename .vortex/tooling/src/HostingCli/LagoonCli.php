<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\HostingCli;

use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Tool;
use DrevOps\VortexTooling\ToolDownloader;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs the Lagoon CLI for 1 project.
 */
class LagoonCli extends HostingCli {

  /**
   * Seconds that a database dump can take.
   */
  const DUMP_LIMIT = 6000;

  /**
   * Name that Lagoon gives to the task 'drush-sqldump'.
   */
  const DUMP_TASK = 'Drush sql-dump';

  /**
   * Constructs the CLI.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output to report progress to.
   * @param \DrevOps\VortexTooling\ToolDownloader $downloader
   *   Finds or downloads the executable.
   * @param \DrevOps\VortexTooling\Tool $tool
   *   The executable, from createTool().
   * @param string $project
   *   The Lagoon project.
   * @param string $instance
   *   Name of the Lagoon instance.
   * @param string $graphql
   *   URL of the instance's GraphQL endpoint.
   * @param string $loginHost
   *   The SSH host to log in through.
   * @param string $loginPort
   *   The SSH port to log in through.
   * @param string $sshHost
   *   The SSH host of the environments.
   * @param string $sshKeyFile
   *   The SSH key file, or an empty string to use the keys in the SSH agent.
   */
  public function __construct(
    OutputInterface $output,
    ToolDownloader $downloader,
    Tool $tool,
    protected string $project,
    protected string $instance,
    protected string $graphql,
    protected string $loginHost,
    protected string $loginPort,
    protected string $sshHost,
    protected string $sshKeyFile = '',
  ) {
    parent::__construct($output, $downloader, $tool);
  }

  /**
   * Describes the executable for the current computer.
   *
   * @param string $version
   *   The version to download, such as 'v0.33.0'.
   * @param string $directory
   *   Directory to download to.
   * @param string $system
   *   Name of the operating system.
   * @param string $machine
   *   The processor architecture.
   *
   * @return \DrevOps\VortexTooling\Tool
   *   The tool.
   */
  public static function createTool(string $version, string $directory, string $system = PHP_OS_FAMILY, string $machine = ''): Tool {
    $release = 'https://github.com/uselagoon/lagoon-cli/releases/download/' . $version;
    $architecture = strtr($machine === '' ? php_uname('m') : $machine, ['x86_64' => 'amd64', 'aarch64' => 'arm64']);

    return new Tool('lagoon', $version, sprintf('%s/lagoon-cli-%s-%s-%s', $release, $version, strtolower($system), $architecture), $release . '/checksums.txt', $directory, 'VORTEX_LAGOONCLI_PATH');
  }

  /**
   * Lists the project's environments.
   *
   * @return list<\DrevOps\VortexTooling\HostingEnvironment>
   *   The environments, without their types.
   */
  public function listEnvironments(): array {
    $rows = $this->run('list', 'environments')['data'] ?? NULL;

    if (!is_array($rows)) {
      throw new \RuntimeException(sprintf('Lagoon did not list the environments of the project "%s".', $this->project));
    }

    $environments = [];

    // A project without environments has 1 empty row.
    foreach (array_filter($rows) as $row) {
      $name = is_array($row) ? $row['name'] ?? NULL : NULL;
      $type = is_array($row) ? $row['environmenttype'] ?? NULL : NULL;

      // Without its type, Production looks like any other environment.
      if (!is_string($name) || !is_string($type)) {
        throw new \RuntimeException(sprintf('Lagoon did not give the name and the type of every environment of the project "%s".', $this->project));
      }

      // Only a deployed branch gives its name to the environment.
      $deploy_type = is_string($row['deploytype'] ?? NULL) ? strtolower($row['deploytype']) : '';
      $branch = in_array($deploy_type, ['pullrequest', 'promote'], TRUE) ? '' : $name;

      $environments[] = new HostingEnvironment($name, $name, $branch, [
        'LAGOON_KUBERNETES' => 'lagoon',
        'LAGOON_ENVIRONMENT_TYPE' => strtolower($type),
        'LAGOON_GIT_BRANCH' => $name,
      ], address: $this->getAddress($name, $row['namespace'] ?? NULL));
    }

    return $environments;
  }

  /**
   * Starts the deployment of a branch.
   *
   * @param string $branch
   *   The branch.
   */
  public function deployBranch(string $branch): void {
    $has_environment = in_array($branch, array_column($this->listEnvironments(), 'branch'), TRUE);

    $has_environment ? $this->run('deploy', 'latest', '--environment', $branch) : $this->run('deploy', 'branch', '--branch', $branch);
  }

  /**
   * Starts the deployment of a pull request.
   *
   * @param int $number
   *   The number of the pull request.
   * @param string $base
   *   The branch that the pull request is for.
   * @param string $branch
   *   The branch of the pull request.
   * @param string $commit
   *   The commit to deploy, or a Git reference such as 'origin/feature'.
   */
  public function deployPullRequest(int $number, string $base, string $branch, string $commit): void {
    $this->run('deploy', 'pullrequest', '--number', (string) $number, '--base-branch-name', $base, '--base-branch-ref', 'origin/' . $base, '--head-branch-name', $branch, '--head-branch-ref', $commit, '--title', 'pr-' . $number);
  }

  /**
   * Gets the SSH address of an environment.
   *
   * @param string $name
   *   Name of the environment.
   * @param mixed $namespace
   *   Its Kubernetes namespace, which is the SSH user. Lagoon shortens a long
   *   one, and older versions of the CLI do not give it.
   *
   * @return string
   *   The SSH user and host.
   */
  protected function getAddress(string $name, mixed $namespace): string {
    $user = is_string($namespace) && trim($namespace, '-') !== '' ? $namespace : strtolower((string) preg_replace('/[^a-z0-9-]+/i', '-', $this->project . '-' . $name));

    return $user . '@' . $this->sshHost;
  }

  /**
   * Starts one of Lagoon's own tasks in an environment.
   *
   * @param string $task
   *   Name of the task, such as 'drush-sqldump'.
   * @param string $environment
   *   Name of the environment.
   *
   * @return string
   *   The ID of the task.
   */
  public function startTask(string $task, string $environment): string {
    $response = $this->run('run', $task, '--environment', $environment);
    $id = is_array($response['data'] ?? NULL) ? $response['data']['id'] ?? '' : '';

    if (!is_scalar($id) || (string) $id === '') {
      throw new \RuntimeException(sprintf('Lagoon did not start the task "%s" in the environment "%s".', $task, $environment));
    }

    return (string) $id;
  }

  /**
   * Finds the newest database dump of an environment.
   *
   * @param string $environment
   *   Name of the environment.
   * @param int $max_age
   *   Age in seconds of the oldest dump to accept.
   *
   * @return \DrevOps\VortexTooling\HostingCli\HostingDump|null
   *   The dump, or NULL if there is none.
   */
  public function findDump(string $environment, int $max_age): ?HostingDump {
    $tasks = $this->run('list', 'tasks', '--environment', $environment)['data'] ?? NULL;
    $newest = NULL;

    foreach (is_array($tasks) ? $tasks : [] as $task) {
      if (!is_array($task) || ($task['name'] ?? '') !== self::DUMP_TASK || ($task['status'] ?? '') !== 'complete' || !is_scalar($task['id'] ?? NULL)) {
        continue;
      }

      $time = HostingDump::parseTime($task['created'] ?? NULL);

      if ($time instanceof \DateTimeImmutable && $time > $newest?->time) {
        $newest = new HostingDump((string) $task['id'], $time);
      }
    }

    return $newest instanceof HostingDump && time() - $newest->time->getTimestamp() <= $max_age ? $newest : NULL;
  }

  /**
   * Gets the URL of the file that a dump task made.
   *
   * @param string $id
   *   The ID of the task.
   *
   * @return string
   *   The URL, which is a secret.
   */
  public function getDumpUrl(string $id): string {
    $url = $this->findDumpUrl($id);

    return $url !== '' ? $url : throw new \RuntimeException(sprintf('The Lagoon task "%s" has no file to download.', $id));
  }

  /**
   * Checks whether the file that a dump task made is still there.
   *
   * @param string $id
   *   The ID of the task.
   *
   * @return bool
   *   TRUE if it is.
   */
  public function hasDumpFile(string $id): bool {
    return $this->findDumpUrl($id) !== '';
  }

  /**
   * Finds the URL of the file that a dump task made.
   *
   * @param string $id
   *   The ID of the task.
   *
   * @return string
   *   The URL, or an empty string if there is no file.
   */
  protected function findDumpUrl(string $id): string {
    if (preg_match('/^\d+$/D', $id) !== 1) {
      throw new \RuntimeException(sprintf('"%s" is not the ID of a Lagoon task.', $id));
    }

    $response = $this->run('raw', '--raw', sprintf('query{taskById(id:%s){files{download}}}', $id));
    // Versions of the CLI can differ in whether they unwrap the response.
    $task = (is_array($response['data'] ?? NULL) ? $response['data'] : $response)['taskById'] ?? NULL;
    $files = is_array($task) ? $task['files'] ?? NULL : NULL;
    $file = is_array($files) ? $files[0] ?? NULL : NULL;
    $url = is_array($file) ? $file['download'] ?? '' : '';

    return is_string($url) ? $url : '';
  }

  /**
   * {@inheritdoc}
   */
  public function waitForTask(string $id, int $limit = self::DUMP_LIMIT, int $interval = self::INTERVAL): void {
    $task = sprintf('The Lagoon task "%s"', $id);

    $this->poll($task, function () use ($id, $task): ?string {
      $tasks = $this->run('get', 'task-by-id', '--id', $id)['data'] ?? NULL;
      $found = is_array($tasks) ? $tasks[0] ?? NULL : NULL;
      $status = is_array($found) ? $found['status'] ?? '' : '';

      if (in_array($status, ['failed', 'cancelled', 'error'], TRUE)) {
        throw new \RuntimeException(sprintf('%s has the status "%s".', $task, $status));
      }

      return $status === 'complete' ? $status : NULL;
    }, $limit, $interval);
  }

  /**
   * {@inheritdoc}
   */
  protected function logIn(): void {
    // The CLI stops when it is given an empty file.
    file_put_contents($this->getConfigurationFile(), "lagoons: {}\n");

    $command = [
      'config',
      'add',
      '--force',
      '--lagoon',
      $this->instance,
      '--graphql',
      $this->graphql,
      '--hostname',
      $this->loginHost,
      '--port',
      $this->loginPort,
    ];
    $this->execute(['--config-file', $this->getConfigurationFile(), '--skip-update-check', ...$command], $command);
  }

  /**
   * {@inheritdoc}
   */
  protected function getGlobalArguments(): array {
    $key = $this->sshKeyFile === '' ? [] : ['--ssh-key', $this->sshKeyFile];

    return [
      '--config-file',
      $this->getConfigurationFile(),
      '--force',
      '--skip-update-check',
      '--output-json',
      ...$key,
      '--lagoon',
      $this->instance,
      '--project',
      $this->project,
    ];
  }

  /**
   * Gets the path of the temporary configuration file.
   *
   * @return string
   *   The path.
   */
  protected function getConfigurationFile(): string {
    return $this->configuration?->path . '/lagoon.yml';
  }

}
