<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\CodeImages;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Registry\Registry;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Removes old code images from the registry.
 */
#[AsCommand('prune images', 'Remove code images older than 24 hours from the registry, but not the newest ones of a branch')]
class PruneImagesCommand extends VortexCommand {

  use CodeImagesTrait;

  /**
   * The registry.
   */
  protected Registry $registry;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http = new HttpClient()) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup() ?: $this->findRepositoryProblems();

    if ($problems !== []) {
      return $problems;
    }

    if ($this->registryUser === '') {
      return ["VORTEX_CI_IMAGE_REGISTRY_USER and VORTEX_CI_IMAGE_REGISTRY_PASS are required to remove images. Docker's own login cannot do it."];
    }

    $repository = $this->codeImages->repository;
    $registry = Registry::create($repository, $this->registryUser, $this->registryPass, $this->http);

    if (!$registry instanceof Registry) {
      return [sprintf('VORTEX_CI_IMAGE_REPOSITORY is on %s, but images can be removed only from ghcr.io and docker.io.', $repository->host)];
    }

    $this->registry = $registry;

    return [];
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    return new Facts(Operation::Write, Location::detect($this->variables->all()));
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    return parent::describe($decision, $facts) + ['From' => $this->codeImages->repository->getName()];
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $description = sprintf('Remove images older than %d hours from %s, but not the ones with a branch tag', CodeImages::KEEP_HOURS, $this->codeImages->repository->getName());
    $this->step('remove-old-images', $description, $this->removeOldImages(...), changes: 'the code images in the registry');
  }

  /**
   * Removes the old images.
   */
  protected function removeOldImages(): void {
    // Every page is read first, because a removal moves images between pages.
    $images = $this->registry->listImages();
    $old = array_filter($images, static fn(array $tags): bool => CodeImages::isRemovable($tags, time()));

    $removed = 0;

    foreach (array_keys($old) as $id) {
      // A push of the same image can add a tag after the list was read.
      $tags = $this->registry->readTags($id);

      if (!CodeImages::isRemovable($tags, time())) {
        continue;
      }

      $this->registry->remove($id);
      $this->printNote('Removed ' . implode(', ', $tags));
      $removed++;
    }

    $this->printNote(sprintf('Removed %d of %d images.', $removed, count($images)));
  }

}
