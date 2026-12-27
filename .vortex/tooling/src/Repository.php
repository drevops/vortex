<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * The Git repository that a CI job runs for.
 */
class Repository {

  /**
   * Constructs the repository.
   *
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables of the job.
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected Variables $variables, protected HttpClient $http) {}

  /**
   * Checks whether everyone can read the repository.
   *
   * @return bool
   *   TRUE if everyone can. FALSE also for a repository that is not on
   *   github.com and whose event does not say.
   *
   * @throws \RuntimeException
   *   When GitHub does not answer.
   */
  public function isPublic(): bool {
    $is_private = $this->findPrivateInEvent();

    if ($is_private !== NULL) {
      return !$is_private;
    }

    $url = $this->findUrl();

    if ($url === '') {
      return FALSE;
    }

    // GitHub's API has a low limit for requests without a login, and runners
    // share their addresses. The page of the repository has no such limit.
    $response = $this->http->fetch($url);

    return match (TRUE) {
      $response->isOk() => TRUE,
      $response->status === 404 => FALSE,
      default => throw new \RuntimeException(sprintf('GitHub did not say whether %s is public: %s.', $url, $response->describe())),
    };
  }

  /**
   * Finds what the event of a GitHub Actions run says about the repository.
   *
   * @return bool|null
   *   Whether the repository is private, or NULL if the event does not say.
   */
  protected function findPrivateInEvent(): ?bool {
    $path = $this->getValue('GITHUB_EVENT_PATH');
    $event = is_file($path) ? json_decode((string) file_get_contents($path), TRUE) : NULL;
    $repository = is_array($event) ? $event['repository'] ?? NULL : NULL;
    $is_private = is_array($repository) ? $repository['private'] ?? NULL : NULL;

    return is_bool($is_private) ? $is_private : NULL;
  }

  /**
   * Finds the address of the repository on github.com.
   *
   * @return string
   *   The URL, or an empty string if the repository is somewhere else.
   */
  protected function findUrl(): string {
    $name = $this->getValue('GITHUB_REPOSITORY');
    $address = $name === '' ? $this->getValue('CIRCLE_REPOSITORY_URL') : ($this->getValue('GITHUB_SERVER_URL') ?: 'https://github.com') . '/' . $name;

    return preg_match('#^(?:https://|(?:ssh://)?git@)github\.com[/:]([\w.-]+/[\w.-]+?)(?:\.git)?/?$#D', $address, $matches) === 1 ? 'https://github.com/' . $matches[1] : '';
  }

  /**
   * Gets the value of a variable.
   *
   * @param string $name
   *   The variable name.
   *
   * @return string
   *   The value, or an empty string if the variable is unset.
   */
  protected function getValue(string $name): string {
    return $this->variables->get($name)->value ?? '';
  }

}
