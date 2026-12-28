<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\CodeImages;
use DrevOps\VortexTooling\ComposeProject;
use DrevOps\VortexTooling\DatabaseImage;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\DockerLogin;
use DrevOps\VortexTooling\ImageReference;
use DrevOps\VortexTooling\Place;
use DrevOps\VortexTooling\Setting;

/**
 * Finds the code images of the project and the login of their registry.
 */
trait CodeImagesTrait {

  use DatabaseImageTrait;

  #[Setting('VORTEX_CI_IMAGE_REPOSITORY', 'Repository of the code images, starting with the host of its registry, such as ghcr.io/myorg/mysite', option: 'ci-image-repository')]
  protected string $repository;

  #[Setting('VORTEX_CI_IMAGE_REGISTRY_USER', 'User name for the registry of the code images')]
  protected string $registryUser = '';

  #[Setting('VORTEX_CI_IMAGE_REGISTRY_PASS', 'Password or access token for the registry of the code images')]
  protected string $registryPass = '';

  /**
   * The names of the code images.
   */
  protected CodeImages $codeImages;

  /**
   * Finds the problems of the repository, and reads its name.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  protected function findRepositoryProblems(): array {
    if ($this->registryUser === '' xor $this->registryPass === '') {
      return ['VORTEX_CI_IMAGE_REGISTRY_USER and VORTEX_CI_IMAGE_REGISTRY_PASS have to be set together.'];
    }

    try {
      $this->codeImages = CodeImages::create($this->repository);

      foreach ([Dataset::Db, Dataset::Db2] as $dataset) {
        $depot = DatabaseImage::findDepot($this->variables, $this->codeImages->repository, $dataset);

        // Old code images are removed, and a depot keeps its own images.
        if ($depot instanceof Place) {
          return [sprintf('VORTEX_CI_IMAGE_REPOSITORY is the repository of %s, which holds database images. Name another one.', $depot->variable)];
        }
      }
    }
    catch (\UnexpectedValueException $exception) {
      return [$exception->getMessage()];
    }

    return [];
  }

  /**
   * Finds out whether Docker is missing.
   *
   * @return list<string>
   *   The problem, or an empty list if Docker is here.
   */
  protected function findDockerProblems(): array {
    return $this->container->hasDocker() ? [] : ['Code images need Docker, which is not available here. Run the command in a CI job, outside the containers.'];
  }

  /**
   * Creates the login for 1 call, so it is not kept longer.
   *
   * @param bool $keep_others
   *   Whether to keep the logins of other registries.
   *
   * @return \DrevOps\VortexTooling\DockerLogin|null
   *   The login, or NULL to use Docker's own.
   */
  protected function createLogin(bool $keep_others = FALSE): ?DockerLogin {
    return $this->registryUser === '' ? NULL : new DockerLogin($this->codeImages->repository->host, $this->registryUser, $this->registryPass, DockerLogin::getOwnDir($this->variables), self::LOGIN_DIR, $keep_others);
  }

  /**
   * Reads the project's Compose files.
   *
   * @return \DrevOps\VortexTooling\ComposeProject
   *   The project.
   */
  protected function readProject(): ComposeProject {
    $process = $this->capture(['docker', 'compose', 'config', '--format', 'json']);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('Docker Compose cannot read the project: %s', trim($process->getErrorOutput())));
    }

    return ComposeProject::parse($process->getOutput());
  }

  /**
   * Prints an image, so the log of a job says what it used.
   *
   * @param string $service
   *   The service.
   * @param \DrevOps\VortexTooling\ImageReference $image
   *   The image by its digest.
   */
  protected function printImage(string $service, ImageReference $image): void {
    $this->printNote(sprintf('%s: %s', $service, $image));
  }

}
