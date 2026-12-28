<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\DatabaseImage;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\DockerLogin;
use DrevOps\VortexTooling\ImageDetails;
use DrevOps\VortexTooling\ImageReference;
use DrevOps\VortexTooling\PlaceKind;
use DrevOps\VortexTooling\SignalGuard;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls a database image from a depot or an origin in a container registry.
 *
 * An image from an origin always counts as real data, because its label is a
 * claim of somebody outside the project.
 */
#[AsCommand('pull db registry', 'Pull a database image from a container registry')]
class PullDbRegistryCommand extends PullDbConfiguredCommand {

  use DatabaseImageTrait;

  /**
   * The image that the database container starts from.
   */
  protected ImageReference $target;

  /**
   * The image in the registry, by its digest. NULL if there is none.
   */
  protected ?ImageReference $source = NULL;

  /**
   * {@inheritdoc}
   */
  protected function findPlaceProblems(): array {
    // Hosting never reads the registry, so its settings do not matter there.
    if (Location::detect($this->variables->all())->isHosting()) {
      return [];
    }

    $problems = $this->place->findMissing();

    if (($this->place->find('USER')->value ?? '') === '' xor ($this->place->find('PASS')->value ?? '') === '') {
      $problems[] = sprintf('%s and %s have to be set together. Leave both out to use the login of "vortex login registry".', $this->place->settingVariable('USER'), $this->place->settingVariable('PASS'));
    }

    if ($problems !== []) {
      return $problems;
    }

    try {
      $this->target = DatabaseImage::get($this->variables, $this->isOrigin() ? NULL : $this->place, $this->place->dataset);
    }
    catch (\UnexpectedValueException $exception) {
      return [$exception->getMessage()];
    }

    return $this->target->digest === NULL ? [] : [sprintf('%s has a digest, so a pulled image cannot get its name. Set it to "%s".', $this->place->dataset->variable('IMAGE'), $this->target->getName())];
  }

  /**
   * {@inheritdoc}
   */
  public function describePlace(): array {
    $details = [
      'From' => $this->place->getLabel(),
      'Copy' => (string) ($this->copy ?? ($this->isOrigin() ? 'an image from an origin, so it counts as real data' : 'an image without a name, so it counts as real data')),
      'Image' => (string) $this->source,
    ];

    return $this->isOrigin() ? $details + parent::describePlace() : $details;
  }

  /**
   * Checks whether the image comes from outside the project.
   *
   * @return bool
   *   TRUE for an origin.
   */
  protected function isOrigin(): bool {
    return $this->place->kind === PlaceKind::Origin;
  }

  /**
   * {@inheritdoc}
   */
  protected function getCopy(): string {
    return (string) $this->source;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $has_docker = $this->container->hasDocker();
    $type = $this->isOrigin() ? PlaceType::ImageOrigin : PlaceType::ImageDepot;

    // The decision refuses both, so the registry is not asked.
    if (!$has_docker || ($this->isOrigin() && $this->sanitize)) {
      return $this->createFacts($type, NULL, NULL, $has_docker);
    }

    $latest = DatabaseImage::getDepotImage($this->place);
    $details = $this->createImages()->findRemote($latest, $this->createLogin());
    $this->copy = $this->isOrigin() ? NULL : $details?->copy;
    $this->source = $details instanceof ImageDetails ? $latest->withDigest($details->id) : NULL;

    if ($this->isOrigin() && !$details instanceof ImageDetails) {
      throw new \RuntimeException($this->explainMissingImage());
    }

    return $this->createFacts($type, $this->isOrigin() ? Mark::Raw : $details?->getMark(), $this->copy->time ?? $details?->time, $has_docker);
  }

  /**
   * Creates the login of the place for 1 call, so it is not kept longer.
   *
   * @return \DrevOps\VortexTooling\DockerLogin|null
   *   The login, or NULL to use Docker's own.
   */
  protected function createLogin(): ?DockerLogin {
    return DockerLogin::create($this->place, $this->variables, self::LOGIN_DIR);
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return match (TRUE) {
      $decision->reason === Reason::NoCopy => $this->explainMissingImage(),
      $decision->reason === Reason::CopyTooOld && !$this->copy instanceof Copy => sprintf('The image in %s was created more than %d hours ago.', $this->place->getLabel(), $this->maxAgeHours),
      default => parent::explain($decision),
    };
  }

  /**
   * Explains that the registry does not have the image.
   *
   * @return string
   *   The explanation.
   */
  protected function explainMissingImage(): string {
    return sprintf('There is no image %s in %s.', DatabaseImage::getDepotImage($this->place), $this->place->getLabel());
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $source = $this->source;

    if (!$source instanceof ImageReference) {
      throw new \LogicException('There is no image to pull.');
    }

    $images = $this->createImages();
    $previous = $this->isOrigin() ? $images->find($this->target)?->id : NULL;
    $contract = new Contract(
      sprintf($this->isOrigin() ? '%s is the image %s without the label "vortex.copy"' : '%s is the image %s', $this->target, $source->digest),
      fn(): bool => $this->isPulled($images->find($this->target), $source, $previous),
      ['VORTEX_STEP_IMAGE' => (string) $source, 'VORTEX_STEP_TAG' => (string) $this->target],
    );

    // The digest is the image that was checked. The tag can move meanwhile.
    $this->step('pull-image', sprintf('Download %s from %s and tag it as %s', $this->copy ?? 'the image', $this->place->getLabel(), $this->target), function () use ($images, $source): void {
      $images->pull($source, $this->createLogin());
      $this->isOrigin() ? SignalGuard::run(fn() => $images->tagWithoutCopy($source, $this->target)) : $images->tag($source, $this->target);
      $this->printNote('Image: ' . $this->target);
    }, changes: 'the database images on this machine', contract: $contract);
  }

  /**
   * Checks whether an image on this machine is the one that was pulled.
   *
   * @param \DrevOps\VortexTooling\ImageDetails|null $image
   *   The image, or NULL if there is none.
   * @param \DrevOps\VortexTooling\ImageReference $source
   *   The image in the registry.
   * @param string|null $previous
   *   The ID of the image that had the name before, or NULL if there was none.
   *
   * @return bool
   *   TRUE if it is.
   */
  protected function isPulled(?ImageDetails $image, ImageReference $source, ?string $previous): bool {
    if (!$image instanceof ImageDetails) {
      return FALSE;
    }

    $is_source = in_array($source->digest, $image->digests, TRUE);

    // An image whose label was removed has a digest of its own.
    return $this->isOrigin() ? !$image->copy instanceof Copy && ($is_source || $image->id !== $previous) : $is_source;
  }

}
