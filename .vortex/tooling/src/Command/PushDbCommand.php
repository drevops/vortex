<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\ConfigurationCheck;
use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\DatabaseImage;
use DrevOps\VortexTooling\Decision\Decider;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Form;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Outcome;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\DockerLogin;
use DrevOps\VortexTooling\ImageDetails;
use DrevOps\VortexTooling\ImageReference;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Places;
use DrevOps\VortexTooling\Registry\Registry;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Storage\Storage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Sends a copy of the database to the depots, and removes their old copies.
 */
#[AsCommand('push db', 'Send a copy of the database that is already here to the depots')]
class PushDbCommand extends PushCommand {

  use DatabaseImageTrait;

  /**
   * Names of the depots, or NULL for every depot that can be used here.
   *
   * @var list<string>|null
   */
  #[Setting('VORTEX_DB_PUSH_TO', 'Depots to send to, such as depot or depot2. When it is not set, every depot whose keys are set here. Hosting leaves out registries', option: 'to')]
  protected ?array $to = NULL;

  #[Setting('VORTEX_DB_PUSH_SANITIZE', 'Send a sanitized copy, not real data', flags: ['sanitized' => '1', 'raw' => '0'])]
  protected bool $sanitize = TRUE;

  /**
   * The depots to send an image to, keyed by name.
   *
   * @var array<string, \DrevOps\VortexTooling\Place>
   */
  protected array $registries = [];

  /**
   * Path of the dump, or an empty string if there is none to send.
   */
  protected string $path = '';

  /**
   * The image to send, or NULL if there is none.
   */
  protected ?ImageReference $image = NULL;

  /**
   * The copy in the image.
   *
   * When there is no image to send, a copy with the other mark if there is one.
   */
  protected ?Copy $imageCopy = NULL;

  /**
   * Whether the decision is about the registries.
   */
  protected bool $isDecidedByRegistry = FALSE;

  /**
   * The name on the command line, or an empty string without one.
   */
  protected string $name = '';

  /**
   * The form of the copy on the command line.
   */
  protected Form $form = Form::Dump;

