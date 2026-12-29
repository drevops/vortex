<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\DatabaseContainer;
use DrevOps\VortexTooling\DatabaseImage;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Form;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\DockerImages;
use DrevOps\VortexTooling\EnvironmentName;
use DrevOps\VortexTooling\ImageReference;
use DrevOps\VortexTooling\LoadedCopy;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Saves the site's database as a copy.
 */
#[AsCommand('export db', "Save the site's database as a copy")]
class ExportDbCommand extends ExportCommand {

  use DatabaseImageTrait;
  use SanitizedDumpTrait;

  #[Setting('VORTEX_DB_EXPORT_SANITIZE', 'Sanitize the exported data', flags: ['sanitized' => '1', 'raw' => '0'])]
  protected bool $sanitize = TRUE;

  #[Setting('VORTEX_DB_STORAGE', 'Form of a copy when the command line does not name one: dump or image. Hosting always exports a dump')]
  protected string $storage = 'dump';

  #[Setting('VORTEX_DB_EXPORT_KEEP_DAYS', 'Remove the sanitized exports that are older than this, but never the newest one. Empty to keep them all')]
  protected ?int $keepDays = NULL;

  /**
   * The form to export to.
   */
  protected Form $form;

  /**
   * Whether the form was given on the command line.
   */
  protected bool $isFormNamed;

  /**
   * The image to write. Without a tag, it gets the name of its copy as 1.
   */
  protected ?ImageReference $image = NULL;

  /**
   * The registry depot whose base image the container has to start from.
   */
  protected ?Place $depot = NULL;

