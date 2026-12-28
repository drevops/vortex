<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Registry;

use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\ImageReference;

/**
 * Lists and removes the images of 1 repository in a container registry.
 *
 * Registries have no common way to remove an image, so each one has a class.
 */
abstract class Registry {

  /**
   * Images to ask for in 1 request.
   */
  const PAGE_SIZE = 100;

  /**
   * Constructs the registry.
   *
   * @param \DrevOps\VortexTooling\ImageReference $repository
   *   The repository.
   * @param string $user
   *   The user name.
   * @param string $pass
   *   The password or access token.
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  final public function __construct(
    protected ImageReference $repository,
    protected string $user,
    #[\SensitiveParameter] protected string $pass,
    protected HttpClient $http,
  ) {}

  /**
   * Creates the registry of a repository.
   *
   * @param \DrevOps\VortexTooling\ImageReference $repository
   *   The repository.
   * @param string $user
   *   The user name.
   * @param string $pass
   *   The password or access token.
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   *
   * @return self|null
   *   The registry, or NULL if images cannot be removed from it.
   */
  public static function create(ImageReference $repository, string $user, #[\SensitiveParameter] string $pass, HttpClient $http): ?self {
    return match ($repository->host) {
      GithubRegistry::HOST => new GithubRegistry($repository, $user, $pass, $http),
      ImageReference::DOCKER_HUB => new DockerHubRegistry($repository, $user, $pass, $http),
      default => NULL,
    };
  }

  /**
   * Lists the images.
   *
   * @return array<int|string, list<string>>
   *   The tags of each image, keyed by the ID that remove() takes.
   */
  abstract public function listImages(): array;

  /**
   * Reads the tags that an image has now.
   *
   * @param int|string $id
   *   The ID.
   *
   * @return list<string>
   *   The tags. Empty if the image is not there.
   */
  abstract public function readTags(int|string $id): array;

  /**
   * Removes an image. An image that is not there is not an error.
   *
   * @param int|string $id
   *   The ID.
   */
  abstract public function remove(int|string $id): void;

  /**
   * Gets the permission that a login needs to list and remove images.
   *
   * @return string
   *   A sentence.
   */
  abstract protected function describePermission(): string;

  /**
   * Sends a request that has to succeed.
   *
   * @param string $method
   *   The method.
   * @param string $url
   *   The URL.
   * @param list<string> $headers
   *   The headers.
   * @param list<int> $accepted
   *   Other status codes that are not an error.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response.
   */
  protected function send(string $method, string $url, array $headers, array $accepted = []): HttpResponse {
    $response = $this->http->request($method, $url, $headers);

    if (!$response->isOk() && !in_array($response->status, $accepted, TRUE)) {
      // A registry also answers 404 when the login has no access.
      $permission = in_array($response->status, [401, 403, 404], TRUE) ? ' ' . $this->describePermission() : '';

      throw new \RuntimeException(sprintf('The registry answered %s to %s %s.%s', $response->describe(), $method, $url, $permission));
    }

    return $response;
  }

  /**
   * Gets the texts in a list from decoded JSON.
   *
   * @param mixed $value
   *   The value.
   *
   * @return list<string>
   *   The texts.
   */
  protected static function getTexts(mixed $value): array {
    return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
  }

  /**
   * Gets the organization and the name of the image.
   *
   * @return array{string, string}
   *   The organization, and the name, both encoded for a URL.
   */
  protected function getPath(): array {
    [$owner, $name] = explode('/', $this->repository->repository, 2) + [1 => ''];

    return [rawurlencode($owner), rawurlencode($name)];
  }

}
