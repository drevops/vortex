<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\HostingCli\AcquiaCli;
use DrevOps\VortexTooling\HostingCli\HostingDump;
use DrevOps\VortexTooling\HostingCli\LagoonCli;
use DrevOps\VortexTooling\Provider;
use DrevOps\VortexTooling\SshKey;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls a database from the site of another project on Acquia or Lagoon.
 *
 * That site may not have Vortex, so the hosting's own backup or dump is used.
 */
#[AsCommand('pull db origin hosting', "Pull a database from another project's site")]
class PullDbOriginHostingCommand extends PullDbOriginDumpCommand {

  use AcquiaCliTrait;
  use HostingDumpTrait;
  use LagoonCliTrait;

  /**
   * Settings that are whole numbers.
   */
  const NUMBERS = [
    Provider::Acquia->value => ['BACKUP_WAIT_INTERVAL', 'BACKUP_MAX_WAIT'],
    Provider::Lagoon->value => ['REUSE_MAX_AGE', 'STATUS_RETRIES', 'STATUS_INTERVAL', 'DOWNLOAD_TIMEOUT'],
  ];

  /**
   * The CLI of the hosting, which logs in 1 time.
   */
  protected AcquiaCli|LagoonCli $cli;

  /**
   * The ID of the environment.
   */
  protected string $environmentId = '';

  /**
   * The dump that the hosting already has, or NULL to ask for a new one.
   */
  protected ?HostingDump $dump = NULL;

  /**
   * {@inheritdoc}
   */
  protected function findPlaceProblems(): array {
    $problems = $this->place->findMissing(TRUE);

    foreach (self::NUMBERS[$this->place->provider->value] ?? [] as $setting) {
      if (preg_match('/^\d{1,9}$/D', $this->place->get($setting)) !== 1) {
        $problems[] = sprintf('%s must be a whole number, but it is "%s".', $this->place->settingVariable($setting), $this->place->get($setting));
      }
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function findTime(): ?\DateTimeImmutable {
    $this->cli = $this->createOriginCli();

    if ($this->cli instanceof AcquiaCli) {
      $this->environmentId = $this->findAcquiaEnvironment($this->cli);
      $this->dump = $this->cli->findNewestBackup($this->environmentId, $this->place->get('DB_NAME'));
    }
    else {
      $this->environmentId = $this->place->get('ENVIRONMENT');
      $this->dump = $this->findLagoonDump($this->cli, $this->environmentId, $this->getNumber('REUSE_MAX_AGE'));
    }

    return $this->dump?->time;
  }

  /**
   * Creates the CLI that logs in to the origin, not to the project's hosting.
   *
   * @return \DrevOps\VortexTooling\HostingCli\AcquiaCli|\DrevOps\VortexTooling\HostingCli\LagoonCli
   *   The CLI. It finds its executable on its first run.
   */
  protected function createOriginCli(): AcquiaCli|LagoonCli {
    if ($this->place->provider === Provider::Acquia) {
      return new AcquiaCli($this->output, $this->createToolDownloader(), AcquiaCli::createTool($this->acquiaCliVersion, $this->acquiaCliPath), $this->place->get('KEY'), $this->place->get('SECRET'));
    }

    return new LagoonCli(
      $this->output,
      $this->createToolDownloader(),
      LagoonCli::createTool($this->lagoonCliVersion, $this->lagoonCliPath),
      $this->place->get('PROJECT'),
      $this->place->get('INSTANCE'),
      $this->place->get('INSTANCE_GRAPHQL'),
      $this->place->get('SSH_HOST'),
      $this->place->get('SSH_PORT'),
      $this->place->get('SSH_HOST'),
      SshKey::find($this->place->find('SSH_FILE')?->value, $this->place->get('SSH_FINGERPRINT'), (string) getenv('HOME')),
    );
  }

  /**
   * Finds the ID of the environment on Acquia.
   *
   * @param \DrevOps\VortexTooling\HostingCli\AcquiaCli $cli
   *   The CLI.
   *
   * @return string
   *   The ID.
   */
  protected function findAcquiaEnvironment(AcquiaCli $cli): string {
    $name = $this->place->get('ENVIRONMENT');
    $environments = $cli->listEnvironments($cli->findApplication($this->place->get('APP_NAME'), $this->place->settingVariable('APP_NAME')));

    foreach ($environments as $environment) {
      if ($environment->name === $name) {
        return $environment->id;
      }
    }

    throw new \RuntimeException(sprintf('%s is "%s", but the application has: %s.', $this->place->settingVariable('ENVIRONMENT'), $name, implode(', ', array_column($environments, 'name')) ?: 'none'));
  }

  /**
   * {@inheritdoc}
   */
  protected function downloadRaw(string $path): void {
    $cli = $this->cli;

    if ($cli instanceof AcquiaCli) {
      $database = $this->place->get('DB_NAME');
      $create = fn(): string => $cli->createBackup($this->environmentId, $database, $this->getNumber('BACKUP_MAX_WAIT'), $this->getNumber('BACKUP_WAIT_INTERVAL'));
      $this->saveHostingDump($path, $this->dump, $create, fn(string $id): string => $cli->getBackupUrl($this->environmentId, $database, $id), 0);

      return;
    }

    $create = fn(): string => $this->createLagoonDump($cli, $this->environmentId, $this->getNumber('STATUS_RETRIES'), $this->getNumber('STATUS_INTERVAL'));
    $this->saveHostingDump($path, $this->dump, $create, $cli->getDumpUrl(...), $this->getNumber('DOWNLOAD_TIMEOUT'));
  }

  /**
   * Gets a setting that is a whole number.
   *
   * @param string $setting
   *   The setting.
   *
   * @return int
   *   The number.
   */
  protected function getNumber(string $setting): int {
    return (int) $this->place->get($setting);
  }

}