  /**
   * The copy that the database remembers, or NULL if it has no known name.
   */
  protected ?Copy $loadedCopy = NULL;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('form', InputArgument::OPTIONAL, sprintf('Form of the copy: dump or image. The value of %s by default', $this->dataset->variable('STORAGE')));
    $this->addArgument('target', InputArgument::OPTIONAL, sprintf('File or image to write. The name of a file without a slash is put in %s. A new name by default', $this->dataset->variable('DIR')));
  }

  /**
   * {@inheritdoc}
   */
  protected function readArguments(): void {
    $form = $this->input->getArgument('form');
    $target = $this->input->getArgument('target');

    // The form can be left out before a target.
    if (is_string($form) && !Form::tryFrom($form) instanceof Form && $target === NULL) {
      $target = $form;
      $form = NULL;
    }

    $this->isFormNamed = is_string($form);
    $name = is_string($form) ? $form : $this->storage;
    $this->form = Form::tryFrom($name) ?? throw new \UnexpectedValueException(sprintf('%s must be dump or image, but it is "%s".', $this->isFormNamed ? 'The form of the copy' : $this->dataset->variable('STORAGE'), $name));
    $this->target = is_string($target) && $target !== '' ? $target : NULL;

    if ($this->form === Form::Image) {
      if (!Location::detect($this->variables->all())->isHosting()) {
        $this->readImage($this->target);
        $this->target = NULL;

        return;
      }

      // The name of an image is not a path to write a dump to.
      if ($this->isFormNamed) {
        $this->target = NULL;
      }
    }

    if ($this->target !== NULL) {
      $this->checkTarget($this->target);
    }
  }

  /**
   * Reads the name of the image to write.
   *
   * @param string|null $target
   *   The name, or NULL for a new name in the first registry depot.
   *
   * @throws \UnexpectedValueException
   *   If the image cannot have that name.
   */
  protected function readImage(?string $target): void {
    $depots = DatabaseImage::findDepots($this->variables, $this->dataset);
    $this->depot = $depots[0] ?? NULL;

    if ($target === NULL) {
      if (!$this->depot instanceof Place) {
        throw new \UnexpectedValueException(sprintf('An image without a name needs a registry depot. Set %s, or a numbered one, to "registry", or name the image.', $this->dataset->variable('DEPOT')));
      }

      $this->image = ImageReference::parse(DatabaseImage::getDepotImage($this->depot)->getName());

      return;
    }

    $this->image = ImageReference::parse($target);

    if (!$this->image instanceof ImageReference || $this->image->digest !== NULL) {
      throw new \UnexpectedValueException(sprintf('"%s" is not a name for a new image, such as "ghcr.io/myorg/mysite:before-upgrade".', $target));
    }

    $this->depot = DatabaseImage::findDepot($this->variables, $this->image, $this->dataset) ?? $this->depot;
  }

  /**
   * Checks that a file can have the name that was asked for.
   *
   * @param string $target
   *   The name or the path.
   *
   * @throws \UnexpectedValueException
   *   If it cannot.
   */
  protected function checkTarget(string $target): void {
    if (str_ends_with($target, '/') || is_dir($this->resolve($target))) {
      throw new \UnexpectedValueException(sprintf('"%s" is a directory. Name a file.', $target));
    }

    $copy = Copy::parse(basename($target));

    // The name of a copy is a claim about its data.
    if ($copy instanceof Copy && ($copy->dataset !== $this->dataset || $copy->extension !== 'sql' || $copy->sanitized !== $this->sanitize)) {
      throw new \UnexpectedValueException(sprintf('"%s" is not a name for a %s dump of this database. Use another name, or leave it out.', $target, $this->sanitize ? 'sanitized' : 'raw'));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $has_docker = $this->container->hasDocker();
    $has_data = $this->hasTables();
    $this->loadedCopy = $this->form === Form::Image && $has_docker && $has_data ? $this->findLoadedCopy() : NULL;

    return new Facts(
      Operation::Export,
      Location::detect($this->variables->all()),
      dataset: $this->dataset,
      mark: $this->sanitize ? Mark::Sanitized : Mark::Raw,
      isMarkNamed: isset($this->settings->findGiven($this->input)[$this->dataset->variable('EXPORT_SANITIZE')]),
      copy: match (TRUE) {
        !$this->loadedCopy instanceof Copy => NULL,
        $this->loadedCopy->sanitized => Mark::Sanitized,
        default => Mark::Raw,
      },
      form: $this->form,
      isFormNamed: $this->isFormNamed,
      hasDocker: $has_docker,
      hasData: $has_data,
    );
  }

  /**
   * Finds the copy that the database was loaded from.
   *
   * @return \DrevOps\VortexTooling\Copy|null
   *   The copy, or NULL if its name does not describe the data.
   */
  protected function findLoadedCopy(): ?Copy {
    $loaded = new LoadedCopy($this->drushQuietly(...));
    $copy = Copy::parse($loaded->recall() ?? '');

    // After a sanitization, the server's files can still have the real data.
    return $copy?->dataset === $this->dataset && (!$copy->sanitized || $loaded->isClean()) ? $copy : NULL;
  }

  /**
   * Checks whether the site's database has any tables.
   *
   * @return bool
   *   TRUE if it has.
   */
  protected function hasTables(): bool {
    return trim($this->drushQuietly('sql:query', 'SHOW TABLES')) !== '';
  }

  /**
   * {@inheritdoc}
   */
  protected function correct(Decision $decision): string {
    $this->form = Form::Dump;

    return $this->formatProgram() . ' ' . $this->getName() . ' dump' . ($this->input->getOption('sanitized') === TRUE ? ' --sanitized' : '');
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    return $this->image instanceof ImageReference ? (string) $this->image : parent::getCopy();
  }

  /**
   * {@inheritdoc}
   */
  protected function describeCopy(): string {
    return $this->image instanceof ImageReference ? (string) $this->image : parent::describeCopy();
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return match ($decision->reason) {
      Reason::NoData => sprintf('The site has no %s to export.', $this->dataset->describe()),
      Reason::WrongMark => $this->sanitize
        ? sprintf('The database counts as real data. A sanitized image needs a database server that has only had sanitized copies, because its files can keep traces of removed data. Run "vortex import %s image %s", load a sanitized dump, and export the image again. Or use --raw.', $this->dataset->getName(), $this->getBase())
        : sprintf('The database was loaded from %s, which is sanitized, but a raw image was asked for. Use --sanitized.', $this->loadedCopy),
      default => parent::explain($decision),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    if ($this->image instanceof ImageReference) {
      $this->listImageSteps($this->image);

      return;
    }

    $copy = new Copy($this->dataset, EnvironmentName::detect($this->variables->all())->name, $this->sanitize, new \DateTimeImmutable(), 'sql');
    $this->path = $this->resolve($this->target ?? (string) $copy);
    $this->scriptPath = $this->path;

    $contract = new Contract(
      $this->path . ' is complete, and a copy has the time in its name as its file date',
      fn(): bool => $this->isExported($copy),
      ['VORTEX_STEP_FILE' => fn(): string => $this->scriptPath],
      fn(\Closure $run) => $this->save(fn(string $path) => $this->runForPath($run, $path)),
    );

    $description = sprintf('Export the %s database to %s', $this->sanitize ? 'sanitized' : 'raw', $this->path);
    $this->step('export-db', $description, fn() => $this->save($this->export(...)), changes: 'the copies on this machine', contract: $contract);
    $this->addCleanupStep();
  }

  /**
   * Lists the steps that save the database as an image.
   *
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The name that was asked for.
   */
  protected function listImageSteps(ImageReference $image): void {
    $copy = ($this->loadedCopy ?? new Copy($this->dataset, EnvironmentName::detect($this->variables->all())->name, FALSE, new \DateTimeImmutable()))->asImage();
    $named = Copy::parseTag($image->tag, $this->dataset);

    // The name of a copy is a claim about its data.
    if ($named instanceof Copy && (string) $named !== (string) $copy) {
      throw new \RuntimeException(sprintf('The tag "%s" is the name of another copy. The data in the database is %s. Use another tag, or leave it out.', $image->tag, $copy));
    }

    $image = $image->tag === NULL ? $image->withTag($copy->toTag()) : $image;
    $this->image = $image;

    if (!ImageReference::parse((string) $image) instanceof ImageReference) {
      throw new \RuntimeException(sprintf('"%s" cannot be the tag of an image. Name the image with another tag.', $image->tag));
    }

    $images = $this->createImages();
    $container = new DatabaseContainer($this->capture(...), $this->runTool(...), $this->dataset);
    $this->checkContainer($container, $images);

    $contract = new Contract(
      sprintf('there is an image %s, and its label %s is %s', $image, $images::LABEL, $copy),
      static fn(): bool => (string) $images->find($image)?->copy === (string) $copy,
      ['VORTEX_STEP_IMAGE' => (string) $image, 'VORTEX_STEP_COPY' => (string) $copy],
    );

    $this->step('export-image', sprintf('Export the %s database to the image %s', $this->sanitize ? 'sanitized' : 'raw', $image), function () use ($container, $images, $image, $copy): void {
      $this->checkLoadedCopy();
      $this->checkContainer($container, $images);
      $changes = $container->findChanges($images);
      $container->prepare();
      $images->commit($container->getId(), $image, $copy, $changes);

      // Another command can load other data until the commit is complete.
      try {
        $this->checkLoadedCopy();
        $this->checkContainer($container, $images);
      }
      catch (\RuntimeException $exception) {
        $images->untag($image);

        throw $exception;
      }
    }, changes: 'the database images on this machine', contract: $contract);

    $days = $this->keepDays;

    if ($days !== NULL) {
      $this->step('remove-old-copies', sprintf('Remove sanitized images older than %d days, but not the newest one', $days), fn() => $this->removeOldImages($image, $copy, $days), changes: 'the database images on this machine');
    }
  }

  /**
   * Checks that an image of the container would have the right data.
   *
   * @param \DrevOps\VortexTooling\DatabaseContainer $container
   *   The container.
   * @param \DrevOps\VortexTooling\DockerImages $images
   *   The images.
   */
  protected function checkContainer(DatabaseContainer $container, DockerImages $images): void {
    $source = ImageReference::parse($this->variables->get($this->dataset->variable('IMAGE'))->value ?? '');
    $problem = $container->findProblem($images, $this->sanitize, $this->getBase(), $source);

    if ($problem !== NULL) {
      throw new \RuntimeException($problem);
    }
  }

  /**
   * Checks that the database still has the data that the decision was about.
   */
  protected function checkLoadedCopy(): void {
    if ((string) $this->findLoadedCopy() !== (string) $this->loadedCopy) {
      throw new \RuntimeException('The data in the database changed during the export, so no image was saved. Run the command again.');
    }
  }

  /**
   * Gets the empty image that the container has to start from.
   *
   * @return string
   *   The name, or an empty string if no depot names one.
   */
  protected function getBase(): string {
    return $this->depot?->find('BASE')->value ?? '';
  }

  /**
   * Removes the sanitized images that are too old.
   *
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image that was exported. Only its repository is changed.
   * @param \DrevOps\VortexTooling\Copy $exported
   *   The copy in the image, which stays.
   * @param int $days
   *   The age to keep, in days.
   */
  protected function removeOldImages(ImageReference $image, Copy $exported, int $days): void {
    $images = $this->createImages();
    $names = [];

    foreach ($images->listNames() as $name) {
      $copy = Copy::parseTag($name->tag, $this->dataset);

      if ($copy instanceof Copy && $name->getName() === $image->getName()) {
        $names[] = (string) $copy;
      }
    }

    foreach (Copy::findOld($names, $this->dataset, new \DateTimeImmutable('@' . (time() - $days * 86400))) as $copy) {
      if (!$copy->sanitized || (string) $copy === (string) $exported) {
        continue;
      }

      $old = $image->withTag($copy->toTag());
      $images->untag($old);
      $this->output->writeln('       ' . OutputFormatter::escape('Removed ' . $old));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function runSteps(): void {
    parent::runSteps();

    if ($this->image instanceof ImageReference) {
      $this->output->writeln([
        OutputFormatter::escape('Copy: ' . $this->image),
        OutputFormatter::escape('To restore it: ' . $this->formatProgram() . sprintf(' import %s image ', $this->dataset->getName()) . $this->image),
      ]);

      return;
    }

    $copy = $this->target ?? basename($this->path);
    // Quotes are left out where the shell does not need them.
    $argument = preg_match('/^[\w.\/@:+-]+$/D', $copy) === 1 ? $copy : escapeshellarg($copy);

    $this->output->writeln([
      OutputFormatter::escape('Copy: ' . $this->path),
      OutputFormatter::escape('To restore it: ' . $this->formatProgram() . sprintf(' import %s dump ', $this->dataset->getName()) . $argument),
    ]);
  }

  /**
   * Saves the copy, and leaves nothing behind when it is not complete.
   *
   * @param \Closure $write
   *   Writes the dump to the path that it receives.
   */
  protected function save(\Closure $write): void {
    CopyWriter::saveExport($this->path, function (string $path) use ($write): void {
      if (!$this->sanitize) {
        CopyWriter::createPrivateFile($path);
      }

      $write($path);
    });
  }

  /**
   * Writes the dump.
   *
   * @param string $path
   *   Path to write to.
   */
  protected function export(string $path): void {
    try {
      $this->sanitize ? $this->writeSanitizedDump($path) : $this->writeDump($this->getDumpCommand(), 'Drush command "sql:dump"', $path);
    }
    catch (\RuntimeException $exception) {
      throw new \RuntimeException($exception->getMessage() . ' No copy was saved.', 0, $exception);
    }
  }

  /**
   * Gets the command that writes a raw dump to the standard output.
   *
   * @return list<string>
   *   The command and its arguments.
   */
  protected function getDumpCommand(): array {
    return $this->getDrushCommand('sql:dump', '--skip-tables-key=common', '--skip-tables-list=' . LoadedCopy::TABLE, '--structure-tables-list=' . implode(',', $this->structureTables));
  }

  /**
   * Checks that the dump is complete and counts as an export.
   *
   * @param \DrevOps\VortexTooling\Copy $copy
   *   A copy with the mark that the dump has to have.
   *
   * @return bool
   *   TRUE if it does. A dump that is not complete throws.
   */
  protected function isExported(Copy $copy): bool {
    CopyWriter::check($this->path, (string) $copy);

    return $this->hasExportDate();
  }

}
