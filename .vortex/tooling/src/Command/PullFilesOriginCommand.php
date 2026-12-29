<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\Files\FileSource;
use DrevOps\VortexTooling\Files\FilesWriter;
use DrevOps\VortexTooling\Files\FileTree;
use DrevOps\VortexTooling\Files\TarReader;
use DrevOps\VortexTooling\Files\ZipReader;
use DrevOps\VortexTooling\GzipDecoder;
use DrevOps\VortexTooling\HostingCli\AcquiaCli;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Provider;
use DrevOps\VortexTooling\Remote\CopyOffer;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls files from an origin, outside the project.
 *
 * The files are real, so they are sanitized on this machine before the site
 * gets them.
 */
#[AsCommand('pull files origin', 'Pull files from an origin')]
class PullFilesOriginCommand extends PullFilesPlaceCommand {

  use EnvironmentsTrait;
  use ReceivesCopyTrait;
  use SanitizerTrait;
  use SshTrait;

  /**
   * The origin to pull from.
   */
  protected Place $place;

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
   * Sets the origin to pull from.
   *
   * @param \DrevOps\VortexTooling\Place $place
   *   The origin.
   * @param bool $is_named
   *   Whether it was given on the command line.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  public function usePlace(Place $place, bool $is_named): array {
    $this->place = $place;
    $this->isPlaceNamed = $is_named;
    $storage = Storage::create($place, $this->http);
    $problems = $storage instanceof Storage ? $storage->findProblems() : $place->findMissing(TRUE);

    if ($problems === [] && $place->provider === Provider::Url && !str_starts_with(strtolower($place->get('ADDRESS')), 'https://')) {
      $problems[] = sprintf('%s must begin with "https://".', $place->settingVariable('ADDRESS'));
    }

    return [...$problems, ...$this->findAgeProblems()];
  }

  /**
   * {@inheritdoc}
   */
  public function describePlace(): array {
    return ['Copy' => $this->getCopy()] + parent::describePlace();
  }

  /**
   * {@inheritdoc}
   */
  protected function getLabel(): string {
    return $this->place->getLabel();
  }

  /**
   * {@inheritdoc}
   */
  protected function getPlace(): Place {
    return $this->place;
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    return match ($this->place->provider) {
      Provider::Ftp, Provider::S3 => $this->place->get('FILE'),
      Provider::Acquia => sprintf('the files of %s (%s)', $this->place->get('APP_NAME'), $this->place->get('ENVIRONMENT')),
      Provider::Lagoon => sprintf('the files of %s (%s)', $this->place->get('PROJECT'), $this->place->get('ENVIRONMENT')),
      // The address can have a login in it.
      default => 'the archive at ' . $this->place->settingVariable('ADDRESS'),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $file = in_array($this->place->provider, [Provider::Ftp, Provider::S3], TRUE) ? basename($this->place->get('FILE')) : '';
    $this->copy = Copy::parse($file);

    return $this->createPullFacts(PlaceType::Origin, NULL, $this->isTooOld($this->copy?->time));
  }

  /**
   * {@inheritdoc}
   */
  protected function fetch(string $dir): FileSource {
    $path = $dir . '/archive';
    CopyWriter::createPrivateFile($path);
    $source = $this->download($path);

    return $this->sanitize ? $this->sanitizeFiles($source, $path, $dir . '/files') : $source;
  }

  /**
   * Downloads the archive.
   *
   * @param string $path
   *   Path to save it to.
   *
   * @return \DrevOps\VortexTooling\Files\FileSource
   *   Its files.
   */
  protected function download(string $path): FileSource {
    if ($this->place->provider === Provider::Acquia || $this->place->provider === Provider::Lagoon) {
      return $this->downloadSite($path);
    }

    $storage = Storage::create($this->place, $this->http);

    if ($storage instanceof Storage) {
      $storage->download($this->place->get('FILE'), $path);

      return $this->openArchive($path);
    }

    $response = $this->http->downloadFile($this->place->get('ADDRESS'), $path);

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('The download from %s failed: HTTP status %s.', $this->place->settingVariable('ADDRESS'), $response->describe()));
    }

