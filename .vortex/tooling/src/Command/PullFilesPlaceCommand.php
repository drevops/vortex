<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reach;
use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\Files\FileSource;
use DrevOps\VortexTooling\Files\FilesWriter;
use DrevOps\VortexTooling\Files\FileTree;
use DrevOps\VortexTooling\Files\TarReader;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\SignalGuard;
use DrevOps\VortexTooling\TemporaryDirectory;

/**
 * Base class of the internal commands that pull files from a place.
 *
 * Each command downloads an archive. Its files are added to the site's, and
 * replace those that differ.
 */
abstract class PullFilesPlaceCommand extends PullDbPlaceCommand {

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Files;

  #[Setting('VORTEX_FILES_PULL_SANITIZE', 'Pull sanitized files, not real', flags: ['sanitized' => '1', 'raw' => '0'])]
  protected bool $sanitize = TRUE;

  #[Setting('VORTEX_FILES_PULL_MAX_AGE_HOURS', 'Stop when the name of the copy says that it is older than this. Empty for no check', option: 'max-age-hours')]
  protected ?int $maxAgeHours = NULL;

  /**
   * Paths to leave out.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_FILES_PULL_EXCLUDE', "Paths in the files directory to leave out. '*' stands for any characters except a slash", option: 'exclude')]
  protected array $exclude = FilesLayout::GENERATED;

  #[Setting('VORTEX_FILES_DIR', "The site's public files directory. Empty for sites/default/files in the web root", numberedDescription: 'Directory for the files that a migration reads. Empty for files2 next to the copies')]
  protected string $dir = '';

  /**
   * Downloads the files.
   *
   * @param string $dir
   *   A private and empty directory for the archive. It is removed at the end.
   *
   * @return \DrevOps\VortexTooling\Files\FileSource
   *   The files.
   */
  abstract protected function fetch(string $dir): FileSource;

  /**
   * Finds the files of the dataset.
   *
   * @return \DrevOps\VortexTooling\Files\FilesLayout
   *   Where they are, without the excluded ones.
   */
  protected function getLayout(): FilesLayout {
    return FilesLayout::create($this->variables, $this->exclude, $this->dataset);
  }

  /**
   * Creates the facts about a pull.
   *
   * @param \DrevOps\VortexTooling\Decision\PlaceType $type
   *   The type of the place.
   * @param \DrevOps\VortexTooling\Decision\Mark|null $copy
   *   The mark of the copy in the place, or NULL if there is none.
   * @param bool $is_too_old
   *   Whether the copy is older than the pull accepts.
   * @param \DrevOps\VortexTooling\Decision\Reach $reach
   *   How the place is reached.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected function createPullFacts(PlaceType $type, ?Mark $copy, bool $is_too_old, Reach $reach = Reach::Available): Facts {
    $location = Location::detect($this->variables->all());
    $is_production = $location === Location::Production;

    return new Facts(
      Operation::Pull,
      $location,
      dataset: $this->dataset,
      place: $type,
      placeReach: $reach,
      isPlaceNamed: $this->isPlaceNamed,
      mark: $this->getMark(),
      isMarkNamed: $this->isMarkNamed(),
      copy: $copy,
      isCopyTooOld: $is_too_old,
      hasData: $is_production && !(new FileTree($this->getLayout()))->isEmpty(),
      environment: $is_production ? ImportDbCommand::PRODUCTION : '',
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $layout = $this->getLayout();
    $contract = new Contract($layout->publicDir . ' exists', static fn(): bool => is_dir($layout->publicDir), ['VORTEX_STEP_DIR' => $layout->publicDir]);

    $this->step('pull-files', sprintf('Add and replace files in %s with those from %s', $layout->publicDir, $this->getLabel()), fn() => SignalGuard::run(fn() => $this->pull($layout)), changes: sprintf('the %s of the site', $this->dataset->describe()), contract: $contract);
  }

  /**
   * Downloads the files and adds them to the site's.
   *
   * @param \DrevOps\VortexTooling\Files\FilesLayout $layout
   *   Where the files go.
   */
  protected function pull(FilesLayout $layout): void {
    $temporary = new TemporaryDirectory(Copy::getDir($this->variables, $this->dataset), '.files');
    $source = $this->fetch($temporary->path);
    $writer = new FilesWriter($layout);

    // Nothing is replaced when the archive is not complete or not safe.
    $writer->check($source);

    if (!is_dir($layout->publicDir) && !@mkdir($layout->publicDir, 0777, TRUE) && !is_dir($layout->publicDir)) {
      throw new \RuntimeException(sprintf('Unable to create the directory %s.', $layout->publicDir));
    }

    $writer->write($source);
    $this->printNote(sprintf('Files added: %d, replaced: %d, the same already: %d.', $writer->added, $writer->replaced, $writer->unchanged));
    $this->printLinks($source);
    $this->printExecutable($writer);
  }

  /**
   * Prints how many links were left out, if there are any.
   *
   * @param \DrevOps\VortexTooling\Files\FileSource $source
   *   The files.
   */
  protected function printLinks(FileSource $source): void {
    if ($source->countLinks() > 0) {
      $this->printNote(sprintf('Links left out: %d.', $source->countLinks()));
    }
  }

  /**
   * Prints how many files were left out as code, if there are any.
   *
   * @param \DrevOps\VortexTooling\Files\FilesWriter $writer
   *   The writer, after it wrote the files.
   */
  protected function printExecutable(FilesWriter $writer): void {
    if ($writer->executable > 0) {
      $this->printNote(sprintf('Files left out because a web server could run them, such as .htaccess and .php: %d.', $writer->executable));
    }
  }

  /**
   * Opens a downloaded archive.
   *
   * @param string $path
   *   Path of the archive.
   *
   * @return \DrevOps\VortexTooling\Files\FileSource
   *   Its files.
   */
  protected function openArchive(string $path): FileSource {
    return new TarReader($path);
  }

}
