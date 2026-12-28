<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Prompts\Handlers;

use DrevOps\VortexCustomizer\Utils\Converter;
use DrevOps\VortexCustomizer\Utils\Env;
use DrevOps\VortexCustomizer\Utils\Validator;

class DatabaseImage extends AbstractHandler {

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'What is your database container image name and a tag?';
  }

  /**
   * {@inheritdoc}
   */
  public function hint(array $responses): ?string {
    return 'Use "latest" tag for the latest version. CI will be building this image overnight.';
  }

  /**
   * {@inheritdoc}
   */
  public function placeholder(array $responses): ?string {
    // Generate placeholder from OrgMachineName and MachineName if available.
    if (isset($responses[OrgMachineName::id()]) && isset($responses[MachineName::id()])
      && !empty($responses[OrgMachineName::id()]) && !empty($responses[MachineName::id()])) {
      return sprintf('E.g. %s/%s-data:latest',
        strtolower(Converter::phpNamespace($responses[OrgMachineName::id()])),
        strtolower(Converter::phpNamespace($responses[MachineName::id()]))
      );
    }

    return parent::placeholder($responses);
  }

  /**
   * {@inheritdoc}
   */
  public function dependsOn(): ?array {
    return [DatabaseFetchSource::id() => [DatabaseFetchSource::CONTAINER_REGISTRY]];
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRun(array $responses): bool {
    return $responses[DatabaseFetchSource::id()] === DatabaseFetchSource::CONTAINER_REGISTRY;
  }

  /**
   * {@inheritdoc}
   */
  public function default(array $responses): null|string|bool|array {
    if (
      isset($responses[OrgMachineName::id()]) &&
      isset($responses[MachineName::id()]) &&
      !empty($responses[OrgMachineName::id()]) &&
      !empty($responses[MachineName::id()])
    ) {
      return sprintf(
        '%s/%s-data:latest',
        strtolower(Converter::phpNamespace($responses[OrgMachineName::id()])),
        strtolower(Converter::phpNamespace($responses[MachineName::id()]))
      );
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function discover(): null|string|bool|array {
    return Env::getFromDotenv('VORTEX_DB_IMAGE', $this->dstDir);
  }

  /**
   * {@inheritdoc}
   */
  public function validate(): ?callable {
    return fn($v): ?string => Validator::containerImage($v) ? NULL : 'Please enter a valid container image name with an optional tag.';
  }

  /**
   * {@inheritdoc}
   */
  public function transform(): ?callable {
    return fn($v): string => trim((string) $v);
  }

  /**
   * {@inheritdoc}
   */
  public function process(): void {
    if (!empty($this->response)) {
      $v = $this->getResponseAsString();
      $t = $this->tmpDir;

      Env::writeValueDotenv('VORTEX_DB_IMAGE', $v, $t . '/.env');

      [$host, $repository] = Converter::containerImageParts($v);
      Env::writeValueDotenv('VORTEX_DB_DEPOT2_REGISTRY_HOST', $host, $t . '/.env');
      Env::writeValueDotenv('VORTEX_DB_DEPOT2_REGISTRY_REPOSITORY', $repository, $t . '/.env');
    }
  }

}
