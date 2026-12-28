<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Deploys to Lagoon with a signed Git event.
 *
 * The token can only sign events, so it gives no access to the project's data.
 *
 * @see https://docs.lagoon.sh/using-lagoon-the-basics/configure-webhooks/
 */
class LagoonWebhook {

  /**
   * Seconds to wait for a response, which comes after the build is created.
   */
  const TIMEOUT = 60;

  /**
   * Constructs the webhook.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   * @param string $endpoint
   *   URL of Lagoon's webhook handler.
   * @param string $token
   *   The token that signs the events.
   * @param string $gitUrl
   *   The Git URL of the Lagoon project, by which Lagoon finds the project.
   */
  public function __construct(
    protected HttpClient $http,
    protected string $endpoint,
    #[\SensitiveParameter]
    protected string $token,
    protected string $gitUrl,
  ) {}

  /**
   * Converts the address of a Git remote to the one that Lagoon has.
   *
   * @param string $remote
   *   The address, which can hold credentials.
   *
   * @return string
   *   The address, such as 'git@github.com:org/repo.git', or an empty string
   *   if the remote is not on a Git host.
   */
  public static function convertRemote(string $remote): string {
    // Git accepts 2 more names of the SSH protocol.
    $remote = (string) preg_replace('#^(git\+ssh|ssh\+git)://#i', 'ssh://', $remote);

    if (preg_match('#^ssh://[^/]+:\d+/#i', $remote) === 1) {
      return (string) preg_replace('#^(ssh://[^/:@]*):[^/]*@#i', '$1@', $remote);
    }

    if (preg_match('#^(?:https?|ssh)://(?:[^/]*@)?([^/:@]+)(?::\d+)?/(.+?)(?:\.git)?/?$#i', $remote, $matches) === 1 || preg_match('#^(?:[^/:@]+@)?([^/:@]+):(?!//)(.+?)(?:\.git)?/?$#', $remote, $matches) === 1) {
      return sprintf('git@%s:%s.git', $matches[1], $matches[2]);
    }

    return '';
  }

  /**
   * Creates the headers of a signed event.
   *
   * @param string $event
   *   GitHub's name of the event.
   * @param string $delivery_id
   *   The ID of the request.
   * @param string $body
   *   The body, exactly as it is sent.
   * @param string $token
   *   The token that signs the body.
   *
   * @return list<string>
   *   The headers, each as 'Name: value'.
   */
  public static function createHeaders(string $event, string $delivery_id, string $body, #[\SensitiveParameter] string $token): array {
    return [
      'Content-Type: application/json',
      'X-GitHub-Delivery: ' . $delivery_id,
      'X-GitHub-Event: ' . $event,
      'X-Hub-Signature-256: sha256=' . hash_hmac('sha256', $body, $token),
      'X-Hub-Signature: sha1=' . hash_hmac('sha1', $body, $token),
    ];
  }

  /**
   * Deploys the newest commit of a branch.
   *
   * @param string $branch
   *   The branch.
   */
  public function deployBranch(string $branch): void {
    // Without a commit, Lagoon builds the newest one.
    $this->send('push', ['ref' => 'refs/heads/' . $branch]);
  }

  /**
   * Deploys a pull request.
   *
   * @param int $number
   *   The number of the pull request.
   * @param string $base
   *   The branch that the pull request is for.
   * @param string $branch
   *   The branch of the pull request.
   * @param string $commit
   *   The commit to deploy, or a Git reference such as 'origin/feature'.
   */
  public function deployPullRequest(int $number, string $base, string $branch, string $commit): void {
    $this->send('pull_request', [
      'action' => 'synchronize',
      'number' => $number,
      'pull_request' => [
        'number' => $number,
        'title' => 'pr-' . $number,
        'state' => 'open',
        'head' => ['ref' => $branch, 'sha' => $commit],
        'base' => ['ref' => $base, 'sha' => 'origin/' . $base],
      ],
    ]);
  }

  /**
   * Signs and sends an event.
   *
   * @param string $event
   *   GitHub's name of the event.
   * @param array<string, mixed> $data
   *   The event, without the repository.
   */
  protected function send(string $event, array $data): void {
    $body = HttpClient::encode($data + [
      'repository' => ['ssh_url' => $this->gitUrl, 'clone_url' => $this->gitUrl],
      'sender' => ['login' => 'vortex'],
    ]);

    $response = $this->http->request('POST', $this->endpoint, self::createHeaders($event, bin2hex(random_bytes(16)), $body, $this->token), $body, self::TIMEOUT);

    $data = json_decode($response->body, TRUE);
    $error = is_array($data) ? $data['error'] ?? NULL : NULL;

    // Lagoon can refuse an event with the status 200. The rest of its response
    // can hold secrets of the project.
    if (!$response->isOk() || $error !== NULL) {
      throw new \RuntimeException(sprintf('Lagoon did not accept the deployment. Status: %s.%s Check that VORTEX_DEPLOY_LAGOON_WEBHOOK_TOKEN is the token of the project, that the project has the Git URL "%s", that it deploys this branch or pull request, and that it has not reached its limit of environments.', $response->describe(), is_string($error) ? sprintf(' Error: %s.', Redactor::redactUrls(rtrim($error, '.'))) : '', Redactor::redactUrls($this->gitUrl)));
    }
  }

}
