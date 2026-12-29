<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\Files\FileSource;
use DrevOps\VortexTooling\Files\FilesWriter;
use DrevOps\VortexTooling\Files\FileTree;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\SignalGuard;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Saves the site's files as a copy, which is a directory.
 */
#[AsCommand('export files', "Save the site's files as a copy")]
class ExportFilesCommand extends ExportCommand {

  use FilesSanitizerTrait;

  /**
   * {@inheritdoc}
   */
  protected Dataset $dataset = Dataset::Files;

  #[Setting('VORTEX_FILES_EXPORT_SANITIZE', 'Sanitize the exported files', flags: ['sanitized' => '1', 'raw' => '0'])]
  protected bool $sanitize = TRUE;

  #[Setting('VORTEX_FILES_EXPORT_KEEP_DAYS', 'Remove the sanitized exports that are older than this, but never the newest one. Empty to keep them all')]
  protected ?int $keepDays = NULL;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('directory', InputArgument::OPTIONAL, sprintf('Directory to create. A name without a slash is put in %s. A new name by default', $this->dataset->getCopiesVariable()));
  }

  /**
   * {@inheritdoc}
   */
  protected function readArguments(): void {
    $target = $this->input->getArgument('directory');
    $target = is_string($target) ? $target : '';
    $path = rtrim($target, '/');

    // A slash at the end is enough to make a name a path.
    if ($path !== $target && !str_contains($path, '/')) {
      $path = $path === '' ? '/' : './' . $path;
    }

    $this->target = $path === '' ? NULL : $path;

    if ($this->target !== NULL) {
      $this->checkTarget($this->target);
    }
  }

  /**
   * Checks that the copy can be written to the directory that was asked for.
   *
   * @param string $target
   *   The name or the path.
   *
   * @throws \UnexpectedValueException
   *   If it cannot.
   */
  protected function checkTarget(string $target): void {
    $path = $this->resolve($target);

    if (file_exists($path)) {
      throw new \UnexpectedValueException(sprintf('"%s" exists already. Name a new directory.', $target));
    }

    $copy = Copy::parse(basename($target));

    // The name of a copy is a claim about its data.
    if ($copy instanceof Copy && ($copy->dataset !== $this->dataset || $copy->extension !== '' || $copy->sanitized !== $this->sanitize)) {
      throw new \UnexpectedValueException(sprintf('"%s" is not a name for a %s copy of these files. Use another name, or leave it out.', $target, $this->sanitize ? 'sanitized' : 'raw'));
    }

    // The web server denies only the directory with the copies.
    if (FilesLayout::isInside($path, $this->dir)) {
      return;
    }

    $layout = $this->getLayout();
    $site = FilesLayout::create($this->variables);
    $webroot = './' . (($this->variables->get('WEBROOT')->value ?? '') ?: 'web');

    foreach ([$webroot, $layout->publicDir, $layout->privateDir, $site->publicDir, $site->privateDir] as $dir) {
      if (FilesLayout::isInside($path, $dir)) {
        throw new \UnexpectedValueException(sprintf('"%s" is in %s, which the site uses. The web server could serve the copy. Name a directory outside it.', $target, $dir));
      }
    }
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
  protected function collectFacts(): Facts {
    return new Facts(
      Operation::Export,
      Location::detect($this->variables->all()),
      dataset: $this->dataset,
      mark: $this->sanitize ? Mark::Sanitized : Mark::Raw,
      isMarkNamed: isset($this->settings->findGiven($this->input)[$this->dataset->variable('EXPORT_SANITIZE')]),
      hasData: !(new FileTree($this->getLayout()))->isEmpty(),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return $decision->reason === Reason::NoData ? sprintf('The site has no %s to export.', $this->dataset->describe()) : parent::explain($decision);
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $copy = new Copy($this->dataset, EnvironmentName::detect($this->variables->all())->name, $this->sanitize, new \DateTimeImmutable());
    $this->path = $this->resolve($this->target ?? (string) $copy);
    $this->scriptPath = $this->path;

    $contract = new Contract(
      $this->path . ' has files, and a copy has the time in its name as its date',
      fn(): bool => is_dir($this->path) && !(new FileTree(new FilesLayout($this->path)))->isEmpty() && $this->hasExportDate(),
      ['VORTEX_STEP_DIR' => fn(): string => $this->scriptPath],
      fn(\Closure $run) => $this->save(fn(string $path) => $this->runForPath($run, $path)),
    );

    $description = sprintf('Export the %s files to %s', $this->sanitize ? 'sanitized' : 'real', $this->path);
    $this->step('export-files', $description, fn() => $this->save($this->export(...)), changes: 'the copies on this machine', contract: $contract);
    $this->addCleanupStep();
  }

  /**
   * {@inheritdoc}
   */
  protected function runSteps(): void {
    parent::runSteps();

    $this->output->writeln(OutputFormatter::escape('Copy: ' . $this->path));
  }

  /**
   * Saves the copy, and leaves nothing behind when it is not complete.
   *
   * @param \Closure $write
   *   Writes the files to the directory that it receives.
   */
  protected function save(\Closure $write): void {
    SignalGuard::run(fn() => CopyWriter::saveExport($this->path, function (string $path) use ($write): void {
      // Only the owner can read real files.
      if (!@mkdir($path, $this->sanitize ? 0777 : 0700)) {
        throw new \RuntimeException(sprintf('Unable to write to %s.', dirname($path)));
      }

      $write($path);

      if ((new FileTree(new FilesLayout($path)))->isEmpty()) {
        throw new \RuntimeException(sprintf('%s is empty. No copy was saved.', $this->path));
      }
    }));
  }

  /**
   * Writes the files.
   *
   * @param string $path
   *   Directory to write to.
   */
  protected function export(string $path): void {
    $source = $this->createSource();
    $writer = new FilesWriter(new FilesLayout($path), TRUE);

    try {
      $writer->write($source);
    }
    catch (\RuntimeException $exception) {
      throw new \RuntimeException($exception->getMessage() . ' No copy was saved.', 0, $exception);
    }

    $this->printNote(sprintf('Files exported: %d.', $writer->added));

    if ($source->countLinks() > 0) {
      $this->printNote(sprintf('Links left out: %d.', $source->countLinks()));
    }
  }

  /**
   * Creates the source of the files.
   *
   * @return \DrevOps\VortexTooling\Files\FileSource
   *   The sanitized files, or the real ones.
   */
  protected function createSource(): FileSource {
    return $this->sanitize ? $this->createFilesSanitizer($this->getLayout()) : new FileTree($this->getLayout());
  }

}