    return ZipReader::isZip($path) ? new ZipReader($path, $this->place->get('UNZIP_PASSWORD')) : $this->openArchive($path);
  }

  /**
   * Downloads the files of another project's site over SSH.
   *
   * That site may not have Vortex, so its own 'tar' makes the archive.
   *
   * @param string $path
   *   Path to save the archive to.
   *
   * @return \DrevOps\VortexTooling\Files\FileSource
   *   Its files.
   */
  protected function downloadSite(string $path): FileSource {
    $is_lagoon = $this->place->provider === Provider::Lagoon;
    $site = $is_lagoon ? $this->findLagoonSite() : $this->findAcquiaSite();
    $ssh = $this->createSshClient($this->place->find('SSH_FILE')?->value, $this->place->get('SSH_FINGERPRINT'), $is_lagoon ? $this->lagoonCliPath : $this->acquiaCliPath);

    // A pattern can match more in 'tar', so only the layout applies patterns.
    $excludes = array_filter([...$this->exclude, FilesLayout::COPIES], static fn(string $exclude): bool => strpbrk($exclude, '*?[\\') === FALSE);
    $options = array_map(static fn(string $exclude): string => '--exclude=' . escapeshellarg('./' . trim($exclude, '/')), $excludes);
    // GNU tar exits with 1 when a file changed while it was read.
    $command = sprintf("cd %s && printf '\\n%%s\\n' %s && { tar -czf - %s . || [ $? -eq 1 ]; }", escapeshellarg($this->place->get('REMOTE_DIR')), escapeshellarg(rtrim(CopyOffer::createHeader(ServeFilesCommand::HEADER))), implode(' ', $options));

    $file = GzipDecoder::open($path, 'wb');

    try {
      $this->receive($site, $ssh->getCommandLine($site->address, $command, $is_lagoon ? $this->place->get('SSH_PORT') : ''), ServeFilesCommand::HEADER, GzipDecoder::createWriter($file, $path));
    }
    finally {
      fclose($file);
    }

    return new TarReader($path, FALSE);
  }

  /**
   * Finds the other project's environment on Lagoon.
   *
   * @return \DrevOps\VortexTooling\HostingEnvironment
   *   The environment.
   */
  protected function findLagoonSite(): HostingEnvironment {
    $name = $this->place->get('ENVIRONMENT');
    $user = strtolower((string) preg_replace('/[^a-z0-9-]+/i', '-', $this->place->get('PROJECT') . '-' . $name));

    return new HostingEnvironment($name, $name, '', [], address: $user . '@' . $this->place->get('SSH_HOST'));
  }

  /**
   * Finds the other project's environment on Acquia.
   *
   * @return \DrevOps\VortexTooling\HostingEnvironment
   *   The environment.
   */
  protected function findAcquiaSite(): HostingEnvironment {
    $cli = new AcquiaCli($this->output, $this->createToolDownloader(), AcquiaCli::createTool($this->acquiaCliVersion, $this->acquiaCliPath), $this->place->get('KEY'), $this->place->get('SECRET'));

    foreach ($cli->listEnvironments($cli->findApplication($this->place->get('APP_NAME'), $this->place->settingVariable('APP_NAME'))) as $environment) {
      if (strcasecmp($environment->name, $this->place->get('ENVIRONMENT')) === 0) {
        return $environment;
      }
    }

    throw new \RuntimeException(sprintf('The Acquia application has no environment "%s". Change %s.', $this->place->get('ENVIRONMENT'), $this->place->settingVariable('ENVIRONMENT')));
  }

  /**
   * Sanitizes the files before the site gets them.
   *
   * @param \DrevOps\VortexTooling\Files\FileSource $source
   *   The real files.
   * @param string $archive
   *   Path of the archive with the real files. It is removed.
   * @param string $dir
   *   Directory to unpack them to.
   *
   * @return \DrevOps\VortexTooling\Files\FileSource
   *   The sanitized files.
   */
  protected function sanitizeFiles(FileSource $source, string $archive, string $dir): FileSource {
    $sanitizer = $this->findSanitizer();
    mkdir($dir, 0700);
    $layout = new FilesLayout($dir, NULL, $this->exclude);
    $writer = new FilesWriter($layout);
    $writer->write($source);
    $this->printLinks($source);
    $this->printExecutable($writer);
    unlink($archive);

    // The container does not mount the project in CI, so this runs here.
    $profile = '--profile=' . $this->dataset->getProfile();
    $process = $this->runProcess([$sanitizer, 'export', 'files', $profile, '--in-place', $dir], $this->variables->all());

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('sanitizer failed with exit code %d. The files of the site were not changed.', $process->getExitCode()));
    }

    return new FileTree(new FilesLayout($dir));
  }

}
