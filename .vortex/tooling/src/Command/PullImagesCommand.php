<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\CodeImages;
use DrevOps\VortexTooling\ComposeProject;
use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Downloads the images that another CI job built, by their digests.
 */
#[AsCommand('pull images', 'Download the code images that another CI job sent to the registry')]
class PullImagesCommand extends VortexCommand {

  use CodeImagesTrait;

  /**
   * The services and their digests.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_CI_IMAGE_DIGESTS', 'Services and the digests of their images, as "vortex push images" printed them, such as cli=sha256:...', option: 'ci-image-digests')]
  protected array $digestItems;

  /**
   * The digests, keyed by service.
   *
   * @var array<string, string>
   */
  protected array $digests = [];

  /**
   * The services that the images are for.
   */
  protected ComposeProject $project;

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup() ?: $this->findRepositoryProblems() ?: $this->findDockerProblems();

    if ($problems !== []) {
      return $problems;
    }

    try {
      $this->digests = CodeImages::parseDigests($this->digestItems);
    }
    catch (\UnexpectedValueException $exception) {
      return [$exception->getMessage()];
    }

    return $this->digests === [] ? ['VORTEX_CI_IMAGE_DIGESTS has no digests.'] : [];
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $this->project = $this->readProject();
    $unknown = array_diff(array_map(strval(...), array_keys($this->digests)), $this->project->getServices());

    if ($unknown !== []) {
      throw new \RuntimeException(sprintf('VORTEX_CI_IMAGE_DIGESTS names services that the Compose files do not build: %s.', implode(', ', $unknown)));
    }

    return parent::collectFacts();
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $contract = new Contract(
      'every service has the image with its digest',
      $this->hasImages(...),
      [
        'VORTEX_STEP_REPOSITORY' => $this->codeImages->repository->getName(),
        'VORTEX_STEP_DIGESTS' => CodeImages::formatDigests($this->digests),
      ],
    );

    $this->step('pull-images', 'Download the images from ' . $this->codeImages->repository->getName(), $this->pull(...), changes: 'the images on this machine', contract: $contract);
  }

  /**
   * Downloads the images and gives them the names that Compose looks for.
   */
  protected function pull(): void {
    $images = $this->createImages();

    foreach ($this->digests as $service => $digest) {
      $source = $this->codeImages->repository->withDigest($digest);
      $images->pull($source, $this->createLogin());
      $images->tag($source, $this->project->getImage((string) $service));
      $this->printImage((string) $service, $source);
    }
  }

  /**
   * Checks that Compose finds the images that were asked for.
   *
   * @return bool
   *   TRUE if every one has its digest.
   */
  protected function hasImages(): bool {
    $images = $this->createImages();

    foreach ($this->digests as $service => $digest) {
      if (!in_array($digest, $images->find($this->project->getImage((string) $service))->digests ?? [], TRUE)) {
        return FALSE;
      }
    }

    return TRUE;
  }

}
