<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\HostingCli;

use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\TemporaryDirectory;
use DrevOps\VortexTooling\Tool;
use DrevOps\VortexTooling\ToolDownloader;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Runs the CLI of a hosting provider, and waits for the tasks it starts.
 *
 * The executable is found, and the login is prepared, before the first run.
 * The login is in a temporary configuration, which is removed together with
 * this object.
 */
abstract class HostingCli {

  /**
   * Seconds between 2 checks of a task.
   */
  const INTERVAL = 10;

  /**
   * Seconds that 1 run of the CLI can take.
   */
  const TIMEOUT = 300;

  /**
   * Failed checks in a row that end the wait for a task.
   */
  const MAX_FAILED_CHECKS = 6;

  /**
   * Characters of the CLI's output to keep for an error message.
   */
  const ERROR_LENGTH = 2000;

  /**
   * Path to the executable, or NULL before the first run.
   */
  protected ?string $executable = NULL;

  /**
   * The temporary configuration, or NULL before the first run.
   */
  protected ?TemporaryDirectory $configuration = NULL;

  /**
   * Constructs the CLI.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output to report progress to.
   * @param \DrevOps\VortexTooling\ToolDownloader $downloader
   *   Finds or downloads the executable.
   * @param \DrevOps\VortexTooling\Tool $tool
   *   The executable.
   */
  public function __construct(
    protected OutputInterface $output,
    protected ToolDownloader $downloader,
    protected Tool $tool,
  ) {}

  /**
   * Waits until a task has finished.
   *
   * @param string $id
   *   The ID of the task.
   * @param int $limit
   *   Seconds to wait at most.
   * @param int $interval
   *   Seconds between 2 checks.
   *
   * @throws \RuntimeException
   *   When the task failed or took too long.
   */
  abstract public function waitForTask(string $id, int $limit, int $interval = self::INTERVAL): void;

  /**
   * Writes the login to the temporary configuration.
   */
  abstract protected function logIn(): void;

  /**
   * Gets the arguments that go before the ones of every command.
   *
   * @return list<string>
   *   The arguments.
   */
  abstract protected function getGlobalArguments(): array;

  /**
   * Gets the environment variables to change for the CLI.
   *
   * @return array<string, string|false>
   *   Values keyed by variable name. FALSE unsets a variable.
   */
  protected function getEnvironment(): array {
    return [];
  }

  /**
   * Gets the values to hide in error messages.
   *
   * @return list<string>
   *   The secrets.
   */
  protected function getSecrets(): array {
    return [];
  }

  /**
   * Runs a command and decodes its response.
   *
   * @param string ...$arguments
   *   The command and its arguments.
   *
   * @return array<mixed>
   *   The response.
   *
   * @throws \DrevOps\VortexTooling\HostingCli\HostingCliException
   *   When the command failed or its response is not JSON.
   */
  public function run(string ...$arguments): array {
    if (!$this->configuration instanceof TemporaryDirectory) {
      $this->prepare();
    }

    $output = $this->execute([...$this->getGlobalArguments(), ...array_values($arguments)], $arguments);
    $data = json_decode($output, TRUE);

    return is_array($data) ? $data : throw new HostingCliException(sprintf('"%s" did not return JSON.%s', $this->describe($arguments), $this->describeOutput($output)));
  }

  /**
   * Finds the executable and logs in.
   */
  protected function prepare(): void {
    $this->executable = $this->downloader->find($this->tool);

    try {
      $this->configuration = new TemporaryDirectory($this->tool->directory, $this->tool->command . '-config');
    }
    catch (\RuntimeException $exception) {
      throw new \RuntimeException(sprintf('Cannot log in with %s. %s Set %s to a writable directory.', $this->tool->command, $exception->getMessage(), $this->tool->directoryVariable), 0, $exception);
    }

    try {
      $this->logIn();
    }
    catch (\Throwable $throwable) {
      $this->configuration = NULL;

      throw $throwable;
    }
  }

