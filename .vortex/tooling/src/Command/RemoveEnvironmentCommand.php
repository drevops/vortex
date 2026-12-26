<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\PlaceType;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\NamePatterns;
use DrevOps\VortexTooling\Setting;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Removes the Lagoon environment of a deleted branch or a closed pull request.
 *
 * Forwards the GitHub event to Lagoon's webhook, signed with its token, so no
 * login to Lagoon is needed.
 */
#[AsCommand('remove environment', 'Remove the Lagoon environment of a deleted branch or a closed pull request')]
class RemoveEnvironmentCommand extends VortexCommand {

  use HostingTrait;

  /**
   * Branches whose environments stay when the project names none.
   */
  const SKIP_BRANCHES = ['production', 'main', 'master', 'develop'];

  /**
   * The webhook of the default Lagoon instance.
   */
  const ENDPOINT = 'https://webhook.amazeeio.cloud/';

  /**
   * Seconds to wait for the webhook's response.
   */
  const TIMEOUT = 60;

  /**
   * Characters of the webhook's response to print.
   */
  const RESPONSE_LENGTH = 2000;

  /**
   * The branch names.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES', 'Branches whose environments stay. Empty for the default ones')]
  protected array $skipBranches = self::SKIP_BRANCHES;

  #[Setting('VORTEX_DEPLOY_SKIP', 'Deploy no branch, and remove the environment of none')]
  protected bool $isDeploySkipped = FALSE;

  /**
   * The branch names.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_DEPLOY_SKIP_BRANCHES', 'Branches that are not deployed, and whose environments stay')]
  protected array $deploySkipBranches = [];

  #[Setting('VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN', "Token that signs the request to Lagoon's webhook. Not needed for a branch whose environment stays")]
  protected string $token = '';

  #[Setting('VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_ENDPOINT', "URL of Lagoon's webhook. Empty for the default one", secret: FALSE)]
  protected string $endpoint = self::ENDPOINT;

  #[Setting('VORTEX_REMOVE_ENVIRONMENT_LAGOON_EVENT', 'Name of the GitHub event: pull_request or delete', fallbacks: ['GITHUB_EVENT_NAME'])]
  protected string $event = 'pull_request';

  #[Setting('VORTEX_REMOVE_ENVIRONMENT_LAGOON_PAYLOAD_FILE', 'File with the GitHub event', fallbacks: ['GITHUB_EVENT_PATH'])]
  protected string $payloadFile;

  #[Setting('VORTEX_REMOVE_ENVIRONMENT_LAGOON_DELIVERY_ID', 'ID of the request. Empty for the ID of the GitHub Actions runner')]
  protected string $deliveryId = '';

  /**
   * The environment to remove. Empty when there is none.
   */
  protected string $environment = '';

  /**
   * The name of the event to send.
   */
  protected string $sentEvent = '';

  /**
   * The body to send.
   */
  protected string $body = '';

  /**
   * Why no environment is removed. Empty when 1 is.
   */
  protected string $skipReason = '';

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
    $problems = parent::startup();

    // CI passes a variable that is not set as an empty value.
    $this->skipBranches = $this->skipBranches === [] ? self::SKIP_BRANCHES : $this->skipBranches;
    $this->endpoint = $this->endpoint === '' ? self::ENDPOINT : $this->endpoint;

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $this->skipReason = '';
    $this->readEvent();

    // Without an environment to remove, the command only prints the reason.
    if ($this->skipReason !== '') {
      return parent::collectFacts();
    }

    if ($this->token === '') {
      throw new \RuntimeException("VORTEX_REMOVE_ENVIRONMENT_LAGOON_WEBHOOK_TOKEN is required to call Lagoon's webhook, but it has no value.");
    }

    $place = $this->isProduction($this->environment) ? PlaceType::Production : PlaceType::Environment;

