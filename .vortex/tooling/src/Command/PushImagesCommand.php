<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\CodeImages;
use DrevOps\VortexTooling\ComposeProject;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\DockerLogin;
use DrevOps\VortexTooling\ImageDetails;
use DrevOps\VortexTooling\ImageReference;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Builds the images of the stack and sends them to the other CI jobs.
 */
#[AsCommand('push images', 'Build the code images and send them to the registry, for the other CI jobs')]
class PushImagesCommand extends VortexCommand {

  use CodeImagesTrait;

  #[Setting('VORTEX_CI_IMAGE_TAG', 'Tag of the newest code images, such as the branch. The next build with the same tag reuses their layers', option: 'ci-image-tag')]
  protected string $tag;

  #[Setting('VORTEX_CI_IMAGE_DIGESTS_FILE', 'File to write the digests to, as the value of VORTEX_CI_IMAGE_DIGESTS. Empty to only print them', option: 'ci-image-digests-file')]
  protected string $digestsFile = '';

  /**
   * The services to build.
   */
  protected ComposeProject $project;

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    return parent::startup() ?: $this->findRepositoryProblems() ?: $this->findDockerProblems();
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $this->project = $this->readProject();

    if ($this->project->getServices() === []) {
      throw new \RuntimeException('No service in the Compose files has a build, so there are no images to send.');
    }

    return new Facts(Operation::Write, Location::detect($this->variables->all()));
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    return parent::describe($decision, $facts) + [
      'Images' => implode(', ', $this->project->getServices()),
      'To' => $this->codeImages->repository->getName(),
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('build-images', 'Build the images, with the layers of the last ones', $this->build(...), changes: 'the images on this machine');
    $this->step('push-images', 'Send the images to ' . $this->codeImages->repository->getName(), $this->push(...), changes: 'the code images in the registry');
  }

  /**
   * Builds the image of every service.
   */
  protected function build(): void {
    $caches = [];

    foreach ($this->project->getServices() as $service) {
      if ($service !== self::DATABASE_SERVICE) {
        $caches[$service] = $this->codeImages->getBranchImage($service, $this->tag);
      }
    }

    // The base images can be in other registries.
    $login = $this->createLogin(TRUE);
    // An attestation makes the image an index, whose parts have no tags.
    $env = ['BUILDX_NO_DEFAULT_ATTESTATIONS' => '1'] + ($login?->getEnvironment() ?? []) + $this->variables->all();
    $process = $this->runProcess(['docker', 'compose', '--project-directory', '.', '--file', '-', 'build'], $env, $this->project->createBuildFile($caches));

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('"docker compose build" failed with exit code %d.', $process->getExitCode()));
    }
  }

  /**
   * Sends the image of every service.
   */
  protected function push(): void {
    $images = $this->createImages();
    $found = [];

    foreach ($this->project->getServices() as $service) {
      $image = $this->project->getImage($service);
      $found[$service] = $images->find($image) ?? throw new \RuntimeException(sprintf('The image %s of the service "%s" is not on this machine.', $image, $service));
      $this->checkData($service, $found[$service]);
    }

    $digests = [];

    foreach ($found as $service => $details) {
      $digests[$service] = $this->pushImage((string) $service, $details);
      $this->printImage((string) $service, $this->codeImages->repository->withDigest($digests[$service]));
    }

    $value = CodeImages::formatDigests($digests);
    $this->printNote('VORTEX_CI_IMAGE_DIGESTS=' . $value);

    if ($this->digestsFile !== '' && @file_put_contents($this->digestsFile, $value . PHP_EOL) === FALSE) {
      throw new \RuntimeException(sprintf('The file %s is not writable.', $this->digestsFile));
    }
  }

  /**
   * Checks that an image has no real data.
   *
   * @param string $service
   *   The service.
   * @param \DrevOps\VortexTooling\ImageDetails $details
   *   The image.
   */
  protected function checkData(string $service, ImageDetails $details): void {
    $is_database_with_data = $service === self::DATABASE_SERVICE && ($this->variables->get(Dataset::Db->variable('IMAGE'))->value ?? '') !== '';

    // The image inherits the label from the database image it is built from.
    if (($is_database_with_data || $details->copy instanceof Copy) && $details->getMark() === Mark::Raw) {
      throw new \RuntimeException(sprintf('The image of the service "%s" counts as real data, because no "vortex.copy" label says that it is sanitized. Nothing was sent.', $service));
    }
  }

  /**
   * Sends 1 image.
   *
   * @param string $service
   *   The service.
   * @param \DrevOps\VortexTooling\ImageDetails $details
   *   The image on this machine.
   *
   * @return string
   *   The digest that the registry knows the image by.
   */
  protected function pushImage(string $service, ImageDetails $details): string {
    $images = $this->createImages();
    $run_image = $this->codeImages->getRunImage($service, $details->id, time());
    $targets = [$run_image];

    // Without a branch tag, 'prune images' removes the database with its data.
    if ($service !== self::DATABASE_SERVICE) {
      $targets[] = $this->codeImages->getBranchImage($service, $this->tag);
    }

    foreach ($targets as $target) {
      $images->tag($this->project->getImage($service), $target);
      $images->push($target, $this->createLogin());
      $images->untag($target);
    }

    // Another job can move the branch tag, but not the tag of this push.
    return $images->findRemote($run_image, $this->createLogin())->id ?? throw new \RuntimeException(sprintf('The registry does not have the image %s that was sent.', $run_image));
  }

}
