<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Registry;

use DrevOps\VortexTooling\HttpResponse;

/**
 * Docker Hub, where a tag is removed on its own.
 *
 * @see https://docs.docker.com/reference/api/hub/latest/
 */
class DockerHubRegistry extends Registry {

  /**
   * URL of Docker Hub's API.
   */
  const API = 'https://hub.docker.com/v2';

  /**
   * The access token. Empty until there is one.
   */
  protected string $token = '';

  /**
   * {@inheritdoc}
   */
  public function listImages(): array {
    [$owner, $name] = $this->getPath();
    $images = [];
    $page = 1;

    do {
      $url = sprintf('%s/namespaces/%s/repositories/%s/tags?page_size=%d&page=%d', self::API, $owner, $name, self::PAGE_SIZE, $page++);
      $data = $this->send('GET', $url, $this->getHeaders())->decode();

      foreach (self::getNames($data['results'] ?? NULL) as $tag) {
        $images[$tag] = [$tag];
      }

      // The page is counted here, so the token never goes to a URL that the
      // response names.
    } while (is_string($data['next'] ?? NULL) && $data['next'] !== '');

    return $images;
  }

  /**
   * {@inheritdoc}
   */
  public function readTags(int|string $id): array {
    // A tag is removed on its own, so other tags of the image do not matter.
    return [(string) $id];
  }

  /**
   * {@inheritdoc}
   */
  public function remove(int|string $id): void {
    [$owner, $name] = $this->getPath();
    // The API reference has no endpoint that removes a tag. Docker's own
    // 'hub-tool' uses this one.
    // @see https://github.com/docker/hub-tool
    $url = sprintf('%s/repositories/%s/%s/tags/%s/', self::API, $owner, $name, rawurlencode((string) $id));
    // Another job can remove the same tag.
    $this->send('DELETE', $url, $this->getHeaders(), [404]);
  }

  /**
   * {@inheritdoc}
   */
  protected function describePermission(): string {
    return 'A personal access token needs the permission "Read, Write, Delete". An organization access token needs "Tag Admin" and "Image Push".';
  }

  /**
   * Gets the names in a list of tags.
   *
   * @param mixed $results
   *   The list.
   *
   * @return list<string>
   *   The names.
   */
  protected static function getNames(mixed $results): array {
    return self::getTexts(is_array($results) ? array_column($results, 'name') : NULL);
  }

  /**
   * Gets the headers of a request, and logs in before the first one.
   *
   * @return list<string>
   *   The headers.
   */
  protected function getHeaders(): array {
    if ($this->token === '') {
      $login = ['identifier' => $this->user, 'secret' => $this->pass];
      $this->token = $this->logIn($this->http->sendJson('POST', self::API . '/auth/token', [], $login));
    }

    return ['Authorization: Bearer ' . $this->token];
  }

  /**
   * Reads the access token.
   *
   * @param \DrevOps\VortexTooling\HttpResponse $response
   *   The response to the login.
   *
   * @return string
   *   The token.
   */
  protected function logIn(HttpResponse $response): string {
    $token = $response->decode()['access_token'] ?? NULL;

    if (!is_string($token) || $token === '') {
      throw new \RuntimeException(sprintf('Docker Hub refused the login of %s: it answered %s.', $this->user, $response->describe()));
    }

    return $token;
  }

}
