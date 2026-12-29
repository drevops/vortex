<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\DatabaseImage;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Form;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\DockerLogin;
use DrevOps\VortexTooling\ImageDetails;
use DrevOps\VortexTooling\ImageReference;
use DrevOps\VortexTooling\LoadedCopy;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Loads a copy into the site, and does not apply the code.
 */
#[AsCommand('import db', "Load a copy into the site's database, without applying the code")]
class ImportDbCommand extends VortexCommand {

  use DatabaseImageTrait;
  use DatabaseSanitizerTrait;

  /**
   * Name that a person types to replace Production's database.
   */
  const PRODUCTION = 'prod';

  #[Setting('VORTEX_DB_IMPORT_SANITIZE', 'Sanitize a copy after it is loaded', flags: ['sanitized' => '1', 'raw' => '0'])]
  protected bool $sanitize = FALSE;

  #[Setting('VORTEX_DB_STORAGE', 'Form of the copy when the command line names neither a form nor a copy: dump or image. Hosting always loads a dump')]
  protected string $storage = 'dump';

  /**
   * Whether the copy was given on the command line.
   */
  protected bool $isNamed = FALSE;

  /**
   * The form of the copy.
   */
  protected Form $form = Form::Dump;

  /**
   * The image that the database container starts from.
   */
  protected ImageReference $target;

  /**
   * The image to start from. It gets the name of the target.
   */
  protected ImageReference $source;

  /**
   * What Docker says about the image to start from, or NULL if it is not here.
   */
  protected ?ImageDetails $details = NULL;

  /**
   * What the registry says about an image that is not here.
   */
  protected ?ImageDetails $remote = NULL;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('form', InputArgument::OPTIONAL, sprintf('The form of the copy: dump or image. The one of the named copy, or the value of %s, by default', $this->dataset->variable('STORAGE')));
    $this->addArgument('copy', InputArgument::OPTIONAL, sprintf('A name in %s, a path with a slash in it, or the full name of an image. The copy that was pulled last by default', $this->dataset->variable('DIR')));
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    try {
      $name = $this->readArguments();
      $this->isNamed = $name !== NULL;

      if ($this->form === Form::Image) {
        $this->findImages($name);

        return $problems;
      }

      $this->path = $this->findPath($name);

      if ($this->path !== '') {
        $this->checkDump();
      }
    }
    catch (\RuntimeException $exception) {
      $problems[] = $exception->getMessage();
    }