  /**
   * Whether the copy was given on the command line.
   */
  protected bool $isCopyNamed = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('copy', InputArgument::OPTIONAL, sprintf('A name in %s, a path with a slash in it, or the full name of an image. For each depot, the newest copy that was exported here or pulled from an origin by default', $this->dataset->variable('DIR')));
  }

  /**
   * Reads the name of the copy from the command line.
   */
  protected function readName(): void {
    $name = $this->input->getArgument('copy');
    $this->isCopyNamed = is_string($name);
    $this->name = is_string($name) ? $name : '';
    $this->form = Copy::parseTag(ImageReference::parse($this->name)?->tag, $this->dataset) instanceof Copy ? Form::Image : Form::Dump;
  }

  /**
   * {@inheritdoc}
   */
  protected function useDepots(Places $places): array {
    $this->readName();
    $this->depots = [];
    $this->registries = [];
    $this->keepDays = [];
    $is_hosting = Location::detect($this->variables->all())->isHosting();
    $without_docker = [];

    if ($this->to === []) {
      throw new \UnexpectedValueException(sprintf('%s is empty, so there is no depot to send to.', $this->dataset->variable('PUSH_TO')));
    }

    $problems = [];
    $unusable = [];

    foreach ($this->to === NULL ? $places->getDepots() : $places->findDepots($this->to) as $name => $place) {
      $storage = Storage::create($place, $this->http);
      $form = $storage instanceof Storage ? Form::Dump : Form::Image;

      // A depot that was not asked for has to take the named copy.
      if ($this->to === NULL && $this->isCopyNamed && $form !== $this->form) {
        continue;
      }

      if ($form === Form::Image && $is_hosting) {
        $unusable[] = sprintf('Nothing can be sent to %s. %s', $place->getLabel(), Reason::ImageNotOnHosting->message());

        continue;
      }

      if ($form === Form::Image && $this->to === NULL && !$this->container->hasDocker()) {
        $without_docker[$name] = $place;

        continue;
      }

      $missing_keys = array_diff($place->findMissing(TRUE), $place->findMissing());

      if ($missing_keys !== []) {
        array_push($unusable, ...$missing_keys);

        continue;
      }

      if ($storage instanceof Storage) {
        $this->depots[$name] = $storage;
        array_push($problems, ...$storage->findProblems());
      }
      else {
        $this->registries[$name] = $place;
        // Throws when the settings do not name an image.
        DatabaseImage::getDepotImage($place);
      }

      $this->keepDays[$name] = $place->getKeepDays();
      array_push($problems, ...$places->findSharedLocations($place));
    }

    // Without another depot, the decision says that Docker is missing.
    if ($this->depots === []) {
      $this->registries += $without_docker;
    }

    $has_depot = $this->depots !== [] || $this->registries !== [];

    // A depot that was asked for is never left out.
    if ($this->to !== NULL || !$has_depot) {
      array_push($problems, ...$unusable);
    }

    if (!$has_depot && $unusable === []) {
      $problems[] = $this->isCopyNamed
        ? sprintf('There is no depot that takes %s. Set %s, or a numbered one, to %s.', $this->form === Form::Image ? 'an image' : 'a dump', $this->dataset->variable('DEPOT'), $this->form === Form::Image ? 'registry' : 'ftp or s3')
        : sprintf('There is no depot to send to. Set %s to ftp, s3 or registry.', $this->dataset->variable('DEPOT'));
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function findCopy(): void {
    $this->path = '';
    $name = $this->name;

    if ($this->isCopyNamed && $name === '') {
      throw new \RuntimeException('The name of the copy is empty.');
    }

    if ($this->isCopyNamed ? $this->form === Form::Image : $this->depots === []) {
      return;
    }

    if (!$this->isCopyNamed) {
      $name = (string) Copy::findForPush(Copy::getDir($this->variables, $this->dataset), $this->dataset, $this->sanitize);
    }

    $this->path = $name === '' ? '' : Copy::findPath($this->variables, $name, $this->dataset);

    if ($this->path !== '') {
      $this->checkCopy();
    }
  }

  /**
   * Checks that the copy is a complete dump of this database.
   */
  protected function checkCopy(): void {
    // The name of an image without a copy's name in it looks like a path.
    if (!file_exists($this->path) && ImageReference::parse($this->name)?->tag !== NULL) {
      throw new \RuntimeException(sprintf('%s is not a file, and the tag of an image that was exported here is the name of its copy, such as "prod.sanitized.20261225-020000".', $this->name));
    }

    CopyWriter::checkDump($this->path, $this->dataset);

    // A pull never finds a copy with another extension.
    if ((Copy::parse(basename($this->path))->extension ?? 'sql') !== 'sql') {
      throw new \RuntimeException(sprintf('%s is not a dump. The name of a dump ends with ".sql".', $this->path));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    if ($this->registries !== [] && $this->container->hasDocker()) {
      $this->findImage();
    }

    $this->isDecidedByRegistry = $this->depots === [];

    if ($this->isDecidedByRegistry) {
      return $this->createFacts(PlaceType::ImageDepot);
    }

    $facts = $this->createFacts(PlaceType::DumpDepot);

    // Nothing is sent when 1 of the depots cannot get its copy.
    if ($this->registries === [] || Decider::decide($facts)->outcome === Outcome::Refuse) {
      return $facts;
    }

    $image_facts = $this->createFacts(PlaceType::ImageDepot);
    $this->isDecidedByRegistry = Decider::decide($image_facts)->outcome === Outcome::Refuse;

    return $this->isDecidedByRegistry ? $image_facts : $facts;
  }

  /**
   * Creates the facts about the depots of 1 form.
   *
   * @param \DrevOps\VortexTooling\Decision\PlaceType $place
   *   What the depots hold.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts.
   */
  protected function createFacts(PlaceType $place): Facts {
    $form = match (TRUE) {
      $this->isCopyNamed => $this->form,
      $place === PlaceType::ImageDepot => Form::Image,
      default => Form::Dump,
    };
    $copy = $place === PlaceType::ImageDepot ? $this->imageCopy : Copy::parseTag(ImageReference::parse($this->name)?->tag, $this->dataset);

    return new Facts(
      Operation::Push,
      Location::detect($this->variables->all()),
      dataset: $this->dataset,
      place: $place,
      isPlaceNamed: isset($this->settings->findGiven($this->input)[$this->dataset->variable('PUSH_TO')]),
      mark: $this->sanitize ? Mark::Sanitized : Mark::Raw,
      isMarkNamed: isset($this->settings->findGiven($this->input)[$this->dataset->variable('PUSH_SANITIZE')]),
      copy: match (TRUE) {
        $form === Form::Dump => $this->findMark(),
        !$copy instanceof Copy => NULL,
        $copy->sanitized => Mark::Sanitized,
        default => Mark::Raw,
      },
      isCopyNamed: $this->isCopyNamed,
      form: $form,
      hasDocker: $this->container->hasDocker(),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkConfiguration(Facts $facts): array {
    $depots = array_map(static fn(Storage $storage): Place => $storage->place, $this->depots) + $this->registries;

    return $this->sanitize ? [] : (new ConfigurationCheck($this->variables))->findRawDepots($this->dataset, $depots);
  }

  /**
   * Finds the image to send.
   *
   * Only an image that was exported here has a tag with the name of a copy.
   */
  protected function findImage(): void {
    $this->image = NULL;
    $this->imageCopy = NULL;

    if ($this->isCopyNamed && $this->form !== Form::Image) {
      return;
    }

    $repositories = array_map(static fn(Place $depot): string => DatabaseImage::getDepotImage($depot)->getName(), DatabaseImage::findDepots($this->variables, $this->dataset));
    $named = ImageReference::parse($this->name);

    if ($named instanceof ImageReference && !in_array($named->getName(), $repositories, TRUE)) {
      throw new \RuntimeException(sprintf('The image %s is not of a registry depot. Their images are %s.', $named, implode(', ', $repositories)));
    }

    $found = [];

    foreach ($this->createImages()->listNames() as $image) {
      $copy = Copy::parseTag($image->tag, $this->dataset);

      if ($copy instanceof Copy && in_array($image->getName(), $repositories, TRUE) && (!$named instanceof ImageReference || (string) $named === (string) $image)) {
        $found[(string) $copy] = $image;
      }
    }

    $names = array_keys($found);
    $copy = Copy::findNewest($names, $this->dataset, $this->sanitize);
    $this->imageCopy = $copy ?? Copy::findNewest($names, $this->dataset, !$this->sanitize);

    if ($copy instanceof Copy) {
      $this->image = $found[(string) $copy];
      $this->checkImage($this->image, $copy);
    }
  }

  /**
   * Checks that an image was made from the copy that its tag names.
   *
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image.
   * @param \DrevOps\VortexTooling\Copy $copy
   *   The copy.
   */
  protected function checkImage(ImageReference $image, Copy $copy): void {
    $details = $this->createImages()->find($image);

    if ((string) $details?->copy !== (string) $copy) {
      throw new \RuntimeException(sprintf('The image %s does not say that it was made from %s, so it is not sent. Run "vortex export %s image" to make one.', $image, $copy, $this->dataset->getName()));
    }
  }

  /**
   * Finds the mark of the dump.
   *
   * @return \DrevOps\VortexTooling\Decision\Mark|null
   *   The mark. When there is no copy with the right one, the other mark if
   *   there is a copy with it, or NULL.
   */
  protected function findMark(): ?Mark {
    if ($this->path !== '') {
      return Copy::parse(basename($this->path))?->sanitized ? Mark::Sanitized : Mark::Raw;
    }

    if (!Copy::findForPush(Copy::getDir($this->variables, $this->dataset), $this->dataset, !$this->sanitize) instanceof Copy) {
      return NULL;
    }

    return $this->sanitize ? Mark::Raw : Mark::Sanitized;
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    $mark = $this->sanitize ? 'sanitized' : 'raw';

    if ($decision->reason === Reason::WrongForm) {
      return $this->form === Form::Image
        ? sprintf('%s is an image, but %s only takes a dump.', $this->name, $this->describeDepots(FALSE))
        : sprintf('%s is a dump, but %s only takes an image.', $this->name, $this->describeDepots(TRUE));
    }

    if ($this->isDecidedByRegistry && in_array($decision->reason, [Reason::NoCopy, Reason::WrongMark], TRUE)) {
      return $this->explainImage($mark);
    }

    if ($decision->reason === Reason::NoCopy) {
      return sprintf('There is no %s copy in %s that was exported here or pulled from an origin. Run "vortex export %s%s" first, or name a copy.', $mark, Copy::getDir($this->variables, $this->dataset), $this->dataset->getName(), $this->sanitize ? '' : ' --raw');
    }

    if ($decision->reason !== Reason::WrongMark) {
      return parent::explain($decision);
    }

    if ($this->path === '') {
      return sprintf('There is no %s copy to send in %s, only %s ones.', $mark, Copy::getDir($this->variables, $this->dataset), $this->sanitize ? 'raw' : 'sanitized');
    }

    return $this->sanitize
      ? sprintf('%s counts as real data, because its name does not say that it is sanitized. Use --raw to send real data.', $this->path)
      : sprintf('%s is sanitized, but a raw copy was asked for. Use --sanitized to send it.', $this->path);
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    $copies = implode(', ', array_filter([$this->depots === [] ? '' : $this->path, (string) $this->image]));
    $details = parent::describe($decision, $facts) + ['Copy' => $copies, 'To' => $this->describeDepots()];
    $kept = array_filter($this->registries, fn(Place $place): bool => $this->keepDays[$place->name] !== NULL && !$this->createRegistry($place) instanceof Registry);

    if ($kept !== []) {
      $details['Old copies'] = sprintf('stay in %s, because Vortex can remove them only from GitHub and Docker Hub', implode(', ', array_map(static fn(Place $place): string => $place->getLabel(), $kept)));
    }

    return $details;
  }

  /**
   * Explains why there is no image to send.
   *
   * @param string $mark
   *   The mark that was asked for.
   *
   * @return string
   *   The explanation.
   */
  protected function explainImage(string $mark): string {
    $raw = $this->sanitize ? '' : ' --raw';

    if ($this->isCopyNamed && $this->imageCopy instanceof Copy) {
      return sprintf('The image %s is %s, but a %s copy was asked for.', $this->name, $this->sanitize ? 'raw' : 'sanitized', $mark);
    }

    if ($this->isCopyNamed) {
      return sprintf('There is no image %s on this machine.', $this->name);
    }

    return sprintf('There is no %s image that was exported on this machine for %s. A pulled image is never sent. Run "vortex export %s image%s" first, or name other depots with --to.', $mark, $this->describeDepots(TRUE), $this->dataset->getName(), $raw);
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    // The approval of 1 depot does not count for another one.
    $copies = array_filter([$this->path, (string) $this->image]);

    return $copies === [] ? '' : sprintf('%s to %s', implode(', ', $copies), $this->describeDepots());
  }

  /**
   * Describes the depots to send to.
   *
   * @param bool|null $are_registries
   *   Whether to describe the registries or the others. NULL for all.
   *
   * @return string
   *   The labels.
   */
  protected function describeDepots(?bool $are_registries = NULL): string {
    $places = [
      ...($are_registries === TRUE ? [] : array_map(static fn(Storage $storage): Place => $storage->place, array_values($this->depots))),
      ...($are_registries === FALSE ? [] : array_values($this->registries)),
    ];

    return implode(', ', array_map(static fn(Place $place): string => $place->getLabel(), $places));
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $copy = basename($this->path);

    $this->listUploads($copy, ['VORTEX_STEP_FILE' => $this->path]);

    foreach ($this->registries as $name => $place) {
      $this->listImageUpload($name, $place);
    }

    // Nothing is removed until every depot has its copy.
    $this->listCleanups($copy);

    foreach ($this->registries as $name => $place) {
      $days = $this->keepDays[$name];
      $registry = $this->createRegistry($place);

      if ($days !== NULL && $registry instanceof Registry) {
        $label = $place->getLabel();
        $this->step('remove-old-from-' . $name, sprintf('Remove tags older than %d days from %s, but not "latest" and the newest ones', $days, $label), fn() => $this->removeOldTags($registry, $days), changes: 'the copies in ' . $label);
      }
    }
  }

  /**
   * Adds the step that sends the image to a depot.
   *
   * @param string $name
   *   The name of the depot.
   * @param \DrevOps\VortexTooling\Place $depot
   *   The depot.
   */
  protected function listImageUpload(string $name, Place $depot): void {
    $source = $this->image;
    $copy = $this->imageCopy;

    if (!$source instanceof ImageReference || !$copy instanceof Copy) {
      throw new \LogicException('There is no image to send.');
    }

    $images = $this->createImages();
    $latest = DatabaseImage::getDepotImage($depot);
    $target = $latest->withTag($copy->toTag());
    $label = $depot->getLabel();

    $contract = new Contract(
      sprintf('%s has %s, and its tag "%s" is the same image', $label, $target, ImageReference::LATEST),
      function () use ($images, $depot, $target, $latest, $copy): bool {
        $sent = $images->findRemote($target, $this->createLogin($depot));

        return $sent instanceof ImageDetails && (string) $sent->copy === (string) $copy && $images->findRemote($latest, $this->createLogin($depot))?->id === $sent->id;
      },
      ['VORTEX_STEP_IMAGE' => (string) $source, 'VORTEX_STEP_TAG' => (string) $target, 'VORTEX_STEP_DEPOT' => $name],
    );

    $this->step('upload-to-' . $name, sprintf('Send %s to %s, and tag it there as "%s"', $source, $label, ImageReference::LATEST), function () use ($images, $depot, $source, $target, $latest, $copy): void {
      // A project's script can change the image after the first check.
      $this->checkImage($source, $copy);

      if ((string) $source !== (string) $target) {
        $images->tag($source, $target);
      }

      $images->push($target, $this->createLogin($depot));
      $images->tagRemote($target, $latest, $this->createLogin($depot));
    }, changes: 'the copies in ' . $label, contract: $contract);
  }

  /**
   * Creates the login of a depot for 1 call, so it is not kept longer.
   *
   * @param \DrevOps\VortexTooling\Place $depot
   *   The depot.
   *
   * @return \DrevOps\VortexTooling\DockerLogin|null
   *   The login.
   */
  protected function createLogin(Place $depot): ?DockerLogin {
    return DockerLogin::create($depot, $this->variables, self::LOGIN_DIR);
  }

  /**
   * Creates the registry of a depot, to remove old tags from it.
   *
   * @param \DrevOps\VortexTooling\Place $depot
   *   The depot.
   *
   * @return \DrevOps\VortexTooling\Registry\Registry|null
   *   The registry, or NULL if tags cannot be removed from it.
   */
  protected function createRegistry(Place $depot): ?Registry {
    return Registry::create(DatabaseImage::getDepotImage($depot), $depot->get('USER'), $depot->get('PASS'), $this->http);
  }

  /**
   * Removes the tags in a registry that are too old.
   *
   * An image goes with all its tags, so one with another tag stays.
   *
   * @param \DrevOps\VortexTooling\Registry\Registry $registry
   *   The registry.
   * @param int $days
   *   The age to keep, in days.
   */
  protected function removeOldTags(Registry $registry, int $days): void {
    $images = $registry->listImages();
    $copies = array_filter(array_map(fn(string $tag): string => (string) Copy::parseTag($tag, $this->dataset), array_merge(...array_values($images))));
    $old = Copy::findOld(array_values($copies), $this->dataset, new \DateTimeImmutable('@' . (time() - $days * 86400)));
    // An old copy that somebody has just sent stays until the next push.
    $old = array_filter($old, fn(Copy $copy): bool => (string) $copy !== (string) $this->imageCopy);

    $old_tags = array_map(static fn(Copy $copy): string => $copy->toTag(), $old);
    $is_old = static fn(array $tags): bool => $tags !== [] && array_diff($tags, $old_tags) === [];

    foreach (array_keys(array_filter($images, $is_old)) as $id) {
      // Another push can add a tag after the list was read.
      $tags = $registry->readTags($id);

      if (!$is_old($tags)) {
        continue;
      }

      $registry->remove($id);

      foreach ($tags as $tag) {
        $this->output->writeln('       ' . OutputFormatter::escape('Removed ' . $tag));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function upload(Storage $storage, string $name): void {
    // A project's script can change the file after the first check.
    $this->checkCopy();
    $storage->upload($this->path, $name);
  }

}