  /**
   * Runs the executable.
   *
   * @param list<string> $command_line
   *   All the arguments.
   * @param array<string> $shown
   *   The arguments to name in an error message.
   *
   * @return string
   *   The standard output.
   */
  protected function execute(array $command_line, array $shown): string {
    $process = new Process([(string) $this->executable, ...$command_line], env: $this->getEnvironment(), timeout: static::TIMEOUT);

    try {
      $process->run();
    }
    catch (ProcessTimedOutException $e) {
      throw new HostingCliException(sprintf('"%s" did not finish in %d seconds.', $this->describe($shown), static::TIMEOUT), previous: $e);
    }

    if (!$process->isSuccessful()) {
      throw new HostingCliException(sprintf('"%s" failed with exit code %d.%s', $this->describe($shown), $process->getExitCode(), $this->describeOutput($process->getErrorOutput() . PHP_EOL . $process->getOutput())));
    }

    return $process->getOutput();
  }

  /**
   * Describes a command for an error message.
   *
   * @param array<string> $arguments
   *   The command and its arguments.
   *
   * @return string
   *   The command line, with secrets hidden.
   */
  protected function describe(array $arguments): string {
    return $this->redact(implode(' ', [$this->tool->command, ...$arguments]));
  }

  /**
   * Describes the output of a command for an error message.
   *
   * @param string $output
   *   The output.
   *
   * @return string
   *   The beginning of the output on a new line, with secrets hidden.
   */
  protected function describeOutput(string $output): string {
    $output = trim($this->redact($output));

    return $output === '' ? ' It printed nothing.' : PHP_EOL . mb_strimwidth($output, 0, self::ERROR_LENGTH, '...');
  }

  /**
   * Hides the secrets in a text.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The text with every secret replaced.
   */
  protected function redact(string $text): string {
    // The query of a signed URL is a login.
    $text = (string) preg_replace('/\?[^\s"\'<>]+=[^\s"\'<>]*/', '?' . Redactor::REPLACEMENT, $text);

    return Redactor::redactUrls(str_replace(array_filter($this->getSecrets(), static fn(string $secret): bool => $secret !== ''), Redactor::REPLACEMENT, $text));
  }

  /**
   * Repeats a check until it gives a result.
   *
   * A check whose run of the CLI failed is repeated too, because a long wait
   * outlives short network problems.
   *
   * @param string $task
   *   Name of the task, for error messages.
   * @param \Closure(): (string|null) $check
   *   The check. It returns NULL while the task runs, and throws an exception
   *   when the task failed.
   * @param int $limit
   *   Seconds to wait at most.
   * @param int $interval
   *   Seconds between 2 checks.
   *
   * @return string
   *   The result.
   */
  protected function poll(string $task, \Closure $check, int $limit, int $interval): string {
    $deadline = $this->getTime() + $limit;
    $failed = 0;

    try {
      do {
        $remaining = (int) ceil($deadline - $this->getTime());
        $this->sleep(max(1, min($interval, $remaining)));
        // CI stops a job that prints nothing for a long time.
        $this->output->write('.');

        try {
          $result = $check();
          $failed = 0;
        }
        catch (HostingCliException $exception) {
          $result = NULL;
          $failed++;

          if ($failed >= self::MAX_FAILED_CHECKS) {
            throw $exception;
          }
        }
      } while ($result === NULL && $this->getTime() < $deadline);
    }
    finally {
      $this->output->writeln('');
    }

    return $result ?? throw new \RuntimeException(sprintf('%s did not finish in %d seconds.', $task, $limit));
  }

  /**
   * Gets the time, to measure a wait.
   *
   * @return float
   *   Seconds since an arbitrary moment.
   */
  protected function getTime(): float {
    return hrtime(TRUE) / 1e9;
  }

  /**
   * Waits.
   *
   * @param int $seconds
   *   The seconds.
   */
  protected function sleep(int $seconds): void {
    // @codeCoverageIgnoreStart
    sleep($seconds);
    // @codeCoverageIgnoreEnd
  }

}
