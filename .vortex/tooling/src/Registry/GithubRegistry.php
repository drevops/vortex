<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Registry;

/**
 * GitHub's container registry.
 *
 * GitHub calls an image a version of a package, and can remove only a whole
 * version with all its tags.
 *
 * @see https://docs.github.com/en/rest/packages/packages
 */
class GithubRegistry extends Registry {

  /**
   * Host of the registry.
   */
  const HOST = 'ghcr.io';

  /**
   * URL of GitHub's API.
   */
  const API = 'https://api.github.com';

  /**
   * URL of the package. Empty until it is known.
   */
  protected string $url = '';

  /**
   * {@inheritdoc}
   */
  public function listImages(): array {
    $images = [];
    $page = 1;

    do {
      $url = sprintf('%s/versions?per_page=%d&page=%d', $this->getUrl(), self::PAGE_SIZE, $page++);
      $versions = $this->send('GET', $url, $this->getHeaders())->decode();

      foreach ($versions as $version) {
        if (is_array($version) && is_int($version['id'] ?? NULL)) {
          $images[$version['id']] = self::getTags($version);
        }
      }
    } while (count($versions) === self::PAGE_SIZE);

    return $images;
  }

  /**
   * {@inheritdoc}
   */
  public function readTags(int|string $id): array {
    return self::getTags($this->send('GET', $this->getUrl() . '/versions/' . $id, $this->getHeaders(), [404])->decode());
  }

  /**
   * {@inheritdoc}
   */
  public function remove(int|string $id): void {
    // Another job can remove the same version.
    $this->send('DELETE', $this->getUrl() . '/versions/' . $id, $this->getHeaders(), [404]);
  }

  /**
   * {@inheritdoc}
   */
  protected function describePermission(): string {
    return 'A classic personal access token needs the scopes "read:packages" and "delete:packages", and its owner needs the role "Admin" for the package. In GitHub Actions, GITHUB_TOKEN needs "packages: write", and the repository needs the role "Admin".';
  }

  /**
   * Gets the tags in the data of a version.
   *
   * @param array<mixed> $version
   *   The version.
   *
   * @return list<string>
   *   The tags.
   */
  protected static function getTags(array $version): array {
    $metadata = $version['metadata'] ?? NULL;
    $container = is_array($metadata) ? $metadata['container'] ?? NULL : NULL;

    return self::getTexts(is_array($container) ? $container['tags'] ?? NULL : NULL);
  }

  /**
   * Gets the URL of the package, which depends on the type of its owner.
   *
   * @return string
   *   The URL.
   */
  protected function getUrl(): string {
    if ($this->url === '') {
      [$owner, $name] = $this->getPath();
      $type = $this->send('GET', self::API . '/users/' . $owner, $this->getHeaders())->decode()['type'] ?? NULL;
      $this->url = sprintf('%s/%s/%s/packages/container/%s', self::API, $type === 'Organization' ? 'orgs' : 'users', $owner, $name);
    }

    return $this->url;
  }

  /**
   * Gets the headers of every request.
   *
   * @return list<string>
   *   The headers.
   */
  protected function getHeaders(): array {
    // GitHub's API refuses a request without a user agent.
    return ['Authorization: Bearer ' . $this->pass, 'Accept: application/vnd.github+json', 'User-Agent: vortex'];
  }

}
