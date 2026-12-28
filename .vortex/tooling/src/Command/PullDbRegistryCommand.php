<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\DatabaseImage;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\DockerLogin;
use DrevOps\VortexTooling\ImageDetails;
use DrevOps\VortexTooling\ImageReference;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls a database image from a depot in a container registry.
 */
#[AsCommand('pull db registry', 'Pull a database image from a depot in a container registry')]
class PullDbRegistryCommand extends PullDbDepotCommand {

  use DatabaseImageTrait;

  /**
   * The image that the database container starts from.
   */
  protected ImageReference $target;

  /**
   * The image in the depot, by its digest. NULL if the depot has none.
   */
  protected ?ImageReference $source = NULL;

  /**
   * {@inheritdoc}
   */
  protected function findPlaceProblems(): array {
    // Hosting never reads the depot, so its settings do not matter there.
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
      $this->target = DatabaseImage::get($this->variables, $this->place, $this->place->dataset);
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
    return [
      'From' => $this->place->getLabel(),
      'Copy' => (string) ($this->copy ?? 'an image without a name, so it counts as real data'),
      'Image' => (string) $this->source,
    ];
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

    if (!$has_docker) {
      return $this->createFacts(PlaceType::ImageDepot, NULL, NULL);
    }

    $latest = DatabaseImage::getDepotImage($this->place);
    $details = $this->createImages()->findRemote($latest, $this->createLogin());
    $this->copy = $details?->copy;
    $this->source = $details instanceof ImageDetails ? $latest->withDigest($details->id) : NULL;

    return $this->createFacts(PlaceType::ImageDepot, $details?->getMark(), $this->copy->time ?? $details?->time, $has_docker);
  }

  /**
   * Creates the login of the depot for 1 call, so it is not kept longer.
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
      $decision->reason === Reason::NoCopy => sprintf('There is no image %s in %s.', DatabaseImage::getDepotImage($this->place), $this->place->getLabel()),
      $decision->reason === Reason::CopyTooOld && !$this->copy instanceof Copy => sprintf('The image in %s was created more than %d hours ago.', $this->place->getLabel(), $this->maxAgeHours),
      default => parent::explain($decision),
    };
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
    $contract = new Contract(
      sprintf('%s is the image %s', $this->target, $source->digest),
      fn(): bool => in_array($source->digest, $images->find($this->target)->digests ?? [], TRUE),
      ['VORTEX_STEP_IMAGE' => (string) $source, 'VORTEX_STEP_TAG' => (string) $this->target],
    );

    // The digest is the image that was checked. The tag can move meanwhile.
    $this->step('pull-image', sprintf('Download %s from %s and tag it as %s', $this->copy ?? 'the image', $this->place->getLabel(), $this->target), function () use ($images, $source): void {
      $images->pull($source, $this->createLogin());
      $images->tag($source, $this->target);
      $this->printNote('Image: ' . $this->target);
    }, changes: 'the database images on this machine', contract: $contract);
  }

}
