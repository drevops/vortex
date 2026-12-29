<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Hosting;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\GzipDecoder;
use DrevOps\VortexTooling\HostingCli\HostingDump;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls a database from an environment of the project.
 *
 * A sanitized copy is made in the environment and comes over SSH. Real data
 * comes from the dump or the backup that the hosting keeps.
 */
#[AsCommand('pull db environment', 'Pull a database from an environment')]
class PullDbEnvironmentCommand extends PullDbPlaceCommand {

  use DownloadCopyTrait {
    handle as handleDownload;
  }
  use EnvironmentsTrait;
  use HostingDumpTrait;
  use ServedCopyTrait;
  use SshTrait;

  #[Setting('VORTEX_DB_PULL_NEW', 'Make a new copy in the environment, even when it has one', flags: ['new' => '1'])]
  protected bool $isNewWanted = FALSE;

  #[Setting('VORTEX_HOSTING_ACQUIA_DB_NAME', 'Name of the database on Acquia. Needed only for its backups and copies')]
  protected string $acquiaDbName = '';

  #[Setting('VORTEX_HOSTING_ACQUIA_BACKUP_MAX_WAIT', 'Seconds to wait for a new Acquia backup')]
  protected int $acquiaBackupMaxWait = 600;

  #[Setting('VORTEX_HOSTING_ACQUIA_BACKUP_WAIT_INTERVAL', 'Seconds between 2 checks of a new Acquia backup')]
  protected int $acquiaBackupWaitInterval = 10;

  #[Setting('VORTEX_HOSTING_LAGOON_REUSE_MAX_AGE', 'Age in seconds of the oldest Lagoon dump to use again')]
  protected int $lagoonReuseMaxAge = 86400;

  #[Setting('VORTEX_HOSTING_LAGOON_STATUS_RETRIES', 'Number of checks of a new Lagoon dump')]
  protected int $lagoonStatusRetries = 600;

  #[Setting('VORTEX_HOSTING_LAGOON_STATUS_INTERVAL', 'Seconds between 2 checks of a new Lagoon dump')]
  protected int $lagoonStatusInterval = 10;

  #[Setting('VORTEX_HOSTING_LAGOON_DOWNLOAD_TIMEOUT', 'Seconds that the download of a Lagoon dump can take')]
  protected int $lagoonDownloadTimeout = 600;

  /**
   * The dump that the hosting already has, or NULL to ask for a new one.
   */
  protected ?HostingDump $dump = NULL;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   * @param \DrevOps\VortexTooling\Dataset|null $dataset
   *   The dataset to pull, or NULL for the one without a number.
   */
  public function __construct(protected HttpClient $http, ?Dataset $dataset = NULL) {
    parent::__construct($dataset);
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    if ($this->isBetweenAcquiaEnvironments()) {
      return $this->createFacts(Reach::Available);
    }

    if (!$this->sanitize && $this->getHosting() === Hosting::Acquia && $this->acquiaDbName === '') {
      throw new \RuntimeException('VORTEX_HOSTING_ACQUIA_DB_NAME is required to pull real data from Acquia, but it has no value.');
    }

    $this->checkHostBeforeCli();

    return $this->createFacts($this->findEnvironment($this->from));
  }

  /**
   * Creates the facts, with the copy when the environment is known.
   *
   * @param \DrevOps\VortexTooling\Decision\Reach $reach
   *   Whether there is exactly 1 environment.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected function createFacts(Reach $reach): Facts {
    if ($this->environment instanceof HostingEnvironment) {
      $this->sanitize ? $this->findSanitizedCopy($this->environment) : $this->findRawCopy($this->environment);
    }

    $is_production = $this->environment instanceof HostingEnvironment ? $this->isProduction($this->environment) : $this->from->name === 'prod';

    return new Facts(
      Operation::Pull,
      Location::detect($this->variables->all()),
      hosting: $this->getHosting(),
      place: $is_production ? PlaceType::Production : PlaceType::Environment,
      placeReach: $reach,
      isPlaceNamed: $this->isPlaceNamed,
      mark: $this->getMark(),
      isMarkNamed: $this->isMarkNamed(),
      copy: $this->getMark(),
      isCopyTooOld: !$this->isNew && $this->isTooOld($this->copy?->time),
    );
  }

  /**
   * Finds the hosting's own copy of the real data.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   */
  protected function findRawCopy(HostingEnvironment $environment): void {
    $this->dump = match (TRUE) {
      $this->isNewWanted => NULL,
      $this->getHosting() === Hosting::Lagoon => $this->findLagoonDump($this->createLagoonCli(), $environment->id, $this->lagoonReuseMaxAge),
      default => $this->createAcquiaCli()->findNewestBackup($environment->id, $this->acquiaDbName),
    };
    $this->isNew = !$this->dump instanceof HostingDump;
    $this->copy = new Copy(Dataset::Db, $this->findCopySource($environment), FALSE, $this->dump->time ?? new \DateTimeImmutable(), 'sql');
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return match ($decision->reason) {
      Reason::ChooseEnvironment, Reason::NoSuchPlace => $this->explainEnvironment('from'),
      Reason::UseProvision => sprintf("Acquia copies a database by replacing the one that is there. Run this command instead:\n\n  %s provision --from=%s%s\n", $this->formatProgram(), $this->quoteArgument($this->from->name), $this->sanitize ? '' : ' --raw'),
      default => parent::explain($decision),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->addExportStep();
    $this->handleDownload();
  }

  /**
   * {@inheritdoc}
   */
  protected function download(string $path): void {
    $environment = $this->environment ?? throw new \LogicException('There is no environment to pull from.');

    if ($this->sanitize) {
      $this->downloadSanitizedCopy($environment, $path);

      return;
    }

    CopyWriter::createPrivateFile($path);

    if ($this->getHosting() === Hosting::Acquia) {
      $cli = $this->createAcquiaCli();
      $create = fn(): string => $cli->createBackup($environment->id, $this->acquiaDbName, $this->acquiaBackupMaxWait, $this->acquiaBackupWaitInterval);
      $this->saveHostingDump($path, $this->dump, $create, fn(string $id): string => $cli->getBackupUrl($environment->id, $this->acquiaDbName, $id), 0);

      return;
    }

    $cli = $this->createLagoonCli();
    $create = fn(): string => $this->createLagoonDump($cli, $environment->id, $this->lagoonStatusRetries, $this->lagoonStatusInterval);
    $this->saveHostingDump($path, $this->dump, $create, $cli->getDumpUrl(...), $this->lagoonDownloadTimeout);
  }

  /**
   * Downloads the sanitized copy over SSH.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param string $path
   *   Path to write to.
   */
  protected function downloadSanitizedCopy(HostingEnvironment $environment, string $path): void {
    $name = (string) $this->copy;
    $file = GzipDecoder::open($path, 'wb');
    $decoder = new GzipDecoder(GzipDecoder::createWriter($file, $path));

    try {
      $this->receive($environment, $this->getServeCommand($environment, 'send', $name), $name, $decoder->add(...));
    }
    finally {
      fclose($file);
    }

    $decoder->finish();
  }

}
