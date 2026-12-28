<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Contract;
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
use DrevOps\VortexTooling\EnvironmentKind;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\GzipDecoder;
use DrevOps\VortexTooling\HostingCli\HostingDump;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Remote\CopyOffer;
use DrevOps\VortexTooling\Remote\Report;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Process\Process;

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
  use SshTrait;

  /**
   * Bytes that an environment can print before the copy.
   */
  const PREAMBLE_LIMIT = 1048576;

  /**
   * Seconds that the clock of an environment can be ahead.
   */
  const CLOCK_TOLERANCE = 300;

  #[Setting('VORTEX_DB_PULL_NEW', 'Make a new copy in the environment, even when it has one', flags: ['new' => '1'])]
  protected bool $isNewWanted = FALSE;

  #[Setting('VORTEX_HOSTING_ACQUIA_DB_NAME', 'Name of the database on Acquia. Needed only for its backups')]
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
   * The word that names the environment to pull from.
   */
  protected EnvironmentName $from;

  /**
   * Whether the copy still has to be made.
   */
  protected bool $isNew = FALSE;

  /**
   * The dump that the hosting already has, or NULL to ask for a new one.
   */
  protected ?HostingDump $dump = NULL;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http) {
    parent::__construct();
  }

  /**
   * Sets the environment to pull from.
   *
   * @param \DrevOps\VortexTooling\EnvironmentName $from
   *   The word that names it.
   * @param bool $is_named
   *   Whether it was given on the command line.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  public function useEnvironment(EnvironmentName $from, bool $is_named): array {
    $this->from = $from;
    $this->isPlaceNamed = $is_named;

    return $this->findAgeProblems();
  }

  /**
   * Checks whether only Acquia itself can bring the database here.
   *
   * @return bool
   *   TRUE in an environment on Acquia.
   */
  public function isBetweenAcquiaEnvironments(): bool {
    return $this->getHosting() === Hosting::Acquia && Location::detect($this->variables->all())->isHosting();
  }

  /**
   * {@inheritdoc}
   */
  public function describePlace(): array {
    return [
      'From' => (string) $this->environment?->describe(),
      'Copy' => $this->copy . ($this->isNew ? ', which is made now' : ''),
    ] + parent::describePlace();
  }

  /**
   * {@inheritdoc}
   */
  protected function getLabel(): string {
    return $this->environment?->identify() . ($this->isInDataFlow() ? '' : ', break glass');
  }

  /**
   * {@inheritdoc}
   *
   * 2 words can name the same environment, such as a role and its branch.
   */
  protected function getPlace(): EnvironmentName {
    foreach ($this->flow->findNeeds(EnvironmentKind::detect($this->variables->all()), $this->getDataset()) as $need) {
      if ($this->environment instanceof HostingEnvironment && $need->target instanceof EnvironmentName && in_array($this->environment, $this->environments->find($need->target), TRUE)) {
        return $need->target;
      }
    }

    return $this->from;
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    // The name of a new copy has the time in it.
    return $this->isNew ? sprintf('a new %s copy from %s', $this->getMark()->value, $this->environment?->identify()) : parent::getCopy();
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
   * {@inheritdoc}
   */
  protected function ask(Decision $decision, Facts $facts): ?Facts {
    // Another name cannot help when no environment matches.
    return $decision->reason === Reason::ChooseEnvironment && $this->chooseEnvironment() ? $this->createFacts(Reach::Available) : NULL;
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
   * Checks whether an environment is Production.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return bool
   *   TRUE if it is.
   */
  protected function isProduction(HostingEnvironment $environment): bool {
    return $environment->type === Environment::PRODUCTION;
  }

  /**
   * Finds the sanitized copy to take from the environment.
   *
   * Only Production keeps copies up to date, so any other environment always
   * makes a new one.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   */
  protected function findSanitizedCopy(HostingEnvironment $environment): void {
    $this->output->writeln(sprintf('Asking "%s" over SSH.', $environment->name));
    $offer = $this->askForCopies($environment);
    $this->isNew = $this->isNewWanted || $offer->found === '' || !$this->isProduction($environment);

    $copy = Copy::parse($this->isNew ? $offer->new : $offer->found);

    if (!$copy instanceof Copy || !$copy->sanitized || $copy->dataset !== Dataset::Db || $copy->extension !== 'sql') {
      throw new \RuntimeException(sprintf('The environment "%s" did not name a sanitized copy of the database.', $environment->name));
    }

    $expected = new Copy(Dataset::Db, $this->findCopySource($environment), TRUE, $copy->time, 'sql');

    // A wrong name could pass for a copy of another place, or stay the newest
    // one.
    if ($copy->from !== $expected->from || $copy->time->getTimestamp() > time() + self::CLOCK_TOLERANCE) {
      throw new \RuntimeException(sprintf('The environment "%s" named the copy %s, but its name has to begin with "db.%s." and its time cannot be in the future.', $environment->name, $copy, $expected->from));
    }

    $this->copy = $copy;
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
      $this->getHosting() === Hosting::Lagoon => $this->findLagoonDump($environment),
      default => $this->createAcquiaCli()->findNewestBackup($environment->id, $this->acquiaDbName),
    };
    $this->isNew = !$this->dump instanceof HostingDump;
    $this->copy = new Copy(Dataset::Db, $this->findCopySource($environment), FALSE, $this->dump->time ?? new \DateTimeImmutable(), 'sql');
  }

  /**
   * Finds a dump that Lagoon has, with its file.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return \DrevOps\VortexTooling\HostingCli\HostingDump|null
   *   The dump, or NULL if there is none.
   */
  protected function findLagoonDump(HostingEnvironment $environment): ?HostingDump {
    $cli = $this->createLagoonCli();
    $dump = $cli->findDump($environment->id, $this->lagoonReuseMaxAge);

    // Lagoon lists a dump for longer than it keeps the file.
    return $dump instanceof HostingDump && $cli->hasDumpFile($dump->id) ? $dump : NULL;
  }

  /**
   * Finds the word that the environment uses for itself in a copy's name.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return string
   *   The word, such as 'prod' or 'pr-123'.
   */
  protected function findCopySource(HostingEnvironment $environment): string {
    $names = array_map(EnvironmentName::getVariable(...), EnvironmentName::ROLES);

    return EnvironmentName::detect($environment->variables + array_intersect_key($this->variables->all(), array_flip($names)))->name;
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
   *
   * The person typed the name of the command that this one is a part of.
   */
  protected function formatCommandLine(?string $where = NULL): string {
    $name = (string) $this->input->getFirstArgument();

    return str_replace(' ' . escapeshellarg($name), ' ' . $name, parent::formatCommandLine($where));
  }

  /**
   * {@inheritdoc}
   *
   * An environment must not control the terminal.
   */
  protected function printOutput(string $data): void {
    parent::printOutput(implode("\n", array_map(Report::clean(...), explode("\n", $data))));
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $environment = $this->environment;

    if ($this->isNew && $this->sanitize && $environment instanceof HostingEnvironment) {
      $name = (string) $this->copy;
      $contract = new Contract(sprintf('"%s" has the sanitized export %s', $environment->name, $name), fn(): bool => $this->hasExport($environment), ['VORTEX_STEP_COPY' => $name]);
      $this->step('export-copy', sprintf('Export %s in %s', $name, $environment->identify()), fn() => $this->exportCopy($environment), changes: 'the copies in ' . $environment->name, contract: $contract);
    }

    $this->handleDownload();
  }

  /**
   * Asks the environment which copies it has.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param string $name
   *   Name of the copy to ask about, or an empty string for the newest one.
   *
   * @return \DrevOps\VortexTooling\Remote\CopyOffer
   *   The answer. The environment confirmed its name and its type.
   */
  protected function askForCopies(HostingEnvironment $environment, string $name = ''): CopyOffer {
    $process = $this->connectQuietly($this->getServeCommand($environment, 'find', $name));
    $offer = $process->isSuccessful() ? CopyOffer::find($process->getOutput()) : NULL;

    if (!$offer instanceof CopyOffer) {
      throw new \RuntimeException($this->explainFailedConnection($environment, $process) ?? sprintf('The environment "%s" did not say which copies it has: exit code %d. The deployed code needs a version of Vortex that can send copies.', $environment->name, $process->getExitCode()));
    }

    $this->checkIdentity($environment, $offer->name, $offer->type);

    return $offer;
  }

  /**
   * Checks whether the environment has the new export.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return bool
   *   TRUE if it does.
   */
  protected function hasExport(HostingEnvironment $environment): bool {
    $name = (string) $this->copy;

    return $this->askForCopies($environment, $name)->found === $name;
  }

  /**
   * Exports the sanitized copy in the environment.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   */
  protected function exportCopy(HostingEnvironment $environment): void {
    $this->checkResult($environment, $this->runProcess($this->getServeCommand($environment, 'export', (string) $this->copy), []));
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

    if ($this->dump instanceof HostingDump) {
      try {
        $this->downloadDump($environment, $this->dump->id, $path);

        return;
      }
      catch (\RuntimeException $exception) {
        // The copy keeps its approved name, so its data can be newer than that.
        $this->printNote('The dump that the hosting has cannot be used: ' . $exception->getMessage());
      }
    }

    $this->printNote('Asking the hosting for a new dump.');
    $this->downloadDump($environment, $this->createDump($environment), $path);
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
    $header = CopyOffer::createHeader($name);
    $file = GzipDecoder::open($path, 'wb');
    $decoder = new GzipDecoder(GzipDecoder::createWriter($file, $path));
    $preamble = '';
    $is_started = FALSE;

    try {
      $process = $this->streamProcess($this->getServeCommand($environment, 'send', $name), [], static function (string $data) use ($decoder, $header, &$preamble, &$is_started): void {
        if (!$is_started) {
          $preamble .= $data;
          $position = strpos($preamble, $header);

          if ($position === FALSE) {
            if (strlen($preamble) > self::PREAMBLE_LIMIT) {
              throw new \RuntimeException('The environment sent something else than a copy.');
            }

            return;
          }

          $is_started = TRUE;
          $data = substr($preamble, $position + strlen($header));
          $preamble = '';
        }

        $decoder->add($data);
      });
    }
    finally {
      fclose($file);
    }

    $this->checkResult($environment, $process);
    $decoder->finish();
  }

  /**
   * Asks the hosting for a new dump and waits for it.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   *
   * @return string
   *   The ID of the dump.
   */
  protected function createDump(HostingEnvironment $environment): string {
    if ($this->getHosting() === Hosting::Acquia) {
      return $this->createAcquiaCli()->createBackup($environment->id, $this->acquiaDbName, $this->acquiaBackupMaxWait, $this->acquiaBackupWaitInterval);
    }

    $cli = $this->createLagoonCli();
    $id = $cli->startTask('drush-sqldump', $environment->id);
    $cli->waitForTask($id, $this->lagoonStatusRetries * $this->lagoonStatusInterval, $this->lagoonStatusInterval);

    return $id;
  }

  /**
   * Downloads and unpacks a dump that the hosting has.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param string $id
   *   The ID of the dump.
   * @param string $path
   *   Path to write to.
   */
  protected function downloadDump(HostingEnvironment $environment, string $id, string $path): void {
    $is_lagoon = $this->getHosting() === Hosting::Lagoon;
    $url = $is_lagoon ? $this->createLagoonCli()->getDumpUrl($id) : $this->createAcquiaCli()->getBackupUrl($environment->id, $this->acquiaDbName, $id);
    $archive = $path . '.gz';

    try {
      CopyWriter::createPrivateFile($archive);
      $response = $this->http->downloadSigned($url, $archive, $is_lagoon ? $this->lagoonDownloadTimeout : 0);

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

  /**
   * Gets the command line that runs 'vortex serve copy' in the environment.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param string $action
   *   The action.
   * @param string $name
   *   The name of a copy, which has no characters that a shell changes.
   *
   * @return list<string>
   *   The SSH client and its arguments.
   */
  protected function getServeCommand(HostingEnvironment $environment, string $action, string $name = ''): array {
    return $this->getEnvironmentCommandLine($environment, rtrim(ServeCopyCommand::NAME . ' ' . $action . ' ' . $name));
  }

  /**
   * Checks that a command succeeded in the environment.
   *
   * @param \DrevOps\VortexTooling\HostingEnvironment $environment
   *   The environment.
   * @param \Symfony\Component\Process\Process $process
   *   The finished SSH client.
   */
  protected function checkResult(HostingEnvironment $environment, Process $process): void {
    if (!$process->isSuccessful()) {
      throw new \RuntimeException($this->explainFailedConnection($environment, $process) ?? sprintf('The command failed in "%s" with exit code %d.', $environment->name, $process->getExitCode()));
    }
  }

}