    return new Facts(Operation::Remove, Location::detect($this->variables->all()), hosting: $this->getHosting(), place: $place);
  }

  /**
   * Reads the event, and finds the environment to remove.
   */
  protected function readEvent(): void {
    if (!is_file($this->payloadFile)) {
      throw new \RuntimeException(sprintf('The event file %s does not exist.', $this->payloadFile));
    }

    $body = (string) file_get_contents($this->payloadFile);
    $data = json_decode($body, TRUE);

    if (!is_array($data)) {
      throw new \RuntimeException(sprintf('The event file %s does not contain a JSON object.', $this->payloadFile));
    }

    match ($this->event) {
      'pull_request' => $this->readPullRequest($data, $body),
      'delete' => $this->readDeletion($data),
      default => throw new \RuntimeException(sprintf('The event must be pull_request or delete, but it is "%s".', $this->event)),
    };
  }

  /**
   * Reads the event of a pull request.
   *
   * @param array<mixed> $data
   *   The event.
   * @param string $body
   *   The event as GitHub wrote it.
   */
  protected function readPullRequest(array $data, string $body): void {
    // Lagoon deploys a pull request for its other actions.
    if (($data['action'] ?? NULL) !== 'closed' || !is_int($data['number'] ?? NULL)) {
      throw new \RuntimeException('The event is not of a closed pull request.');
    }

    $this->environment = 'pr-' . $data['number'];
    $this->sentEvent = 'pull_request';
    $this->body = $body;
  }

  /**
   * Reads the event of a deleted branch or tag.
   *
   * Lagoon removes the environment of a branch only on a 'push' event, so the
   * event is converted into one. A commit of zeros means a deleted branch, and
   * Lagoon finds the project by the URLs of the repository.
   *
   * @param array<mixed> $data
   *   The event.
   */
  protected function readDeletion(array $data): void {
    $type = $data['ref_type'] ?? NULL;

    if ($type !== 'branch') {
      $this->skipReason = sprintf('A %s has no environment.', $type === 'tag' ? 'tag' : 'reference that is not a branch');

      return;
    }

    $branch = $data['ref'] ?? NULL;

    if (!is_string($branch) || $branch === '' || preg_match('/[[:cntrl:]]/', $branch) === 1) {
      throw new \RuntimeException('The event does not name the deleted branch.');
    }

    if ($this->isDeploySkipped) {
      $this->skipReason = sprintf('The environment of the branch "%s" stays, because VORTEX_DEPLOY_SKIP is 1.', $branch);

      return;
    }

    $skipped = array_map(self::normalizeName(...), array_merge($this->skipBranches, $this->deploySkipBranches));

    if (in_array(self::normalizeName($branch), $skipped, TRUE)) {
      $this->skipReason = sprintf('The environment of the branch "%s" stays, because the branch is in VORTEX_REMOVE_ENVIRONMENT_SKIP_BRANCHES or VORTEX_DEPLOY_SKIP_BRANCHES.', $branch);

      return;
    }

    $this->environment = $branch;
    $this->sentEvent = 'push';
    $this->body = HttpClient::encode([
      'ref' => 'refs/heads/' . $branch,
      'after' => str_repeat('0', 40),
      'deleted' => TRUE,
      'repository' => $data['repository'] ?? NULL,
      'sender' => $data['sender'] ?? NULL,
    ]);
  }

  /**
   * Checks whether an environment is Production.
   *
   * @param string $name
   *   The name of the environment.
   *
   * @return bool
   *   TRUE if the project's settings say so.
   */
  protected function isProduction(string $name): bool {
    $branch = $this->variables->get('ENVIRONMENT_PRODUCTION_BRANCH')->value ?? '';

    // The post-rollout tasks in '.lagoon.yml' have the same default.
    if (self::normalizeName($name) === self::normalizeName($branch === '' ? 'main' : $branch)) {
      return TRUE;
    }

    $patterns = $this->variables->get('VORTEX_ENVIRONMENT_PROD')->value ?? '';

    return NamePatterns::matches($patterns, $name) || NamePatterns::matches(self::normalizeName($patterns, '*?, '), self::normalizeName($name));
  }

  /**
   * Converts a name as Lagoon does when it names an environment.
   *
   * Branches whose names differ only in case or punctuation share 1
   * environment in Lagoon.
   *
   * @param string $name
   *   The name.
   * @param string $keep
   *   More characters to keep.
   *
   * @return string
   *   The name in lower case, with a hyphen for every other character.
   */
  protected static function normalizeName(string $name, string $keep = ''): string {
    return (string) preg_replace('/[^0-9a-z' . preg_quote($keep, '/') . '-]/', '-', strtolower($name));
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return match ($decision->reason) {
      Reason::HostingNotSupported => 'Only a Lagoon environment can be removed. Set VORTEX_HOSTING to lagoon.',
      Reason::ProductionNotRemoved => sprintf('"%s" is the Production environment, which is never removed.', $this->environment),
      default => parent::explain($decision),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    return parent::describe($decision, $facts) + ($this->skipReason === '' ? ['Removes' => $this->environment] : []);
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    if ($this->skipReason !== '') {
      $this->step('keep-environment', 'Keep the environment', fn() => $this->printNote($this->skipReason));

      return;
    }

    $this->step('remove-environment', sprintf('Remove the environment "%s"', $this->environment), $this->removeEnvironment(...), changes: 'the environment');
  }

  /**
   * Calls Lagoon's webhook.
   */
  protected function removeEnvironment(): void {
    $runner_id = $this->variables->get('RUNNER_TRACKING_ID')->value ?? '';

    $response = $this->http->request('POST', $this->endpoint, [
      'Content-Type: application/json',
      'X-GitHub-Delivery: ' . ($this->deliveryId === '' ? preg_replace('/^github_/', '', $runner_id) : $this->deliveryId),
      'X-GitHub-Event: ' . $this->sentEvent,
      'X-Hub-Signature-256: sha256=' . hash_hmac('sha256', $this->body, $this->token),
      'X-Hub-Signature: sha1=' . hash_hmac('sha1', $this->body, $this->token),
    ], $this->body, self::TIMEOUT);

    $answer = mb_strimwidth((string) preg_replace('/[[:cntrl:]]+/', ' ', $response->body), 0, self::RESPONSE_LENGTH, '...');
    $this->printNote(sprintf('Lagoon answered %s: %s', $response->describe(), $answer));

    if (!$response->isOk()) {
      throw new \RuntimeException("The request to Lagoon's webhook failed.");
    }

    // Lagoon gives this error, with its own spelling, when there is no such
    // environment, and when it refuses to remove Production.
    if (str_contains($response->body, '"error":"invalid resquest payload"')) {
      $this->printNote('Lagoon removed no environment.');

      return;
    }

    // Lagoon answers a rejected request with the status 200.
    if (str_contains($response->body, '"error"')) {
      throw new \RuntimeException('Lagoon rejected the request.');
    }

    $this->printNote('Lagoon accepted the request.');
  }

}