    return $problems;
  }

  /**
   * Finds the names of the image to start from and of the container's image.
   *
   * @param string|null $name
   *   The name of the image, or NULL for the one that was pulled last.
   */
  protected function findImages(?string $name): void {
    // The decision refuses images there, whatever their names are.
    if (Location::detect($this->variables->all())->isHosting()) {
      return;
    }

    $this->target = DatabaseImage::get($this->variables, dataset: $this->dataset);
    $this->source = $name === NULL ? $this->target : ImageReference::parse($name) ?? throw new \UnexpectedValueException(sprintf('"%s" is not the name of an image, such as "%s:latest".', $name, $this->target->getName()));

    if ($this->target->digest !== NULL && (string) $this->source !== (string) $this->target) {
      throw new \UnexpectedValueException(sprintf('%s has a digest, so %s cannot get its name. Set it to "%s".', $this->dataset->variable('IMAGE'), $this->source, $this->target->getName()));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $location = Location::detect($this->variables->all());

    if ($this->dataset === Dataset::Db2) {
      $this->checkMigrationConnection($this->form === Form::Dump);
    }

    if ($this->form === Form::Image) {
      return $this->collectImageFacts($location);
    }

    $is_production = $location === Location::Production;

    return new Facts(
      Operation::Import,
      $location,
      dataset: $this->dataset,
      mark: $this->sanitize ? Mark::Sanitized : Mark::Raw,
      copy: match (TRUE) {
        $this->path === '' => NULL,
        (bool) Copy::parse(basename($this->path))?->sanitized => Mark::Sanitized,
        default => Mark::Raw,
      },
      isCopyNamed: $this->isNamed,
      // Only the database of Production's site is protected, so no other one is
      // read.
      hasData: $is_production && $this->dataset === Dataset::Db && $this->hasTables(),
      environment: $is_production ? self::PRODUCTION : '',
    );
  }

  /**
   * Finds out what the decision about an image needs to know.
   *
   * @param \DrevOps\VortexTooling\Decision\Location $location
   *   Where the command runs.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected function collectImageFacts(Location $location): Facts {
    $has_docker = $this->container->hasDocker();
    $this->details = $has_docker ? $this->createImages()->find($this->source) : NULL;

    // Only a named image is downloaded. Its tag says nothing reliable about it.
    if ($has_docker && $this->isNamed && !$this->details instanceof ImageDetails) {
      $this->remote = $this->createImages()->findRemote($this->source, $this->createLogin());
    }

    return new Facts(
      Operation::Import,
      $location,
      dataset: $this->dataset,
      mark: $this->sanitize ? Mark::Sanitized : Mark::Raw,
      copy: ($this->details ?? $this->remote)?->getMark(),
      isCopyNamed: $this->isNamed,
      form: Form::Image,
      hasDocker: $has_docker,
    );
  }

  /**
   * Finds the copy that the image was made from.
   *
   * @return \DrevOps\VortexTooling\Copy|null
   *   The copy, or NULL if the image does not say so.
   */
  protected function findCopy(): ?Copy {
    return ($this->details ?? $this->remote)?->copy;
  }

  /**
   * Creates the login for the image for 1 call, so it is not kept longer.
   *
   * @return \DrevOps\VortexTooling\DockerLogin|null
   *   The login, or NULL to use Docker's own.
   */
  protected function createLogin(): ?DockerLogin {
    $depot = DatabaseImage::findDepot($this->variables, $this->source, $this->dataset);

    return $depot instanceof Place ? DockerLogin::create($depot, $this->variables, self::LOGIN_DIR) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    return $this->form === Form::Image ? (string) $this->findSource() : $this->path;
  }

  /**
   * {@inheritdoc}
   */
  protected function getLoadedName(): string {
    return $this->form === Form::Image ? (string) ($this->findCopy() ?? $this->source) : basename($this->path);
  }

  /**
   * Gets the image to start from, by its digest if it is not here.
   *
   * @return \DrevOps\VortexTooling\ImageReference
   *   The image.
   */
  protected function findSource(): ImageReference {
    // The digest is the image that was checked. The tag can move meanwhile.
    return $this->remote instanceof ImageDetails ? $this->source->withDigest($this->remote->id) : $this->source;
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    if ($decision->reason === Reason::NoCopy && $this->form === Form::Image && $this->isNamed) {
      return sprintf('There is no image %s, neither here nor in its registry.', $this->source);
    }

    if ($decision->reason === Reason::NoCopy && $this->form === Form::Image) {
      return sprintf('There is no image %s here. Run "vortex pull %s" first, or name an image.', $this->source, $this->dataset->getName());
    }

    if ($decision->reason === Reason::NoCopy) {
      return sprintf('There is no pulled copy in %s. Name the file to load.', Copy::getDir($this->variables, $this->dataset));
    }

    return parent::explain($decision);
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    $details = parent::describe($decision, $facts);
    $is_image = $this->form === Form::Image;
    $copy = $is_image ? $this->findCopy() : Copy::parse(basename($this->path));

    if ($copy instanceof Copy) {
      $details['Data'] = sprintf('from %s, %s, taken %s UTC', $copy->from, $copy->sanitized ? 'sanitized' : 'raw', $copy->time->format('j M Y H:i'));
    }

    if ($this->isUnsanitized) {
      $details['Sanitizing'] = 'after the copy is loaded';
    }

    return ['Command' => $details['Command'], 'Copy' => $is_image ? (string) $this->source : $this->path] + $details;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->isUnsanitized = $this->sanitize && $this->decidedFacts->copy === Mark::Raw;

    if ($this->form === Form::Image) {
      $this->listImageSteps();
    }
    else {
      $this->listDumpSteps();
    }

    if ($this->sanitize) {
      $this->listSanitizeSteps();
    }
  }

  /**
   * Lists the steps that load a dump.
   */
  protected function listDumpSteps(): void {
    $name = basename($this->path);
    $loaded = $this->createLoadedCopy();

    $this->step(
      'load-db',
      'Drop the tables and load ' . $name,
      fn() => $this->load(),
      changes: 'the database',
      contract: new Contract('the database has tables', $this->hasTables(...), ['VORTEX_STEP_FILE' => $this->path]),
    );

    $this->step(
      'remember-copy',
      "Write the copy's name into the database",
      static fn() => $loaded->remember($name),
      changes: 'the database',
      contract: new Contract(sprintf('the table %s has the name %s', LoadedCopy::TABLE, $name), fn(): bool => $loaded->recall() === $name, ['VORTEX_STEP_COPY' => $name]),
    );
  }

  /**
   * Lists the steps that run the database from an image.
   */
  protected function listImageSteps(): void {
    $images = $this->createImages();
    $is_here = $this->details instanceof ImageDetails;
    $source = $this->findSource();

    if (!$is_here || (string) $this->source !== (string) $this->target) {
      $this->step('pull-image', sprintf($is_here ? 'Tag %s as %s' : 'Download %s and tag it as %s', $this->source, $this->target), function () use ($images, $is_here, $source): void {
        if (!$is_here) {
          $images->pull($source, $this->createLogin());
        }

        // A name with a digest is not a tag, and the download is enough.
        if ($this->target->digest === NULL) {
          $images->tag($source, $this->target);
        }
      }, changes: 'the database images on this machine', contract: new Contract(
        sprintf('%s is the image %s', $this->target, $source),
        function () use ($images): bool {
          $target = $images->find($this->target);

          return $target instanceof ImageDetails && ($this->remote instanceof ImageDetails ? in_array($this->remote->id, $target->digests, TRUE) : $target->id === $this->details?->id);
        },
        ['VORTEX_STEP_IMAGE' => (string) $source, 'VORTEX_STEP_TAG' => (string) $this->target],
      ));
    }

    $this->step('recreate-db', sprintf('Replace the database container and its volume, and start from %s', $this->target), $this->recreateDatabase(...), changes: 'the database', contract: new Contract('the database accepts queries', $this->isDatabaseReady(...)));
  }

  /**
   * Reads the form and the copy from the command line.
   *
   * @return string|null
   *   The name or the path of the copy, or NULL if none was given.
   */
  protected function readArguments(): ?string {
    $arguments = array_values(array_filter([$this->input->getArgument('form'), $this->input->getArgument('copy')], is_string(...)));

    $form = Form::tryFrom($arguments[0] ?? '');

    if ($form instanceof Form) {
      array_shift($arguments);
    }

    if (count($arguments) > 1) {
      throw new \RuntimeException(sprintf('Only 1 copy can be loaded, but 2 were given: %s.', implode(' and ', $arguments)));
    }

    if (($arguments[0] ?? NULL) === '') {
      throw new \RuntimeException('The name of the copy is empty.');
    }

    $this->form = $form ?? $this->findForm($arguments[0] ?? NULL);

    return $arguments[0] ?? NULL;
  }

  /**
   * Finds the form of the copy when the command line does not name it.
   *
   * @param string|null $name
   *   The name or the path of the copy, or NULL if none was given.
   *
   * @return \DrevOps\VortexTooling\Decision\Form
   *   The form.
   */
  protected function findForm(?string $name): Form {
    if ($name !== NULL) {
      return Copy::parseTag(ImageReference::parse($name)?->tag, $this->dataset) instanceof Copy ? Form::Image : Form::Dump;
    }

    $form = Form::tryFrom($this->storage) ?? throw new \UnexpectedValueException(sprintf('%s must be dump or image, but it is "%s".', $this->dataset->variable('STORAGE'), $this->storage));

    return Location::detect($this->variables->all())->isHosting() ? Form::Dump : $form;
  }

  /**
   * Finds the dump to load.
   *
   * @param string|null $name
   *   The name or the path that was given, or NULL for the copy that was
   *   pulled last.
   *
   * @return string
   *   The path. Empty if nothing was given and nothing was pulled.
   */
  protected function findPath(?string $name): string {
    $name ??= (string) Copy::findPulledLast(Copy::getDir($this->variables, $this->dataset), $this->dataset);

    return $name === '' ? '' : Copy::findPath($this->variables, $name, $this->dataset);
  }

}
