<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\DataStream;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\Files\FileTree;
use DrevOps\VortexTooling\Files\TarWriter;
use DrevOps\VortexTooling\GzipEncoder;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\SignalGuard;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Sends the site's files to the depots, and removes their old archives.
 *
 * The archive is sent while it is made, so it takes no space on the disk.
 */
#[AsCommand('push files', "Send the site's files to the depots, sanitized while they are sent")]
class PushFilesCommand extends PushCommand {

  use FilesSanitizerTrait;

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Files;

  /**
   * Names of the depots, or NULL for every depot that can be used here.
   *
   * @var list<string>|null
   */
  #[Setting('VORTEX_FILES_PUSH_TO', 'Depots to send to, such as depot or depot2. When it is not set, every depot whose keys are set here', option: 'to')]
  protected ?array $to = NULL;

  #[Setting('VORTEX_FILES_PUSH_SANITIZE', 'Sanitize the files that are sent', flags: ['sanitized' => '1', 'raw' => '0'])]
  protected bool $sanitize = TRUE;

  /**
   * Path of the exported directory, or an empty string for the site's files.
   */
  protected string $path = '';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('directory', InputArgument::OPTIONAL, sprintf('An exported directory, which is sent as it is: a name in %s, or a path with a slash in it. The %s of the site by default', $this->dataset->getCopiesVariable(), $this->dataset->describe()));
  }

  /**
   * {@inheritdoc}
   */
  protected function findCopy(): void {
    $name = $this->input->getArgument('directory');
    $this->path = '';

    if (!is_string($name)) {
      return;
    }

    if (trim($name, '/') === '') {
      throw new \RuntimeException('The name of the directory is empty.');
    }

    $this->path = rtrim(Copy::findPath($this->variables, $name, $this->dataset), '/');
    $this->checkCopy();
  }

  /**
   * Checks that the directory can be sent as a copy of the files.
   */
  protected function checkCopy(): void {
    if (!is_dir($this->path)) {
      throw new \RuntimeException(sprintf(file_exists($this->path) ? '%s is not a directory.' : '%s does not exist.', $this->path));
    }

    $copy = Copy::parse(basename($this->path));

    if ($copy instanceof Copy && $copy->dataset !== $this->dataset) {
      throw new \RuntimeException(sprintf('%s is a copy of "%s", not of "%s".', $this->path, $copy->dataset->getName(), $this->dataset->getName()));
    }

    CopyWriter::check($this->path);
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $given = $this->settings->findGiven($this->input);

    return new Facts(
      Operation::Push,
      Location::detect($this->variables->all()),
      dataset: $this->dataset,
      place: PlaceType::DumpDepot,
      isPlaceNamed: isset($given[$this->dataset->variable('PUSH_TO')]),
      mark: $this->sanitize ? Mark::Sanitized : Mark::Raw,
      isMarkNamed: isset($given[$this->dataset->variable('PUSH_SANITIZE')]),
      copy: $this->findMark(),
      isCopyNamed: $this->path !== '',
      hasData: $this->path === '' && !(new FileTree($this->getLayout()))->isEmpty(),
    );
  }

  /**
   * Finds the mark of the directory.
   *
   * @return \DrevOps\VortexTooling\Decision\Mark|null
   *   The mark, or NULL when the site's files are sent.
   */
  protected function findMark(): ?Mark {
    if ($this->path === '') {
      return NULL;
    }

    return Copy::parse(basename($this->path))?->sanitized ? Mark::Sanitized : Mark::Raw;
  }

  /**
   * Finds the files of the site.
   *
   * @return \DrevOps\VortexTooling\Files\FilesLayout
   *   Where they are, without the ones that Drupal makes again.
   */
  protected function getLayout(): FilesLayout {
    return FilesLayout::create($this->variables, FilesLayout::GENERATED, $this->dataset);
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    if ($decision->reason === Reason::NoData) {
      return sprintf('The site has no %s to send.', $this->dataset->describe());
    }

    if ($decision->reason !== Reason::WrongMark) {
      return parent::explain($decision);
    }

    return $this->sanitize
      ? sprintf('%s counts as real data, because its name does not say that it is sanitized. Use --raw to send real data.', $this->path)
      : sprintf('%s is sanitized, but a raw copy was asked for. Use --sanitized to send it.', $this->path);
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    return parent::describe($decision, $facts) + ['Files' => $this->getSourceDir(), 'To' => $this->describeDepots()];
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    // The name of a new archive has the time in it.
    return sprintf('%s to %s', $this->path === '' ? sprintf('the %s %s of the site', $this->sanitize ? 'sanitized' : 'real', $this->dataset->describe()) : $this->path, $this->describeDepots());
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $name = basename($this->path) . '.tar.gz';

    if ($this->path === '') {
      $environment = EnvironmentName::detect($this->variables->all())->name;
      $name = (string) new Copy($this->dataset, $environment, $this->sanitize, new \DateTimeImmutable(), 'tar.gz');
    }

    $this->listPushSteps($name, ['VORTEX_STEP_COPY' => $name, 'VORTEX_STEP_DIR' => $this->getSourceDir()]);
  }

  /**
   * Gets the directory with the files to send.
   *
   * @return string
   *   The exported directory, or the public files directory of the site.
   */
  protected function getSourceDir(): string {
    return $this->path === '' ? $this->getLayout()->publicDir : $this->path;
  }

  /**
   * {@inheritdoc}
   */
  protected function upload(Storage $storage, string $name): void {
    if ($this->path !== '') {
      // A project's script can change the directory after the first check.
      $this->checkCopy();
    }

    SignalGuard::run(fn() => $storage->uploadParts(DataStream::read($this->writeArchive(...)), $name));
  }

  /**
   * Writes the compressed archive.
   *
   * @param \Closure $write
   *   Receives each part.
   */
  protected function writeArchive(\Closure $write): void {
    $encoder = new GzipEncoder($write);

    if ($this->path === '' && $this->sanitize) {
      $source = $this->createFilesSanitizer($this->getLayout());
      $source->writeArchive($encoder->add(...));
    }
    else {
      $source = new FileTree($this->path === '' ? $this->getLayout() : new FilesLayout($this->path));
      $archive = new TarWriter($encoder->add(...));
      $archive->addTree($source);
      $archive->finish();
    }

    $encoder->finish();

    if ($source->countLinks() > 0) {
      $this->printNote(sprintf('Links left out: %d.', $source->countLinks()));
    }
  }

}
